# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Jekyll site for Marcia Mount Shoop's author website, in production launch prep. The client has chosen "Navy Classic" as the final direction, and the site now consists solely of that design: a fully click-through site (Home, Books, Book Detail, Writing & Talks, Speaking, About, Contact). `robots.txt` now allows crawling and a sitemap is generated (`jekyll-sitemap`) — see `CHANGELOG.md` for the launch-prep pass that changed this.

The other design directions that were previously built for comparison (multiple additional visual variants, plus a `/` gallery page linking between them) have been removed — this repo now contains a single design.

Ongoing feedback and iteration is logged chronologically in `CHANGELOG.md` (newest first) — check it for recent context before making content changes, and add an entry when you complete a client-feedback pass.

## Commands

```sh
bundle install              # install Ruby deps
bundle exec jekyll serve    # local dev server, http://localhost:4000/
bundle exec jekyll build    # static build to _site/
```

There is no test suite or linter configured for the Jekyll site. Validate changes by building and by checking the rendered HTML in `_site/`.

The form backend (`api/contact.php`) is plain PHP that ships with the Jekyll build — see `api/README.md` for the one-time `config.php` setup on the server.

## Architecture

- `*.md` at the repo root (`index.md`, `about.md`, `books.md`, `contact.md`, `peace-ing-together-consulting.md`, `press.md`, `talks.md`, `writing-and-talks.md`) — top-level pages, permalinks at site root (`/`, `/about/`, etc.)
- `_books/`, `_writing/` — Jekyll collections, registered in `_config.yml` under `collections:` with permalinks `/books/:path/` and `/writing-and-talks/:path/`
- `_layouts/default.html`, `book.html`, `writing-entry.html` — page shells
- `_includes/` — nav, footer, and content modules (e.g. `_includes/endorsements.html`)
- `assets/css/main.css` — the design system (colors, type, spacing)
- `assets/js/nav.js` — mobile nav toggle + the Writing & Talks type filter
- `assets/js/form-status.js` — reads `?sent=`/`?error=` from the URL and reveals the matching success/error banner (PHP-backed forms, see "Forms / backend")
- `assets/js/carousel.js`, `video-modal.js` — book/testimonial carousels and the speaking-page video modal, respectively (the homepage hero background is static CSS, no JS)
- `assets/js/webmcp.js` — registers read-only WebMCP tools (`list_books`, `list_writing_and_talks`, `list_pages`) so a browser AI agent can answer questions about site content; no-ops in browsers without `document.modelContext`. Data comes from `<script type="application/json">` blocks Liquid renders into `_layouts/default.html`. The Contact and speaking-inquiry forms also carry declarative `toolname`/`tooldescription`/`toolparamdescription` attributes (see "Forms / backend")

`_config.yml`'s `defaults:` block wires page/collection types to their layout via `scope.type` — check there when a page isn't picking up the layout you expect.

## Content data

- `_data/endorsements.yml` — book endorsements/quotes keyed by book slug (filename stem in `_books/`), rendered via `_includes/endorsements.html`, which no-ops for an empty/missing list. **Do not fabricate placeholder quotes** — leave a book's list empty until real copy arrives.
- `_data/speaking_testimonials.yml` — testimonials for the Peace-ing Together Consulting / speaking page, same `{quote, source}` shape, rendered through the same `_includes/endorsements.html` (via its generic `list=`/`title=` params).
- Book front matter (`_books/*.md`) also supports a `press:` list (array of `{quote, source}`) rendered directly in `book.html`, separate from the `endorsements.yml` data file.
- `amazon_url` / `bookshop_url` / `bn_url` in book front matter are affiliate links — keep real ones intact when editing.
- Bracketed copy like `[Marcia's fuller description goes here…]` and `# TODO` comments throughout collections/pages mark real content still pending from the client — don't fill these in with invented copy.
- `assets/images/author/README.md` documents expected image filenames and the exact markup to uncomment once a real asset is dropped in. All book covers are committed in `assets/images/books/` as a JPEG/PNG original (~522px tall) plus a `.webp` copy; the `<picture>` markup derives the `.webp` path from the `cover:` front-matter value.

## Forms / backend

Dreamhost serves PHP directly, so `api/contact.php` handles both forms in-process: verifies a Cloudflare Turnstile challenge, checks a honeypot field, validates the expected Turnstile action + hostname, emails the submission via Resend, then redirects back with a `?sent=`/`?error=` status that `form-status.js` displays. Secrets (Turnstile secret key, Resend API key, etc.) live in `api/config.php` on the server only — not in git, and excluded from the GitHub Actions deploy's rsync so a push to `main` never touches it. See `api/README.md` for one-time setup.

Turnstile itself needs no Cloudflare proxy in front of the domain — the widget is client-side and `contact.php` verifies the token with a plain HTTPS call to `challenges.cloudflare.com`.

The Contact and Peace-ing Together Consulting forms use `form-name` values `contact-2a` and `speaking-inquiry-2a` (matched against `api/contact.php`'s `FORM_CONFIG`) — these are internal identifiers left over from when this design was "Option 2a"; harmless to leave as-is, but if you rename them, update both the form markup and `contact.php` together.

`turnstile_site_key` in `_config.yml` is the real Site Key; `api/config.php` on the server stores the matching secret and validates `turnstile_hostnames` against the hostname returned by Siteverify.

## CI/CD

- `.github/workflows/deploy.yml` — builds with Jekyll (`JEKYLL_ENV=production`) and deploys to Dreamhost via `rsync` over SSH on push to `main`. This is the **only** thing that builds/deploys the site. `api/config.php` is excluded from the rsync so the server-only secrets file is never overwritten or deleted.

## SEO / AEO

- `jekyll-seo-tag` generates `<title>`, meta description, canonical, and Open Graph/Twitter Card tags from front matter
- `schema.org/Person` JSON-LD on every page (`_includes/schema-person.html`); each book page adds `schema.org/Book` JSON-LD
- Every page footer carries an FTC-compliant affiliate disclosure (`site.affiliate_disclosure` in `_config.yml`)
- `jekyll-sitemap` generates `sitemap.xml`; `robots.txt` references it. `llms.txt` is still pending.

## Before-launch placeholders (do not "fix" these without being asked — they're intentionally deferred)

- Book covers / author photos: CSS placeholder blocks (`BOOK COVER`, `AUTHOR PHOTO`) until real images are committed
- `social_links.x` in `_config.yml` is still a placeholder URL
