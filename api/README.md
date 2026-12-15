# Form backend (PHP, runs on Dreamhost)

Replaces the earlier Cloudflare Worker (see `CHANGELOG.md`) now that the
site's DNS points straight at Dreamhost with no Cloudflare proxy in
front. `contact.php` verifies a Cloudflare Turnstile challenge, checks a
honeypot field, and emails the submission via [Resend](https://resend.com).

Turnstile itself needs no Cloudflare proxy — the widget runs client-side
and `contact.php` verifies the token with a plain HTTPS call to
`challenges.cloudflare.com`, which works from any host.

## One-time server setup

1. SSH into Dreamhost and copy `config.sample.php` to `config.php` in
   this same directory, filling in real values:
   - `turnstile_secret` — from the Turnstile widget in the Cloudflare
     dashboard (Siteverify secret, not the site key)
   - `resend_api_key` — from Resend → API Keys
   - `from_email` — must be on a domain verified in Resend → Domains
   - `to_email` — where notification emails land
   - `site_origin` / `turnstile_hostnames` — the live domain
     (`https://marciamountshoop.com` / `["marciamountshoop.com"]`)
2. `config.php` is **not** in git and is excluded from the GitHub
   Actions deploy (see `.github/workflows/deploy.yml`'s rsync
   `--exclude=api/config.php` switch), so it's created once by hand
   and never touched by a push to `main`.
3. Confirm PHP is enabled for the domain in the Dreamhost panel (it is
   by default on shared hosting) and that `curl` is available in the
   PHP build (standard on Dreamhost).

## Local testing

There's no local PHP dev server wired into this repo — test by
deploying to a Dreamhost staging path, or run `php -S localhost:8080 -t
_site` after a Jekyll build and `config.php` is present.

## Debugging a failed submission

`contact.php` logs each stage (config missing, honeypot trip, Turnstile
result, Resend send result) to PHP's error log via `error_log()` — never
secrets, tokens, or the visitor's name/email/message, just which stage
failed and why.

On Dreamhost (shared hosting, Apache + PHP-FPM/mod_php), that log is
typically at `~/logs/<domain>/http/error.log` — tail it right after a
test submission:

```sh
tail -f ~/logs/marciamountshoop.com/http/error.log
```

(Or check the domain's logs in the Dreamhost panel if you'd rather not
SSH in.) Every line from this script is prefixed `[contact.php]`, so
`grep '\[contact\.php\]' ~/logs/marciamountshoop.com/http/error.log`
finds them even in a busy log. The three failure stages to look for:

- `Turnstile siteverify request failed` — the outbound call to
  Cloudflare itself failed (network/DNS issue, outbound HTTPS blocked).
- `Turnstile check failed` — the call succeeded but didn't validate;
  check `error_codes` (Cloudflare's own codes, e.g.
  `invalid-input-secret` means `turnstile_secret` in `config.php` is
  wrong) and whether `reported_hostname` matches `turnstile_hostnames`.
- `Resend send failed` — Turnstile passed but the email didn't send;
  check the logged `response` for Resend's own error message (a common
  one: the `from_email` domain isn't verified in Resend yet).
