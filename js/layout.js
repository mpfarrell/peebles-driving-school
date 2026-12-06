// ==========================================================================
// js/layout.js — Site-Wide Configuration & Shared Layout for Peebles Driving School
//
// QUICK MAINTENANCE GUIDE:
//   - Section 1: Browser tab favicons & Apple touch icons
//   - Section 2: Centralised lesson prices (edit PDS_PRICES to update all pages)
//   - Section 3: Coverage areas list (edit PDS_AREAS to update index.html tags)
//   - Section 4: Special offer banner renderer (reads data from js/offers.js)
//   - Section 5: Self-hosted Google reviews renderer (reads data from js/reviews.js)
//   - Section 6: Shared site header, skip-to-content link & footer navigation
//   - Section 7: Persistent mobile quick-action bar (< 768px viewports)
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
  //    HOW TO EDIT: Change the numbers below (do not include the £ sign).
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

  // ========================================================================
  // 3. Coverage Areas List (Populates <div class="area-tags"> on index.html)
  //    HOW TO EDIT: Add, edit, or remove town names inside single quotes ('...').
  // ========================================================================
  const PDS_AREAS = [
    'Peebles',
    'Cardrona',
    'Innerleithen',
    'Walkerburn',
    'Eddleston',
    'West Linton',
    'Skirling',
    'Galashiels Test Area'
  ];

  document.querySelectorAll('.area-tags').forEach(function (container) {
    container.innerHTML = PDS_AREAS
      .map(function (area) {
        return '<span class="area-tag">' + area + '</span>';
      })
      .join('');
  });

  // ========================================================================
  // 4. Special Offer Banner Renderer (Reads data from js/offers.js)
  // ========================================================================
  const promoTarget = document.getElementById('promo-banner');
  const offerHelpers = window.PDS_OFFER_HELPERS;

  if (promoTarget && offerHelpers) {
    const liveOffers = offerHelpers.getLiveOffers();

    if (liveOffers.length > 0) {
      const cardsHTML = liveOffers.map(function (offer, idx) {
        const moreBodyId = `promo-more-body-${idx}`;
        const actionId = `promo-actions-${idx}`;

        // Optional terms & conditions popover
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

        // Expandable "Read more..." copy
        const moreParagraphs = String(offer.moreText || '')
          .trim()
          .split(/\n\s*\n|\n/)
          .map(p => p.trim())
          .filter(Boolean);

        const hasMore = moreParagraphs.length > 0;
        const moreHTML = hasMore
          ? `<div id="${moreBodyId}" class="promo-more-body" hidden>
               ${moreParagraphs.map(p => `<p>${p}</p>`).join('')}
             </div>
             <button type="button" class="promo-more-toggle" data-offer-id="${offer.id}" aria-expanded="false" aria-controls="${moreBodyId}">
               Read more&hellip; &darr;
             </button>`
          : '';

        // Claim Offer CTA buttons (gated behind "Read more..." when expandable copy exists)
        const buttonsHTML = (offer.buttons && offer.buttons.length)
          ? `<div id="${actionId}" class="promo-card-action"${hasMore ? ' hidden' : ''}>
               ${offer.buttons.map(btn => {
                 const btnClass = btn.style === 'sage'
                   ? 'btn btn-sage'
                   : btn.style === 'secondary'
                     ? 'btn btn-secondary'
                     : 'btn btn-primary';
                 return `<a href="${offerHelpers.getButtonLink(offer, btn.instructor)}" class="${btnClass}" data-offer-id="${offer.id}" data-offer-claim="${btn.instructor || 'general'}">${btn.label} &rarr;</a>`;
               }).join('')}
             </div>`
          : '';

        return `
          <div class="promo-card">
            <div class="promo-card-main">
              <div class="promo-card-copy">
                <div class="promo-card-meta">
                  <span class="promo-badge">${offer.badge}</span>
                  ${rulesHTML}
                </div>
                <h2 class="promo-card-title">${offer.headline || offerHelpers.getTitle(offer)}</h2>
                <p class="promo-card-text">${offer.text}</p>
                ${moreHTML}
              </div>
              ${buttonsHTML}
            </div>
          </div>`;
      }).join('');

      promoTarget.outerHTML = `
        <section class="promo-section" aria-label="Special Offers">
          <div class="container promo-stack">
            ${cardsHTML}
          </div>
        </section>`;

      // Wire up "Read more..." toggles, reveal gated Claim buttons & track Step 1
      document.querySelectorAll('.promo-more-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
          const targetBody = document.getElementById(toggle.getAttribute('aria-controls'));
          const card = toggle.closest('.promo-card');
          const actionGroup = card ? card.querySelector('.promo-card-action') : null;
          if (!targetBody) return;

          const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
          if (isExpanded) {
            targetBody.hidden = true;
            if (actionGroup) actionGroup.hidden = true;
            toggle.setAttribute('aria-expanded', 'false');
            toggle.innerHTML = 'Read more&hellip; &darr;';
          } else {
            targetBody.hidden = false;
            if (actionGroup) actionGroup.hidden = false;
            toggle.setAttribute('aria-expanded', 'true');
            toggle.innerHTML = 'Show less &uarr;';
            offerHelpers.trackEvent(toggle.getAttribute('data-offer-id'), 'read_more');
          }
        });
      });

      // Track Step 2 ("Claim Offer" button clicks)
      document.querySelectorAll('[data-offer-claim]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          offerHelpers.trackEvent(
            btn.getAttribute('data-offer-id'),
            'claim',
            btn.getAttribute('data-offer-claim')
          );
        });
      });
    }
  }

  // ========================================================================
  // 5. Self-Hosted Google Reviews Renderer (Reads data from js/reviews.js)
  // ========================================================================
  const revData = window.PDS_REVIEWS;

  if (revData) {
    const overallStars = revData.renderStars(revData.stars);
    const countLabel = revData.totalCount === 1
      ? '1 review on Google'
      : `${revData.totalCount} reviews on Google`;

    // A. Inject Floating Hero Rating Card on index.html
    const heroBadgeTarget = document.getElementById('hero-rating-badge');
    if (heroBadgeTarget && revData.active) {
      heroBadgeTarget.outerHTML = `
        <a href="${revData.reviewsPageUrl}" class="hero-rating-card" aria-label="Rated ${revData.rating} out of 5 based on ${countLabel}. Read pupil reviews.">
          <div class="hero-rating-top">
            <span class="hero-rating-score">${revData.rating}</span>
            <span class="hero-rating-stars" aria-hidden="true">${overallStars}</span>
          </div>
          <div class="hero-rating-meta">Based on <strong>${countLabel}</strong></div>
          <span class="hero-rating-cta">Read pupil reviews &rarr;</span>
        </a>`;
    }

    // B. Populate Banner Eyebrow & "Leave a Review" CTA on reviews.html
    const bannerEyebrow = document.getElementById('reviews-banner-eyebrow');
    if (bannerEyebrow) {
      bannerEyebrow.textContent = `${revData.rating} ${overallStars} Rated on Google`;
    }

    const googleCta = document.getElementById('google-profile-cta');
    if (googleCta && revData.googleProfileUrl) {
      googleCta.href = revData.googleProfileUrl;
    }

    // C. Render Paginated Native Review Cards on reviews.html
    const reviewsGridTarget = document.getElementById('reviews-grid');
    const paginationTarget = document.getElementById('reviews-pagination');

    if (reviewsGridTarget && Array.isArray(revData.items)) {
      const perPage = Math.max(1, Number(revData.perPage) || 6);
      const totalPages = Math.max(1, Math.ceil(revData.items.length / perPage));
      let currentReviewPage = 1;

      function initReviewToggles() {
        reviewsGridTarget.querySelectorAll('.card').forEach(function (card) {
          const body = card.querySelector('.review-body');
          const toggle = card.querySelector('.review-toggle');
          if (!body || !toggle) return;

          if (toggle.getAttribute('aria-expanded') === 'true') return;

          body.classList.add('is-clamped');
          const isOverflowing = body.scrollHeight > body.clientHeight + 4;

          if (isOverflowing) {
            toggle.hidden = false;
          } else {
            body.classList.remove('is-clamped');
            toggle.hidden = true;
          }
        });
      }

      function renderPaginationControls() {
        if (!paginationTarget) return;
        if (totalPages <= 1) {
          paginationTarget.hidden = true;
          paginationTarget.innerHTML = '';
          return;
        }

        paginationTarget.hidden = false;
        let buttonsHTML = `<button type="button" class="page-btn" data-page="${currentReviewPage - 1}" ${currentReviewPage === 1 ? 'disabled' : ''}>&larr; Prev</button>`;

        for (let p = 1; p <= totalPages; p++) {
          const isCurrent = p === currentReviewPage;
          buttonsHTML += `<button type="button" class="page-btn${isCurrent ? ' is-active' : ''}" data-page="${p}" ${isCurrent ? 'aria-current="page"' : ''}>${p}</button>`;
        }

        buttonsHTML += `<button type="button" class="page-btn" data-page="${currentReviewPage + 1}" ${currentReviewPage === totalPages ? 'disabled' : ''}>Next &rarr;</button>`;
        paginationTarget.innerHTML = buttonsHTML;
      }

      function renderReviewsPage(pageNum, shouldScroll) {
        currentReviewPage = Math.max(1, Math.min(totalPages, pageNum));
        const startIdx = (currentReviewPage - 1) * perPage;
        const pageItems = revData.items.slice(startIdx, startIdx + perPage);

        reviewsGridTarget.innerHTML = pageItems.map(function (item) {
          const itemStarCount = item.stars !== undefined ? item.stars : revData.stars;
          const itemStars = revData.renderStars(itemStarCount);
          const badgeLabel = item.category || 'Learner Review';

          const paragraphs = String(item.text || '')
            .trim()
            .split(/\n\s*\n|\n/)
            .map(function (p) { return p.trim(); })
            .filter(Boolean);

          const bodyHTML = paragraphs.map(function (para, idx) {
            const prefix = idx === 0 ? '&ldquo;' : '';
            const suffix = idx === paragraphs.length - 1 ? '&rdquo;' : '';
            return `<p style="margin-bottom: 0.75rem;">${prefix}${para}${suffix}</p>`;
          }).join('');

          return `
            <article class="card card-accent-top">
              <div class="service-card-header">
                <span class="eyebrow">${badgeLabel}</span>
                <span class="review-stars" aria-label="${itemStarCount} out of 5 stars">${itemStars}</span>
              </div>
              <div class="review-body is-clamped">${bodyHTML}</div>
              <button type="button" class="review-toggle" aria-expanded="false" hidden>See more &darr;</button>
              <div class="hero-actions" style="font-size: 0.9rem; color: var(--text-muted); font-weight: 700;">
                <span>${item.author} &bull; ${item.date} &bull; Verified on Google</span>
              </div>
            </article>`;
        }).join('');

        renderPaginationControls();
        requestAnimationFrame(initReviewToggles);

        if (shouldScroll) {
          reviewsGridTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }

      reviewsGridTarget.addEventListener('click', function (e) {
        const toggle = e.target.closest('.review-toggle');
        if (!toggle) return;
        const body = toggle.previousElementSibling;
        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';

        if (isExpanded) {
          body.classList.add('is-clamped');
          toggle.setAttribute('aria-expanded', 'false');
          toggle.innerHTML = 'See more &darr;';
        } else {
          body.classList.remove('is-clamped');
          toggle.setAttribute('aria-expanded', 'true');
          toggle.innerHTML = 'See less &uarr;';
        }
      });

      if (paginationTarget) {
        paginationTarget.addEventListener('click', function (e) {
          const btn = e.target.closest('.page-btn');
          if (!btn || btn.disabled) return;
          const targetPage = Number(btn.getAttribute('data-page'));
          if (targetPage && targetPage !== currentReviewPage) {
            renderReviewsPage(targetPage, true);
          }
        });
      }

      renderReviewsPage(1, false);
      if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(initReviewToggles);
      }
      window.addEventListener('resize', initReviewToggles);
    }
  }

  // ========================================================================
  // 6. Shared Site Header, Skip Link & Footer Navigation (All Pages)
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
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['resources.html', 'test-routes.html'])}" aria-expanded="false">Resources ▾</button>
            <ul class="dropdown-menu">
              <li><a href="show-me-tell-me.html" class="${isActive(['show-me-tell-me.html']).trim()}">Show Me, Tell Me Trainer</a></li>
              <li><a href="test-readiness.html" class="${isActive(['test-readiness.html']).trim()}">Test Readiness Checklist</a></li>
              <li><a href="test-routes.html" class="${isActive(['test-routes.html']).trim()}">Test Route Guidance</a></li>
              <li><a href="resources.html" class="${isActive(['resources.html']).trim()}">Useful Links &amp; Guides</a></li>
            </ul>
          </li>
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
          <div class="footer-brand-row">
            <img src="images/pds-emblem.webp"
              alt="Peebles Driving School circular salmon crest"
              class="footer-emblem"
              width="72"
              height="72"
              loading="lazy">
            <div>
              <h4>Peebles Driving School</h4>
              <p>DVSA Approved Driving Instructors offering manual and automatic lessons across Peebles and the Scottish Borders.</p>
            </div>
          </div>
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
            <li><a href="test-routes.html">Test Route Guidance</a></li>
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

  // Ensure <main> has an anchor ID and tabindex="-1" so Skip Link moves keyboard focus cleanly
  const mainEl = document.querySelector('main');
  if (mainEl) {
    if (!mainEl.id) {
      mainEl.id = 'main-content';
    }
    mainEl.setAttribute('tabindex', '-1');
  }

  // Inject Skip Link, Header & Footer into Page Placeholders
  const headerTarget = document.getElementById('global-header');
  if (headerTarget) {
    const skipTarget = mainEl ? `#${mainEl.id}` : '#main-content';
    headerTarget.outerHTML = `<a href="${skipTarget}" class="skip-link">Skip to main content</a>\n` + headerHTML;
  }

  const footerTarget = document.getElementById('global-footer');
  if (footerTarget) {
    footerTarget.outerHTML = footerHTML;
  }

  // ========================================================================
  // 7. Persistent Mobile Quick-Action Bar (< 768px via CSS)
  // ========================================================================
  const hideBarPages = ['contact-us.html', '404.html'];
  const barDismissed = (() => {
    try { return sessionStorage.getItem('pds_mobile_bar_closed') === '1'; } catch (e) { return false; }
  })();

  if (!hideBarPages.includes(currentPage) && !barDismissed) {
    const mobileBarHTML = `
    <aside class="mobile-quick-bar" id="mobileQuickBar" aria-label="Quick Contact Options">
      <div class="mobile-quick-bar-inner">
        <a href="https://wa.me/447957158379?text=Hi%20Ian%2C%20I%27d%20like%20to%20enquire%20about%20manual%20driving%20lessons."
           target="_blank" rel="noopener noreferrer"
           class="mqb-btn mqb-ian" aria-label="WhatsApp Ian for Manual Lessons">
          <span class="mqb-dot" aria-hidden="true"></span>
          <span>
            <strong>WhatsApp Ian</strong>
            <small>Manual &amp; ADI</small>
          </span>
        </a>

        <a href="https://wa.me/447450461191?text=Hi%20Martin%2C%20I%27d%20like%20to%20enquire%20about%20automatic%20driving%20lessons."
           target="_blank" rel="noopener noreferrer"
           class="mqb-btn mqb-martin" aria-label="WhatsApp Martin for Automatic Lessons">
          <span class="mqb-dot" aria-hidden="true"></span>
          <span>
            <strong>WhatsApp Martin</strong>
            <small>Automatic EV</small>
          </span>
        </a>

        <button type="button" class="mqb-close" id="closeMobileQuickBar" aria-label="Dismiss quick contact bar" title="Hide bar">&times;</button>
      </div>
    </aside>`;

    document.body.insertAdjacentHTML('beforeend', mobileBarHTML);
    document.body.classList.add('has-mobile-quick-bar');

    const closeBtn = document.getElementById('closeMobileQuickBar');
    const barEl = document.getElementById('mobileQuickBar');
    if (closeBtn && barEl) {
      closeBtn.addEventListener('click', function () {
        barEl.remove();
        document.body.classList.remove('has-mobile-quick-bar');
        try { sessionStorage.setItem('pds_mobile_bar_closed', '1'); } catch (e) {}
      });
    }
  }
})();