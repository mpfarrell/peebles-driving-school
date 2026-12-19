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
//  10. [Devolved to js/show-me-tell-me.js] "Show Me, Tell Me" trainer rendering,
//      sticky 1x2/3x7 controls, confidence state & smtm_funnel telemetry
//      (contact-us.html form/tap attribution remains in Sections 4 & 5)
//  11. Interactive 6-Point Test Readiness Checklist (test-readiness.html)
//  12. Useful Links & Guides Click Tracking (resources.html)
//  13. Practical Test Day Guide Telemetry (test-day.html)
//  14. Practice Makes Perfect Book Spotlight Click Tracking (index.html & ian.html)
// ==========================================================================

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
          : `Recommended: Automatic Driving Lessons with ${leadInst.name}`;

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

        // capture metrics for this action for engagement tracking
        sendSiteMetric({
          category: 'transmission_selector',
          event: 'choice_select',
          choice: key || 'unknown',
          instructor: key === 'manual' ? 'ian' : 'martin',
          page: currentPageName,
          skip_page: true
        });
        resultBox.innerHTML = `
          <h3>${rec.title}</h3>
          <p>${rec.copy}</p>
          <div class="hero-actions">
            ${buttonsHTML}
          </div>
        `;
        resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        // delegated listeners for CTA events following transmission selection
        resultBox.addEventListener('click', (e) => {
          const ctaLink = e.target.closest('a.btn');
          if (!ctaLink) return;
          const selectedBtn = selectorRoot.querySelector('.selector-choice.is-selected');
          const choiceKey = selectedBtn ? (selectedBtn.getAttribute('data-choice') || 'unknown') : 'unknown';
          sendSiteMetric({
            category: 'transmission_selector',
            event: 'cta_click',
            choice: choiceKey,
            instructor: choiceKey === 'manual' ? 'ian' : 'martin',
            page: currentPageName,
            skip_page: true
          });
        });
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
      adi: `${adiGreeting}, I'd like to enquire about ADI / PDI driving instructor coaching (Part 3 or Standards Check). I'm based in [Town/Village] and my current stage is...`,
      assessment: `Hi, I'd like to book an assessment lesson to check my driving standard and next steps. Preferred gearbox (Manual / Automatic): `,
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
      }).catch(() => { });
    }
  }

  window.PDS_TRACK_METRIC = sendSiteMetric;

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

      const selectedInst = (instructorSelect && instructorSelect.value) ? instructorSelect.value : 'unknown';
      const hasActiveOffer = Boolean(matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer));

      let storedCtx = null;
      try {
        const rawCtx = sessionStorage.getItem('pds_funnel_context');
        if (rawCtx) storedCtx = JSON.parse(rawCtx);
      } catch (err) { }
      const storedExtra = (storedCtx && storedCtx.extra && typeof storedCtx.extra === 'object') ? storedCtx.extra : {};

      const serviceKey = urlParams.get('service') || storedExtra.service || '';
      const rawKind = (urlParams.get('topic') || urlParams.get('funnel') || '').toLowerCase();
      const isTransmissionSelectorSubmit =
        ['manual', 'automatic', 'switch'].includes(typeParam || '') ||
        (storedCtx && storedCtx.category === 'transmission_selector');
      const isServicesSubmit =
        Boolean(serviceKey) ||
        (storedCtx && storedCtx.category === 'services_funnel');
      const isMockSubmit =
        typeParam === 'mock' ||
        ['mock-test', 'mock_funnel', 'mock'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'mock_funnel');
      const isReadinessSubmit =
        sourceParam === 'readiness' ||
        ['test-readiness', 'readiness_funnel', 'readiness'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'readiness_funnel');
      const isTestDaySubmit =
        sourceParam === 'test-day' ||
        ['test-day', 'test_day_funnel', 'test_day'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'test_day_funnel');
      const isSmtmSubmit =
        sourceParam === 'smtm' ||
        ['smtm', 'smtm_funnel'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'smtm_funnel');
      const isAdiSubmit =
        typeParam === 'adi' ||
        ['adi-coaching', 'adi_coaching', 'adi'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'adi_coaching');
      const isResourcesSubmit =
        (sourceParam && ['resources', 'test-routes', 'book'].includes(sourceParam)) ||
        ['resources', 'resources_funnel'].includes(rawKind) ||
        (storedCtx && storedCtx.category === 'resources_funnel');

      const handledByFunnel =
        hasActiveOffer ||
        isTransmissionSelectorSubmit ||
        isServicesSubmit ||
        isMockSubmit ||
        isReadinessSubmit ||
        isTestDaySubmit ||
        isSmtmSubmit ||
        isAdiSubmit ||
        isResourcesSubmit;

      // A. Primary site-wide lead metric only when not attributed to an active offer or funnel
      if (!handledByFunnel) {
        sendSiteMetric({
          category: 'lead',
          event: 'form_submit',
          instructor: selectedInst,
          page: currentPageName,
          offer_id: ''
        });
      }

      // B. Dedicated ADI / PDI Coaching funnel
      if (isAdiSubmit) {
        sendSiteMetric({
          category: 'adi_coaching',
          event: 'form_submit',
          step: 'contact_form',
          instructor: selectedInst !== 'unknown' ? selectedInst : 'ian',
          source_page: (storedCtx && storedCtx.sourcePage) || 'instructor-coaching.html',
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // C. Mock Test funnel
      if (isMockSubmit) {
        const mockCentre = (centreParam || storedExtra.centre || 'general').toLowerCase();
        const validCentre = ['peebles', 'galashiels', 'general'].includes(mockCentre) ? mockCentre : 'general';
        sendSiteMetric({
          category: 'mock_funnel',
          event: 'form_submit',
          centre: validCentre,
          instructor: selectedInst || 'general',
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // D. Special Offer funnel
      if (hasActiveOffer) {
        offerHelpers.trackEvent(matchedOffer.id, 'form_submit', selectedInst);
      }

      // E. Test Readiness Checklist funnel
      if (isReadinessSubmit) {
        const readinessType = typeParam || storedExtra.type || 'general';
        const readinessTier = urlParams.get('tier') || storedExtra.tier || readinessType;
        sendSiteMetric({
          category: 'readiness_funnel',
          event: 'form_submit',
          tier: readinessTier,
          type: readinessType,
          instructor: selectedInst,
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // F. Practical Test Day Guide funnel
      if (isTestDaySubmit) {
        sendSiteMetric({
          category: 'test_day_funnel',
          event: 'form_submit',
          type: typeParam || storedExtra.type || 'mock',
          stage: urlParams.get('stage') || storedExtra.stage || '',
          instructor: selectedInst,
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // G. Resources / Guides / Book funnel
      if (isResourcesSubmit) {
        const resTarget = urlParams.get('target') || storedExtra.target || sourceParam || 'unknown';
        sendSiteMetric({
          category: 'resources_funnel',
          event: 'form_submit',
          target: resTarget,
          source_page: (storedCtx && storedCtx.sourcePage) || sourceParam || 'resources.html',
          instructor: selectedInst,
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // H. Transmission Selector funnel
      if (isTransmissionSelectorSubmit) {
        const selectorChoice = storedExtra.choice || (typeParam === 'switch' ? 'unsure' : (typeParam || 'unknown'));
        sendSiteMetric({
          category: 'transmission_selector',
          event: 'form_submit',
          choice: selectorChoice,
          instructor: selectedInst,
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // I. Services funnel (?service=...)
      if (isServicesSubmit) {
        sendSiteMetric({
          category: 'services_funnel',
          event: 'form_submit',
          service: serviceKey || 'general',
          step: 'contact_form',
          instructor: selectedInst,
          source_page: (storedCtx && storedCtx.sourcePage) || urlParams.get('source_page') || 'services.html',
          page: 'contact-us.html',
          skip_page: true
        });
      }

      // J. Show Me, Tell Me funnel
      if (isSmtmSubmit) {
        const smtmChoice = urlParams.get('choice') || storedExtra.choice || 'general';
        sendSiteMetric({
          category: 'smtm_funnel',
          event: 'form_submit',
          choice: smtmChoice,
          instructor: selectedInst,
          page: 'contact-us.html',
          skip_page: true
        });
      }
    });
  }

  // ========================================================================
  // 5. Delegated Click Tracking (WhatsApp & Phone Taps via js/instructors.js)
  // ========================================================================
  function readStoredFunnelContext() {
    if (currentPageName !== 'contact-us.html') return null;
    try {
      const raw = sessionStorage.getItem('pds_funnel_context');
      if (!raw) return null;
      const parsed = JSON.parse(raw);
      return (parsed && typeof parsed === 'object') ? parsed : null;
    } catch (err) {
      return null;
    }
  }

  function oncePerClickTarget(guardKey) {
    if (!guardKey) return true;
    try {
      if (sessionStorage.getItem(guardKey) === '1') return false;
      sessionStorage.setItem(guardKey, '1');
    } catch (err) { }
    return true;
  }

  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[href^="https://wa.me/"], a[href^="tel:"]');
    if (!link) return;

    const href = link.getAttribute('href') || '';
    const isWhatsApp = href.startsWith('https://wa.me/');
    const channel = isWhatsApp ? 'whatsapp' : 'phone';

    // Target instructor represented by the clicked link itself
    let linkInstructor = 'general';
    const matchedInst = instHelpers ? instHelpers.findByPhone(href) : null;
    if (matchedInst) {
      linkInstructor = matchedInst.id;
    } else if (href.includes('447957158379') || href.includes('07957')) {
      linkInstructor = 'ian';
    } else if (href.includes('447450461191') || href.includes('07450')) {
      linkInstructor = 'martin';
    }

    const storedCtx = readStoredFunnelContext();
    const storedExtra = (storedCtx && storedCtx.extra && typeof storedCtx.extra === 'object') ? storedCtx.extra : {};
    const selectedFormInst = (instructorSelect && instructorSelect.value) ? instructorSelect.value : '';

    // Instructor to report: prefer specific link target, else form selection, URL param, or stored default
    const resolvedInstructor = (linkInstructor !== 'general')
      ? linkInstructor
      : (selectedFormInst || instructorParam || (storedCtx && storedCtx.defaultInstructor) || 'general');

    // Guard key includes linkInstructor so switching from WhatsApp Ian to WhatsApp Martin still records both
    const targetGuardPart = (linkInstructor !== 'general') ? linkInstructor : resolvedInstructor;

    // Resolve active offer ID from URL (?offer=...) or stored contact-us funnel context
    let activeOfferId = '';
    if (matchedOffer && offerHelpers && offerHelpers.isLive(matchedOffer)) {
      activeOfferId = matchedOffer.id;
    } else if (offerParam) {
      activeOfferId = offerParam;
    } else if (storedCtx && storedCtx.category === 'offer' && storedExtra.offer_id) {
      activeOfferId = storedExtra.offer_id;
    }

    let funnelHandled = false;

    if (currentPageName === 'contact-us.html') {
      // 1. Offer contact click
      if (activeOfferId) {
        funnelHandled = true;
        if (offerHelpers && typeof offerHelpers.trackEvent === 'function') {
          offerHelpers.trackEvent(activeOfferId, channel, resolvedInstructor);
        } else {
          const offerGuard = `pds_click_offer_${activeOfferId}_${channel}_${targetGuardPart}`;
          if (oncePerClickTarget(offerGuard)) {
            sendSiteMetric({
              category: 'offer',
              event: channel,
              offer_id: activeOfferId,
              instructor: resolvedInstructor,
              page: 'contact-us.html',
              skip_page: true
            });
          }
        }
      }

      // 2. Services funnel (?service=...)
      const serviceKey = urlParams.get('service') || storedExtra.service || '';
      if (serviceKey || (storedCtx && storedCtx.category === 'services_funnel')) {
        funnelHandled = true;
        const guard = `pds_click_services_${serviceKey || 'general'}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'services_funnel',
            event: channel,
            service: serviceKey || 'general',
            instructor: resolvedInstructor,
            source_page: (storedCtx && storedCtx.sourcePage) || urlParams.get('source_page') || 'services.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 3. ADI Coaching funnel
      const rawKind = (urlParams.get('topic') || urlParams.get('funnel') || '').toLowerCase();
      if (typeParam === 'adi' || rawKind === 'adi-coaching' || rawKind === 'adi_coaching' || (storedCtx && storedCtx.category === 'adi_coaching')) {
        funnelHandled = true;
        const guard = `pds_click_adi_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'adi_coaching',
            event: channel,
            instructor: resolvedInstructor !== 'general' ? resolvedInstructor : 'ian',
            source_page: (storedCtx && storedCtx.sourcePage) || 'instructor-coaching.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 4. Test Day funnel
      if (sourceParam === 'test-day' || rawKind === 'test-day' || rawKind === 'test_day_funnel' || (storedCtx && storedCtx.category === 'test_day_funnel')) {
        funnelHandled = true;
        const tdType = typeParam || storedExtra.type || 'mock';
        const guard = `pds_click_test_day_${tdType}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'test_day_funnel',
            event: channel,
            type: tdType,
            stage: storedExtra.stage || urlParams.get('stage') || '',
            instructor: resolvedInstructor,
            source_page: (storedCtx && storedCtx.sourcePage) || 'test-day.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 5. Readiness funnel
      if (sourceParam === 'readiness' || rawKind === 'test-readiness' || rawKind === 'readiness_funnel' || (storedCtx && storedCtx.category === 'readiness_funnel')) {
        funnelHandled = true;
        const readinessType = typeParam || storedExtra.type || 'general';
        const readinessTier = urlParams.get('tier') || storedExtra.tier || readinessType;
        const guard = `pds_click_readiness_${readinessTier}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'readiness_funnel',
            event: channel,
            tier: readinessTier,
            type: readinessType,
            instructor: resolvedInstructor,
            source_page: (storedCtx && storedCtx.sourcePage) || 'test-readiness.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 6. Mock test funnel
      if (typeParam === 'mock' || rawKind === 'mock-test' || rawKind === 'mock_funnel' || rawKind === 'mock' || (storedCtx && storedCtx.category === 'mock_funnel')) {
        funnelHandled = true;
        const rawCentre = (centreParam || storedExtra.centre || 'general').toLowerCase();
        const mockCentre = (rawCentre === 'peebles' || rawCentre === 'galashiels') ? rawCentre : 'general';
        const guard = `pds_click_mock_${mockCentre}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'mock_funnel',
            event: channel,
            centre: mockCentre,
            instructor: resolvedInstructor,
            source_page: (storedCtx && storedCtx.sourcePage) || 'test-routes.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 7. SMTM funnel
      if (rawKind === 'smtm' || rawKind === 'smtm_funnel' || (storedCtx && storedCtx.category === 'smtm_funnel')) {
        funnelHandled = true;
        const smtmChoice = urlParams.get('choice') || storedExtra.choice || 'general';
        const guard = `pds_click_smtm_${smtmChoice}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'smtm_funnel',
            event: channel,
            choice: smtmChoice,
            instructor: resolvedInstructor,
            source_page: (storedCtx && storedCtx.sourcePage) || 'show-me-tell-me.html',
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 8. Resources funnel
      if (
        (sourceParam && ['resources', 'smtm', 'test-routes', 'book'].includes(sourceParam)) ||
        rawKind === 'resources' ||
        rawKind === 'resources_funnel' ||
        (storedCtx && storedCtx.category === 'resources_funnel')
      ) {
        funnelHandled = true;
        const resTarget = urlParams.get('target') || storedExtra.target || sourceParam || 'unknown';
        const guard = `pds_click_resources_${resTarget}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'resources_funnel',
            event: channel,
            target: resTarget,
            source_page: (storedCtx && storedCtx.sourcePage) || sourceParam || 'resources.html',
            instructor: resolvedInstructor,
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }

      // 9. Transmission Selector funnel (manual, automatic, switch)
      if (
        (typeParam && ['manual', 'automatic', 'switch'].includes(typeParam)) ||
        (storedCtx && storedCtx.category === 'transmission_selector')
      ) {
        funnelHandled = true;
        const tsChoice = storedExtra.choice || (typeParam === 'switch' ? 'unsure' : (typeParam || 'unknown'));
        const guard = `pds_click_ts_${tsChoice}_${channel}_${targetGuardPart}`;
        if (oncePerClickTarget(guard)) {
          sendSiteMetric({
            category: 'transmission_selector',
            event: channel,
            choice: tsChoice,
            instructor: resolvedInstructor,
            page: 'contact-us.html',
            skip_page: true
          });
        }
      }
    }

    // Standard lead tracking (keyed by targetGuardPart so Ian vs Martin clicks both count)
    const sessionKey = `pds_lead_${channel}_${targetGuardPart}_${currentPageName}`;
    if (!oncePerClickTarget(sessionKey)) return;

    // A. Primary instructor & page lead metric when not handled by a contact-us funnel
    if (!funnelHandled) {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: resolvedInstructor,
        page: currentPageName
      });
    }

    // B. Subset metric if tapped directly on the ADI Training page
    if (currentPageName === 'instructor-coaching.html' && resolvedInstructor !== 'general') {
      sendSiteMetric({
        category: 'lead',
        event: channel,
        instructor: 'adi_training',
        page: currentPageName,
        skip_page: true
      });
    }

    // C. Subset metric if tapped directly on the Test Route Guidance page
    if (currentPageName === 'test-routes.html' && resolvedInstructor !== 'general') {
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
    const customToggle = e.target.closest('[data-offer-expand]');
    if (customToggle && offerHelpers && typeof offerHelpers.trackEvent === 'function') {
      const offerId = customToggle.getAttribute('data-offer-id') || offerParam || '';
      if (offerId) {
        offerHelpers.trackEvent(offerId, 'read_more');
      }
    }

    document.querySelectorAll('.promo-rules[open]').forEach((details) => {
      if (!details.contains(e.target)) {
        details.removeAttribute('open');
      }
    });
  });

  // ========================================================================
  // 7. Test Route Spotlight Gated Funnel (test-routes.html)
  // ========================================================================
  function setSpotlightActionLocked(actionBox, locked) {
    if (!actionBox) return;
    actionBox.hidden = false;
    actionBox.classList.toggle('is-locked', locked);
    actionBox.querySelectorAll('a.btn, button.btn').forEach((el) => {
      el.setAttribute('aria-disabled', locked ? 'true' : 'false');
      if (locked) {
        el.setAttribute('tabindex', '-1');
      } else {
        el.removeAttribute('tabindex');
      }
    });
  }

  const spotlightDetails = document.querySelectorAll('.spotlight-details[data-spotlight-centre]');
  if (spotlightDetails.length > 0) {
    const openedSpotlights = new Set();

    spotlightDetails.forEach((detailsEl) => {
      const centre = detailsEl.getAttribute('data-spotlight-centre') || 'general';
      const card = detailsEl.closest('[data-spotlight-card]');
      const actionBox = card ? card.querySelector('.spotlight-action') : null;

      // Start with centre CTA peek-locked until guidance accordion is expanded
      setSpotlightActionLocked(actionBox, !detailsEl.open);

      detailsEl.addEventListener('toggle', () => {
        if (detailsEl.open) {
          setSpotlightActionLocked(actionBox, false);

          if (!openedSpotlights.has(centre)) {
            openedSpotlights.add(centre);
            sendSiteMetric({
              category: 'mock_funnel',
              event: 'spotlight_open',
              centre,
              instructor: centre,
              page: 'test-routes.html',
              skip_page: true
            });
          }
        } else {
          setSpotlightActionLocked(actionBox, true);
        }
      });
    });
  }

  document.querySelectorAll('[data-mock-cta]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      const actionBox = btn.closest('.spotlight-action');
      const isLocked = (actionBox && actionBox.classList.contains('is-locked'))
        || btn.getAttribute('aria-disabled') === 'true';

      if (isLocked) {
        e.preventDefault();
        e.stopPropagation();
        return;
      }

      const centre = btn.getAttribute('data-mock-cta') || 'general';
      sendSiteMetric({
        category: 'mock_funnel',
        event: 'cta_click',
        centre,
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

/*  // ========================================================================
  // 10. Interactive "Show Me, Tell Me" DVSA Exam Trainer (show-me-tell-me.html)
  // ========================================================================
  const smtmGrid = document.getElementById('smtmGrid');
  const smtmQuestions = window.PDS_SMTM_QUESTIONS;

  if (smtmGrid && Array.isArray(smtmQuestions)) {
    const modeSimBtn = document.getElementById('smtmModeSimBtn');
    const modeAllBtn = document.getElementById('smtmModeAllBtn');
    const filterGroup = document.getElementById('smtmFilterGroup');
    const filterButtons = document.querySelectorAll('[data-smtm-filter]');
    const mockPairBtn = document.getElementById('smtmMockPairBtn');
    const resetConfidenceBtn = document.getElementById('smtmResetConfidenceBtn');
    const confidenceBadge = document.getElementById('smtmConfidenceBadge');
    const progressFill = document.getElementById('smtmProgressFill');
    const progressTrack = document.querySelector('.smtm-progress-track');
    const tellChipsEl = document.getElementById('smtmTellChips');
    const showChipsEl = document.getElementById('smtmShowChips');

    const STORAGE_KEY = 'pds_smtm_confident';
    let confidentSet = new Set();
    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '[]');
      if (Array.isArray(saved)) confidentSet = new Set(saved);
    } catch (e) { }

    function pickRandomPair() {
      const tellPool = smtmQuestions.filter((q) => q.type === 'tell');
      const showPool = smtmQuestions.filter((q) => q.type === 'show');
      const randomTell = tellPool[Math.floor(Math.random() * tellPool.length)];
      const randomShow = showPool[Math.floor(Math.random() * showPool.length)];
      return [randomTell, randomShow].filter(Boolean);
    }

    let viewMode = 'sim'; // Default to test-day simulation on load
    let activeFilter = 'all';
    let mockSubset = pickRandomPair();

    const trackMetric = window.PDS_TRACK_METRIC;
    function emitSmtmEvent(eventName, choiceVal) {
      if (typeof trackMetric !== 'function') return;
      trackMetric({
        category: 'smtm_funnel',
        event: eventName,
        choice: choiceVal || 'general',
        instructor: 'general',
        page: 'show-me-tell-me.html',
        skip_page: true
      });
    }

    function renderConfidenceSidebar() {
      const total = smtmQuestions.length;
      const count = confidentSet.size;
      const pct = total > 0 ? Math.round((count / total) * 100) : 0;

      if (confidenceBadge) confidenceBadge.textContent = `${count} / ${total} Confident (${pct}%)`;
      if (progressFill) progressFill.style.width = `${pct}%`;
      if (progressTrack) progressTrack.setAttribute('aria-valuenow', String(pct));

      const renderChips = (type) => smtmQuestions
        .filter((q) => q.type === type)
        .map((q) => {
          const isConf = confidentSet.has(q.id);
          return `<button type="button" class="smtm-chip${isConf ? ' is-confident' : ''}" data-smtm-jump="${q.id}" title="${q.question}">${q.number}</button>`;
        }).join('');

      if (tellChipsEl) tellChipsEl.innerHTML = renderChips('tell');
      if (showChipsEl) showChipsEl.innerHTML = renderChips('show');

      window.dispatchEvent(new CustomEvent('pds:smtm-confidence-changed', {
        detail: { count, total, pct }
      }));
    }

    function saveConfident() {
      try {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(confidentSet)));
      } catch (e) { }
      renderConfidenceSidebar();
    }

    function syncModeButtons() {
      const isSim = viewMode === 'sim';
      if (modeSimBtn) {
        modeSimBtn.className = `btn btn-sm ${isSim ? 'btn-sage is-active' : 'btn-secondary'}`;
        modeSimBtn.setAttribute('aria-pressed', String(isSim));
      }
      if (modeAllBtn) {
        modeAllBtn.className = `btn btn-sm ${!isSim ? 'btn-sage is-active' : 'btn-secondary'}`;
        modeAllBtn.setAttribute('aria-pressed', String(!isSim));
      }
      if (mockPairBtn) mockPairBtn.hidden = !isSim;
      if (filterGroup) filterGroup.hidden = isSim;
    }

    function buildSmtmTipPanel(item) {
      const tipHelpers = window.PDS_TIP_HELPERS;
      if (!tipHelpers || !tipHelpers.renderTipCardHtml) return '';
      const managed = tipHelpers.getManagedTip ? tipHelpers.getManagedTip(item.id) : null;
      if (managed && managed.active === false) return '';
      const labelPrefix = item.type === 'tell' ? `Tell Me #${item.number}` : `Show Me #${item.number}`;
      const bodyRaw = (managed && managed.body) ? managed.body : item.tip;
      if (!bodyRaw) return '';
      return tipHelpers.renderTipCardHtml({
        id: item.id,
        heading: (managed && managed.title) ? managed.title : `${labelPrefix} — Instructor Tip`,
        body: bodyRaw,
        page: 'show-me-tell-me.html',
        scope: 'show-me-tell-me',
        extraClass: 'smtm-question-tip',
        bodyIdPrefix: 'smtm-tip-body-',
        ariaLabel: `Instructor Tip for ${labelPrefix}`
      });
    }

    function renderSmtmCards() {
      syncModeButtons();
      const list = viewMode === 'sim'
        ? (mockSubset || pickRandomPair())
        : smtmQuestions.filter((q) => activeFilter === 'all' || q.type === activeFilter);

      smtmGrid.innerHTML = list.map((item) => {
        const badgeText = item.type === 'tell' ? `Tell Me #${item.number}` : `Show Me #${item.number}`;
        const isMastered = confidentSet.has(item.id);
        const answerId = `smtm-ans-${item.id}`;
        return `
          <article id="smtm-card-${item.id}" class="card ${isMastered ? 'card-accent-top smtm-card-mastered' : 'smtm-card-unconfident'}" data-smtm-id="${item.id}">
            <div class="service-card-header">
              <span class="eyebrow">${badgeText}</span>
              <button type="button"
                      class="smtm-master-btn${isMastered ? ' is-mastered' : ''}"
                      data-smtm-master="${item.id}"
                      aria-pressed="${isMastered ? 'true' : 'false'}">
                ${isMastered ? '✓ Confident' : 'Mark Confident'}
              </button>
            </div>
            <h3 style="font-size: 1.1rem; margin-bottom: 0.8rem;">${item.question}</h3>
            <div id="${answerId}" class="smtm-answer-box" hidden>
              <p style="margin: 0;"><strong>Model Answer:</strong> ${item.answer}</p>
              ${buildSmtmTipPanel(item)}
            </div>
            <div class="hero-actions" style="width: 100%;">
              <button type="button" class="btn btn-sm btn-secondary" data-smtm-reveal="${answerId}" aria-expanded="false" aria-controls="${answerId}">
                Reveal Model Answer &darr;
              </button>
            </div>
          </article>`;
      }).join('');
    }

    if (modeSimBtn) {
      modeSimBtn.addEventListener('click', () => {
        viewMode = 'sim';
        mockSubset = pickRandomPair();
        emitSmtmEvent('mode_switch', 'sim');
        renderSmtmCards();
      });
    }

    if (modeAllBtn) {
      modeAllBtn.addEventListener('click', () => {
        viewMode = 'all';
        emitSmtmEvent('mode_switch', 'full_list');
        renderSmtmCards();
      });
    }

    if (mockPairBtn) {
      mockPairBtn.addEventListener('click', () => {
        viewMode = 'sim';
        mockSubset = pickRandomPair();
        emitSmtmEvent('simulate_pair', 'random_pair');
        renderSmtmCards();
      });
    }

    filterButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        viewMode = 'all';
        activeFilter = btn.getAttribute('data-smtm-filter') || 'all';
        filterButtons.forEach((b) => {
          const isMatch = b === btn;
          b.classList.toggle('is-active', isMatch);
          b.classList.toggle('btn-sage', isMatch);
          b.classList.toggle('btn-secondary', !isMatch);
          b.setAttribute('aria-pressed', String(isMatch));
        });
        emitSmtmEvent('filter_select', activeFilter);
        renderSmtmCards();
      });
    });

    smtmGrid.addEventListener('click', (e) => {
      const revealBtn = e.target.closest('[data-smtm-reveal]');
      if (revealBtn) {
        const answerId = revealBtn.getAttribute('data-smtm-reveal');
        const target = document.getElementById(answerId);
        if (!target) return;
        const isOpen = revealBtn.getAttribute('aria-expanded') === 'true';
        target.hidden = isOpen;
        revealBtn.setAttribute('aria-expanded', String(!isOpen));
        revealBtn.innerHTML = isOpen ? 'Reveal Model Answer &darr;' : 'Hide Answer &uarr;';
        if (!isOpen) emitSmtmEvent('reveal_answer', answerId.replace(/^smtm-ans-/, ''));
        return;
      }

      const masterBtn = e.target.closest('[data-smtm-master]');
      if (masterBtn) {
        const qId = masterBtn.getAttribute('data-smtm-master');
        const nowMastered = !confidentSet.has(qId);
        if (nowMastered) confidentSet.add(qId);
        else confidentSet.delete(qId);
        saveConfident();
        emitSmtmEvent(nowMastered ? 'mark_confident' : 'unmark_confident', qId);
        renderSmtmCards();
      }
    });

    // Clicking a chip switches to Full List (if needed) and scrolls to the card below the sticky header
    document.getElementById('smtmConfidencePanel')?.addEventListener('click', (e) => {
      const chip = e.target.closest('[data-smtm-jump]');
      if (!chip) return;
      const qId = chip.getAttribute('data-smtm-jump');
      viewMode = 'all';
      activeFilter = 'all';
      filterButtons.forEach((b) => {
        const isAll = (b.getAttribute('data-smtm-filter') || 'all') === 'all';
        b.classList.toggle('is-active', isAll);
        b.classList.toggle('btn-sage', isAll);
        b.classList.toggle('btn-secondary', !isAll);
        b.setAttribute('aria-pressed', String(isAll));
      });
      renderSmtmCards();

      requestAnimationFrame(() => {
        const card = document.getElementById(`smtm-card-${qId}`);
        if (!card) return;
        const header = document.querySelector('.site-header');
        const headerHeight = header ? Math.round(header.getBoundingClientRect().height) : 76;
        const targetY = card.getBoundingClientRect().top + window.pageYOffset - headerHeight - 16;
        window.scrollTo({ top: Math.max(0, targetY), behavior: 'smooth' });
      });
    });

    if (resetConfidenceBtn) {
      resetConfidenceBtn.addEventListener('click', () => {
        confidentSet.clear();
        saveConfident();
        emitSmtmEvent('reset_confidence', 'all');
        renderSmtmCards();
      });
    }

    if (window.PDS_TIP_HELPERS && window.PDS_TIP_HELPERS.bindTipContainer) {
      window.PDS_TIP_HELPERS.bindTipContainer(smtmGrid);
    }
    window.addEventListener('pds:managed-tips-updated', renderSmtmCards);

    document.querySelectorAll('[data-smtm-nav]').forEach((navLink) => {
      navLink.addEventListener('click', () => {
        emitSmtmEvent(navLink.getAttribute('data-smtm-nav') || 'nav_link', 'callout');
      });
    });

    renderConfidenceSidebar();
    renderSmtmCards();
  } */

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
    } catch (e) { }

    function recordReadinessStep1(tierName) {
      try {
        if (sessionStorage.getItem(ENGAGED_KEY)) return;
        sessionStorage.setItem(ENGAGED_KEY, '1');
      } catch (e) { }

      sendSiteMetric({
        category: 'readiness_funnel',
        event: 'checklist_engaged',
        tier: tierName,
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
      } catch (e) { }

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
            <a href="test-routes.html" class="btn btn-sage" data-readiness-nav="test-routes">Explore Test Route Guidance &rarr;</a>
            <a href="show-me-tell-me.html" class="btn btn-secondary" data-readiness-nav="show-me-tell-me">Practise &ldquo;Show Me, Tell Me&rdquo; &rarr;</a>
          `;
        }
      } else if (count <= 3) {
        currentTier = 'building';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Keep Building Consistency Before Booking';
        if (verdictCopy) verdictCopy.textContent = 'You have solid foundations in place, but booking a test before all 6 skills feel automatic risks unnecessary test-day stress. Focus on structured lessons and polish your vehicle safety checks first.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?type=assessment&source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="building" data-readiness-type="assessment">Book an Assessment Lesson &rarr;</a>
            <a href="show-me-tell-me.html" class="btn btn-secondary" data-readiness-nav="show-me-tell-me">Practise &ldquo;Show Me, Tell Me&rdquo; &rarr;</a>
          `;
        }
      } else if (count <= 5) {
        currentTier = 'almost_ready';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Almost Ready — Time for a Full Mock Test';
        if (verdictCopy) verdictCopy.textContent = 'You are close to test standard! A full 40-minute mock test around Peebles or Galashiels will highlight any remaining habits under realistic examiner conditions.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?type=mock&source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="almost_ready" data-readiness-type="mock">Book a Mock Driving Test &rarr;</a>
            <a href="test-routes.html" class="btn btn-sage" data-readiness-nav="test-routes">Review Peebles &amp; Galashiels Routes &rarr;</a>
          `;
        }
      } else {
        currentTier = 'test_ready';
        if (isUserInteraction) recordReadinessStep1(currentTier);
        if (verdictTitle) verdictTitle.textContent = 'Test-Ready! Plan Your Practical Test Day';
        if (verdictCopy) verdictCopy.textContent = 'You have ticked all 6 DVSA readiness standards. Keep your driving sharp with a final pre-test warm-up or arrange Test Day Car Hire with your instructor.';
        if (actionsBox) {
          actionsBox.innerHTML = `
            <a href="contact-us.html?type=testhire&source=readiness#enquiry-form" class="btn btn-primary" data-readiness-cta="test_ready" data-readiness-type="testhire">Enquire About Test Day Car Hire &rarr;</a>
            <a href="services.html" class="btn btn-secondary" data-readiness-nav="services">View Test Day Packages &rarr;</a>
          `;
        }
      }
    }

    // Track inline links inside checklist cards without double-toggling the <label>
    readinessRoot.addEventListener('click', (e) => {
      const cardLink = e.target.closest('[data-readiness-card-link]');
      if (!cardLink) return;

      e.stopPropagation();
      const dest = cardLink.getAttribute('data-readiness-card-link') || 'unknown';
      sendSiteMetric({
        category: 'readiness_funnel',
        event: 'card_link_click',
        tier: currentTier,
        instructor: currentTier,
        destination: dest,
        page: 'test-readiness.html',
        skip_page: true
      });
    });

    if (actionsBox) {
      actionsBox.addEventListener('click', (e) => {
        const ctaBtn = e.target.closest('[data-readiness-cta]');
        if (ctaBtn) {
          const readinessType = ctaBtn.getAttribute('data-readiness-type') || 'general';
          sendSiteMetric({
            category: 'readiness_funnel',
            event: 'cta_click',
            tier: ctaBtn.getAttribute('data-readiness-cta') || currentTier,
            type: readinessType,
            instructor: ctaBtn.getAttribute('data-readiness-cta') || currentTier,
            page: 'test-readiness.html',
            skip_page: true
          });
          return;
        }

        const navLink = e.target.closest('[data-readiness-nav]');
        if (navLink) {
          const dest = navLink.getAttribute('data-readiness-nav') || 'unknown';
          sendSiteMetric({
            category: 'readiness_funnel',
            event: 'cta_nav',
            tier: currentTier,
            instructor: currentTier,
            destination: dest,
            page: 'test-readiness.html',
            skip_page: true
          });
        }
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
  // 12. Useful Links & Guides Click Tracking (resources.html)
  // ========================================================================
  if (currentPageName === 'resources.html') {
    document.querySelectorAll('[data-res-track]').forEach((link) => {
      link.addEventListener('click', () => {
        const eventName = link.getAttribute('data-res-track') || 'resource_click';
        const targetKey = link.getAttribute('data-res-target') || 'unknown';
        sendSiteMetric({
          category: 'resources_funnel',
          event: eventName,
          target: targetKey,
          source_page: 'resources.html',
          instructor: targetKey,
          page: 'resources.html',
          skip_page: true
        });
      });
    });
  }

  // ========================================================================
  // 13. Practical Test Day Guide Telemetry (test-day.html)
  // ========================================================================
  if (currentPageName === 'test-day.html') {
    let activeStage = 1;
    const ENGAGED_KEY = 'pds_test_day_checklist_engaged';
    const tdgCheckboxes = document.querySelectorAll('.tdg-check-input');
    const tdgResetBtn = document.getElementById('btn-reset-checklist');

    function emitTestDayMetric(eventName, extraProps) {
      sendSiteMetric(Object.assign({
        category: 'test_day_funnel',
        event: eventName,
        page: 'test-day.html',
        skip_page: true
      }, extraProps || {}));
    }

    window.addEventListener('pds:test-day-stage-changed', (e) => {
      const detail = (e && e.detail) || {};
      const nextStage = parseInt(detail.stage, 10) || activeStage;
      const method = detail.method || '';

      if (method === 'mode_step' || method === 'mode_all') {
        const mode = method === 'mode_all' ? 'all' : 'step';
        emitTestDayMetric('mode_switch', {
          mode,
          stage: mode === 'all' ? 'all_stages' : `stage_${nextStage}`
        });
        return;
      }

      if (method === 'next_finish') {
        emitTestDayMetric('cta_click', {
          destination: 'mock-pitch',
          stage: `stage_${nextStage}`,
          method: 'next_finish'
        });
        return;
      }

      activeStage = nextStage;
      if (method) {
        emitTestDayMetric('stage_view', {
          stage: `stage_${activeStage}`,
          method,
          instructor: `stage_${activeStage}`
        });
      }
    });

    tdgCheckboxes.forEach((box) => {
      box.addEventListener('change', () => {
        try {
          if (!sessionStorage.getItem(ENGAGED_KEY)) {
            sessionStorage.setItem(ENGAGED_KEY, '1');
            emitTestDayMetric('checklist_engage', {
              stage: `stage_${activeStage}`
            });
          }
        } catch (e) { }

        const total = tdgCheckboxes.length;
        const checkedCount = Array.from(tdgCheckboxes).filter((cb) => cb.checked).length;
        const itemKey = box.getAttribute('data-item') || 'unknown';

        emitTestDayMetric('checklist_item', {
          item: itemKey,
          state: box.checked ? 'checked' : 'unchecked',
          progress: `${checkedCount}_of_${total}`
        });

        if (total > 0 && checkedCount === total) {
          emitTestDayMetric('checklist_complete', {
            completed_count: checkedCount,
            total_count: total
          });
        }
      });
    });

    if (tdgResetBtn) {
      tdgResetBtn.addEventListener('click', () => {
        emitTestDayMetric('checklist_reset', {
          stage: `stage_${activeStage}`
        });
      });
    }

    document.querySelectorAll('[data-tdg-cta]').forEach((el) => {
      el.addEventListener('click', () => {
        const dest = el.getAttribute('data-tdg-cta') || 'unknown';
        emitTestDayMetric('cta_click', {
          destination: dest,
          stage: `stage_${activeStage}`
        });
      });
    });
  }

  // ========================================================================
  // 14. Practice Makes Perfect Book Spotlight Click Tracking (index.html & ian.html)
  // ========================================================================
  if (currentPageName === 'index.html' || currentPageName === 'ian.html') {
    document.querySelectorAll('[data-book-track]').forEach((link) => {
      link.addEventListener('click', () => {
        const targetKey = link.getAttribute('data-book-track') || 'book_link';
        sendSiteMetric({
          category: 'resources_funnel',
          event: 'book_click',
          target: targetKey,
          instructor: targetKey,
          source_page: currentPageName,
          page: currentPageName,
          skip_page: true
        });
      });
    });
  }

  // everything must be written above this line to avoid errors in the console when the DOM is not fully loaded yet
});