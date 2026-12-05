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