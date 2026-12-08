// ==========================================================================
// js/main.js — Interactive UI, Contact Form Handling & Conversion Tracking
//
// TABLE OF CONTENTS:
//   1. Mobile Navigation Drawer & Dropdown Accordions
//   2. Interactive Manual vs. Automatic Selector (Reads js/instructors.js)
//   3. Contact Form Setup: Instructor Sync, URL Pre-fills & Status Banners
//   4. Conversion Tracking Helper & Contact Form Submission Logging
//   5. Delegated Click Tracking (WhatsApp & Phone Taps via js/instructors.js)
//   6. Special Offer Popover Outside-Click Dismiss
//   7. Test Route Spotlight Gated Funnel (test-routes.html)
//   8. Responsive Button Width Equalizer Across Grids & Card Rows
//   9. Footer Copyright Year Fallback
//  10. Interactive "Show Me, Tell Me" DVSA Exam Trainer (show-me-tell-me.html)
//  11. Interactive 6-Point Test Readiness Checklist (test-readiness.html)
//  12. Interactive Instructor Tip Panel & Good / Neutral / Bad Tracking (All Pages)
// ==========================================================================

// Used for Show-Me, Tell-Me and Instructor Tip Panels to safely render user input or dynamic content
function formatTipParagraphHtml(rawText) {
  // 1. Escape raw HTML first so user input can never inject scripts/tags
  const escaped = String(rawText || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

  // 2. Convert safe [label](url) links (relative paths, #anchors, or http/https)
  return escaped.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (_match, label, url) {
    const isExternal = /^https?:\/\//i.test(url);
    const isRelative = /^(?:\/|\.{1,2}\/)?[a-zA-Z0-9_./#-]+$/.test(url) && !/^javascript:/i.test(url);
    if (!isExternal && !isRelative) {
      return label;
    }
    const extraAttrs = isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
    return `<a href="${url}"${extraAttrs} style="color: var(--sage-dark); font-weight: 700; text-decoration: underline;">${label}</a>`;
  });
}
document.addEventListener('DOMContentLoaded', () => {
  const urlParams = new URLSearchParams(window.location.search);
  const currentPageName = window.location.pathname.split('/').pop() || 'index.html';
  const instHelpers = window.PDS_INSTRUCTOR_HELPERS;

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
  // 2. Interactive Manual vs. Automatic Selector (Reads js/instructors.js)
  // ========================================================================
  const selectorRoot = document.getElementById('transmission-selector');
  const resultBox = document.getElementById('selector-result');

  function buildSkillRecommendation(skillKey) {
    const isManual = skillKey === 'manual';
    const matching = instHelpers ? instHelpers.getBySkill(isManual ? 'manual' : 'automatic') : [];

    // Fallback if js/instructors.js is unavailable
    if (matching.length === 0) {
      return isManual
        ? {
            title: 'Recommended: Manual Driving Lessons with Ian',
            copy: 'Passing in a manual gives you a full Category B licence to drive both manual and automatic cars. Ian brings 20+ years of Borders instruction experience to help you master clutch control and hill starts.',
            actions: [
              { href: 'contact-us.html?instructor=ian&type=manual#enquiry-form', label: 'Enquire About Manual Lessons', primary: true },
              { href: 'ian.html', label: 'Meet Ian', primary: false }
            ]
          }
        : {
            title: skillKey === 'unsure'
              ? 'Recommended: Switch Smoothly to Electric Automatic with Martin'
              : 'Recommended: Electric Automatic Lessons with Martin',
            copy: skillKey === 'unsure'
              ? 'Many learners who struggled with gears in a manual pass quickly once they switch to electric automatic. You keep all your existing road knowledge while enjoying smooth, clutch-free driving.'
              : 'Learning in Martin’s Renault Zoe electric automatic removes gear changes and stalling completely — letting you focus 100% on road awareness, roundabouts, and Peebles/Galashiels test routes.',
            actions: [
              { href: 'contact-us.html?instructor=martin&type=' + (skillKey === 'unsure' ? 'switch' : 'automatic') + '#enquiry-form', label: skillKey === 'unsure' ? 'Chat with Martin About Switching' : 'Enquire About Automatic Lessons', primary: true },
              { href: 'martin.html', label: 'Meet Martin', primary: false }
            ]
          };
    }

    const namesList = matching.map(i => i.name).join(' or ');
    const leadInst = matching[0];
    const typeQuery = skillKey === 'unsure' ? 'switch' : skillKey;

    if (matching.length === 1) {
      const title = isManual
        ? `Recommended: Manual Driving Lessons with ${leadInst.name}`
        : skillKey === 'unsure'
          ? `Recommended: Switch Smoothly to Automatic with ${leadInst.name}`
          : `Recommended: Automatic Lessons with ${leadInst.name}`;

      const copy = isManual
        ? `Passing in a manual gives you a full Category B licence to drive both manual and automatic cars. ${leadInst.name} teaches in a ${leadInst.car} across Peebles and Galashiels test routes.`
        : skillKey === 'unsure'
          ? `Many learners who struggled with gears in a manual pass quickly once they switch to automatic. Learn in ${leadInst.name}’s ${leadInst.car} with zero clutch or stalling stress.`
          : `Learning in ${leadInst.name}’s ${leadInst.car} removes gear changes and stalling completely — letting you focus 100% on road awareness, roundabouts, and local test routes.`;

      return {
        title,
        copy,
        actions: [
          { href: `contact-us.html?instructor=${leadInst.id}&type=${typeQuery}#enquiry-form`, label: `Enquire with ${leadInst.name}`, primary: true },
          { href: leadInst.profileUrl, label: `Meet ${leadInst.name}`, primary: false }
        ]
      };
    }

    // Multiple active instructors offer this gearbox
    return {
      title: isManual
        ? `Recommended: Manual Driving Lessons (${namesList})`
        : skillKey === 'unsure'
          ? `Recommended: Switch to Automatic (${namesList})`
          : `Recommended: Automatic Driving Lessons (${namesList})`,
      copy: isManual
        ? `Passing in a manual gives you a full Category B licence to drive both manual and automatic cars. Both ${namesList} offer manual tuition across Peebles and the Scottish Borders.`
        : `Learning in an automatic removes gear changes and stalling completely — letting you focus 100% on road awareness and local test routes with ${namesList}.`,
      actions: matching.map((inst, idx) => ({
        href: `contact-us.html?instructor=${inst.id}&type=${typeQuery}#enquiry-form`,
        label: `Enquire with ${inst.name}`,
        primary: idx === 0
      }))
    };
  }

  if (selectorRoot && resultBox) {
    const choiceButtons = selectorRoot.querySelectorAll('.selector-choice');
    choiceButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const key = btn.getAttribute('data-choice');
        const rec = buildSkillRecommendation(key);
        if (!rec) return;

        choiceButtons.forEach((b) => b.classList.remove('is-selected'));
        btn.classList.add('is-selected');

        const buttonsHTML = rec.actions.map(act =>
          `<a href="${act.href}" class="btn ${act.primary ? 'btn-primary' : 'btn-secondary'} btn-sm">${act.label}${act.primary ? ' &rarr;' : ''}</a>`
        ).join('\n            ');

        resultBox.hidden = false;
        resultBox.innerHTML = `
          <h3>${rec.title}</h3>
          <p>${rec.copy}</p>
          <div class="hero-actions">
            ${buttonsHTML}
          </div>
        `;
        resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    });
  }

  // ========================================================================
  // 3. Contact Form Setup: Instructor Sync, URL Pre-fills & Status Banners
  // ========================================================================
  const contactForm = document.getElementById('contactForm');
  const formStatus = document.getElementById('formStatus');
  const instructorSelect = document.getElementById('instructor');
  const messageField = document.getElementById('message');
  const formLoadedField = document.getElementById('form_loaded');

  const typeParam = urlParams.get('type');
  const centreParam = urlParams.get('centre');
  const sourceParam = urlParams.get('source');
  const offerParam = urlParams.get('offer');
  const instructorParam = urlParams.get('instructor');
  const offerHelpers = window.PDS_OFFER_HELPERS;
  const matchedOffer = (offerParam && offerHelpers) ? offerHelpers.findById(offerParam) : null;

  // Record page-load Unix timestamp (seconds) for send-message.php speed-trap check
  if (formLoadedField) {
    formLoadedField.value = Math.floor(Date.now() / 1000);
  }

  // Sync #instructor dropdown options with active instructors from js/instructors.js
  if (instructorSelect && instHelpers) {
    const activeList = instHelpers.getActive();
    if (activeList.length > 0) {
      const placeholderOpt = instructorSelect.querySelector('option[value=""]');
      const placeholderHTML = placeholderOpt ? placeholderOpt.outerHTML : '<option value="">-- Please choose an instructor --</option>';
      const optionsHTML = activeList.map(inst =>
        `<option value="${inst.id}">${inst.name} (${inst.roleLabel})</option>`
      ).join('\n                ');
      instructorSelect.innerHTML = `${placeholderHTML}\n                ${optionsHTML}`;
    }
  }

  // Pre-select instructor dropdown via URL query (?instructor=...) if active
  if (instructorSelect && instructorParam) {
    const isValidOption = Array.from(instructorSelect.options).some(opt => opt.value === instructorParam);
    if (isValidOption) {
      instructorSelect.value = instructorParam;
    }
  }

  // Pre-fill starter message when arriving from Transmission Selector, Service Cards, or Test Routes (?type=...)
  if (messageField && !messageField.value.trim() && typeParam) {
    const targetInst = (instructorParam && instHelpers) ? instHelpers.findById(instructorParam) : null;
    const manualLead = instHelpers ? instHelpers.getBySkill('manual')[0] : null;
    const autoLead = instHelpers ? instHelpers.getBySkill('automatic')[0] : null;
    const adiLead = instHelpers ? instHelpers.getBySkill('adi')[0] : null;

    const manualGreeting = (targetInst || manualLead) ? `Hi ${(targetInst || manualLead).name}` : 'Hi';
    const autoGreeting = (targetInst || autoLead) ? `Hi ${(targetInst || autoLead).name}` : 'Hi';
    const adiGreeting = (targetInst || adiLead) ? `Hi ${(targetInst || adiLead).name}` : 'Hi';

    const centreLabel = centreParam === 'peebles'
      ? 'Peebles'
      : centreParam === 'galashiels'
        ? 'Galashiels'
        : '[Peebles / Galashiels]';

    const starterMessages = {
      manual: `${manualGreeting}, I'd like to enquire about manual driving lessons. I live in [Town/Village] and my general availability is...`,
      automatic: `${autoGreeting}, I'd like to enquire about automatic driving lessons. I live in [Town/Village] and my general availability is...`,
      switch: `${autoGreeting}, I've had some manual lessons previously and am interested in switching to automatic. I live in [Town/Village] and my availability is...`,
      adi: `${adiGreeting}, I'd like to enquire about ADI / PDI driving instructor training (Part 1, 2, 3 or Standards Check). I'm based in [Town/Village] and my current stage is...`,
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
      const matchedInst = (instructorParam && instHelpers) ? instHelpers.findById(instructorParam) : null;
      const gearboxLabel = matchedInst
        ? ` (${matchedInst.roleLabel} with ${matchedInst.name})`
        : instructorParam === 'ian'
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
      const isLocal = ['localhost', '127.0.0.1', ''].includes(window.location.hostname);
      if (isLocal && formStatus) {
        e.preventDefault();
        const name = document.getElementById('name').value.trim();
        const instructorLabel = instructorSelect.options[instructorSelect.selectedIndex].text;
        formStatus.textContent = `Local Preview Mode: Thank you, ${name}. Your message for ${instructorLabel} validated cleanly and is ready to post to send-message.php once uploaded to GoDaddy.`;
        formStatus.classList.add('is-visible');
      }

      const selectedInst = instructorSelect ? instructorSelect.value : 'unknown';

      // A. Primary site-wide lead metric
      sendSiteMetric({
        category: 'lead',
        event: 'form_submit',
        instructor: selectedInst,
        page: currentPageName,
        offer_id: (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) ? matchedOffer.id : ''
      });

      // B. Dedicated ADI / PDI Training subset metric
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

      // D. Step 3 of the Special Offer funnel
      if (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) {
        offerHelpers.trackEvent(matchedOffer.id, 'form_submit', selectedInst);
      }

      // E. Step 3 of the Test Readiness Checklist funnel
      if (sourceParam === 'readiness') {
        sendSiteMetric({
          category: 'readiness_funnel',
          event: 'form_submit',
          instructor: typeParam || 'general',
          page: 'contact-us.html',
          skip_page: true
        });
      }
    });
  }
  // ========================================================================
  // 5. Delegated Click Tracking (WhatsApp & Phone Taps via js/instructors.js)
  // ========================================================================
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="https://wa.me/"], a[href^="tel:"]');
    if (!link) return;

    const href = link.getAttribute('href') || '';
    const isWhatsApp = href.startsWith('https://wa.me/');
    const channel = isWhatsApp ? 'whatsapp' : 'phone';

    // Look up instructor ID dynamically from js/instructors.js (works for active & historical numbers)
    let instructor = 'general';
    const matchedInst = instHelpers ? instHelpers.findByPhone(href) : null;
    if (matchedInst) {
      instructor = matchedInst.id;
    } else if (href.includes('447957158379') || href.includes('07957')) {
      instructor = 'ian';
    } else if (href.includes('447450461191') || href.includes('07450')) {
      instructor = 'martin';
    }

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
    if (currentPageName === 'instructor-training.html' && instructor !== 'general') {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: 'adi_training',
        page: currentPageName,
        skip_page: true
      });
    }

    // C. Subset metric if tapped directly on the Test Route Guidance page
    if (currentPageName === 'test-routes.html' && instructor !== 'general') {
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
  // ========================================================================
  function equalizeButtonWidths() {
    const gridGroups = Array.from(document.querySelectorAll('.grid-2, .grid-3')).map((grid) =>
      Array.from(grid.querySelectorAll('.card .btn'))
    );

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

  // ========================================================================
  // 10. Interactive "Show Me, Tell Me" DVSA Exam Trainer (show-me-tell-me.html)
  // ========================================================================
  const smtmGrid = document.getElementById('smtmGrid');
  const smtmQuestions = window.PDS_SMTM_QUESTIONS;

  if (smtmGrid && Array.isArray(smtmQuestions)) {
    const filterButtons = document.querySelectorAll('[data-smtm-filter]');
    const mockPairBtn = document.getElementById('smtmMockPairBtn');
    const resetBtn = document.getElementById('smtmResetBtn');
    const statusLabel = document.getElementById('smtmStatusLabel');
    const confidenceBadge = document.getElementById('smtmConfidenceBadge');

    const STORAGE_KEY = 'pds_smtm_confident';
    let confidentSet = new Set();
    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
      if (Array.isArray(saved)) confidentSet = new Set(saved);
    } catch (e) {}

    let activeFilter = 'all';
    let mockSubset = null;

    function saveConfident() {
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(confidentSet)));
      } catch (e) {}
      if (confidenceBadge) {
        confidenceBadge.textContent = `${confidentSet.size} / ${smtmQuestions.length} Marked Confident`;
      }
    }

    function buildSmtmTipPanel(item) {
      const tipHelpers = window.PDS_TIP_HELPERS;
      const managed = tipHelpers && tipHelpers.getManagedTip
        ? tipHelpers.getManagedTip(item.id)
        : null;

      if (managed && managed.active === false) return '';

      const labelPrefix = item.type === 'tell'
        ? `Tell Me #${item.number}`
        : `Show Me #${item.number}`;
      const heading = (managed && managed.title)
        ? managed.title
        : `${labelPrefix} — Instructor Tip`;
      const bodyRaw = (managed && managed.body) ? managed.body : item.tip;
      if (!bodyRaw) return '';

      const escape = tipHelpers ? tipHelpers.escapeHtml : (s) => String(s || '');
      const bodyHtml = tipHelpers
        ? tipHelpers.formatTipBodyHtml(bodyRaw)
        : `<p>${formatTipParagraphHtml(bodyRaw)}</p>`;
      const votes = tipHelpers ? tipHelpers.getVoteState() : {};
      const currentVote = votes[item.id] || null;
      const counts = tipHelpers ? tipHelpers.getTipVoteCounts(item.id) : { good: 0, bad: 0 };

      return `
        <aside class="instructor-tip-panel smtm-question-tip" data-tip-id="${escape(item.id)}" data-tip-page="show-me-tell-me.html" aria-label="Instructor Tip for ${escape(labelPrefix)}" style="margin-top: 0.85rem;">
          <div class="instructor-tip-card">
            <button type="button" class="instructor-tip-header-btn" aria-expanded="false" aria-controls="smtm-tip-body-${escape(item.id)}">
              <span class="instructor-tip-title-group">
                <img src="images/pds-emblem.webp" alt="" class="instructor-tip-emblem" width="240" height="240" aria-hidden="true">
                <span class="instructor-tip-kicker">Instructor Tip</span>
                <strong class="instructor-tip-heading">${escape(heading)}</strong>
              </span>
              <span class="instructor-tip-toggle-pill" aria-hidden="true">
                <span class="instructor-tip-sign">+</span>
                <span class="instructor-tip-toggle-text">Show Tip</span>
              </span>
            </button>
            <div class="instructor-tip-body" id="smtm-tip-body-${escape(item.id)}" hidden>
              <div class="instructor-tip-copy">${bodyHtml}</div>
              <div class="instructor-tip-feedback" role="group" aria-label="Was this instructor tip helpful?">
                <span class="instructor-tip-prompt">Was this tip helpful?</span>
                <div class="instructor-tip-vote-btns">
                  <button type="button" class="tip-vote-btn" data-tip-vote="good" aria-pressed="${currentVote === 'good' ? 'true' : 'false'}">
                    <span aria-hidden="true">&#128077;</span> Helpful <span class="tip-vote-count" data-count-for="good">${counts.good > 0 ? `(${counts.good})` : ''}</span>
                  </button>
                  <button type="button" class="tip-vote-btn" data-tip-vote="bad" aria-pressed="${currentVote === 'bad' ? 'true' : 'false'}">
                    <span aria-hidden="true">&#128078;</span> Not Helpful <span class="tip-vote-count" data-count-for="bad">${counts.bad > 0 ? `(${counts.bad})` : ''}</span>
                  </button>
                </div>
                <span class="instructor-tip-thanks" aria-live="polite"${(currentVote === 'good' || currentVote === 'bad') ? '' : ' hidden'}>Thanks for your feedback!</span>
              </div>
            </div>
          </div>
        </aside>`;
    }

    function renderSmtmCards() {
      const list = mockSubset
        ? mockSubset
        : smtmQuestions.filter((q) => activeFilter === 'all' || q.type === activeFilter);

      if (statusLabel) {
        if (mockSubset) {
          statusLabel.textContent = 'Test-Day Simulation: 1 random "Tell Me" + 1 random "Show Me" question';
        } else if (activeFilter === 'tell') {
          statusLabel.textContent = 'Showing 14 "Tell Me" questions (asked on the walk to the car or before driving)';
        } else if (activeFilter === 'show') {
          statusLabel.textContent = 'Showing 7 "Show Me" questions (asked while driving)';
        } else {
          statusLabel.textContent = `Showing all ${smtmQuestions.length} official DVSA safety questions`;
        }
      }

      smtmGrid.innerHTML = list.map((item) => {
        const isTell = item.type === 'tell';
        const badgeText = isTell ? `Tell Me #${item.number}` : `Show Me #${item.number}`;
        const isMastered = confidentSet.has(item.id);
        const answerId = `smtm-ans-${item.id}`;

        return `
          <article class="card ${isMastered ? 'card-accent-top smtm-card-mastered' : 'smtm-card-unconfident'}" data-smtm-id="${item.id}">
            <div class="service-card-header">
              <span class="eyebrow">${badgeText}</span>
              <button type="button"
                      class="smtm-master-btn${isMastered ? ' is-mastered' : ''}"
                      data-smtm-master="${item.id}"
                      aria-pressed="${isMastered ? 'true' : 'false'}">
                ${isMastered ? '✓ Confident' : 'Mark Confident'}
              </button>
            </div>
            <h3 style="font-size: 1.12rem; margin-bottom: 0.85rem;">${item.question}</h3>
            <div id="${answerId}" class="smtm-answer-box" hidden>
              <p style="margin: 0;"><strong>Model Answer:</strong> ${item.answer}</p>
              ${buildSmtmTipPanel(item)}
            </div>
            <div class="hero-actions" style="width: 100%;">
              <button type="button"
                      class="btn btn-sm btn-secondary"
                      data-smtm-reveal="${answerId}"
                      aria-expanded="false"
                      aria-controls="${answerId}">
                Reveal Model Answer &darr;
              </button>
            </div>
          </article>`;
      }).join('');
    }

    function syncSmtmVoteBadges() {
      const tipHelpers = window.PDS_TIP_HELPERS;
      if (!tipHelpers) return;
      const votes = tipHelpers.getVoteState();
      smtmGrid.querySelectorAll('.smtm-question-tip').forEach((panel) => {
        const tipId = panel.getAttribute('data-tip-id');
        const currentVote = votes[tipId] || null;
        const counts = tipHelpers.getTipVoteCounts(tipId);
        const goodBtn = panel.querySelector('[data-tip-vote="good"]');
        const badBtn = panel.querySelector('[data-tip-vote="bad"]');
        const goodCount = panel.querySelector('[data-count-for="good"]');
        const badCount = panel.querySelector('[data-count-for="bad"]');
        const thanksEl = panel.querySelector('.instructor-tip-thanks');

        if (goodBtn) goodBtn.setAttribute('aria-pressed', currentVote === 'good' ? 'true' : 'false');
        if (badBtn) badBtn.setAttribute('aria-pressed', currentVote === 'bad' ? 'true' : 'false');
        if (goodCount) goodCount.textContent = counts.good > 0 ? `(${counts.good})` : '';
        if (badCount) badCount.textContent = counts.bad > 0 ? `(${counts.bad})` : '';
        if (thanksEl) thanksEl.hidden = !(currentVote === 'good' || currentVote === 'bad');
      });
    }

    smtmGrid.addEventListener('click', (e) => {
      const revealBtn = e.target.closest('[data-smtm-reveal]');
      if (revealBtn) {
        const target = document.getElementById(revealBtn.getAttribute('data-smtm-reveal'));
        if (!target) return;
        const isOpen = revealBtn.getAttribute('aria-expanded') === 'true';
        target.hidden = isOpen;
        revealBtn.setAttribute('aria-expanded', String(!isOpen));
        revealBtn.innerHTML = isOpen ? 'Reveal Model Answer &darr;' : 'Hide Answer &uarr;';
        return;
      }

      const masterBtn = e.target.closest('[data-smtm-master]');
      if (masterBtn) {
        const qId = masterBtn.getAttribute('data-smtm-master');
        if (confidentSet.has(qId)) {
          confidentSet.delete(qId);
        } else {
          confidentSet.add(qId);
        }
        saveConfident();
        renderSmtmCards();
        return;
      }

      const tipHelpers = window.PDS_TIP_HELPERS;
      if (!tipHelpers) return;

      const tipToggleBtn = e.target.closest('.smtm-question-tip .instructor-tip-header-btn');
      if (tipToggleBtn) {
        const panel = tipToggleBtn.closest('.smtm-question-tip');
        const tipId = panel.getAttribute('data-tip-id');
        const bodyEl = panel.querySelector('.instructor-tip-body');
        const signEl = panel.querySelector('.instructor-tip-sign');
        const labelEl = panel.querySelector('.instructor-tip-toggle-text');
        const willOpen = bodyEl.hidden;

        bodyEl.hidden = !willOpen;
        tipToggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        signEl.textContent = willOpen ? '−' : '+';
        labelEl.textContent = willOpen ? 'Hide Tip' : 'Show Tip';

        if (willOpen) {
          let openedSet = [];
          try {
            openedSet = JSON.parse(sessionStorage.getItem('pds_tip_opened_session_v1') || '[]');
          } catch (err) {}
          if (!openedSet.includes(tipId)) {
            openedSet.push(tipId);
            try {
              sessionStorage.setItem('pds_tip_opened_session_v1', JSON.stringify(openedSet));
            } catch (err) {}
            tipHelpers.sendTipBeacon({
              category: 'instructor_tip',
              event: 'open',
              scope: 'show-me-tell-me',
              tip_id: tipId,
              page: 'show-me-tell-me.html'
            });
          }
        }
        return;
      }

      const voteBtn = e.target.closest('.smtm-question-tip [data-tip-vote]');
      if (voteBtn) {
        const panel = voteBtn.closest('.smtm-question-tip');
        const tipId = panel.getAttribute('data-tip-id');
        const clickedVote = voteBtn.getAttribute('data-tip-vote');
        const state = tipHelpers.getVoteState();
        const prevVote = state[tipId] || 'neutral';
        let nextVote = clickedVote;

        if (prevVote === clickedVote) {
          nextVote = 'neutral';
          delete state[tipId];
        } else {
          state[tipId] = nextVote;
        }

        tipHelpers.setVoteState(state);
        tipHelpers.sendTipBeacon({
          category: 'instructor_tip',
          event: nextVote === 'neutral' ? 'unvote' : 'vote',
          scope: 'show-me-tell-me',
          tip_id: tipId,
          page: 'show-me-tell-me.html',
          rating: nextVote,
          prev: prevVote
        });

        syncSmtmVoteBadges();
      }
    });

    window.addEventListener('pds:managed-tips-updated', renderSmtmCards);
    window.addEventListener('pds:votes-updated', syncSmtmVoteBadges);

    filterButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        mockSubset = null;
        if (resetBtn) resetBtn.hidden = true;
        activeFilter = btn.getAttribute('data-smtm-filter') || 'all';

        filterButtons.forEach((b) => {
          const isMatch = b === btn;
          b.classList.toggle('is-active', isMatch);
          b.classList.toggle('btn-sage', isMatch);
          b.classList.toggle('btn-secondary', !isMatch);
          b.setAttribute('aria-pressed', String(isMatch));
        });
        renderSmtmCards();
      });
    });

    if (mockPairBtn) {
      mockPairBtn.addEventListener('click', () => {
        const tellPool = smtmQuestions.filter((q) => q.type === 'tell');
        const showPool = smtmQuestions.filter((q) => q.type === 'show');
        const randomTell = tellPool[Math.floor(Math.random() * tellPool.length)];
        const randomShow = showPool[Math.floor(Math.random() * showPool.length)];
        mockSubset = [randomTell, randomShow];

        filterButtons.forEach((b) => {
          b.classList.remove('is-active', 'btn-sage');
          b.classList.add('btn-secondary');
          b.setAttribute('aria-pressed', 'false');
        });
        if (resetBtn) resetBtn.hidden = false;
        renderSmtmCards();
      });
    }

    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        mockSubset = null;
        activeFilter = 'all';
        resetBtn.hidden = true;
        filterButtons.forEach((b) => {
          const isAll = b.getAttribute('data-smtm-filter') === 'all';
          b.classList.toggle('is-active', isAll);
          b.classList.toggle('btn-sage', isAll);
          b.classList.toggle('btn-secondary', !isAll);
          b.setAttribute('aria-pressed', String(isAll));
        });
        renderSmtmCards();
      });
    }

    filterButtons.forEach((b) => {
      if (b.getAttribute('data-smtm-filter') === 'all') {
        b.classList.remove('btn-secondary');
        b.classList.add('btn-sage');
      }
    });
    saveConfident();
    renderSmtmCards();
  }

  // ========================================================================
  // 11. Interactive 6-Point Test Readiness Checklist (test-readiness.html)
  // ========================================================================
  const readinessRoot = document.getElementById('readinessChecklist');

  if (readinessRoot) {
    const checkboxes = Array.from(readinessRoot.querySelectorAll('.readiness-checkbox'));
    const tierBadge = document.getElementById('readinessTierBadge');
    const verdictTitle = document.getElementById('readinessVerdictTitle');
    const verdictCopy = document.getElementById('readinessVerdictCopy');
    const actionsBox = document.getElementById('readinessActions');
    const resetBtn = document.getElementById('readinessResetBtn');
    const STORAGE_KEY = 'pds_readiness_checked';
    const ENGAGED_KEY = 'pds_readiness_funnel_engaged';

    let currentTier = 'none';

    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
      if (Array.isArray(saved)) {
        checkboxes.forEach((cb) => {
          if (saved.includes(cb.value)) cb.checked = true;
        });
      }
    } catch (e) {}

    function recordReadinessStep1(tierName) {
      try {
        if (sessionStorage.getItem(ENGAGED_KEY)) return;
        sessionStorage.setItem(ENGAGED_KEY, '1');
      } catch (e) {}

      sendSiteMetric({
        category: 'readiness_funnel',
        event: 'checklist_engaged',
        instructor: tierName,
        page: 'test-readiness.html',
        skip_page: true
      });
    }

    function updateReadinessUI(isUserInteraction) {
      const checkedValues = checkboxes.filter((cb) => cb.checked).map((cb) => cb.value);
      const count = checkedValues.length;

      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(checkedValues));
      } catch (e) {}

      checkboxes.forEach((cb) => {
        const card = cb.closest('.readiness-item');
        if (card) card.classList.toggle('is-checked', cb.checked);
      });

      if (resetBtn) resetBtn.hidden = count === 0;
      if (tierBadge) tierBadge.textContent = `${count} of ${checkboxes.length} Checkpoints Met`;

      if (count === 0) {
        currentTier = 'none';
        if (verdictTitle) verdictTitle.textContent = 'Tick Your Current Strengths Above';
        if (verdictCopy) verdictCopy.textContent = 'Select each statement above that applies to your recent drives to see where you stand and which preparation step will give you the biggest boost before test day.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="test-routes.html" class="btn btn-sage">Explore Test Route Guidance &rarr;</a>
            <a href="show-me-tell-me.html" class="btn btn-secondary">Practise &ldquo;Show Me, Tell Me&rdquo; &rarr;</a>
          `;
        }
      } else if (count <= 3) {
        currentTier = 'building';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Keep Building Consistency Before Booking';
        if (verdictCopy) verdictCopy.textContent = 'You have solid foundations in place, but booking a test before all 6 skills feel automatic risks unnecessary test-day stress. Focus on structured lessons and polish your vehicle safety checks first.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="building">Book an Assessment Lesson &rarr;</a>
            <a href="show-me-tell-me.html" class="btn btn-secondary">Practise &ldquo;Show Me, Tell Me&rdquo; &rarr;</a>
          `;
        }
      } else if (count <= 5) {
        currentTier = 'almost_ready';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Almost Ready — Time for a Full Mock Test';
        if (verdictCopy) verdictCopy.textContent = 'You are close to test standard! A full 40-minute mock test around Peebles or Galashiels will highlight any remaining habits under realistic examiner conditions.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?type=mock&source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="almost_ready">Book a Mock Driving Test &rarr;</a>
            <a href="test-routes.html" class="btn btn-sage">Review Peebles &amp; Galashiels Routes &rarr;</a>
          `;
        }
      } else {
        currentTier = 'test_ready';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Test-Ready! Plan Your Practical Test Day';
        if (verdictCopy) verdictCopy.textContent = 'You have ticked all 6 DVSA readiness standards. Keep your driving sharp with a final pre-test warm-up or arrange Test Day Car Hire with your instructor.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?type=testhire&source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="test_ready">Enquire About Test Day Car Hire &rarr;</a>
            <a href="services.html" class="btn btn-secondary">View Test Day Packages &rarr;</a>
          `;
        }
      }
    }

    if (actionsBox) {
      actionsBox.addEventListener('click', (e) => {
        const ctaBtn = e.target.closest('[data-readiness-cta]');
        if (!ctaBtn) return;

        sendSiteMetric({
          category: 'readiness_funnel',
          event: 'cta_click',
          instructor: ctaBtn.getAttribute('data-readiness-cta') || currentTier,
          page: 'test-readiness.html',
          skip_page: true
        });
      });
    }

    checkboxes.forEach((cb) => cb.addEventListener('change', () => updateReadinessUI(true)));

    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        checkboxes.forEach((cb) => { cb.checked = false; });
        updateReadinessUI(false);
      });
    }

    updateReadinessUI(false);
  }

  // ========================================================================
  // 12. Interactive Instructor Tip Panel & Good / Neutral / Bad Tracking
  // ========================================================================
  const tipPanel = document.getElementById('instructor-tip-panel');

  if (tipPanel) {
    const tipDetails = tipPanel.querySelector('.instructor-tip-details');
    const toggleLabel = tipPanel.querySelector('.instructor-tip-toggle-label');
    const voteButtons = Array.from(tipPanel.querySelectorAll('[data-tip-vote]'));
    const thanksEl = tipPanel.querySelector('.instructor-tip-thanks');
    const tipPage = tipPanel.getAttribute('data-tip-page') || currentPageName;

    const OPEN_STORAGE_KEY = `pds_tip_opened_${tipPage}`;
    const VOTE_STORAGE_KEY = `pds_tip_vote_${tipPage}`;

    let currentVote = '';
    try {
      currentVote = sessionStorage.getItem(VOTE_STORAGE_KEY) || '';
    } catch (e) {}

    function syncVoteButtons(rating) {
      voteButtons.forEach((btn) => {
        const isMatch = btn.getAttribute('data-tip-vote') === rating;
        btn.classList.toggle('is-selected', isMatch);
        btn.setAttribute('aria-pressed', String(isMatch));
      });
      if (thanksEl && rating) {
        thanksEl.hidden = false;
      }
    }

    if (currentVote === 'good' || currentVote === 'bad') {
      syncVoteButtons(currentVote);
    }

    if (tipDetails) {
      tipDetails.addEventListener('toggle', () => {
        if (toggleLabel) {
          toggleLabel.textContent = tipDetails.open ? 'Hide tip' : 'Tap to read';
        }

        if (tipDetails.open) {
          let alreadyOpened = false;
          try {
            alreadyOpened = sessionStorage.getItem(OPEN_STORAGE_KEY) === '1';
            if (!alreadyOpened) {
              sessionStorage.setItem(OPEN_STORAGE_KEY, '1');
            }
          } catch (e) {}

          if (!alreadyOpened) {
            sendSiteMetric({
              category: 'instructor_tip',
              event: 'open',
              page: tipPage,
              skip_page: true
            });
          }
        }
      });
    }

    voteButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const chosenRating = btn.getAttribute('data-tip-vote');
        if (!chosenRating || chosenRating === currentVote) return;

        const prevRating = currentVote || 'neutral';
        currentVote = chosenRating;
        try {
          sessionStorage.setItem(VOTE_STORAGE_KEY, currentVote);
        } catch (e) {}

        syncVoteButtons(currentVote);

        sendSiteMetric({
          category: 'instructor_tip',
          event: 'vote',
          rating: currentVote,
          prev: prevRating,
          page: tipPage,
          skip_page: true
        });
      });
    });
  }

// everything must be written above this line to avoid errors in the console when the DOM is not fully loaded yet
});

