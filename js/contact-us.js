/**
 * js/contact-us.js
 * Page controller & multi-touch contact attribution for contact-us.html.
 * Preserves granularity across method (whatsapp | tel | form) and instructor (ian | martin).
 */
(function () {
  'use strict';

  var FUNNEL_STORAGE_KEY = 'pds_funnel_context';

  function normaliseInstructor(raw) {
    var v = String(raw || '').toLowerCase().trim();
    if (v === 'ian' || v === 'martin' || v === 'both') return v;
    return 'unknown';
  }

  function digitsOnly(raw) {
    return String(raw || '').replace(/\D+/g, '');
  }

  function buildInstructorPhoneMap() {
    var map = [];
    var roster = Array.isArray(window.PDS_INSTRUCTORS) ? window.PDS_INSTRUCTORS : [];

    roster.forEach(function (inst) {
      if (!inst || typeof inst !== 'object') return;
      var id = normaliseInstructor(inst.id);
      if (id === 'unknown') return;

      var candidates = [inst.whatsapp, inst.phone]
        .map(digitsOnly)
        .filter(Boolean);

      // Also support UK international normalisation (07... -> 447...)
      candidates.slice().forEach(function (num) {
        if (num.indexOf('0') === 0 && num.length >= 10) {
          candidates.push('44' + num.slice(1));
        }
      });

      map.push({ id: id, numbers: candidates });
    });

    return map;
  }

  var INSTRUCTOR_PHONE_MAP = buildInstructorPhoneMap();

  function normaliseTelHref(rawPhone, rawWhatsapp) {
    var waDigits = digitsOnly(rawWhatsapp);
    if (waDigits) return 'tel:+' + waDigits;

    var digits = digitsOnly(rawPhone);
    if (!digits) return '';
    if (digits.indexOf('0') === 0 && digits.length >= 10) {
      return 'tel:+44' + digits.slice(1);
    }
    return 'tel:+' + digits;
  }

  function hydrateDirectContactLinks() {
    var roster = Array.isArray(window.PDS_INSTRUCTORS) ? window.PDS_INSTRUCTORS : [];
    var byId = {};

    roster.forEach(function (inst) {
      if (!inst || typeof inst !== 'object') return;
      var id = normaliseInstructor(inst.id);
      if (id === 'ian' || id === 'martin') byId[id] = inst;
    });

    document.querySelectorAll('.direct-contact-box').forEach(function (box) {
      var anchor = box.querySelector('[data-instructor]');
      var id = anchor ? normaliseInstructor(anchor.getAttribute('data-instructor')) : 'unknown';
      if (id === 'unknown') {
        var anyTel = box.querySelector('a[href^="tel:"]');
        if (anyTel) id = inferInstructorFromHref(anyTel.getAttribute('href'));
      }

      var inst = byId[id];
      if (!inst) return;

      var displayPhone = String(inst.phone || '').trim();
      var telHref = normaliseTelHref(inst.phone, inst.whatsapp);
      var waDigits = digitsOnly(inst.whatsapp);

      if (displayPhone || telHref) {
        box.querySelectorAll('a[href^="tel:"]').forEach(function (telLink) {
          if (telHref) telLink.setAttribute('href', telHref);
          if (telLink.closest('.phone-number-display') && displayPhone) {
            telLink.textContent = displayPhone;
          }
          if (!telLink.getAttribute('data-instructor')) {
            telLink.setAttribute('data-instructor', id);
          }
        });
      }

      if (waDigits) {
        box.querySelectorAll('a[href*="wa.me"]').forEach(function (waLink) {
          try {
            var url = new URL(waLink.href);
            url.pathname = '/' + waDigits;
            waLink.href = url.toString();
          } catch (e) {}
          if (!waLink.getAttribute('data-instructor')) {
            waLink.setAttribute('data-instructor', id);
          }
        });
      }
    });
  }

  hydrateDirectContactLinks();

  function getInstructorDigits(instructorId) {
    for (var i = 0; i < INSTRUCTOR_PHONE_MAP.length; i++) {
      if (INSTRUCTOR_PHONE_MAP[i].id === instructorId && INSTRUCTOR_PHONE_MAP[i].numbers.length > 0) {
        return INSTRUCTOR_PHONE_MAP[i].numbers;
      }
    }
    return [];
  }

  function hrefMatchesInstructor(href, instructorId) {
    var hrefDigits = digitsOnly(href);
    if (!hrefDigits) return false;
    var nums = getInstructorDigits(instructorId);
    for (var i = 0; i < nums.length; i++) {
      if (nums[i] && hrefDigits.indexOf(nums[i]) !== -1) return true;
    }
    return false;
  }

  function inferInstructorFromHref(href) {
    for (var i = 0; i < INSTRUCTOR_PHONE_MAP.length; i++) {
      var id = INSTRUCTOR_PHONE_MAP[i].id;
      if (hrefMatchesInstructor(href, id)) return id;
    }
    return 'unknown';
  }

  var params = new URLSearchParams(window.location.search);
  var serviceParam = params.get('service') || '';
  var typeParam = params.get('type') || '';
  var serviceId = serviceParam || typeParam || '';
  var topicParam = (params.get('topic') || '').toLowerCase();
  var funnelParam = (params.get('funnel') || '').toLowerCase();
  var sourceParam = (params.get('source') || '').toLowerCase();
  var offerParam = params.get('offer') || '';
  var instructorParam = (params.get('instructor') || '').toLowerCase();
  var customMsgParam = params.get('message') || '';
  var sourcePageParam = params.get('source_page') || '';

  function detectContextFromParams() {
    if (offerParam) {
      return {
        category: 'offer',
        sourcePage: sourcePageParam || '',
        defaultInstructor: '',
        extra: { offer_id: offerParam }
      };
    }

    if (serviceParam) {
      return {
        category: 'services_funnel',
        sourcePage: sourcePageParam || 'services.html',
        defaultInstructor: '',
        extra: { service: serviceParam }
      };
    }

    var rawKind = topicParam || funnelParam || sourceParam || typeParam.toLowerCase();

    if (rawKind === 'adi-coaching' || rawKind === 'adi_coaching' || rawKind === 'adi') {
      return {
        category: 'adi_coaching',
        sourcePage: sourcePageParam || 'instructor-coaching.html',
        defaultInstructor: 'ian',
        extra: {}
      };
    }

    if (rawKind === 'mock-test' || rawKind === 'mock_funnel' || rawKind === 'mock') {
      return {
        category: 'mock_funnel',
        sourcePage: sourcePageParam || 'test-routes.html',
        defaultInstructor: '',
        extra: { centre: (params.get('centre') || 'general').toLowerCase() }
      };
    }

    if (rawKind === 'test-day' || rawKind === 'test_day_funnel' || rawKind === 'test_day') {
      return {
        category: 'test_day_funnel',
        sourcePage: sourcePageParam || 'test-day.html',
        defaultInstructor: '',
        extra: {
          stage: params.get('stage') || '',
          mode: params.get('mode') || '',
          item: params.get('item') || '',
          destination: params.get('destination') || '',
          type: params.get('td_type') || typeParam || 'mock'
        }
      };
    }

    if (rawKind === 'test-readiness' || rawKind === 'readiness_funnel' || rawKind === 'readiness') {
      var rType = params.get('r_type') || typeParam || 'general';
      return {
        category: 'readiness_funnel',
        sourcePage: sourcePageParam || 'test-readiness.html',
        defaultInstructor: '',
        extra: {
          tier: params.get('tier') || rType,
          type: rType,
          destination: params.get('destination') || ''
        }
      };
    }

    if (rawKind === 'smtm' || rawKind === 'smtm_funnel') {
      return {
        category: 'smtm_funnel',
        sourcePage: sourcePageParam || 'show-me-tell-me.html',
        defaultInstructor: '',
        extra: { choice: params.get('choice') || 'general' }
      };
    }

    if (rawKind === 'resources' || rawKind === 'resources_funnel' || rawKind === 'test-routes' || rawKind === 'book') {
      return {
        category: 'resources_funnel',
        sourcePage: sourcePageParam || 'resources.html',
        defaultInstructor: '',
        extra: { target: params.get('target') || rawKind }
      };
    }

    if (rawKind === 'manual' || rawKind === 'automatic' || rawKind === 'switch') {
      return {
        category: 'transmission_selector',
        sourcePage: sourcePageParam || 'services.html',
        defaultInstructor: instructorParam || (rawKind === 'manual' ? 'ian' : 'martin'),
        extra: {
          choice: rawKind === 'switch' ? 'unsure' : rawKind,
          type: rawKind
        }
      };
    }

    return null;
  }

  var incomingCtx = detectContextFromParams();
  var activeFunnelCtx = null;

  try {
    if (incomingCtx) {
      sessionStorage.setItem(FUNNEL_STORAGE_KEY, JSON.stringify(incomingCtx));
      activeFunnelCtx = incomingCtx;
    } else {
      sessionStorage.removeItem(FUNNEL_STORAGE_KEY);
    }
  } catch (e) {
    activeFunnelCtx = incomingCtx;
  }

  // Bridge into PDSMetrics attribution context so api/track.php receives origin_funnel / centre / transmission
  if (window.PDSMetrics && typeof window.PDSMetrics.setContext === 'function') {
    var metricsCtx = {};
    if (activeFunnelCtx && activeFunnelCtx.category) metricsCtx.origin_funnel = activeFunnelCtx.category;
    if (activeFunnelCtx && activeFunnelCtx.sourcePage) metricsCtx.origin_page = activeFunnelCtx.sourcePage;
    if (serviceId) metricsCtx.origin_card = serviceId;
    if (activeFunnelCtx && activeFunnelCtx.extra && activeFunnelCtx.extra.centre) {
      metricsCtx.centre = activeFunnelCtx.extra.centre;
    }
    if (activeFunnelCtx && activeFunnelCtx.extra && activeFunnelCtx.extra.type) {
      metricsCtx.transmission = activeFunnelCtx.extra.type;
    }
    if (Object.keys(metricsCtx).length > 0) {
      window.PDSMetrics.setContext(metricsCtx);
    }
  }

  var matchedService = Array.isArray(window.PDS_SERVICES)
    ? window.PDS_SERVICES.find(function (s) { return s.id === serviceId; })
    : null;

  var resolvedInstructor =
    instructorParam ||
    (matchedService && matchedService.instructorId) ||
    (activeFunnelCtx && activeFunnelCtx.defaultInstructor) ||
    '';
  var resolvedMessage = customMsgParam || (matchedService && matchedService.whatsappText) || '';

  var instructorSelect = document.getElementById('instructor');
  if (instructorSelect) {
    if (resolvedInstructor) {
      instructorSelect.value = resolvedInstructor;
    } else if (matchedService) {
      var placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = '— Please choose an instructor —';
      placeholder.selected = true;
      instructorSelect.insertBefore(placeholder, instructorSelect.firstChild);
    }
  }

  var messageBox = document.getElementById('message');
  if (messageBox && resolvedMessage && !messageBox.value.trim()) {
    messageBox.value = resolvedMessage;
  }

  if (resolvedMessage) {
    document.querySelectorAll('a[href^="https://wa.me/"]').forEach(function (waLink) {
      try {
        var url = new URL(waLink.href);
        var isIan = hrefMatchesInstructor(waLink.href, 'ian');
        var isMartin = hrefMatchesInstructor(waLink.href, 'martin');
        if (!resolvedInstructor || (resolvedInstructor === 'ian' && isIan) || (resolvedInstructor === 'martin' && isMartin)) {
          url.searchParams.set('text', resolvedMessage);
          waLink.href = url.toString();
        }
      } catch (e) {}
    });
  }

  // Direct WhatsApp & Tel diversion tracking (granular by method x instructor)
  document.addEventListener('click', function (e) {
    if (!window.PDSMetrics || typeof window.PDSMetrics.trackContact !== 'function') return;
    var link = e.target.closest('a[href^="tel:"], a[href*="wa.me"]');
    if (!link) return;

    var href = link.getAttribute('href') || '';
    var isTel = href.indexOf('tel:') === 0;
    var method = isTel ? 'tel' : 'whatsapp';
    var explicitInstructor = link.getAttribute('data-instructor');
    var instructor = explicitInstructor
      ? normaliseInstructor(explicitInstructor)
      : inferInstructorFromHref(href);

    var originCategory = activeFunnelCtx && activeFunnelCtx.category ? activeFunnelCtx.category : 'direct';
    var isDivert = originCategory === 'adi_coaching' || Boolean(instructorParam) || Boolean(activeFunnelCtx);

    window.PDSMetrics.trackContact({
      method: method,
      instructor: instructor,
      event: isDivert ? (isTel ? 'divert_tel' : 'divert_whatsapp') : (isTel ? 'contact_tel' : 'contact_whatsapp'),
      dimension: 'contact_page_' + method + '_' + instructor,
      meta: {
        origin_funnel: originCategory
      }
    });
  });

  // Form submission tracking (granular by instructor)
  var contactForm = document.getElementById('contactForm');
  if (contactForm) {
    contactForm.addEventListener('submit', function () {
      if (!window.PDSMetrics || typeof window.PDSMetrics.trackContact !== 'function') return;
      var chosen = instructorSelect ? normaliseInstructor(instructorSelect.value) : 'unknown';
      window.PDSMetrics.trackContact({
        method: 'form',
        instructor: chosen,
        event: 'lead_submitted',
        dimension: 'contact_page_form_' + chosen,
        meta: {
          origin_funnel: activeFunnelCtx && activeFunnelCtx.category ? activeFunnelCtx.category : 'direct'
        }
      });
    });
  }
})();