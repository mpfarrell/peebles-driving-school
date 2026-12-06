// ==========================================================================
// js/main.js — Interactive UI, Contact Form Handling & Conversion Tracking
//
// TABLE OF CONTENTS:
//   1. Mobile Navigation Drawer & Dropdown Accordions
//   2. Interactive Manual vs. Automatic Selector (index.html)
//   3. Contact Form Setup: URL Pre-fills, Spam Timer & Status Banners
//   4. Conversion Tracking Helper & Contact Form Submission Logging
//   5. Delegated Click Tracking (WhatsApp & Phone Taps Across All Pages)
//   6. Special Offer Popover Outside-Click Dismiss
//   7. Test Route Spotlight Gated Funnel (test-routes.html)
//   8. Responsive Button Width Equalizer Across Grids & Card Rows
//   9. Footer Copyright Year Fallback
// ==========================================================================

document.addEventListener('DOMContentLoaded', () => {
  const urlParams = new URLSearchParams(window.location.search);
  const currentPageName = window.location.pathname.split('/').pop() || 'index.html';

  // ========================================================================
  // 1. Mobile Navigation Drawer & Dropdown Accordions (All Pages)
  // ========================================================================
  const navToggle = document.querySelector('.nav-toggle');
  const siteNav = document.querySelector('.site-nav');

  if (navToggle && siteNav) {
    navToggle.addEventListener('click', () => {
      const isOpen = navToggle.getAttribute('aria-expanded') === 'true';
      navToggle.setAttribute('aria-expanded', String(!isOpen));
      siteNav.classList.toggle('is-open', !isOpen);
    });
  }

  // Mobile Dropdown Accordions (Instructors, Resources & Policies)
  const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
  dropdownToggles.forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const parent = btn.closest('.dropdown');
      const isOpen = parent.classList.contains('is-open');

      // Close any other open dropdown first
      document.querySelectorAll('.dropdown.is-open').forEach((other) => {
        if (other !== parent) {
          other.classList.remove('is-open');
          const otherBtn = other.querySelector('.dropdown-toggle');
          if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
        }
      });

      parent.classList.toggle('is-open', !isOpen);
      btn.setAttribute('aria-expanded', String(!isOpen));
    });
  });

  // Close mobile drawer & dropdowns when clicking/tapping outside header
  document.addEventListener('click', (e) => {
    if (siteNav && !e.target.closest('.site-header')) {
      siteNav.classList.remove('is-open');
      if (navToggle) navToggle.setAttribute('aria-expanded', 'false');
    }
    if (!e.target.closest('.dropdown')) {
      document.querySelectorAll('.dropdown.is-open').forEach((dd) => {
        dd.classList.remove('is-open');
        const btn = dd.querySelector('.dropdown-toggle');
        if (btn) btn.setAttribute('aria-expanded', 'false');
      });
    }
  });

  // ========================================================================
  // 2. Interactive Manual vs. Automatic Selector (index.html)
  // ========================================================================
  const selectorRoot = document.getElementById('transmission-selector');
  const resultBox = document.getElementById('selector-result');

  const recommendations = {
    manual: {
      title: 'Recommended: Manual Driving Lessons with Ian',
      copy: 'Passing in a manual gives you a full Category B licence to drive both manual and automatic cars. Ian brings 20+ years of Borders instruction experience to help you master clutch control and hill starts.',
      primaryHref: 'contact-us.html?instructor=ian&type=manual#enquiry-form',
      primaryLabel: 'Enquire About Manual Lessons',
      secondaryHref: 'ian.html',
      secondaryLabel: 'Meet Ian'
    },
    automatic: {
      title: 'Recommended: Electric Automatic Lessons with Martin',
      copy: 'Learning in Martin’s Renault Zoe electric automatic removes gear changes and stalling completely — letting you focus 100% on road awareness, roundabouts, and Peebles/Galashiels test routes.',
      primaryHref: 'contact-us.html?instructor=martin&type=automatic#enquiry-form',
      primaryLabel: 'Enquire About Automatic Lessons',
      secondaryHref: 'martin.html',
      secondaryLabel: 'Meet Martin'
    },
    unsure: {
      title: 'Recommended: Switch Smoothly to Electric Automatic with Martin',
      copy: 'Many learners who struggled with gears in a manual pass quickly once they switch to electric automatic. You keep all your existing road knowledge while enjoying smooth, clutch-free driving.',
      primaryHref: 'contact-us.html?instructor=martin&type=switch#enquiry-form',
      primaryLabel: 'Chat with Martin About Switching',
      secondaryHref: 'martin.html',
      secondaryLabel: 'Meet Martin'
    }
  };

  if (selectorRoot && resultBox) {
    const choiceButtons = selectorRoot.querySelectorAll('.selector-choice');
    choiceButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const key = btn.getAttribute('data-choice');
        const rec = recommendations[key];
        if (!rec) return;

        choiceButtons.forEach((b) => b.classList.remove('is-selected'));
        btn.classList.add('is-selected');

        resultBox.hidden = false;
        resultBox.innerHTML = `
          <h3>${rec.title}</h3>
          <p>${rec.copy}</p>
          <div class="hero-actions">
            <a href="${rec.primaryHref}" class="btn btn-primary btn-sm">${rec.primaryLabel} &rarr;</a>
            <a href="${rec.secondaryHref}" class="btn btn-secondary btn-sm">${rec.secondaryLabel}</a>
          </div>
        `;
        resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    });
  }

  // ========================================================================
  // 3. Contact Form Setup: URL Pre-fills, Spam Timer & Status Banners
  // ========================================================================
  const contactForm = document.getElementById('contactForm');
  const formStatus = document.getElementById('formStatus');
  const instructorSelect = document.getElementById('instructor');
  const messageField = document.getElementById('message');
  const formLoadedField = document.getElementById('form_loaded');

  const typeParam = urlParams.get('type');
  const centreParam = urlParams.get('centre');
  const offerParam = urlParams.get('offer');
  const instructorParam = urlParams.get('instructor');
  const offerHelpers = window.PDS_OFFER_HELPERS;
  const matchedOffer = (offerParam && offerHelpers) ? offerHelpers.findById(offerParam) : null;

  // Record page-load Unix timestamp (seconds) for send-message.php speed-trap check
  if (formLoadedField) {
    formLoadedField.value = Math.floor(Date.now() / 1000);
  }

  // Pre-select instructor dropdown via URL query (?instructor=ian or ?instructor=martin)
  if (instructorSelect && (instructorParam === 'ian' || instructorParam === 'martin')) {
    instructorSelect.value = instructorParam;
  }

  // Pre-fill starter message when arriving from Transmission Selector, Service Cards, or Test Routes (?type=...)
  if (messageField && !messageField.value.trim() && typeParam) {
    const centreLabel = centreParam === 'peebles'
      ? 'Peebles'
      : centreParam === 'galashiels'
        ? 'Galashiels'
        : '[Peebles / Galashiels]';

    const starterMessages = {
      manual: "Hi Ian, I'd like to enquire about manual driving lessons. I live in [Town/Village] and my general availability is...",
      automatic: "Hi Martin, I'd like to enquire about electric automatic driving lessons. I live in [Town/Village] and my general availability is...",
      switch: "Hi Martin, I've had some manual lessons previously and am interested in switching to automatic. I live in [Town/Village] and my availability is...",
      adi: "Hi Ian, I'd like to enquire about ADI / PDI driving instructor training (Part 1, 2, 3 or Standards Check). I'm based in [Town/Village] and my current stage is...",
      mock: `Hi, I'd like to book a mock driving test ahead of my practical test at ${centreLabel}. Preferred gearbox (Manual / Automatic): `,
      refresher: "Hi, I'm a full licence holder looking to book refresher driving lessons. Preferred gearbox (Manual / Automatic): ",
      motorway: "Hi, I'd like to enquire about motorway and dual carriageway confidence lessons. Preferred gearbox (Manual / Automatic): ",
      passplus: "Hi, I've recently passed my test and would like to enquire about the Pass Plus course. Preferred gearbox (Manual / Automatic): ",
      testhire: "Hi, I'd like to enquire about car hire and accompaniment for my practical driving test on [Date] at [Test Centre]. Preferred gearbox (Manual / Automatic): "
    };

    if (starterMessages[typeParam]) {
      messageField.value = starterMessages[typeParam];
    }
  }

  // Pre-fill offer message & display banner ONLY if ?offer=... matches a live, unexpired offer
  if (matchedOffer && messageField && offerHelpers.isLive(matchedOffer)) {
    messageField.value = offerHelpers.getFormMessage(matchedOffer, instructorParam);

    if (contactForm) {
      const gearboxLabel = instructorParam === 'ian'
        ? ' (Manual Lessons with Ian)'
        : instructorParam === 'martin'
          ? ' (Automatic Lessons with Martin)'
          : '';
      const banner = document.createElement('div');
      banner.className = 'lesson-note-box';
      banner.innerHTML = `<strong>Special Offer Applied:</strong> ${offerHelpers.getTitle(matchedOffer)}${gearboxLabel} &mdash; just add your details below and hit send.`;
      contactForm.insertBefore(banner, contactForm.firstChild);
    }
  }

  // Show confirmation or error banner after send-message.php redirect (?sent=1 or ?error=1)
  if (formStatus) {
    const sentParam = urlParams.get('sent');
    const errorParam = urlParams.get('error');

    if (sentParam === '1') {
      formStatus.textContent = 'Thank you! Your message has been sent and your chosen instructor will reply as soon as possible.';
      formStatus.classList.add('is-visible');
      formStatus.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } else if (errorParam === '1') {
      formStatus.textContent = 'Sorry, there was a problem sending your message. Please check your email address and try again, or call/WhatsApp us directly.';
      formStatus.style.backgroundColor = '#FDECEA';
      formStatus.style.borderColor = 'var(--brand-terracotta)';
      formStatus.classList.add('is-visible');
      formStatus.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  // ========================================================================
  // 4. Conversion Tracking Helper & Contact Form Submission Logging
  // ========================================================================
  function sendSiteMetric(payloadObj) {
    const endpoint = 'api/track.php';
    const body = JSON.stringify(payloadObj);

    if (navigator.sendBeacon) {
      navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }));
    } else {
      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body,
        keepalive: true
      }).catch(() => {});
    }
  }

  if (contactForm) {
    contactForm.addEventListener('submit', (e) => {
      // Local preview feedback when running without a live PHP mail server
      const isLocal = ['localhost', '127.0.0.1', ''].includes(window.location.hostname);
      if (isLocal && formStatus) {
        e.preventDefault();
        const name = document.getElementById('name').value.trim();
        const instructorLabel = instructorSelect.options[instructorSelect.selectedIndex].text;
        formStatus.textContent = `Local Preview Mode: Thank you, ${name}. Your message for ${instructorLabel} validated cleanly and is ready to post to send-message.php once uploaded to GoDaddy.`;
        formStatus.classList.add('is-visible');
      }

      const selectedInst = instructorSelect ? instructorSelect.value : 'unknown';

      // A. Primary site-wide lead metric (credits selected instructor + contact-us.html)
      sendSiteMetric({
        category: 'lead',
        event: 'form_submit',
        instructor: selectedInst,
        page: currentPageName,
        offer_id: (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) ? matchedOffer.id : ''
      });

      // B. Dedicated ADI / PDI Training subset metric (skip_page avoids double-counting page totals)
      if (typeParam === 'adi') {
        sendSiteMetric({
          category: 'lead',
          event: 'form_submit',
          instructor: 'adi_training',
          page: 'instructor-training.html',
          skip_page: true
        });
      }

      // C. Dedicated Mock Test subset metric + Step 3 of the Test Route Spotlight funnel
      if (typeParam === 'mock') {
        sendSiteMetric({
          category: 'lead',
          event: 'form_submit',
          instructor: 'mock_test',
          page: currentPageName,
          skip_page: true
        });

        const mockCentre = (centreParam === 'peebles' || centreParam === 'galashiels') ? centreParam : 'general';
        sendSiteMetric({
          category: 'mock_funnel',
          event: 'form_submit',
          instructor: mockCentre,
          page: currentPageName,
          skip_page: true
        });
      }

      // D. Step 3 of the Special Offer funnel (if arriving from a live offer claim)
      if (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) {
        offerHelpers.trackEvent(matchedOffer.id, 'form_submit', selectedInst);
      }
    });
  }

  // ========================================================================
  // 5. Delegated Click Tracking (WhatsApp & Phone Taps Across All Pages)
  // ========================================================================
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="https://wa.me/"], a[href^="tel:"]');
    if (!link) return;

    const href = link.getAttribute('href') || '';
    const isWhatsApp = href.startsWith('https://wa.me/');
    const channel = isWhatsApp ? 'whatsapp' : 'phone';

    let instructor = 'general';
    if (href.includes('447957158379') || href.includes('07957')) {
      instructor = 'ian';
    } else if (href.includes('447450461191') || href.includes('07450')) {
      instructor = 'martin';
    }

    // Deduplicate once per browser session per channel/instructor/page
    const sessionKey = `pds_lead_${channel}_${instructor}_${currentPageName}`;
    try {
      if (sessionStorage.getItem(sessionKey)) return;
      sessionStorage.setItem(sessionKey, '1');
    } catch (err) {}

    // A. Primary instructor & page lead metric
    sendSiteMetric({
      category: 'lead',
      event: channel,
      instructor,
      page: currentPageName
    });

    // B. Subset metric if tapped directly on the ADI Training page
    if (currentPageName === 'instructor-training.html' && instructor === 'ian') {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: 'adi_training',
        page: currentPageName,
        skip_page: true
      });
    }

    // C. Subset metric if tapped directly on the Test Route Guidance page
    if (currentPageName === 'test-routes.html' && (instructor === 'ian' || instructor === 'martin')) {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: 'mock_test',
        page: currentPageName,
        skip_page: true
      });
    }
  });

  // ========================================================================
  // 6. Special Offer Popover Outside-Click Dismiss
  // ========================================================================
  document.addEventListener('click', (e) => {
    document.querySelectorAll('.promo-rules[open]').forEach((details) => {
      if (!details.contains(e.target)) {
        details.removeAttribute('open');
      }
    });
  });

  // ========================================================================
  // 7. Test Route Spotlight Gated Funnel (test-routes.html)
  // ========================================================================
  const spotlightDetails = document.querySelectorAll('.spotlight-details[data-spotlight-centre]');
  if (spotlightDetails.length > 0) {
    const openedSpotlights = new Set();

    spotlightDetails.forEach((detailsEl) => {
      detailsEl.addEventListener('toggle', () => {
        const centre = detailsEl.getAttribute('data-spotlight-centre') || 'general';
        const card = detailsEl.closest('[data-spotlight-card]');
        const actionBox = card ? card.querySelector('.spotlight-action') : null;

        if (detailsEl.open) {
          if (actionBox) actionBox.hidden = false;

          // Step 1: Log spotlight open once per centre per page view
          if (!openedSpotlights.has(centre)) {
            openedSpotlights.add(centre);
            sendSiteMetric({
              category: 'mock_funnel',
              event: 'spotlight_open',
              instructor: centre,
              page: 'test-routes.html',
              skip_page: true
            });
          }
        } else if (actionBox) {
          actionBox.hidden = true;
        }
      });
    });
  }

  // Step 2: Log Mock Test CTA button clicks on test-routes.html
  document.querySelectorAll('[data-mock-cta]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const centre = btn.getAttribute('data-mock-cta') || 'general';
      sendSiteMetric({
        category: 'mock_funnel',
        event: 'cta_click',
        instructor: centre,
        page: 'test-routes.html',
        skip_page: true
      });
    });
  });

  // ========================================================================
  // 8. Responsive Button Width Equalizer Across Grids & Card Rows
  //    (Covers index.html, services.html, ian.html, martin.html & contact-us.html)
  // ========================================================================
  function equalizeButtonWidths() {
    // 1. Groups of cards sitting side-by-side in a grid (e.g., Meet Ian / Meet Martin, Services)
    const gridGroups = Array.from(document.querySelectorAll('.grid-2, .grid-3')).map((grid) =>
      Array.from(grid.querySelectorAll('.card .btn'))
    );

    // 2. Single cards or button rows with 2+ buttons inside them (e.g., WhatsApp Ian / Call Ian)
    const cardGroups = Array.from(document.querySelectorAll('.card, .direct-contact-box, .hero-actions')).map((box) =>
      Array.from(box.querySelectorAll(':scope > .btn, :scope > .hero-actions > .btn'))
    );

    [...gridGroups, ...cardGroups].forEach((buttons) => {
      if (buttons.length < 2) return;

      buttons.forEach((btn) => {
        btn.style.minWidth = '';
      });

      const maxWidth = Math.max(...buttons.map((btn) => Math.ceil(btn.getBoundingClientRect().width)));
      if (maxWidth > 0) {
        buttons.forEach((btn) => {
          btn.style.minWidth = `${maxWidth}px`;
        });
      }
    });
  }

  equalizeButtonWidths();
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(equalizeButtonWidths);
  }
  window.addEventListener('resize', equalizeButtonWidths);

  // ========================================================================
  // 9. Auto-Update Footer Copyright Year (Fallback if not set by layout.js)
  // ========================================================================
  const yearSpan = document.getElementById('copyrightYear');
  if (yearSpan) {
    yearSpan.textContent = new Date().getFullYear();
  }
});