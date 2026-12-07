# 🚗 Peebles Driving School — Website & Maintenance Guide

Welcome to the official repository for **Peebles Driving School**, serving learner drivers and trainee instructors across Peebles, Innerleithen, Galashiels, and the Scottish Borders.

This guide covers how the website is put together, its built-in SEO features, and step-by-step instructions for routine (**Business-As-Usual / BAU**) updates.

---

## 📁 1. How the Website is Organised

You do not need to edit multiple HTML pages when changing prices, coverage towns, instructors, reviews, special offers, or site-wide instructor tips. Those details are stored in central configuration files inside the `js/` and `api/` folders and automatically update across the whole site:

```text
├── index.html                           # Home page & Manual vs. Automatic selector
├── services.html                        # Lesson types, prices & Pass Plus
├── ian.html                             # Ian Cross profile (Manual & ADI Training)
├── martin.html                          # Martin Farrell profile (Automatic EV)
├── instructor-training.html             # Become a Driving Instructor (ADI Part 1, 2 & 3)
├── reviews.html                         # Pupil reviews page
├── resources.html                       # Learner links & Ian's book
├── show-me-tell-me.html                 # Interactive DVSA Show Me, Tell Me trainer
├── test-readiness.html                  # 6-Point Test Readiness Checklist
├── test-day.html                        # Practical Driving Test Day Guide & Checklist
├── test-routes.html                     # Peebles & Galashiels Test Route Guidance
├── contact-us.html                      # Direct phone/WhatsApp cards & enquiry form
├── terms-of-business.html               # Terms of Business
├── cancellation-and-no-show-policy.html # 24-hour Cancellation Policy
├── privacy-policy.html                  # Privacy & Dashcam Notice
├── send-message.php                     # Handles enquiry form emails & instructor routing
├── robots.txt                           # Search engine crawler instructions
├── sitemap.xml                          # Page directory for Google
├── .htaccess                            # Website caching, HTTPS & JSON protection rules
├── css/
│   └── styles.css                       # Colours, layout & typography
├── fonts/                               # Locally hosted Nunito font files
├── images/                              # Photos, logos & browser icons
├── js/
│   ├── instructors.js                   # 👉 EDIT HERE for Instructors, Skills & Phone/WhatsApp
│   ├── layout.js                        # 👉 EDIT HERE for Prices, Areas Covered & Page Tips
│   ├── offers.js                        # 👉 EDIT HERE for Special Offers
│   ├── reviews.js                       # 👉 EDIT HERE for Google Reviews & Star Rating
│   └── main.js                          # Navigation menus, selector, funnels & form behaviour
└── api/
    ├── .htaccess                        # Locks down private data files (allows votes.json read)
    ├── config.php                       # Stats dashboard & tip admin password (kept off GitHub)
    ├── track.php                        # Zero-PII conversion, funnel & tip vote recorder
    ├── votes.json                       # Aggregate instructor tip opens & helpfulness vote counts
    └── stats.php                        # Password-protected Conversion, Funnel & Tip Admin Dashboard
```

---

## 🛠️ 2. Routine Maintenance (BAU Activities)

> **Golden Rule:** Always keep commas `,`, single quotes `'...'`, and curly brackets `{ ... }` intact when editing files in `js/`. After saving a file, upload it to the matching folder on GoDaddy (`public_html/js/`).

---

### 🏷️ A. Updating Lesson Prices
**File to edit:** `js/layout.js`

Prices on `services.html` and `terms-of-business.html` are controlled centrally so you only have to change a number in one place.

1. Open `js/layout.js` and look near Section 2 for `const PDS_PRICES = { ... }`.
2. Update the number for the service you want to change (do not include the `£` sign—for example, changing `hourly: 45` to `hourly: 48`). Note that `testHire` automatically calculates as `2 × hourly`.
3. Save `js/layout.js` and upload it to `public_html/js/` on GoDaddy.
4. Refresh `services.html` in your browser to confirm the new price badge appears.

---

### 📍 B. Adding or Removing Areas Covered
**File to edit:** `js/layout.js`

The town pills shown in the *"Areas We Cover"* section on the Home page come from a single list.

1. Open `js/layout.js` and locate `const PDS_AREAS = [ ... ]` in Section 3.
2. To **add** a town, add a comma after the last item and type the new name in single quotes: `'Carlops'`.
3. To **remove** a town, delete its name and quotes along with its trailing comma.
4. Save `js/layout.js` and upload it to `public_html/js/` on GoDaddy.

> **💡 SEO Tip:** If you add a major new town, also add it to the `areaServed` list in the `<script type="application/ld+json">` block near the top of `index.html` so Google picks it up in local search results.

---

### 🎁 C. Creating, Scheduling, or Ending Special Offers
**File to edit:** `js/offers.js`

Special offers appear automatically on the Home page and pre-fill the enquiry form on `contact-us.html` when a pupil clicks **Claim Offer**. You can schedule offers in advance—they turn on and off automatically based on the dates you set.

1. Open `js/offers.js`. Inside `window.PDS_OFFERS = [ ... ];`, copy an existing offer block `{ ... }` and paste it above or below the others (separated by a comma).
2. Update these key fields:
   * **`active:`** Set to `true` to enable, or `false` to hide immediately.
   * **`startDate:`** `'YYYY-MM-DD'` — The offer stays hidden until midnight on this date (leave as `''` to start right away).
   * **`expiryDate:`** `'YYYY-MM-DD'` — The offer disappears automatically at 11:59 PM on this date (leave as `''` for no end date).
   * **`id:`** A unique short code with no spaces (e.g., `'spring-2027-offer'`). **Never reuse an old ID**, as this keeps your stats separate in `stats.php`.
   * **`name:`** The offer title shown on the card and in your stats dashboard.
   * **`offerPrice:`** Short summary of the discount (e.g., `'£40 off a 10-hour block'`).
   * **`badge:`** Short text inside the terracotta pill (e.g., `'SPRING OFFER'`).
   * **`headline:`** Main bold heading on the offer card.
   * **`text:`** Short sub-line underneath the headline.
   * **`moreText:`** Longer explanation revealed when a visitor clicks *Read more…*.
   * **`buttons:`** Choose which instructor(s) can be claimed:
     * For Ian (Manual): `{ label: 'Claim Offer (Manual Lessons)', instructor: 'ian', style: 'sage' }`
     * For Martin (Automatic): `{ label: 'Claim Offer (Automatic Lessons)', instructor: 'martin', style: 'sage' }`
   * **`rules:`** Bullet points shown when a visitor taps *Offer Terms & Rules*.
3. Save `js/offers.js` and upload it to `public_html/js/` on GoDaddy.

> **ℹ️ Don't delete expired offers:** Keep expired offers inside `js/offers.js` (either let `expiryDate` pass naturally or set `active: false`) so `api/stats.php` can still display their historical campaign names and funnel metrics.

---

### ⭐ D. Adding New Pupil Reviews & Updating Google Rating
**File to edit:** `js/reviews.js`

The floating badge on the Home page with the overall score (`5.0`) and star count is configured near the top of **`js/reviews.js`**. If your rating or review count changes on Google, update these values manually:
* **`rating: 5.0`** — Average rating displayed on the Home page badge and Reviews banner.
* **`stars: 5`** — Number of gold stars rendered (`1` to `5`).
* **`totalCount: 9`** — Total review count shown on the Home page badge.

> 📌 **Emergency Hide Toggle:** Setting **`active: false`** at the top of `js/reviews.js` hides the floating rating badge on the Home page immediately without affecting `reviews.html`.

Adding a new 5-star review updates the paginated reviews grid on `reviews.html`:

1. Open `js/reviews.js` and increment `totalCount` at the top.
2. Scroll to `items: [ ... ]` and copy an existing review block:
   ```javascript
   {
     author: 'Pupil Name',
     date: 'December 2026',
     stars: 5,
     category: 'Automatic Pass', // e.g. 'Manual Pass', 'Automatic Pass', 'ADI Training'
     text: `Paste the review text here using backticks so apostrophes and multi-line paragraphs work cleanly.`
   },
   ```
3. Paste it at the **top** of `items` so the newest review appears first.
4. Save `js/reviews.js` and upload it to `public_html/js/` on GoDaddy.

---

### 🧑‍🏫 E. Managing Instructors (Joiners, Leavers & Skill Changes)
**Primary file:** `js/instructors.js` (plus `send-message.php` for email routing)

The top navigation menu, footer links, mobile quick-action bar, Home page Manual vs. Automatic selector, `contact-us.html` dropdown, and `api/stats.php` dashboard all read dynamically from **`js/instructors.js`**.

#### 1. Adding a New Instructor (Joiner)
1. **`js/instructors.js`:** Copy an existing instructor block inside `window.PDS_INSTRUCTORS = [ ... ];`, set a unique lowercase `id` (e.g., `'sarah'`), set `active: true`, and fill in `name`, `fullName`, `skills`, `roleLabel`, `shortTag`, `car`, `phoneDisplay`, `phoneIntl`, `profileUrl`, and `defaultWhatsAppText`.
2. **Prepare Headshot Image (`images/[id].webp`):**
   * **Format:** `.webp` (save at ~80–85% quality for fast mobile loading)
   * **Dimensions & Aspect Ratio:** `4:5` portrait orientation — **`800 × 1000 px`** (minimum `680 × 850 px` for crisp Retina rendering inside the `340px`-wide `.headshot-frame`)
   * **File Size:** Keep under **`150 KB`**
   * **Framing & Composition:** Head-and-shoulders portrait with natural outdoor or neutral background; keep eyes in the upper third of the frame so `object-position: center top` never clips the top of the head
   * **HTML Attributes:** Set `width` and `height` to match the actual pixel dimensions of your saved file (e.g. `width="800" height="1000"` for an `800 × 1000 px` image) so the browser reserves the exact `4:5` space before loading and prevents layout shift (CLS). *(Note: Avoid `loading="lazy"` on the main profile headshot since it sits above the fold on desktop.)*
3. **Profile Page:** Duplicate `martin.html` → `[id].html` (e.g., `sarah.html`), update the bio, vehicle details, headshot image (`images/[id].webp`), `<title>`, and `<link rel="canonical">`.
4. **`send-message.php`:** Add their `id`, `name`, and `email` to `$INSTRUCTOR_ROUTES` so contact form enquiries deliver to their inbox.
5. **`sitemap.xml`:** Add `<loc>https://www.peeblesdrivingschool.co.uk/[id].html</loc>`.
6. **Upload:** Upload `js/instructors.js`, `[id].html`, `send-message.php`, and `sitemap.xml` to GoDaddy.

#### 2. Removing an Instructor (Leaver)
1. **`js/instructors.js`:** Change `active: false` on their entry. **Do not delete their object**—keeping it with `active: false` hides them from all menus, contact dropdowns, and the mobile quick-action bar while preserving their name and phone attribution in `api/stats.php`.
2. **`send-message.php`:** Remove their entry from `$INSTRUCTOR_ROUTES` (and update `$FALLBACK_INSTRUCTOR` if needed). Any cached form submission will automatically route to `$FALLBACK_INSTRUCTOR`.
3. **Retire Old Profile URL:** Remove `[id].html` from `sitemap.xml` and add a `301` redirect in `.htaccess` (`Redirect 301 /[id].html /index.html`) so old Google links land cleanly on the Home page.

#### 3. Updating Instructor Skills (e.g., Adding Automatic or ADI Training)
1. **`js/instructors.js`:** Update their `skills` array (any combination of `'manual'`, `'automatic'`, and `'adi'`), plus `roleLabel`, `shortTag`, and `car`. The Home page gearbox selector and navigation labels update automatically.
2. **Profile & Services Pages:** Update their bio on `[id].html` and `services.html` if their vehicle or training offering has changed.

---

### 💡 F. Managing Expandable Instructor Tips & Tip Admin (`stats.php`)
**Files involved:** `js/layout.js` (Section 8), `test-day.html`, `api/track.php`, `api/votes.json`, and `api/stats.php`

Every content page (except `404.html`) displays an expandable **Instructor Tip** panel at the bottom of `<main>` (and `test-day.html` includes stage-specific tip panels). Visitors can expand a tip and vote **Helpful** or **Not Helpful**—which syncs anonymously with `api/votes.json` via `api/track.php` without cookies or PII.

#### 1. Editing Default Site-Wide Page Tips
1. Open `js/layout.js` and locate `const DEFAULT_PAGE_TIPS = { ... }` inside **Section 8**.
2. Edit the `heading` or `body` HTML for the target page filename (e.g., `'services.html'`), or set `active: false` to hide the tip on that page.
3. For stage-specific tips on the Practical Test Day Guide, edit the tip panels directly inside `test-day.html`.
4. Save and upload `js/layout.js` (or `test-day.html`) to GoDaddy.

#### 2. Reviewing Tip Engagement & Using Tip Admin in `stats.php`
1. Log in to `https://www.peeblesdrivingschool.co.uk/api/stats.php` using the password in `api/config.php`.
2. In the **Instructor Tips & Admin** section of `stats.php`, you can:
   * View total **opens**, **Helpful (`good`)**, **Not Helpful (`bad`)**, and **helpfulness rate** per `tip_id` read directly from `api/votes.json`.
   * Preview, test-override, or reset tip vote counters and local tip overrides directly from the admin controls.
3. **Important Deployment Note:** Never overwrite live `public_html/api/votes.json` (or private tracking logs in `api/`) with local test files when uploading to GoDaddy.

---

### 🔐 G. Changing the Stats Dashboard Password & Checking Metrics
* **Dashboard URL:** `https://www.peeblesdrivingschool.co.uk/api/stats.php`
* **Password File:** `api/config.php` *(stored locally and on GoDaddy only — excluded from Git via `.gitignore`)*

1. Open `api/config.php` on your computer (or via GoDaddy File Manager in `public_html/api/config.php`).
2. Update the password string:
   ```php
   <?php
   return [
       'stats_password' => 'YourNewStrongPasswordHere',
   ];
   ```
3. Save and upload to `public_html/api/` on GoDaddy.

---

### ✨ H. Need Something New? (Feature Requests)
Anything outside the updates above—such as adding a new page, changing the colour scheme, or modifying how the booking tools behave—should be treated as a **Feature Request** and built on a dedicated Git branch (`feature/...`) before merging into `main` and uploading to GoDaddy.

---

## 🔍 3. Built-In SEO, Security & Privacy Features

* **Local Business Schema (`DrivingSchool` JSON-LD):** Embedded in `index.html` so Google understands your Peebles location, service towns across the Scottish Borders, and 5.0-star rating.
* **Guide & Breadcrumb Schema (`HowTo` & `BreadcrumbList` JSON-LD):** Embedded in `test-day.html` and `test-routes.html` so search engines index the Resources hierarchy and step-by-step test-day guidance.
* **Canonical Tags (`<link rel="canonical">`):** Added to all public pages so Google always indexes the clean, primary page URL.
* **Social Sharing Previews (Open Graph & Twitter Cards):** Ensures clean titles, descriptions, and preview images when links are shared on WhatsApp or Facebook.
* **Search Engine Directory (`sitemap.xml` & `robots.txt`):** Guides Google to all public pages while keeping `/api/` private.
* **Protected JSON Logs (`.htaccess`):** Blocks direct browser access to private `.json` tracking/log files while allowing `api/votes.json` to be read publicly for live tip vote counts.
* **Zero Third-Party Tracking & Self-Hosted Fonts:** Nunito fonts are served directly from `/fonts/` with zero calls to Google, and conversion metrics and tip votes are recorded anonymously without cookies or IP addresses. Consequently, no cookie policy is required.