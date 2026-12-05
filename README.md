# 🚗 Peebles Driving School — Website & Maintenance Guide

Welcome to the official repository for **Peebles Driving School**, serving learner drivers and trainee instructors across Peebles, Innerleithen, Galashiels, and the Scottish Borders.

This guide covers how the website is put together, its built-in SEO features, and step-by-step instructions for routine (**Business-As-Usual / BAU**) updates.

---

## 📁 1. How the Website is Organised

You do not need to edit multiple HTML pages when changing prices, coverage towns, reviews, or special offers. Those details are stored in central configuration files inside the `js/` folder and automatically update across the whole site:

```text
├── index.html                           # Home page
├── services.html                        # Lesson types, prices & Pass Plus
├── ian.html                             # Ian Cross profile (Manual & ADI Training)
├── martin.html                          # Martin Farrell profile (Automatic & Calendly)
├── instructor-training.html             # Become a Driving Instructor (ADI Part 1, 2 & 3)
├── reviews.html                         # Pupil reviews page
├── resources.html                       # Learner links & Ian's book
├── contact-us.html                      # Direct phone/WhatsApp cards & enquiry form
├── terms-of-business.html               # Terms of Business
├── cancellation-and-no-show-policy.html # 24-hour Cancellation Policy
├── privacy-policy.html                  # Privacy & Dashcam Notice
├── send-message.php                     # Handles enquiry form emails
├── robots.txt                           # Search engine crawler instructions
├── sitemap.xml                          # Page directory for Google
├── .htaccess                            # Website speed caching & HTTPS rules
├── css/
│   └── styles.css                       # Colours, layout & typography
├── fonts/                               # Locally hosted Nunito font files
├── images/                              # Photos, logos & browser icons
├── js/
│   ├── layout.js                        # 👉 EDIT HERE for Prices & Areas Covered
│   ├── offers.js                        # 👉 EDIT HERE for Special Offers
│   ├── reviews.js                       # 👉 EDIT HERE for Google Reviews & Star Rating
│   └── main.js                          # Navigation menus & form behaviour
└── api/
    ├── .htaccess                        # Locks down private data files
    ├── config.php                       # Stats dashboard password (kept off GitHub)
    ├── track.php                        # Anonymous offer click counter
    └── stats.php                        # Password-protected Offer Stats viewer
```

---

## 🛠️ 2. Routine Maintenance (BAU Activities)

> **Golden Rule:** Always keep commas `,`, single quotes `'...'`, and curly brackets `{ ... }` intact when editing files in `js/`. After saving a file, upload it to the matching folder on GoDaddy (`public_html/js/`).

---

### 🏷️ A. Updating Lesson Prices
**File to edit:** `js/layout.js`

Prices on `services.html` are controlled centrally so you only have to change a number in one place.

1. Open `js/layout.js` and look near the top for the `PRICES` (or `data-price`) section.
2. Update the text inside the quotes for the service you want to change (for example, changing `'£45'` to `'£48'`).
3. Save `js/layout.js` and upload it to `public_html/js/` on GoDaddy.
4. Refresh `services.html` in your browser to confirm the new price badge appears.

---

### 📍 B. Adding or Removing Areas Covered
**File to edit:** `js/layout.js`

The town pills shown in the *"Areas We Cover"* section on the Home page come from a single list.

1. Open `js/layout.js` and locate the `AREAS_COVERED` list (e.g., `['Peebles', 'Innerleithen', 'Walkerburn', ...]`).
2. To **add** a town, add a comma after the last item and type the new name in single quotes: `'Carlops'`.
3. To **remove** a town, delete its name and quotes along with its trailing comma.
4. Save `js/layout.js` and upload it to `public_html/js/` on GoDaddy.

> **💡 SEO Tip:** If you add a major new town, also add it to the `areaServed` list near the top of `index.html` so Google picks it up in local search results.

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

#### 📊 Checking Offer Performance
* Visit **`https://www.peeblesdrivingschool.com/api/stats.php`** and enter your stats password.
* You can sort campaigns by **Start Date**, **Most Claimed**, or **Most Viewed**, filter by time window (*Last 7 Days*, *Last Month*, etc.), and toggle **Show Scheduled / Expired** to view upcoming or past offers.

---

### ⭐ D. Adding New Pupil Reviews & Updating Google Rating
**File to edit:** `js/reviews.js`

The floating badge on the Home page with the overall score (5.0) and number of stars being displayed is **not** calculated but set in the **`reviews.js`** file near the top. If the actual rating changes on Google, these value needs to be manually updated. 
* **`rating: 5.0`**       - the average rating given across all the Google reviews.
* **`stars: 5`**          - will display ⭐⭐⭐⭐⭐ on the home page, reducing this will adjust the number of stars shown.

> 📌 **Review Bomb:** If the review score is tanking and we no longer want to display (due to malicious activity) setting **`active: false`** will result in the badge not being added to the Home page when it loads.

Adding a new 5-star review updates both the floating rating badge on the Home page and the paginated reviews grid on `reviews.html`.

1. Open `js/reviews.js`.
2. At the top of the file, update `reviewCount` (e.g., change `9` to `10`) and `ratingScore` if needed.
3. Scroll to the `REVIEWS` list and copy an existing review block:
   ```javascript
   {
     author: 'Pupil Name',
     date: 'December 2026',
     rating: 5,
     instructor: 'Martin', // or 'Ian'
     text: 'Paste the review text here. Avoid single quotes inside the text, or write them as \' instead.'
   },
   ```
4. Paste it at the **top** of the list so the newest review appears first on the website.
5. Save `js/reviews.js` and upload it to `public_html/js/` on GoDaddy.

> **⚠️ Watch out for apostrophes:** Review text should be wrapped in a backtick character (`) as that will avoid any markup issues with apostrophes or long reviews that span multiple lines. 

> **ℹ️ Don't remove old offers** - Once an offer has expired do not remove it from offers.js as that will remove the ability to analyse the engagement metrics for the campaign Just set **`active: false`** for the offer and it will no longer display but will still be reported in the Offer Engagement Stats page.

---

### 🔐 E. Changing the Stats Dashboard Password
**File to edit:** `api/config.php` *(stored locally and on GoDaddy only — never uploaded to GitHub)*

1. Open `api/config.php` on your computer (or directly in GoDaddy File Manager under `public_html/api/config.php`).
2. Update the password string:
   ```php
   <?php
   return [
       'stats_password' => 'YourNewStrongPasswordHere',
   ];
   ```
3. Save and upload to `public_html/api/` on GoDaddy.

---

### ✨ F. Need Something New? (Feature Requests)
Anything outside the updates above—such as adding a new page, changing the colour scheme, adding a new service card, or modifying how the contact form or booking tools behave—should be treated as a **Feature Request** and built on a dedicated Git branch (`feature/...`) before uploading to GoDaddy.

---

## 🔍 3. Built-In SEO & Privacy Features

* **Local Business Schema (`DrivingSchool` JSON-LD):** Embedded in `index.html` so Google understands your Peebles location, service towns across the Scottish Borders, and 5.0-star rating.
* **Canonical Tags (`<link rel="canonical">`):** Added to all 11 pages so Google always indexes the clean, primary page URL.
* **Social Sharing Previews (Open Graph & Twitter Cards):** Ensures clean titles, descriptions, and preview images when links are shared on WhatsApp or Facebook.
* **Search Engine Directory (`sitemap.xml` & `robots.txt`):** Guides Google to all 11 public pages while keeping `/api/` private.
* **Zero Third-Party Tracking & Self-Hosted Fonts:** Nunito fonts are served directly from `/fonts/` with zero calls to Google, and offer engagement stats are recorded anonymously without cookies or IP addresses.
