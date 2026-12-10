# Copilot Instructions

## Project Overview

This is a static HTML/CSS/JavaScript driving-school website with small PHP endpoints for forms and analytics. It is deployed to GoDaddy-style hosting and does not use a package manager or build step.

The public pages are top-level `*.html` files. Shared browser behavior is split across `js/*.js`; `css/styles.css` is the shared stylesheet. PHP in `api/` provides password-protected administration and file-backed metrics, while `send-message.php` routes the contact form.

## Local Preview and Validation

From the repository root:

- Run a local PHP server: `php -S localhost:8000 -t .`
- Open `http://localhost:8000/`
- PHP syntax check one endpoint: `php -l send-message.php`
- PHP syntax check all PHP files in PowerShell:
  `Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }`

There is no package manifest, automated test suite, JavaScript linter, or formal build command. Browser validation is required for layout and interaction changes. On `contact-us.html`, localhost submission is handled as a preview rather than posting to PHP, so test real mail routing only on configured hosting.

Useful manual checks:

- Load pages at desktop and mobile widths, including the shared header/footer and mobile quick-action bar.
- Confirm `[data-price]` values and `.area-tags` render from `js/site-config.js`.
- Test `contact-us.html` query parameters for `type`, `centre`, `offer`, and `instructor`.
- Test offer dates and live JSON fallback; do not publish or overwrite live analytics JSON from a local machine.

## Architecture and Data Flow

### Shared page shell

Public HTML files generally include:

1. `js/instructors.js`
2. `js/site-config.js`
3. `js/layout.js`
4. `js/main.js`

Pages needing page-specific data add scripts before the shared scripts, such as `js/reviews.js`, `js/offers.js`, or `js/show-me-tell-me.js`. Preserve this load order: page-specific registries set `window.PDS_*` globals, `layout.js` renders shared layout/data, and `main.js` attaches page behavior.

`layout.js` owns shared header/footer/mobile-bar rendering, lesson prices, area tags, offers, reviews, and instructor-tip UI. `main.js` owns navigation, transmission/service selectors, form behavior, and page-specific interactive flows.

### Central configuration

- `js/instructors.js`: active instructor registry, skills, profile links, phone/WhatsApp details, and shared instructor helpers.
- `js/site-config.js`: source for lesson prices and coverage areas. `data-price` elements and `.area-tags` are populated by `layout.js`.
- `js/offers.js`: fallback special-offer definitions, date eligibility, offer form prefilling, local cache, and tracking helpers.
- `js/reviews.js`: Google rating summary and rendered review items.
- `js/layout.js`: managed/default instructor tips and tip vote synchronization.

When adding an instructor, keep `js/instructors.js`, the instructor profile page, `send-message.php` routing, and `sitemap.xml` in sync. Retire instructors by setting `active: false` rather than deleting them, preserving historical attribution.

### PHP and browser state

- `send-message.php` validates POST data, applies a honeypot and header sanitisation, routes by instructor ID, and sends email.
- `api/track.php` accepts privacy-focused JSON events and atomically updates file-backed metrics with locks.
- `api/admin.php` is the unified analytics/admin interface for metrics, instructors, tips, and offers.
- `api/pricing-areas-admin.php` updates `js/site-config.js`.
- `api/config.php` holds the admin password and is excluded from Git. Never add credentials or expose the password in code, logs, or instructions.
- Public JSON feeds use fallback data and browser caches; private metrics remain excluded from direct access by `.htaccess`.

### SEO and deployment

Public pages include canonical URLs, Open Graph/Twitter metadata, and often page-specific JSON-LD. Preserve British English spelling and the deployed domain `https://www.peeblesdrivingschool.com`.

The repository is maintained for direct upload to GoDaddy's `public_html/`. There is no CI/deploy script. Upload changed directories/files to their matching server locations and verify against the live site. Never overwrite live `api/site-metrics.json`, `api/offer-metrics.json`, `api/votes.json`, or `api/config.php` with local test data.

## Repository Conventions

- Use browser-visible `PDS_*` globals and their `PDS_*_HELPERS` objects rather than introducing module/import infrastructure.
- Preserve the relative script and asset paths used by top-level pages.
- Use lowercase, no-space instructor and offer IDs. Offer IDs are campaign keys and must remain unique and stable for historical metrics.
- Keep offer objects available after expiry when their historical metrics should remain readable; use `active: false` or expiry dates to stop live display.
- Keep `active: false` instructor records for leavers when historical stats or attribution may need them.
- For HTML, preserve existing accessibility patterns: meaningful labels, image `alt` text, heading hierarchy, and visible status feedback.
- When editing JSON-LD or local SEO data, keep it consistent with the central instructor and coverage configuration where both represent the same facts.
- Escape dynamic HTML. Shared JavaScript uses `escapeHtml()` or equivalent before inserting data into `innerHTML`.
- Preserve file-locking and sanitisation patterns in `api/track.php`; do not write PII or raw request values into metrics.
- Do not commit live analytics output or secrets. `.gitignore` excludes `api/config.php`, metrics logs, workspace settings, and local backups.
