// ==========================================================================
// js/main.js — Interactive UI, Contact Form Validation & Offer Handling
// ==========================================================================

document.addEventListener('DOMContentLoaded', () => {
  const urlParams = new URLSearchParams(window.location.search);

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

  // ========================================================================
  // 1b. Interactive Manual vs. Automatic Selector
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

  // Mobile Dropdown Accordions (Instructors & Policies)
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
  // 2. Contact Form: URL Pre-fills, Spam Timer & Live/Local Status Banners
  // ========================================================================
  const contactForm = document.getElementById('contactForm');
  const formStatus = document.getElementById('formStatus');
  const instructorSelect = document.getElementById('instructor');
  const messageField = document.getElementById('message');
  const formLoadedField = document.getElementById('form_loaded');

  // 2a. Record page-load Unix timestamp (seconds) for send-message.php speed-trap check
  if (formLoadedField) {
    formLoadedField.value = Math.floor(Date.now() / 1000);
  }

  // 2b. Pre-select Instructor via URL Query (?instructor=ian or ?instructor=martin)
  if (instructorSelect) {
    const preselected = urlParams.get('instructor');
    if (preselected === 'ian' || preselected === 'martin') {
      instructorSelect.value = preselected;
    }
  }

// Pre-fill starter message on contact-us.html when arriving from the Transmission Selector (?type=...)
  const typeParam = urlParams.get('type');
  if (messageField && !messageField.value.trim() && typeParam) {
    const starterMessages = {
      manual: "Hi Ian, I'd like to enquire about manual driving lessons. I live in [Town/Village] and my general availability is...",
      automatic: "Hi Martin, I'd like to enquire about electric automatic driving lessons. I live in [Town/Village] and my general availability is...",
      switch: "Hi Martin, I've had some manual lessons previously and am interested in switching to automatic. I live in [Town/Village] and my availability is...",
      adi: "Hi Ian, I'd like to enquire about ADI / PDI driving instructor training (Part 1, 2, 3 or Standards Check). I'm based in [Town/Village] and my current stage is..."
    };
    if (starterMessages[typeParam]) {
      messageField.value = starterMessages[typeParam];
    }
  }

// 2c. Pre-fill Message & Show Banner ONLY if ?offer=... matches a live, unexpired offer
  const offerParam = urlParams.get('offer');
  const instructorParam = urlParams.get('instructor');
  const offerHelpers = window.PDS_OFFER_HELPERS;
  const matchedOffer = (offerParam && offerHelpers) ? offerHelpers.findById(offerParam) : null;

  if (
    matchedOffer &&
    messageField &&
    offerHelpers.isLive(matchedOffer)
  ) {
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

  // 2d. Show Live Confirmation/Error Banner after send-message.php Redirect (?sent=1 or ?error=1)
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

  // 2e. Local Preview Feedback (when testing locally without a PHP server)
  if (contactForm && formStatus) {
    contactForm.addEventListener('submit', (e) => {
      const isLocal = ['localhost', '127.0.0.1', ''].includes(window.location.hostname);
      if (isLocal) {
        e.preventDefault();
        const name = document.getElementById('name').value.trim();
        const instructor = instructorSelect.options[instructorSelect.selectedIndex].text;
        formStatus.textContent = `Local Preview Mode: Thank you, ${name}. Your message for ${instructor} validated cleanly and is ready to post to send-message.php once uploaded to GoDaddy.`;
        formStatus.classList.add('is-visible');
      }
    });
  }

  // 2e-bis. Track End-to-End Funnel Completions & Direct WhatsApp / Phone Taps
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

  // Log final funnel step (form_submit) when contact form is submitted
  if (contactForm) {
    contactForm.addEventListener('submit', () => {
      const selectedInst = instructorSelect ? instructorSelect.value : 'unknown';
      const currentPageName = window.location.pathname.split('/').pop() || 'index.html';

      // 1. Site-wide lead metric
      sendSiteMetric({
        category: 'lead',
        event: 'form_submit',
        instructor: selectedInst,
        page: currentPageName,
        offer_id: (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) ? matchedOffer.id : ''
      });

      // 1b. Dedicated ADI / PDI Instructor Training lead metric
      if (typeParam === 'adi') {
        sendSiteMetric({
          category: 'lead',
          event: 'form_submit',
          instructor: 'adi_training',
          page: 'instructor-training.html',
          skip_page: true     // Avoid double-counting the page name in the metrics
        });
      }

      // 2. If this enquiry came from a live offer, log step 3 of the offer funnel
      if (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) {
        offerHelpers.trackEvent(matchedOffer.id, 'form_submit', selectedInst);
      }
    });
  }

  // Delegated listener for WhatsApp (wa.me) and Phone (tel:) links across all pages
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

    const pageName = window.location.pathname.split('/').pop() || 'index.html';
    const sessionKey = `pds_lead_${channel}_${instructor}_${pageName}`;
    try {
      if (sessionStorage.getItem(sessionKey)) return;
      sessionStorage.setItem(sessionKey, '1');
    } catch (err) {}

    // 1. Log primary instructor / site-wide lead
    sendSiteMetric({
      category: 'lead',
      event: channel,
      instructor,
      page: pageName
    });

    // 2. If tapped directly on the ADI Training page, also log under adi_training
    if (pageName === 'instructor-training.html' && instructor === 'ian') {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: 'adi_training',
        page: pageName,
        skip_page: true     // Avoid double-counting the page name in the metrics
      });
    }
  });

  // 2f. Close Special Offer Terms & Rules popover when tapping outside
  document.addEventListener('click', (e) => {
    document.querySelectorAll('.promo-rules[open]').forEach((details) => {
      if (!details.contains(e.target)) {
        details.removeAttribute('open');
      }
    });
  });

  // ========================================================================
  // 3. Auto-Update Footer Copyright Year (Fallback if not set by layout.js)
  // ========================================================================
  const yearSpan = document.getElementById('copyrightYear');
  if (yearSpan) {
    yearSpan.textContent = new Date().getFullYear();
  }
});

  // ========================================================================
  // 4. Equalize Button Widths Across Card Grids & Multi-Button Cards
  //    (Covers index.html, services.html, ian.html, martin.html & contact-us.html)
  // ========================================================================
  function equalizeButtonWidths() {
    // 1. Groups of cards sitting side-by-side in a grid (e.g., Meet Ian / Meet Martin, Services)
    const gridGroups = Array.from(document.querySelectorAll('.grid-2, .grid-3')).map((grid) =>
      Array.from(grid.querySelectorAll('.card .btn'))
    );

    // 2. Single cards or button rows with 2+ buttons inside them (e.g., WhatsApp Ian / Call Ian on ian.html)
    const cardGroups = Array.from(document.querySelectorAll('.card, .direct-contact-box, .hero-actions')).map((box) =>
      Array.from(box.querySelectorAll(':scope > .btn, :scope > .hero-actions > .btn'))
    );

    [...gridGroups, ...cardGroups].forEach((buttons) => {
      if (buttons.length < 2) return;

      // Reset any prior min-width so natural button widths can be measured accurately
      buttons.forEach((btn) => {
        btn.style.minWidth = '';
      });

      // Find the widest button in this group (cap at parent width so nothing overflows narrow mobile screens)
      const maxWidth = Math.max(...buttons.map((btn) => Math.ceil(btn.getBoundingClientRect().width)));

      if (maxWidth > 0) {
        buttons.forEach((btn) => {
          btn.style.minWidth = `${maxWidth}px`;
        });
      }
    });
  }

  equalizeButtonWidths();

  // Re-measure after custom Google Fonts ('Nunito') finish loading and on window resize
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(equalizeButtonWidths);
  }
  window.addEventListener('resize', equalizeButtonWidths);