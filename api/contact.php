<?php
// Handles both site forms (Contact: "contact-2a", Peace-ing Together
// Consulting inquiry: "speaking-inquiry-2a"). Verifies a Cloudflare
// Turnstile challenge, checks a honeypot field, and emails the
// submission via Resend. Mirrors the Cloudflare Worker this replaced
// (see CHANGELOG.md) so the form markup didn't need to change.
//
// Logs each stage to PHP's error log (see api/README.md for where that
// is on Dreamhost) so a failed submission can be traced without
// guessing. Never logs secrets, tokens, or the visitor's name/email/
// message — only which stage failed and why.

function log_stage(string $message): void
{
    error_log("[contact.php] {$message}");
}

const FORM_CONFIG = [
    'contact-2a' => ['action' => 'contact'],
    'speaking-inquiry-2a' => ['action' => 'speaking-inquiry'],
];

// Allowed values for the "Type of Inquiry" dropdown; anything else is
// reported as "Not specified" rather than echoed into the email.
const INQUIRY_TYPES = ['Speaking', 'Books', 'Consulting'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) {
    log_stage('config.php missing — see api/README.md');
    http_response_code(500);
    exit('Missing config.php — see api/README.md');
}
$config = require $configFile;

function safe_redirect_path(string $siteOrigin, string $path): string
{
    // Only ever redirect back within this site — never off to an
    // attacker-supplied host, regardless of what's in the "redirect" field.
    $resolved = $path === '' || $path[0] !== '/' ? '/' . $path : $path;
    $url = parse_url($siteOrigin . $resolved);
    $originUrl = parse_url($siteOrigin);
    if (
        $url === false
        || ($url['host'] ?? '') !== ($originUrl['host'] ?? '')
        || ($url['scheme'] ?? '') !== ($originUrl['scheme'] ?? '')
    ) {
        return $siteOrigin . '/';
    }
    return $siteOrigin . $resolved;
}

// Adds a query param without disturbing an existing #hash (the
// consulting page's redirect target ends in #inquire).
function with_param(string $url, string $key, string $value): string
{
    $hashPos = strpos($url, '#');
    $hash = '';
    if ($hashPos !== false) {
        $hash = substr($url, $hashPos);
        $url = substr($url, 0, $hashPos);
    }
    $separator = strpos($url, '?') === false ? '?' : '&';
    return $url . $separator . http_build_query([$key => $value]) . $hash;
}

function verify_turnstile(string $token, ?string $ip, string $secret): ?array
{
    if ($token === '' || strlen($token) > 2048 || $secret === '') {
        return null;
    }
    $body = ['secret' => $secret, 'response' => $token];
    if ($ip) {
        $body['remoteip'] = $ip;
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    $ok = $response !== false && $httpCode === 200;
    curl_close($ch);

    if (!$ok) {
        log_stage("Turnstile siteverify request failed — http_code={$httpCode} curl_error=\"{$curlError}\"");
        return null;
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        log_stage('Turnstile siteverify returned a non-JSON response');
        return null;
    }
    return $decoded;
}

$formName = (string) ($_POST['form-name'] ?? '');
$formConfig = FORM_CONFIG[$formName] ?? null;
if (!$formConfig) {
    http_response_code(400);
    exit('Unknown form');
}

$redirectBase = safe_redirect_path($config['site_origin'], (string) ($_POST['redirect'] ?? '/'));

// Honeypot: real visitors never see or fill this field.
if (!empty($_POST['company'])) {
    log_stage("honeypot field filled on form \"{$formName}\" — treated as a bot, reporting success without emailing");
    header('Location: ' . with_param($redirectBase, 'sent', '1'), true, 303);
    exit;
}

$verification = verify_turnstile(
    (string) ($_POST['cf-turnstile-response'] ?? ''),
    $_SERVER['REMOTE_ADDR'] ?? null,
    $config['turnstile_secret']
);

$verificationOk = $verification['success'] ?? false;
$actionOk = ($verification['action'] ?? null) === $formConfig['action'];
$hostnameOk = in_array($verification['hostname'] ?? null, $config['turnstile_hostnames'], true);

if (!$verificationOk || !$actionOk || !$hostnameOk) {
    $errorCodes = implode(',', $verification['error-codes'] ?? []);
    log_stage(
        "Turnstile check failed on form \"{$formName}\" — success=" . ($verificationOk ? '1' : '0')
        . ' action_ok=' . ($actionOk ? '1' : '0')
        . ' hostname_ok=' . ($hostnameOk ? '1' : '0')
        . " reported_hostname=\"" . ($verification['hostname'] ?? 'none') . '"'
        . " error_codes=\"{$errorCodes}\""
    );
    header('Location: ' . with_param($redirectBase, 'error', 'verification'), true, 303);
    exit;
}

$name = substr((string) ($_POST['name'] ?? ''), 0, 200);
$email = substr((string) ($_POST['email'] ?? ''), 0, 200);
$rawInquiryType = (string) ($_POST['inquiry_type'] ?? '');
$inquiryType = in_array($rawInquiryType, INQUIRY_TYPES, true) ? $rawInquiryType : 'Not specified';
$message = substr((string) ($_POST['message'] ?? $_POST['details'] ?? ''), 0, 5000);

$subjectPrefix = $inquiryType === 'Not specified' ? '' : "{$inquiryType} ";
$payload = [
    'from' => $config['from_email'],
    'to' => $config['to_email'],
    'reply_to' => $email !== '' ? $email : null,
    'subject' => "New {$subjectPrefix}inquiry via {$formName} — " . ($name !== '' ? $name : 'no name given'),
    'text' => "Form: {$formName}\nType of Inquiry: {$inquiryType}\nName: {$name}\nEmail: {$email}\n\n{$message}",
];

$ch = curl_init('https://api.resend.com/emails');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $config['resend_api_key'],
        'Content-Type: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
]);
$emailResponse = curl_exec($ch);
$emailHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$emailCurlError = curl_error($ch);
$emailOk = $emailResponse !== false && $emailHttpCode >= 200 && $emailHttpCode < 300;
curl_close($ch);

if (!$emailOk) {
    // Resend's error responses describe the API failure (e.g. an
    // unverified sending domain) and don't contain the visitor's
    // name/email/message, so it's safe to log — truncated, just in case.
    $responseExcerpt = $emailResponse === false ? '(no response)' : substr($emailResponse, 0, 500);
    log_stage(
        "Resend send failed on form \"{$formName}\" — http_code={$emailHttpCode}"
        . " curl_error=\"{$emailCurlError}\" response=\"{$responseExcerpt}\""
    );
    header('Location: ' . with_param($redirectBase, 'error', 'send'), true, 303);
    exit;
}

log_stage("sent email for form \"{$formName}\" (inquiry_type=\"{$inquiryType}\")");
header('Location: ' . with_param($redirectBase, 'sent', '1'), true, 303);
