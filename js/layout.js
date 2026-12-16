// ==========================================================================
// js/layout.js — Site-Wide Configuration & Shared Layout for Peebles Driving School
//
// QUICK MAINTENANCE GUIDE:
//   - Section 1: Browser tab favicons & Apple touch icons
//   - Section 2: Centralised lesson prices
//   - Section 3: Coverage areas list
//   - Section 4: Special offer banner renderer (reads data from data/offers.json & js/offers.js)
//   - Section 5: Self-hosted Google reviews renderer (reads data from js/reviews.js)
//   - Section 6: Shared site header, skip-to-content link & footer navigation
//   - Section 7: Persistent mobile quick-action bar (< 768px viewports)
//   - Section 8: Site-wide Instructor Tip panel, A/B split testing & server votes.json sync
// ==========================================================================

(function () {
  'use strict';

  // Resolve site root relative to js/layout.js so root & /resources/ pages both work
  var scriptEl = document.currentScript;
  var rootPrefix = '';
  if (scriptEl && scriptEl.getAttribute('src')) {
    var rawSrc = scriptEl.getAttribute('src');
    var idx = rawSrc.indexOf('js/layout.js');
    if (idx !== -1) {
      rootPrefix = rawSrc.slice(0, idx);
    }
  }

  function withRoot(relPath) {
    if (!relPath) return relPath;
    if (/^(?:https?:|mailto:|tel:|#|\/)/i.test(relPath)) return relPath;
    return rootPrefix + relPath;
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatTipParagraphHtml(rawText) {
    const escaped = escapeHtml(rawText);
    return escaped.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (_match, label, url) {
      const isExternal = /^https?:\/\//i.test(url);
      const isRelative = /^(?:\/|\.{1,2}\/)?[a-zA-Z0-9_./#-]+$/.test(url) && !/^javascript:/i.test(url);
      if (!isExternal && !isRelative) {
        return label;
      }
      const resolvedUrl = isExternal ? url : withRoot(url);
      const extraAttrs = isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
      return `<a href="${resolvedUrl}"${extraAttrs} style="color: var(--brand-secondary-dark); font-weight: 700; text-decoration: underline;">${label}</a>`;
    });
  }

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
    favicon.href = withRoot('images/favicon.png');

    let appleIcon = head.querySelector('link[rel="apple-touch-icon"]');
    if (!appleIcon) {
      appleIcon = document.createElement('link');
      appleIcon.rel = 'apple-touch-icon';
      head.appendChild(appleIcon);
    }
    appleIcon.sizes = '180x180';
    appleIcon.href = withRoot('images/apple-touch-icon.png');
  }

  // ========================================================================
  // 2. Centralised Lesson Pricing (Reads from js/services-config.js)
  // ========================================================================
  const PDS_PRICES = window.PDS_PRICES || {
    hourly: 45,
    manual: 45,
    automatic: 45,
    mockTest: 45,
    refresher: 45,
    motorway: 45,
    passPlus: 300,
    get testHire() {
      return this.hourly * 2;
    }
  };
  window.PDS_PRICES = PDS_PRICES;

  document.querySelectorAll('[data-price]').forEach(function (el) {
    const key = el.getAttribute('data-price');
    if (PDS_PRICES[key] !== undefined) {
      el.textContent = '£' + PDS_PRICES[key];
    }
  });

  // ========================================================================
  // 3. Coverage Areas List (Reads from js/services-config.js)
  // ========================================================================
  const PDS_AREAS = Array.isArray(window.PDS_AREAS) ? window.PDS_AREAS : [
    'Peebles',
    'Cardrona',
    'Innerleithen',
    'Walkerburn',
    'Eddleston',
    'West Linton',
    'Skirling',
    'Galashiels Test Area'
  ];
  window.PDS_AREAS = PDS_AREAS;

  document.querySelectorAll('.area-tags').forEach(function (container) {
    container.innerHTML = PDS_AREAS
      .map(function (area) {
        return '<span class="area-tag">' + escapeHtml(area) + '</span>';
      })
      .join('');
  });

  // ========================================================================
  // 4. Special Offer Banner Renderer (Reads data from data/offers.json & js/offers.js)
  // ========================================================================
  const promoTarget = document.getElementById('promo-banner');
  const offerHelpers = window.PDS_OFFER_HELPERS;

  if (promoTarget && offerHelpers) {
    const isCompact = promoTarget.getAttribute('data-promo-variant') === 'compact';

    function setOfferActionsLocked(actionGroup, locked) {
      if (!actionGroup) return;
      actionGroup.classList.toggle('is-locked', locked);
      actionGroup.querySelectorAll('[data-offer-claim]').forEach(function (btn) {
        btn.setAttribute('aria-disabled', locked ? 'true' : 'false');
        if (locked) {
          btn.setAttribute('tabindex', '-1');
        } else {
          btn.removeAttribute('tabindex');
        }
      });
    }

    function renderPromoBanner() {
      const liveOffers = offerHelpers.getLiveOffers();

      if (liveOffers.length === 0) {
        promoTarget.innerHTML = '';
        return;
      }

      const cardsHTML = liveOffers.map(function (offer, idx) {
        const moreBodyId = `promo-more-body-${idx}`;
        const actionId = `promo-actions-${idx}`;

        const rulesHTML = (offer.rules && offer.rules.length)
          ? `<details class="promo-rules">
              <summary aria-label="View offer terms and rules" title="${escapeHtml(offer.rulesLabel || 'Offer Details')}">i</summary>
              <div class="promo-rules-popover" role="region" aria-label="Offer Terms and Conditions">
                <p class="promo-rules-title">${escapeHtml(offer.rulesLabel || 'Offer Details')}</p>
                <ul class="promo-rules-list">
                  ${offer.rules.map(rule => `<li>${escapeHtml(rule)}</li>`).join('')}
                </ul>
              </div>
            </details>`
          : '';

        const moreParagraphs = String(offer.moreText || '')
          .trim()
          .split(/\n\s*\n|\n/)
          .map(p => p.trim())
          .filter(Boolean);

        const hasMore = moreParagraphs.length > 0;
        const moreHTML = hasMore
          ? `<div id="${moreBodyId}" class="promo-copy-wrap" hidden>
              ${moreParagraphs.map(p => `<p class="promo-copy">${escapeHtml(p)}</p>`).join('')}
            </div>
            <button type="button" class="promo-more-toggle" data-offer-id="${escapeHtml(offer.id)}" aria-expanded="false" aria-controls="${moreBodyId}">
              Read more&hellip; &darr;
            </button>`
          : '';

        const buttonsHTML = (offer.buttons && offer.buttons.length)
          ? `<div id="${actionId}" class="hero-actions${hasMore ? ' is-locked' : ''}">
              ${offer.buttons.map(btn => {
            const btnClass = btn.style === 'sage'
              ? 'btn btn-sage'
              : btn.style === 'secondary'
                ? 'btn btn-secondary'
                : 'btn btn-primary';
            const lockedAttrs = hasMore ? ' aria-disabled="true" tabindex="-1"' : '';
            return `<a href="${escapeHtml(withRoot(offerHelpers.getButtonLink(offer, btn.instructor)))}" class="${btnClass}" data-offer-id="${escapeHtml(offer.id)}" data-offer-claim="${escapeHtml(btn.instructor || 'general')}"${lockedAttrs}>${escapeHtml(btn.label)} &rarr;</a>`;
          }).join('')}
            </div>`
          : '';

        return `
        <div class="promo-card">
          <div class="promo-card-header">
            <span class="promo-card-badge">${escapeHtml(offer.badge)}</span>
            <div class="promo-card-actions">
              ${rulesHTML}
              <button type="button" class="promo-dismiss-btn" data-offer-id="${escapeHtml(offer.id)}" aria-label="Dismiss offer" title="Dismiss offer">&times;</button>
            </div>
          </div>
          <h2>${escapeHtml(offer.headline || offerHelpers.getTitle(offer))}</h2>
          <div class="promo-copy-wrap">
            <p class="promo-lead">${escapeHtml(offer.text)}</p>
          </div>
          ${moreHTML}
          ${buttonsHTML}
        </div>`;
      }).join('');

      promoTarget.innerHTML = `
        <section class="section${isCompact ? '' : ' section-alt'}" style="padding-top: 1.75rem; padding-bottom: 1.75rem;" aria-label="Special Offers">
          <div class="container offers-stack">
            ${cardsHTML}
          </div>
        </section>`;

      promoTarget.querySelectorAll('.promo-more-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
          const targetBody = document.getElementById(toggle.getAttribute('aria-controls'));
          const card = toggle.closest('.promo-card');
          const actionGroup = card ? card.querySelector('.hero-actions') : null;
          if (!targetBody) return;

          const isExpanded = toggle.getAttribute('aria-expanded') === 'true';
          if (isExpanded) {
            targetBody.hidden = true;
            setOfferActionsLocked(actionGroup, true);
            toggle.setAttribute('aria-expanded', 'false');
            toggle.innerHTML = 'Read more&hellip; &darr;';
          } else {
            targetBody.hidden = false;
            setOfferActionsLocked(actionGroup, false);
            toggle.setAttribute('aria-expanded', 'true');
            toggle.innerHTML = 'Show less &uarr;';
            offerHelpers.trackEvent(toggle.getAttribute('data-offer-id'), 'read_more');
          }
        });
      });

      promoTarget.querySelectorAll('[data-offer-claim]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          const actionGroup = btn.closest('.hero-actions');
          const isLocked = (actionGroup && actionGroup.classList.contains('is-locked'))
            || btn.getAttribute('aria-disabled') === 'true';
          if (isLocked) {
            e.preventDefault();
            e.stopPropagation();
            return;
          }
          offerHelpers.trackEvent(
            btn.getAttribute('data-offer-id'),
            'claim',
            btn.getAttribute('data-offer-claim')
          );
        });
      });

      promoTarget.querySelectorAll('.promo-dismiss-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const card = btn.closest('.promo-card');
          const section = promoTarget.querySelector('section');
          const offerId = btn.getAttribute('data-offer-id');
          const toggleBtn = card ? card.querySelector('.promo-more-toggle') : null;
          const wasExpanded = toggleBtn && toggleBtn.getAttribute('aria-expanded') === 'true';

          if (offerId && typeof offerHelpers.trackEvent === 'function') {
            offerHelpers.trackEvent(offerId, 'dismiss', wasExpanded ? 'expanded' : 'collapsed');
          }

          if (card) {
            card.remove();
          }
          if (section && promoTarget.querySelectorAll('.promo-card').length === 0) {
            section.hidden = true;
          }
        });
      });
    }

    renderPromoBanner();
    window.addEventListener('pds:offers-updated', renderPromoBanner);
    if (typeof offerHelpers.syncFromServer === 'function') {
      offerHelpers.syncFromServer();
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

    const heroBadgeTarget = document.getElementById('hero-rating-badge');
    if (heroBadgeTarget && revData.active) {
      heroBadgeTarget.outerHTML = `
        <a href="${withRoot(revData.reviewsPageUrl)}" class="hero-rating-card" aria-label="Rated ${revData.rating} out of 5 based on ${countLabel}. Read pupil reviews.">
          <span class="hero-rating-icon" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24"><path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/><path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.1.74-2.51 1.18-4.22 1.18-3.25 0-6-2.19-6.98-5.14H1.01v3.14C3.05 21.2 7.24 24 12 24z"/><path fill="#FBBC05" d="M5.02 14.03c-.25-.74-.39-1.54-.39-2.36 0-.82.14-1.62.39-2.36V6.17H1.01C.37 7.45 0 8.88 0 10.39s.37 2.94 1.01 4.22l4.01-3.14z"/><path fill="#EA4335" d="M12 4.75c1.79 0 3.41.62 4.68 1.82l3.51-3.51C18.07 1.19 15.3 0 12 0 7.24 0 3.05 2.8 1.01 6.83l4.01 3.14c.98-2.95 3.73-5.22 6.98-5.22z"/></svg>
          </span>
          <div>
            <div class="hero-rating-score">
              <span>${revData.rating}</span>
              <span class="hero-rating-stars" aria-hidden="true">${overallStars}</span>
            </div>
            <span class="hero-rating-sub">Based on ${countLabel} &bull; Read reviews &rarr;</span>
          </div>
        </a>`;
    }

    const bannerEyebrow = document.getElementById('reviews-banner-eyebrow');
    if (bannerEyebrow) {
      bannerEyebrow.textContent = `${revData.rating} ${overallStars} Rated on Google`;
    }

    const googleCta = document.getElementById('google-profile-cta');
    if (googleCta && revData.googleProfileUrl) {
      googleCta.href = revData.googleProfileUrl;
    }

    const reviewsGridTarget = document.getElementById('reviews-grid');
    const paginationTarget = document.getElementById('reviews-pagination');

    if (reviewsGridTarget && Array.isArray(revData.items)) {
      const perPage = Math.max(1, Number(revData.perPage) || 6);
      const totalPages = Math.max(1, Math.ceil(revData.items.length / perPage));
      let currentReviewPage = 1;

      function initReviewToggles() {
        reviewsGridTarget.querySelectorAll('.review-card').forEach(function (card) {
          const wrap = card.querySelector('.review-quote-wrap');
          const toggle = card.querySelector('.review-more-toggle');
          if (!wrap || !toggle) return;

          if (toggle.getAttribute('aria-expanded') === 'true') return;

          wrap.classList.remove('is-expanded');
          wrap.classList.add('is-clamped');

          const isOverflowing = wrap.scrollHeight > wrap.clientHeight + 2;

          if (isOverflowing) {
            toggle.hidden = false;
            toggle.innerHTML = 'Read more &darr;';
          } else {
            wrap.classList.remove('is-clamped');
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
        let dotsHTML = '';
        for (let p = 1; p <= totalPages; p++) {
          const isCurrent = p === currentReviewPage;
          dotsHTML += `<button type="button" class="reviews-dot" data-page="${p}" ${isCurrent ? 'aria-current="true"' : ''}>${p}</button>`;
        }

        paginationTarget.innerHTML = `
          <div class="reviews-pager">
            <button type="button" class="btn btn-secondary btn-sm" data-page="${currentReviewPage - 1}" ${currentReviewPage === 1 ? 'disabled' : ''}>&larr; Prev</button>
            <div class="reviews-page-dots">${dotsHTML}</div>
            <button type="button" class="btn btn-secondary btn-sm" data-page="${currentReviewPage + 1}" ${currentReviewPage === totalPages ? 'disabled' : ''}>Next &rarr;</button>
          </div>`;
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
            return `<p class="review-quote" style="margin-bottom: 0.65rem;">${prefix}${para}${suffix}</p>`;
          }).join('');

          return `
            <article class="card card-accent-top review-card">
              <div>
                <div class="service-card-header">
                  <span class="eyebrow">${badgeLabel}</span>
                  <span class="stars" aria-label="${itemStarCount} out of 5 stars">${itemStars}</span>
                </div>
                <div class="review-quote-wrap is-clamped">${bodyHTML}</div>
                <button type="button" class="review-more-toggle" aria-expanded="false" hidden>See more &darr;</button>
              </div>
              <div class="review-author">
                ${item.author}
                <span>${item.date} &bull; Verified on Google</span>
              </div>
            </article>`;
        }).join('');

        renderPaginationControls();
        initReviewToggles();
        requestAnimationFrame(initReviewToggles);

        if (shouldScroll) {
          reviewsGridTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }

      reviewsGridTarget.addEventListener('click', function (e) {
        const toggle = e.target.closest('.review-more-toggle');
        if (!toggle) return;
        const wrap = toggle.previousElementSibling;
        if (!wrap) return;
        const isExpanded = toggle.getAttribute('aria-expanded') === 'true';

        if (isExpanded) {
          wrap.classList.remove('is-expanded');
          wrap.classList.add('is-clamped');
          toggle.setAttribute('aria-expanded', 'false');
          toggle.innerHTML = 'Read more &darr;';
        } else {
          wrap.classList.remove('is-clamped');
          wrap.classList.add('is-expanded');
          toggle.setAttribute('aria-expanded', 'true');
          toggle.innerHTML = 'Read less &uarr;';
        }
      });

      if (paginationTarget) {
        paginationTarget.addEventListener('click', function (e) {
          const btn = e.target.closest('[data-page]');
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

  const headerHTML = `
  <header class="site-header">
    <div class="container header-inner">
      <a href="${withRoot('index.html')}" class="brand-logo" aria-label="Peebles Driving School Home">
        <img src="${withRoot('images/PDS-logo-transparent.png')}" alt="Peebles Driving School Logo">
      </a>

      <button class="nav-toggle" aria-expanded="false" aria-controls="primary-nav" aria-label="Toggle navigation menu">
        <span></span>
        <span></span>
        <span></span>
      </button>

      <nav class="site-nav" id="primary-nav" aria-label="Main Navigation">
        <ul class="nav-list">
          <li><a href="${withRoot('index.html')}" class="nav-link${isActive(['index.html', ''])}">Home</a></li>
          <li><a href="${withRoot('services.html')}" class="nav-link${isActive(['services.html'])}">Services</a></li>
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['ian.html', 'martin.html'])}" aria-expanded="false">Instructors ▾</button>
            <ul class="dropdown-menu">
              <li><a href="${withRoot('ian.html')}" class="${isActive(['ian.html']).trim()}">Ian (Manual Tuition &amp; ADI Coaching)</a></li>
              <li><a href="${withRoot('martin.html')}" class="${isActive(['martin.html']).trim()}">Martin (Automatic Tuition)</a></li>
            </ul>
          </li>
          <li><a href="${withRoot('instructor-coaching.html')}" class="nav-link${isActive(['instructor-coaching.html'])}">ADI Coaching</a></li>
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['show-me-tell-me.html', 'test-readiness.html', 'test-day.html', 'test-routes.html', 'resources.html'])}" aria-expanded="false">Resources ▾</button>
            <ul class="dropdown-menu">
              <li><a href="${withRoot('show-me-tell-me.html')}" class="${isActive(['show-me-tell-me.html']).trim()}">Show Me, Tell Me Trainer</a></li>
              <li><a href="${withRoot('test-readiness.html')}" class="${isActive(['test-readiness.html']).trim()}">Test Readiness Checklist</a></li>
              <li><a href="${withRoot('test-day.html')}" class="${isActive(['test-day.html']).trim()}">Test Day Guide</a></li>
              <li><a href="${withRoot('test-routes.html')}" class="${isActive(['test-routes.html']).trim()}">Test Route Guidance</a></li>
              <li><a href="${withRoot('resources.html')}" class="${isActive(['resources.html']).trim()}">Useful Links &amp; Guides</a></li>
            </ul>
          </li>
          <li class="dropdown">
            <button class="dropdown-toggle${isActive(['terms-of-business.html', 'cancellation-and-no-show-policy.html', 'privacy-policy.html'])}" aria-expanded="false">Policies ▾</button>
            <ul class="dropdown-menu">
              <li><a href="${withRoot('terms-of-business.html')}" class="${isActive(['terms-of-business.html']).trim()}">Terms of Business</a></li>
              <li><a href="${withRoot('cancellation-and-no-show-policy.html')}" class="${isActive(['cancellation-and-no-show-policy.html']).trim()}">Cancellation &amp; No-Show</a></li>
              <li><a href="${withRoot('privacy-policy.html')}" class="${isActive(['privacy-policy.html']).trim()}">Privacy Policy</a></li>
            </ul>
          </li>
          <li><a href="${withRoot('contact-us.html')}" class="nav-link nav-cta${isActive(['contact-us.html'])}">Contact Us</a></li>
        </ul>
      </nav>
    </div>
  </header>`;

  const footerHTML = `
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <div>
          <div class="footer-brand-row">
            <img src="${withRoot('images/pds-emblem.webp')}"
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
            <li><a href="${withRoot('services.html')}">Lessons &amp; Services</a></li>
            <li><a href="${withRoot('ian.html')}">Ian — Instructor Profile</a></li>
            <li><a href="${withRoot('martin.html')}">Martin — Instructor Profile</a></li>
            <li><a href="${withRoot('instructor-coaching.html')}">ADI Instructor Coaching</a></li>
            <li><a href="${withRoot('show-me-tell-me.html')}">Show Me, Tell Me Trainer</a></li>
            <li><a href="${withRoot('test-day.html')}">Practical Test Day Guide</a></li>
            <li><a href="${withRoot('test-routes.html')}">Test Route Guidance</a></li>
            <li><a href="${withRoot('resources.html')}">Learner Resources</a></li>
            <li><a href="${withRoot('contact-us.html')}">Contact &amp; Enquiries</a></li>
          </ul>
        </div>
        <div>
          <h4>Policies</h4>
          <ul class="footer-links">
            <li><a href="${withRoot('terms-of-business.html')}">Terms of Business</a></li>
            <li><a href="${withRoot('cancellation-and-no-show-policy.html')}">Cancellation &amp; No-Show Policy</a></li>
            <li><a href="${withRoot('privacy-policy.html')}">Privacy Policy</a></li>
          </ul>
        </div>
      </div>
      <div class="footer-bottom">
        <span>&copy; <span id="copyrightYear">${new Date().getFullYear()}</span> Peebles Driving School. All rights reserved.</span>
        <span>Peebles, Scottish Borders</span>
      </div>
    </div>
  </footer>`;

  const mainEl = document.querySelector('main');
  if (mainEl) {
    if (!mainEl.id) {
      mainEl.id = 'main-content';
    }
    mainEl.setAttribute('tabindex', '-1');
  }

  const headerTarget = document.getElementById('global-header');
  if (headerTarget) {
    const skipTarget = mainEl ? `#${mainEl.id}` : '#main-content';
    headerTarget.outerHTML = `<a href="${skipTarget}" class="skip-link">Skip to main content</a>\n` + headerHTML;
  }

  const footerTarget = document.getElementById('global-footer');
  if (footerTarget) {
    footerTarget.outerHTML = footerHTML;
  }

  // Expose accurate header height CSS variable for sticky bars/asides
  function updateHeaderHeightVar() {
    const headerEl = document.querySelector('.site-header');
    if (headerEl) {
      const h = Math.round(headerEl.getBoundingClientRect().height);
      if (h > 0) {
        document.documentElement.style.setProperty('--pds-header-height', h + 'px');
      }
    }
  }
  updateHeaderHeightVar();
  window.addEventListener('resize', updateHeaderHeightVar);

  // ========================================================================
  // 7. Persistent Mobile Quick-Action Bar (< 768px via CSS)
  // ========================================================================
  const hideBarPages = ['contact-us.html', '404.html'];
  const barDismissed = (() => {
    try { return sessionStorage.getItem('pds_mobile_bar_closed') === '1'; } catch (e) { return false; }
  })();

  if (!hideBarPages.includes(currentPage) && !barDismissed) {
    const whatsappIconSVG = `
      <svg width="16" height="16" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
        <path d="M16.004 3.2c-7.06 0-12.8 5.74-12.8 12.8 0 2.256.59 4.458 1.71 6.398L3.1 29l6.78-1.778a12.74 12.74 0 0 0 6.124 1.56h.005c7.058 0 12.796-5.74 12.796-12.8 0-3.42-1.332-6.635-3.75-9.054A12.716 12.716 0 0 0 16.004 3.2zm0 23.416h-.004a10.6 10.6 0 0 1-5.404-1.48l-.388-.23-4.023 1.055 1.074-3.922-.252-.402a10.576 10.576 0 0 1-1.622-5.637c0-5.854 4.764-10.618 10.623-10.618 2.836 0 5.502 1.105 7.507 3.11a10.548 10.548 0 0 1 3.11 7.51c0 5.855-4.765 10.614-10.621 10.614zm5.826-7.953c-.32-.16-1.89-.933-2.182-1.04-.293-.106-.506-.16-.72.16-.213.32-.826 1.04-1.012 1.253-.186.213-.373.24-.693.08-.32-.16-1.35-.498-2.572-1.588-.95-.848-1.592-1.895-1.778-2.215-.187-.32-.02-.493.14-.652.144-.143.32-.373.48-.56.16-.186.213-.32.32-.533.106-.213.053-.4-.027-.56-.08-.16-.72-1.733-.986-2.373-.26-.623-.523-.539-.72-.549l-.613-.01c-.213 0-.56.08-.853.4-.293.32-1.12 1.093-1.12 2.666s1.146 3.093 1.306 3.306c.16.213 2.256 3.445 5.465 4.83.763.33 1.359.527 1.823.674.766.244 1.464.21 2.015.127.615-.092 1.89-.773 2.156-1.52.266-.746.266-1.386.186-1.52-.08-.133-.293-.213-.613-.373z"/>
      </svg>`;

    const mobileBarHTML = `
    <aside class="mobile-quick-bar" id="mobileQuickBar" aria-label="Quick Contact Options">
      <a href="https://wa.me/447957158379?text=Hi%20Ian%2C%20I%27d%20like%20to%20enquire%20about%20manual%20driving%20lessons."
         target="_blank" rel="noopener noreferrer"
         class="mqb-btn mqb-whatsapp" aria-label="WhatsApp Ian for Manual Lessons">
        ${whatsappIconSVG}
        <span><strong>Ian</strong> &bull; Manual</span>
      </a>

      <a href="https://wa.me/447450461191?text=Hi%20Martin%2C%20I%27d%20like%20to%20enquire%20about%20automatic%20driving%20lessons."
         target="_blank" rel="noopener noreferrer"
         class="mqb-btn mqb-whatsapp" aria-label="WhatsApp Martin for Automatic Lessons">
        ${whatsappIconSVG}
        <span><strong>Martin</strong> &bull; Auto</span>
      </a>

      <button type="button" class="mqb-close" id="closeMobileQuickBar" aria-label="Dismiss quick contact bar" title="Hide bar">&times;</button>
    </aside>`;

    document.body.insertAdjacentHTML('beforeend', mobileBarHTML);
    document.body.classList.add('has-mobile-quick-bar');

    const closeBtn = document.getElementById('closeMobileQuickBar');
    const barEl = document.getElementById('mobileQuickBar');
    if (closeBtn && barEl) {
      closeBtn.addEventListener('click', function () {
        barEl.classList.add('is-dismissed');
        document.body.classList.remove('has-mobile-quick-bar');
        try { sessionStorage.setItem('pds_mobile_bar_closed', '1'); } catch (e) { }
        setTimeout(function () { barEl.remove(); }, 260);
      });
    }
  }
  // ========================================================================
  // 8. Site-Wide Instructor Tip Panel & Server votes.json Pull/Push Wiring
  // ========================================================================
  const skipTipPages = ['404.html', 'test-day.html'];
  const existingTipPanel = document.getElementById('instructor-tip-panel');
  const CUSTOM_TIPS_KEY = 'pds_custom_page_tips_v1';
  const VOTE_STATE_KEY = 'pds_tip_vote_state_v1';
  const SERVER_VOTES_CACHE_KEY = 'pds_server_votes_cache_v1';
  const OPEN_SESSION_KEY = 'pds_tip_opened_session_v1';
  const VOTES_JSON_URL = withRoot('data/public-votes.json');
  const TRACK_API_URL = withRoot('api/track.php');
  const MANAGED_TIPS_JSON_URL = withRoot('data/public-tips.json');
  const MANAGED_TIPS_CACHE_KEY = 'pds_managed_tips_cache_v1';

  let managedTipsStore = [];
  try {
    const cachedTips = JSON.parse(localStorage.getItem(MANAGED_TIPS_CACHE_KEY) || '[]');
    if (Array.isArray(cachedTips)) managedTipsStore = cachedTips;
  } catch (e) { }

  let serverVotesStore = {};
  try {
    const cached = JSON.parse(localStorage.getItem(SERVER_VOTES_CACHE_KEY) || '{}');
    if (cached && typeof cached === 'object') {
      serverVotesStore = cached;
    }
  } catch (e) { }

  /**
   * Normalise tip body copy so both plain-text strings and rich HTML blocks
   * render consistently across site-wide pages and test-day.html.
   */
  function formatTipBodyHtml(rawBody) {
    const trimmed = String(rawBody || '').trim();
    if (!trimmed) return '';
    if (/<[a-z][\s\S]*>/i.test(trimmed)) {
      return trimmed;
    }
    return trimmed
      .split(/\n\s*\n/)
      .map(function (para) {
        return '<p>' + formatTipParagraphHtml(para.trim()).replace(/\n/g, '<br>') + '</p>';
      })
      .join('');
  }

  function postJsonPayload(url, payload) {
    const body = JSON.stringify(payload);
    try {
      if (navigator.sendBeacon) {
        const blob = new Blob([body], { type: 'application/json' });
        if (navigator.sendBeacon(url, blob)) return;
      }
      fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: body,
        keepalive: true
      }).catch(function () { });
    } catch (e) { }
  }

  window.PDS_TIP_HELPERS = {
    escapeHtml: escapeHtml,
    formatTipBodyHtml: formatTipBodyHtml,

    /**
     * Resolve sticky 50/50 variant ('A' or 'B') for an A/B-enabled tip.
     * Persists per visitor in localStorage under pds_tip_ab_<tipId>.
     */
    resolveTipVariant: function (tipObj) {
      if (!tipObj || !tipObj.ab_enabled || !tipObj.title_b || !tipObj.body_b) {
        return 'A';
      }
      const tipId = String(tipObj.id || '');
      if (!tipId) return 'A';

      const abKey = 'pds_tip_ab_' + tipId;
      try {
        const saved = localStorage.getItem(abKey);
        if (saved === 'A' || saved === 'B') return saved;
      } catch (e) { }

      const assigned = Math.random() < 0.5 ? 'A' : 'B';
      try {
        localStorage.setItem(abKey, assigned);
      } catch (e) { }
      return assigned;
    },

    getManagedTip: function (id) {
      if (!Array.isArray(managedTipsStore)) return null;
      return managedTipsStore.find(function (t) { return t && t.id === id; }) || null;
    },

    getManagedTipPool: function (scope, target) {
      if (!Array.isArray(managedTipsStore)) return [];
      return managedTipsStore.filter(function (t) {
        return t && t.scope === scope && t.target === target;
      });
    },

    /**
     * Pick one active tip from all managed tips matching (scope, target).
     * Sticky per browser session via sessionStorage; falls back to defaultTipObj
     * if no managed entries exist (or returns null if all matching entries are paused).
     */
    pickManagedTip: function (scope, target, defaultTipObj) {
      const pool = this.getManagedTipPool(scope, target);
      if (pool.length === 0) {
        return defaultTipObj || null;
      }

      const activePool = pool.filter(function (t) { return t.active !== false; });
      if (activePool.length === 0) {
        return null; // Explicitly paused in admin
      }

      if (activePool.length === 1) {
        return activePool[0];
      }

      const pickKey = 'pds_tip_pick_' + scope + '_' + target;
      try {
        const savedId = sessionStorage.getItem(pickKey);
        if (savedId) {
          const matched = activePool.find(function (t) { return t.id === savedId; });
          if (matched) return matched;
        }
      } catch (e) { }

      const chosen = activePool[Math.floor(Math.random() * activePool.length)];
      try {
        sessionStorage.setItem(pickKey, chosen.id);
      } catch (e) { }
      return chosen;
    },

    syncManagedTipsFromServer: function () {
      return fetch(MANAGED_TIPS_JSON_URL + '?t=' + Date.now(), {
        method: 'GET',
        headers: { 'Accept': 'application/json' },
        cache: 'no-store'
      })
        .then(function (res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.json();
        })
        .then(function (list) {
          if (!Array.isArray(list)) return managedTipsStore;
          managedTipsStore = list;
          try {
            localStorage.setItem(MANAGED_TIPS_CACHE_KEY, JSON.stringify(managedTipsStore));
          } catch (e) { }
          window.dispatchEvent(new CustomEvent('pds:managed-tips-updated', {
            detail: { tips: managedTipsStore }
          }));
          return managedTipsStore;
        })
        .catch(function () {
          return managedTipsStore;
        });
    },

    getVoteState: function () {
      try {
        return JSON.parse(localStorage.getItem(VOTE_STATE_KEY) || '{}');
      } catch (e) {
        return {};
      }
    },

    setVoteState: function (state) {
      try {
        localStorage.setItem(VOTE_STATE_KEY, JSON.stringify(state || {}));
      } catch (e) { }
    },

    getServerVotes: function () {
      return serverVotesStore;
    },

    getTipVoteCounts: function (tipId) {
      const entry = serverVotesStore && serverVotesStore[tipId];
      if (!entry || typeof entry !== 'object') {
        return { good: 0, bad: 0, opens: 0 };
      }
      return {
        good: Number(entry.good || 0),
        bad: Number(entry.bad || 0),
        opens: Number(entry.opens || 0)
      };
    },

    /**
     * Optimistically apply a local vote or unvote delta to serverVotesStore,
     * persist to localStorage, and notify UI listeners.
     */
    applyLocalVoteDelta: function (tipId, prevVote, nextVote) {
      if (!tipId) return;
      if (!serverVotesStore[tipId] || typeof serverVotesStore[tipId] !== 'object') {
        serverVotesStore[tipId] = { opens: 0, good: 0, bad: 0 };
      }
      const rec = serverVotesStore[tipId];
      if ((prevVote === 'good' || prevVote === 'bad') && prevVote !== nextVote) {
        rec[prevVote] = Math.max(0, Number(rec[prevVote] || 0) - 1);
      }
      if ((nextVote === 'good' || nextVote === 'bad') && nextVote !== prevVote) {
        rec[nextVote] = Number(rec[nextVote] || 0) + 1;
      }
      try {
        localStorage.setItem(SERVER_VOTES_CACHE_KEY, JSON.stringify(serverVotesStore));
      } catch (e) { }
      window.dispatchEvent(new CustomEvent('pds:votes-updated', {
        detail: { votes: serverVotesStore }
      }));
    },

    /**
     * Pull latest aggregate/state votes from server data/public-votes.json and notify listeners.
     */
    syncVotesFromServer: function () {
      return fetch(VOTES_JSON_URL + '?t=' + Date.now(), {
        method: 'GET',
        headers: { 'Accept': 'application/json' },
        cache: 'no-store'
      })
        .then(function (res) {
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.json();
        })
        .then(function (data) {
          if (!data || typeof data !== 'object') return serverVotesStore;
          const tipsMap = (data.tips && typeof data.tips === 'object') ? data.tips : data;
          serverVotesStore = tipsMap;
          try {
            localStorage.setItem(SERVER_VOTES_CACHE_KEY, JSON.stringify(serverVotesStore));
          } catch (e) { }

          // Hydrate any missing local user vote choices if server payload includes user_votes
          if (data.user_votes && typeof data.user_votes === 'object') {
            const localVotes = window.PDS_TIP_HELPERS.getVoteState();
            const merged = Object.assign({}, data.user_votes, localVotes);
            window.PDS_TIP_HELPERS.setVoteState(merged);
          }

          window.dispatchEvent(new CustomEvent('pds:votes-updated', {
            detail: { votes: serverVotesStore }
          }));
          return serverVotesStore;
        })
        .catch(function () {
          return serverVotesStore;
        });
    },

    /**
     * Push tip open, vote, or unvote mutation to the server (updates private votes.json & publishes public-votes.json via track.php).
     */
    sendTipBeacon: function (payload) {
      if (!payload || typeof payload !== 'object') return;

      const tipId = payload.tip_id;
      if (tipId) {
        if (payload.event === 'open') {
          if (!serverVotesStore[tipId] || typeof serverVotesStore[tipId] !== 'object') {
            serverVotesStore[tipId] = { opens: 0, good: 0, bad: 0 };
          }
          serverVotesStore[tipId].opens = Number(serverVotesStore[tipId].opens || 0) + 1;
          try {
            localStorage.setItem(SERVER_VOTES_CACHE_KEY, JSON.stringify(serverVotesStore));
          } catch (e) { }
        } else if (payload.event === 'vote' || payload.event === 'unvote') {
          this.applyLocalVoteDelta(tipId, payload.prev || 'neutral', payload.rating || 'neutral');
        }
      }

      const enrichedPayload = Object.assign({ target: 'votes.json' }, payload);
      postJsonPayload(TRACK_API_URL, enrichedPayload);
    },

    /**
     * Single source of truth for Instructor Tip card HTML across all pages & widgets.
     * Options: { id, heading, body, page, scope, extraClass, bodyIdPrefix, ariaLabel, startOpen, managed }
     */
    renderTipCardHtml: function (opts) {
      if (!opts || !opts.id || !opts.body) return '';
      const tipId = String(opts.id);
      const managed = opts.managed || this.getManagedTip(tipId);
      const variant = this.resolveTipVariant(managed);
      const useB = variant === 'B' && managed && managed.title_b && managed.body_b;

      const heading = String(useB ? managed.title_b : (opts.heading || ''));
      const rawBody = useB ? managed.body_b : opts.body;
      const page = String(opts.page || currentPage);
      const scope = String(opts.scope || 'page');
      const extraClass = opts.extraClass ? ' ' + String(opts.extraClass).trim() : '';
      const bodyId = (opts.bodyIdPrefix || 'tip-body-') + tipId;
      const ariaLabel = opts.ariaLabel || 'Instructor Tip';
      const isOpen = Boolean(opts.startOpen);

      const formattedBody = this.formatTipBodyHtml(rawBody);
      const votes = this.getVoteState();
      const currentVote = votes[tipId] || null;
      const counts = this.getTipVoteCounts(tipId);

      return `
        <aside class="instructor-tip-wrap${extraClass}" data-tip-id="${escapeHtml(tipId)}" data-tip-variant="${escapeHtml(variant)}" data-tip-page="${escapeHtml(page)}" data-tip-scope="${escapeHtml(scope)}" aria-label="${escapeHtml(ariaLabel)}">
          <div class="instructor-tip-card${isOpen ? ' is-open' : ''}">
            <button type="button" class="instructor-tip-header-btn" aria-expanded="${isOpen ? 'true' : 'false'}" aria-controls="${escapeHtml(bodyId)}">
              <span class="instructor-tip-title-group">
                <span class="instructor-tip-icon" aria-hidden="true">&#128161;</span>
                <span class="instructor-tip-label">
                  <span class="instructor-tip-badge">Instructor Tip</span>
                  ${escapeHtml(heading)}
                </span>
              </span>
              <span class="instructor-tip-chevron" aria-hidden="true">&#9662;</span>
            </button>
            <div class="instructor-tip-panel" id="${escapeHtml(bodyId)}"${isOpen ? '' : ' hidden'}>
              <div class="instructor-tip-text">
                ${formattedBody}
              </div>
              <div class="instructor-tip-footer" role="group" aria-label="Was this instructor tip helpful?">
                <span class="instructor-tip-meta">Was this tip helpful?</span>
                <div class="instructor-tip-votes">
                  <button type="button" class="tip-vote-btn" data-tip-vote="good" data-vote="up" aria-pressed="${currentVote === 'good' ? 'true' : 'false'}">
                    <span aria-hidden="true">&#128077;</span> Helpful <span class="tip-vote-count" data-count-for="good">${counts.good > 0 ? '(' + counts.good + ')' : ''}</span>
                  </button>
                  <button type="button" class="tip-vote-btn" data-tip-vote="bad" data-vote="down" aria-pressed="${currentVote === 'bad' ? 'true' : 'false'}">
                    <span aria-hidden="true">&#128078;</span> Not Helpful <span class="tip-vote-count" data-count-for="bad">${counts.bad > 0 ? '(' + counts.bad + ')' : ''}</span>
                  </button>
                  <span class="tip-vote-feedback" aria-live="polite"${(currentVote === 'good' || currentVote === 'bad') ? '' : ' hidden'}>Thanks for your feedback!</span>
                </div>
              </div>
            </div>
          </div>
        </aside>`;
    },

    /**
     * Sync vote button states and counts for every .instructor-tip-wrap inside rootEl.
     */
    syncTipContainerUI: function (rootEl) {
      const container = rootEl || document;
      const votes = this.getVoteState();
      container.querySelectorAll('.instructor-tip-wrap[data-tip-id]').forEach((wrap) => {
        const tipId = wrap.getAttribute('data-tip-id');
        if (!tipId) return;
        const currentVote = votes[tipId] || null;
        const isGood = currentVote === 'good';
        const isBad = currentVote === 'bad';
        const counts = this.getTipVoteCounts(tipId);

        const goodBtn = wrap.querySelector('[data-tip-vote="good"]');
        const badBtn = wrap.querySelector('[data-tip-vote="bad"]');
        const goodCount = wrap.querySelector('[data-count-for="good"]');
        const badCount = wrap.querySelector('[data-count-for="bad"]');
        const thanksEl = wrap.querySelector('.tip-vote-feedback');

        if (goodBtn) goodBtn.setAttribute('aria-pressed', isGood ? 'true' : 'false');
        if (badBtn) badBtn.setAttribute('aria-pressed', isBad ? 'true' : 'false');
        if (goodCount) goodCount.textContent = counts.good > 0 ? '(' + counts.good + ')' : '';
        if (badCount) badCount.textContent = counts.bad > 0 ? '(' + counts.bad + ')' : '';
        if (thanksEl) thanksEl.hidden = !(isGood || isBad);
      });
    },

    /**
     * Bind delegated open/collapse, session open beacon, and vote/unvote clicks
     * once on a container (works for dynamically re-rendered cards too).
     */
    bindTipContainer: function (rootEl) {
      const container = rootEl || document;
      if (container.__pdsTipsBound) return;
      container.__pdsTipsBound = true;

      const self = this;

      container.addEventListener('click', function (e) {
        const toggleBtn = e.target.closest('.instructor-tip-header-btn');
        if (toggleBtn && container.contains(toggleBtn)) {
          const wrap = toggleBtn.closest('.instructor-tip-wrap');
          if (!wrap) return;
          const cardEl = wrap.querySelector('.instructor-tip-card');
          const bodyEl = wrap.querySelector('.instructor-tip-panel');
          const tipId = wrap.getAttribute('data-tip-id');
          const tipVariant = wrap.getAttribute('data-tip-variant') || 'A';
          const tipPage = wrap.getAttribute('data-tip-page') || currentPage;
          const tipScope = wrap.getAttribute('data-tip-scope') || 'page';
          if (!bodyEl) return;

          const willOpen = bodyEl.hidden;
          bodyEl.hidden = !willOpen;
          if (cardEl) cardEl.classList.toggle('is-open', willOpen);
          toggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

          if (willOpen && tipId) {
            let openedSet = [];
            try {
              openedSet = JSON.parse(sessionStorage.getItem(OPEN_SESSION_KEY) || '[]');
            } catch (err) { openedSet = []; }
            if (!openedSet.includes(tipId)) {
              openedSet.push(tipId);
              try {
                sessionStorage.setItem(OPEN_SESSION_KEY, JSON.stringify(openedSet));
              } catch (err) { }
              self.sendTipBeacon({
                category: 'instructor_tip',
                event: 'open',
                scope: tipScope,
                tip_id: tipId,
                variant: tipVariant,
                page: tipPage
              });
            }
          }
          return;
        }

        const voteBtn = e.target.closest('[data-tip-vote]');
        if (voteBtn && container.contains(voteBtn)) {
          const wrap = voteBtn.closest('.instructor-tip-wrap');
          if (!wrap) return;
          const tipId = wrap.getAttribute('data-tip-id');
          const tipVariant = wrap.getAttribute('data-tip-variant') || 'A';
          const tipPage = wrap.getAttribute('data-tip-page') || currentPage;
          const tipScope = wrap.getAttribute('data-tip-scope') || 'page';
          const clickedVote = voteBtn.getAttribute('data-tip-vote');
          if (!tipId || !clickedVote) return;

          const state = self.getVoteState();
          const prevVote = state[tipId] || 'neutral';
          const nextVote = prevVote === clickedVote ? 'neutral' : clickedVote;

          if (nextVote === 'neutral') {
            delete state[tipId];
          } else {
            state[tipId] = nextVote;
          }

          self.setVoteState(state);
          self.sendTipBeacon({
            category: 'instructor_tip',
            event: nextVote === 'neutral' ? 'unvote' : 'vote',
            scope: tipScope,
            tip_id: tipId,
            variant: tipVariant,
            page: tipPage,
            rating: nextVote,
            prev: prevVote
          });
          self.syncTipContainerUI(container);
        }
      });

      window.addEventListener('pds:votes-updated', function () {
        self.syncTipContainerUI(container);
      });
    }
  };

  // Pull latest votes.json and managed-tips.json immediately on page load
  window.PDS_TIP_HELPERS.syncVotesFromServer();
  window.PDS_TIP_HELPERS.syncManagedTipsFromServer();

  if (mainEl && !existingTipPanel && !skipTipPages.includes(currentPage)) {
    const DEFAULT_PAGE_TIPS = {
      'index.html': {
        id: 'page-index',
        heading: 'Choosing Between Manual and Automatic in the Scottish Borders',
        body: `<p>If hill starts on Peebles High Street or busy roundabouts around Galashiels feel overwhelming in a manual, switching to electric automatic lets you focus 100% on hazard perception and road positioning while keeping all your existing road knowledge.</p><p>Before your test, practise vehicle safety checks in our <a href="${withRoot('show-me-tell-me.html')}">Show Me, Tell Me Trainer</a>.</p>`,
        active: true
      },
      'services.html': {
        id: 'page-services',
        heading: 'Consistent Weekly Lessons Beat Cramming Before Your Test',
        body: `<p>Regular weekly driving lessons build lasting muscle memory and calm decision-making far more reliably than last-minute intensive blocks &mdash; especially on rural Borders A-roads and multi-lane roundabouts.</p><p>Unsure how close you are to test standard? Try our <a href="${withRoot('test-readiness.html')}">6-Point Test Readiness Checklist</a>.</p>`,
        active: true
      },
      'ian.html': {
        id: 'page-ian',
        heading: 'Mastering Clutch Control on Steep Borders Hills',
        body: `<p>On steep gradients around Peebles and Innerleithen, set your gas slightly before finding the biting point and keep the handbrake engaged until you feel the bonnet lift gently &mdash; preventing rollback without rushing your feet.</p><p>Preparing for test day? Review our <a href="${withRoot('test-day.html')}">Practical Test Day Guide</a>.</p>`,
        active: true
      },
      'martin.html': {
        id: 'page-martin',
        heading: 'Using Smooth Regeneration & Early Vision in an Electric Car',
        body: `<p>With no gears to change in the Renault Zoe, use your spare mental bandwidth to scan further ahead into bends and roundabouts. Easing off the accelerator early lets regenerative braking slow the car smoothly before you touch the brake pedal.</p><p>Practise your safety questions anytime with our <a href="${withRoot('show-me-tell-me.html')}">Show Me, Tell Me Trainer</a>.</p>`,
        active: true
      },
      'instructor-coaching.html': {
        id: 'page-instructor-coaching',
        heading: 'Client-Centred Coaching for Part 3 & Standards Checks',
        body: '<p>Examiners look for active risk management paired with genuine pupil ownership of learning goals. Instead of lecturing at the roadside, use open questions that help your learner spot the root cause of a fault themselves.</p>',
        active: true
      },
      'show-me-tell-me.html': {
        id: 'page-show-me-tell-me',
        heading: 'Expect the "Tell Me" Question on the Walk to the Car',
        body: '<p>Your examiner may ask your &ldquo;Tell Me&rdquo; question <strong>while walking out to the car</strong> rather than once you are seated inside. Make sure you can safely release, open, prop, and securely close the car bonnet in case you are asked how you would check the <strong>brake fluid</strong>, <strong>engine coolant reservoir</strong>, or <strong>engine oil level</strong>.</p>',
        active: true
      },
      'test-readiness.html': {
        id: 'page-test-readiness',
        heading: 'Test Readiness Means Driving Without Prompting',
        body: `<p>You are genuinely ready for your practical test when you can handle unfamiliar junctions, roundabouts, and speed changes safely without your instructor needing to step in verbally or on dual controls.</p><p>See how the full 40 minutes runs in our <a href="${withRoot('test-day.html')}">Practical Test Day Guide</a>.</p>`,
        active: true
      },
      'test-routes.html': {
        id: 'page-test-routes',
        heading: 'Focus on Road Signs & Markings — Not Memorising Turns',
        body: `<p>DVSA test routes in Peebles and Galashiels change regularly and include 20 minutes of independent sat-nav or sign-following driving. Reading speed-limit repeater signs, lane arrows, and giveaway lines early prepares you for any route.</p><p>Check what happens from arrival to debrief in our <a href="${withRoot('test-day.html')}">Practical Test Day Guide</a>.</p>`,
        active: true
      },
      'resources.html': {
        id: 'page-resources',
        heading: 'Combine Hazard Perception Practice with Real On-Road Commentary',
        body: `<p>Speaking aloud what you see in the distance &mdash; oncoming bends, parked cars, cyclists, or changing speed limits &mdash; trains your eyes to scan early and prevents late braking on rural Borders roads.</p><p>Test your vehicle safety knowledge in our <a href="${withRoot('show-me-tell-me.html')}">Show Me, Tell Me Trainer</a>.</p>`,
        active: true
      },
      'reviews.html': {
        id: 'page-reviews',
        heading: 'Start Your Lessons with Clear Goals After Every Drive',
        body: '<p>Every pupil progresses fastest when each lesson ends with a clear recap of what went well and one focused priority to practise next time. Ready to get started? Reach out to Ian or Martin directly.</p>',
        active: true
      },
      'contact-us.html': {
        id: 'page-contact-us',
        heading: 'Include Your Pickup Location & Availability for a Faster Reply',
        body: '<p>Letting us know your home or school/work postcode (e.g., Peebles, Innerleithen, Cardrona, or West Linton) and preferred lesson days helps Ian or Martin match you with the earliest suitable slot.</p>',
        active: true
      }
    };

    let tipConfig = DEFAULT_PAGE_TIPS[currentPage] || {
      id: 'page-' + currentPage.replace(/[^a-zA-Z0-9_-]/g, '_'),
      heading: 'Build Calm, Independent Driving Habits Before Test Day',
      body: `<p>Safe driving comes down to early observation, controlled speed on approach to hazards, and clear mirror-signal routines. Practise your vehicle safety checks anytime in our <a href="${withRoot('show-me-tell-me.html')}">Show Me, Tell Me Trainer</a>.</p>`,
      active: true
    };

    try {
      const customTips = JSON.parse(localStorage.getItem(CUSTOM_TIPS_KEY) || '{}');
      if (customTips && typeof customTips === 'object' && customTips[currentPage]) {
        const override = customTips[currentPage];
        if (override.active === false) {
          tipConfig = null;
        } else {
          tipConfig = Object.assign({}, tipConfig, override);
        }
      }
    } catch (e) { }

    const pickedPageTip = window.PDS_TIP_HELPERS.pickManagedTip('page', currentPage, tipConfig);
    if (pickedPageTip) {
      tipConfig = Object.assign({}, tipConfig, {
        id: pickedPageTip.id || tipConfig.id,
        heading: pickedPageTip.title || pickedPageTip.heading || tipConfig.heading,
        body: pickedPageTip.body || tipConfig.body,
        ab_enabled: Boolean(pickedPageTip.ab_enabled),
        title_b: pickedPageTip.title_b || '',
        body_b: pickedPageTip.body_b || '',
        active: pickedPageTip.active !== false
      });
    } else if (window.PDS_TIP_HELPERS.getManagedTipPool('page', currentPage).length > 0) {
      // All managed tips for this page were paused in admin.php
      tipConfig = null;
    }

    if (tipConfig && tipConfig.active !== false) {
      const tipId = tipConfig.id || ('page-' + currentPage);
      const cardMarkup = window.PDS_TIP_HELPERS.renderTipCardHtml({
        id: tipId,
        heading: tipConfig.heading || tipConfig.title || '',
        body: tipConfig.body,
        page: currentPage,
        scope: 'page',
        bodyIdPrefix: 'footer-tip-body-',
        managed: tipConfig
      });

      mainEl.insertAdjacentHTML('beforeend', `
        <section class="section" style="padding-top: 0;">
          <div class="container">
            ${cardMarkup}
          </div>
        </section>`);

      const footerSection = mainEl.lastElementChild;
      const panelEl = footerSection ? footerSection.querySelector('.instructor-tip-wrap') : null;
      if (panelEl) {
        panelEl.id = 'instructor-tip-panel';
        window.PDS_TIP_HELPERS.bindTipContainer(footerSection);
      }

      window.addEventListener('pds:managed-tips-updated', function () {
        if (!panelEl) return;
        const updated = window.PDS_TIP_HELPERS.pickManagedTip('page', currentPage, tipConfig);
        if (!updated) {
          footerSection.hidden = true;
          return;
        }
        footerSection.hidden = false;
        const variant = window.PDS_TIP_HELPERS.resolveTipVariant(updated);
        const useB = variant === 'B' && updated.title_b && updated.body_b;
        panelEl.setAttribute('data-tip-id', updated.id);
        panelEl.setAttribute('data-tip-variant', variant);
        const labelEl = panelEl.querySelector('.instructor-tip-label');
        const cEl = panelEl.querySelector('.instructor-tip-text');
        if (labelEl) {
          labelEl.innerHTML = `<span class="instructor-tip-badge">Instructor Tip</span> ${escapeHtml(useB ? updated.title_b : (updated.title || updated.heading || ''))}`;
        }
        if (cEl) cEl.innerHTML = formatTipBodyHtml(useB ? updated.body_b : updated.body);
        window.PDS_TIP_HELPERS.syncTipContainerUI(footerSection);
      });
    }
  }
})();