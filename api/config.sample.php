<?php
// Copy this file to config.php on the server (outside git, outside
// rsync's reach — see api/README.md) and fill in real values.
// config.php is excluded from the GitHub Actions rsync deploy, so it's
// never overwritten or deleted by a push to main.

return [
    'turnstile_secret' => 'your-turnstile-secret-key',
    'resend_api_key' => 'your-resend-api-key',
    'from_email' => 'forms@marciamountshoop.com',
    'to_email' => 'you@example.com',
    'site_origin' => 'https://marciamountshoop.com',
    'turnstile_hostnames' => ['marciamountshoop.com'],
];
