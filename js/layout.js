// ==========================================================================
// js/layout.js — Site-Wide Configuration & Shared Layout for Peebles Driving School
//
// QUICK MAINTENANCE GUIDE:
//   - Section 1: Browser tab favicons (no edits normally needed)
//   - Section 2: Lesson prices (edit numbers in PDS_PRICES to update all pages)
//   - Section 3: Homepage special offer banner (edit window.PDS_OFFER to run/stop promos)
//   - Section 4: Top navigation menu & footer links (edit headerHTML / footerHTML)
// ==========================================================================

(function () {
  // ========================================================================
  // 1. Browser Favicons & Apple Touch Icons (Applies to All Pages)
  // ========================================================================
  const head = document.head;
  if (head) {
    let favicon = head.querySelector('link[rel="icon"]');
    if (!favicon) {
      favicon = document.createElement('link');
      favicon.rel = 'icon';
      head.appendChild(favicon);
    }
    favicon.type = 'image/png';
    favicon.sizes = '64x64';
    favicon.href = 'images/favicon.png';

    let appleIcon = head.querySelector('link[rel="apple-touch-icon"]');
    if (!appleIcon) {
      appleIcon = document.createElement('link');
      appleIcon.rel = 'apple-touch-icon';
      head.appendChild(appleIcon);
    }
    appleIcon.sizes = '180x180';
    appleIcon.href = 'images/apple-touch-icon.png';
  }

  // ========================================================================
  // 2. Centralised Lesson Pricing (Updates Services & Terms of Business)
  // HOW TO EDIT: Change the numbers below (do not include the £ sign).
  // ========================================================================
  const PDS_PRICES = {
    hourly: 45,          // Standard 60-minute lesson rate (referenced in Terms of Business)
    manual: 45,          // Manual Driving Lessons (per hour)
    automatic: 45,       // Automatic Driving Lessons (per hour)
    mockTest: 45,        // Mock Driving Tests (per hour)
    refresher: 45,       // Refresher Sessions (per hour)
    motorway: 45,        // Motorway & Dual Carriageway Lessons (per hour)
    passPlus: 300,       // Complete Pass Plus Course (fixed course price)
    get testHire() {     // Practical Test Day Car Hire — automatically 2x standard hourly rate
      return this.hourly * 2;
    }
  };

  document.querySelectorAll('[data-price]').forEach(function (el) {
    const key = el.getAttribute('data-price');
    if (PDS_PRICES[key] !== undefined) {
      el.textContent = '£' + PDS_PRICES[key];
    }
  });

  // ===========================================================================================================
  // 3. Special Offer Banner & Contact Form Integration (index.html & contact-us.html)
  // HOW TO EDIT: Only change the text inside the single quotes ('...').
  // Keep the commas at the end of each line. If you use an apostrophe (like pupil's), write it as pupil\'s.
  // ===========================================================================================================
  window.PDS_OFFER = {
    active: true,                                                              // Master switch: true = show offer on site, false = hide offer everywhere
    expiryDate: '2027-01-31',                                                   // Auto-hide date in 'YYYY-MM-DD' format (valid until 23:59:59 on that day). Use '' for no end date
    id: 'jan-2027-anniversary-offer',                                           // Unique URL code for this offer (letters, numbers & hyphens only — no spaces)
    name: '25 Year Anniversary Offer',                                          // Short offer title used on the Contact Us form banner & pre-filled email message
    offerPrice: '25% off a 5-hour January lesson block',                        // Discount summary shown in brackets after 'name' on the Contact Us form (leave '' if not needed)
    badge: '25 Year Anniversary Offer',                                         // Coloured pill label at the top-left of the homepage offer card
    headline: 'Purchase a 5 hour lesson block for January and get 25% off',     // Main bold heading displayed on the homepage offer card
    text: 'Lessons must be used in January 2027',                               // Smaller supporting line beneath the main heading on the homepage card
    ctaLabel: 'Claim Offer',                                                    // Text shown inside the button on the homepage offer card
    rulesLabel: 'Offer Terms & Rules',                                          // Label on the clickable/hoverable info pill next to the badge
    rules: [                                                                    // Bullet points shown inside the Terms & Rules pop-up (one line per rule, in quotes + comma)
      'Valid for new pupils booking their first lesson with Peebles Driving School.',
      'Available for both manual and electric automatic tuition (subject to instructor availability).',
      'One introductory offer per pupil; standard 24-hour cancellation policy applies.'
    ],

    // Automatic helpers (Do not edit below this line)
    get title() {
      return this.offerPrice ? `${this.name} (${this.offerPrice})` : this.name;
    },
    get ctaLink() {
      return `contact-us.html?offer=${encodeURIComponent(this.id)}`;
    },
    get formMessage() {
      return `Hi, I would like to claim the ${this.title}.\n\nPreferred gearbox (Manual / Automatic): \nPostcode: `;
    },
    get isLive() {
      if (!this.active) return false;
      if (!this.expiryDate) return true;
      const expiryEnd = new Date(`${this.expiryDate}T23:59:59`);
      return !isNaN(expiryEnd.getTime()) && new Date() <= expiryEnd;
    }
  };

  // Render the Special Offer card on index.html if active and not expired
  const promoTarget = document.getElementById('promo-banner');
  if (promoTarget && window.PDS_OFFER.isLive) {
    const offer = window.PDS_OFFER;
    const rulesHTML = (offer.rules && offer.rules.length)
      ? `<details class="promo-rules">
           <summary aria-label="View offer terms and rules">
             <span class="promo-info-icon" aria-hidden="true">i</span> ${offer.rulesLabel || 'Offer Details'}
           </summary>
           <div class="promo-popover" role="region" aria-label="Offer Terms and Conditions">
             <strong>${offer.rulesLabel || 'Offer Details'}</strong>
             <ul>
               ${offer.rules.map(rule => `<li>${rule}</li>`).join('')}
             </ul>
           </div>
         </details>`
      : '';

    promoTarget.outerHTML = `
      <section class="promo-section" aria-label="Special Offer">
        <div class="container">
          <div class="promo-card">
            <div class="promo-card-main">
              <div class="promo-card-copy">
                <div class="promo-card-meta">
                  <span class="promo-badge">${offer.badge}</span>
                  ${rulesHTML}
                </div>
                <h2 class="promo-card-title">${offer.headline || offer.title}</h2>
                <p class="promo-card-text">${offer.text}</p>
              </div>
              ${offer.ctaLabel && offer.ctaLink
                ? `<div class="promo-card-action">
                     <a href="${offer.ctaLink}" class="btn btn-primary">${offer.ctaLabel} &rarr;</a>
                   </div>`
                : ''}
            </div>
          </div>
        </div>
      </section>`;
  }

  // ========================================================================
  // 4. Shared Site Header & Footer Navigation (Injected into All Pages)
  // ========================================================================
  const currentPage = window.location.pathname.split('/').pop() || 'index.html';

  function isActive(pages) {
    return pages.includes(currentPage) ? ' active' : '';
  }

  // Top Navigation Bar
  const headerHTML = `
  <header class="site-header">
    <div class="container header-inner">
      <a href="index.html" class="brand-logo" aria-label="Peebles Driving School Home">
        <img src="images/PDS-logo-transparent.png" alt="Peebles Driving School Logo">
      </a>

      <button class="nav-toggle" aria-expanded="false" aria-controls="primary-nav" aria-label="Toggle navigation menu">
        <span></span>
        <span></span>
        <span></span>
      </button>

      <nav class="site-nav" id="primary-nav" aria-label="Main Navigation">
        <ul class="nav-list">
          <li><a href="index.html" class="nav-link${isActive(['index.html', ''])}">Home</a></li>
          <li><a href="services.html" class="nav-link${isActive(['services.html'])}">Services</a></li>
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['ian.html', 'martin.html'])}" aria-expanded="false">Instructors ▾</button>
            <ul class="dropdown-menu">
              <li><a href="ian.html" class="${isActive(['ian.html']).trim()}">Ian (Manual Tuition &amp; ADI Training)</a></li>
              <li><a href="martin.html" class="${isActive(['martin.html']).trim()}">Martin (Automatic Tuition)</a></li>
            </ul>
          </li>
          <li><a href="instructor-training.html" class="nav-link${isActive(['instructor-training.html'])}">ADI Training</a></li>
          <li><a href="resources.html" class="nav-link${isActive(['resources.html'])}">Resources</a></li>
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['terms-of-business.html', 'cancellation-and-no-show-policy.html', 'privacy-policy.html'])}" aria-expanded="false">Policies ▾</button>
            <ul class="dropdown-menu">
              <li><a href="terms-of-business.html" class="${isActive(['terms-of-business.html']).trim()}">Terms of Business</a></li>
              <li><a href="cancellation-and-no-show-policy.html" class="${isActive(['cancellation-and-no-show-policy.html']).trim()}">Cancellation &amp; No-Show</a></li>
              <li><a href="privacy-policy.html" class="${isActive(['privacy-policy.html']).trim()}">Privacy Policy</a></li>
            </ul>
          </li>
          <li><a href="contact-us.html" class="nav-link nav-cta${isActive(['contact-us.html'])}">Contact Us</a></li>
        </ul>
      </nav>
    </div>
  </header>`;

  // Bottom Site Footer & Social Links
  const footerHTML = `
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div>
          <h4>Peebles Driving School</h4>
          <p>DVSA Approved Driving Instructors offering manual and automatic lessons across Peebles and the Scottish Borders.</p>
          <div class="footer-social" aria-label="Social Media Links">
            <a href="https://www.facebook.com/IanCrossDrivingLessons" target="_blank" rel="noopener noreferrer" aria-label="Peebles Driving School on Facebook">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3v3h-3v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>
            </a>
            <a href="https://www.instagram.com/YOUR-HANDLE" target="_blank" rel="noopener noreferrer" aria-label="Peebles Driving School on Instagram">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7.8 2h8.4C19.4 2 22 4.6 22 7.8v8.4a5.8 5.8 0 0 1-5.8 5.8H7.8C4.6 22 2 19.4 2 16.2V7.8A5.8 5.8 0 0 1 7.8 2zm-.2 2A3.6 3.6 0 0 0 4 7.6v8.8C4 18.39 5.61 20 7.6 20h8.8a3.6 3.6 0 0 0 3.6-3.6V7.6C20 5.61 18.39 4 16.4 4H7.6zm9.65 1.5a1.25 1.25 0 0 1 1.25 1.25A1.25 1.25 0 0 1 17.25 8 1.25 1.25 0 0 1 16 6.75a1.25 1.25 0 0 1 1.25-1.25zM12 7a5 5 0 0 1 5 5 5 5 0 0 1-5 5 5 5 0 0 1-5-5 5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3z"/></svg>
            </a>
          </div>
        </div>
        <div>
          <h4>Quick Links</h4>
          <ul class="footer-links">
            <li><a href="services.html">Lessons &amp; Services</a></li>
            <li><a href="ian.html">Ian — Instructor Profile</a></li>
            <li><a href="martin.html">Martin — Instructor Profile</a></li>
            <li><a href="instructor-training.html">ADI Instructor Training</a></li>
            <li><a href="resources.html">Learner Resources</a></li>
            <li><a href="contact-us.html">Contact &amp; Enquiries</a></li>
          </ul>
        </div>
        <div>
          <h4>Policies</h4>
          <ul class="footer-links">
            <li><a href="terms-of-business.html">Terms of Business</a></li>
            <li><a href="cancellation-and-no-show-policy.html">Cancellation &amp; No-Show Policy</a></li>
            <li><a href="privacy-policy.html">Privacy Policy</a></li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <span>&copy; <span id="copyrightYear">${new Date().getFullYear()}</span> Peebles Driving School. All rights reserved.</span>
        <span>Peebles, Scottish Borders</span>
      </div>
    </div>
  </footer>`;

  // Inject Header & Footer into Page Placeholders
  const headerTarget = document.getElementById('global-header');
  if (headerTarget) {
    headerTarget.outerHTML = headerHTML;
  }

  const footerTarget = document.getElementById('global-footer');
  if (footerTarget) {
    footerTarget.outerHTML = footerHTML;
  }
})();