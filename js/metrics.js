/**
 * js/metrics.js
 * Shared funnel tracking & multi-touch contact attribution helper
 * for Peebles Driving School (no PII).
 */
(function (global) {
  'use strict';

  var ENDPOINT = 'api/track.php';
  var CTX_KEY = 'pds_funnel_ctx';
  var CTX_TTL_MS = 30 * 60 * 1000; // 30-minute rolling session window

  var ALLOWED_METHODS = { whatsapp: true, tel: true, form: true };
  var ALLOWED_INSTRUCTORS = { ian: true, martin: true, both: true, unknown: true };

  function nowMs() {
    return Date.now();
  }

  function safeSessionGet(key) {
    try {
      return global.sessionStorage.getItem(key);
    } catch (e) {
      return null;
    }
  }

  function safeSessionSet(key, val) {
    try {
      global.sessionStorage.setItem(key, val);
    } catch (e) {}
  }

  function safeSessionRemove(key) {
    try {
      global.sessionStorage.removeItem(key);
    } catch (e) {}
  }

  function randomId() {
    return 'ctx_' + nowMs().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
  }

  /**
   * Read the current attribution context if it hasn't expired.
   */
  function getContext() {
    var raw = safeSessionGet(CTX_KEY);
    if (!raw) return null;
    try {
      var parsed = JSON.parse(raw);
      if (!parsed || typeof parsed !== 'object') return null;
      if (!parsed.ts || (nowMs() - parsed.ts) > CTX_TTL_MS) {
        return null;
      }
      return parsed;
    } catch (e) {
      return null;
    }
  }

  /**
   * Save or merge attribution context before navigating to contact-us.html
   * or spawning a direct contact action.
   */
  function setContext(partial) {
    var existing = getContext() || { context_id: randomId() };
    var next = Object.assign({}, existing, partial || {}, {
      context_id: existing.context_id || randomId(),
      ts: nowMs()
    });
    safeSessionSet(CTX_KEY, JSON.stringify(next));
    return next;
  }

  /**
   * Clear persisted attribution context (useful for resets/tests).
   */
  function clearContext() {
    safeSessionRemove(CTX_KEY);
  }

  /**
   * Build the normalized payload and send to api/track.php.
   */
  function track(payload) {
    if (!payload || typeof payload !== 'object') return;
    if (!payload.category || !payload.event) return;

    var ctx = getContext();
    var pathname = (global.location && global.location.pathname) || '';
    var bodyObj = {
      category: String(payload.category),
      event: String(payload.event),
      page: payload.page || (pathname.split('/').pop() || 'index.html'),
      ts: nowMs()
    };

    if (payload.instructor) bodyObj.instructor = String(payload.instructor).toLowerCase();
    if (payload.method) bodyObj.method = String(payload.method).toLowerCase();
    if (payload.dimension !== undefined && payload.dimension !== null) bodyObj.dimension = String(payload.dimension);
    if (payload.value !== undefined && payload.value !== null) bodyObj.value = payload.value;
    if (payload.meta && typeof payload.meta === 'object') bodyObj.meta = Object.assign({}, payload.meta);

    // Attach attribution context (without overwriting explicit fields)
    if (ctx) {
      bodyObj.context_id = ctx.context_id;
      if (!bodyObj.meta) bodyObj.meta = {};
      if (ctx.origin_funnel && !bodyObj.meta.origin_funnel) bodyObj.meta.origin_funnel = ctx.origin_funnel;
      if (ctx.origin_page && !bodyObj.meta.origin_page) bodyObj.meta.origin_page = ctx.origin_page;
      if (ctx.origin_card && !bodyObj.meta.origin_card) bodyObj.meta.origin_card = ctx.origin_card;
      if (ctx.transmission && !bodyObj.meta.transmission) bodyObj.meta.transmission = ctx.transmission;
      if (ctx.centre && !bodyObj.meta.centre) bodyObj.meta.centre = ctx.centre;
    }

    var body = JSON.stringify(bodyObj);

    try {
      if (global.navigator && typeof global.navigator.sendBeacon === 'function') {
        var blob = new Blob([body], { type: 'application/json' });
        if (global.navigator.sendBeacon(ENDPOINT, blob)) return;
      }
      global.fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: body,
        keepalive: true
      }).catch(function () {});
    } catch (e) {}
  }

  /**
   * Dedicated helper for multi-contact granularity on contact-us.html
   * and direct WA/Tel triggers on instructor/coaching pages.
   */
  function trackContact(opts) {
    if (!opts || typeof opts !== 'object') return;
    var method = String(opts.method || '').toLowerCase();
    var instructor = String(opts.instructor || 'unknown').toLowerCase();

    if (!ALLOWED_METHODS[method]) return;
    if (!ALLOWED_INSTRUCTORS[instructor]) instructor = 'unknown';

    track({
      category: 'contact',
      event: opts.event || ('contact_' + method),
      method: method,
      instructor: instructor,
      dimension: opts.dimension || (method + '_' + instructor),
      meta: opts.meta || undefined
    });
  }

  /**
   * Helper for services.html CTA clicks: sets attribution context and emits
   * the normalized services_funnel event.
   */
  function trackServiceCta(opts) {
    if (!opts || typeof opts !== 'object') return;
    var serviceId = String(opts.serviceId || 'general');
    var instructorId = String(opts.instructorId || 'general').toLowerCase();
    var href = opts.href || '';

    setContext({
      origin_funnel: 'services_funnel',
      origin_page: 'services.html',
      origin_card: serviceId
    });

    track({
      category: 'services_funnel',
      event: opts.event || 'cta_click',
      page: 'services.html',
      instructor: instructorId !== 'general' ? instructorId : undefined,
      dimension: serviceId,
      meta: Object.assign({
        step: 'service_cta',
        service: serviceId,
        source_page: 'services.html',
        href: href
      }, opts.meta && typeof opts.meta === 'object' ? opts.meta : {})
    });
  }

  /**
   * Helper for resources.html tracked links: sets attribution context when
   * routing to contact-us.html, and stamps own origin metadata on outbound clicks.
   */
  function trackResourceClick(opts) {
    if (!opts || typeof opts !== 'object') return;
    var eventName = String(opts.event || 'resource_click');
    var targetKey = String(opts.target || 'unknown');
    var href = String(opts.href || '');
    var isContactHandoff = href.indexOf('contact-us.html') !== -1;
    var customMeta = (opts.meta && typeof opts.meta === 'object') ? opts.meta : {};

    if (isContactHandoff) {
      setContext({
        origin_funnel: 'resources_funnel',
        origin_page: 'resources.html',
        origin_card: targetKey
      });
    }

    var baseMeta = {
      source_page: 'resources.html',
      target: targetKey
    };

    if (!isContactHandoff) {
      if (!customMeta.origin_funnel) baseMeta.origin_funnel = 'resources_funnel';
      if (!customMeta.origin_page) baseMeta.origin_page = 'resources.html';
      if (!customMeta.origin_card) baseMeta.origin_card = targetKey;
    }

    track({
      category: eventName === 'book_cta_click' ? 'book' : 'resources_funnel',
      event: eventName,
      page: 'resources.html',
      dimension: targetKey,
      meta: Object.assign(baseMeta, customMeta)
    });
  }

  /**
   * Hydrate context from URL query params when landing on contact-us.html
   * (e.g. ?instructor=ian&topic=adi-coaching or ?type=mock&centre=peebles).
   */
  function hydrateFromQuery() {
    var params;
    try {
      var search = (global.location && global.location.search) || '';
      params = new URLSearchParams(search);
    } catch (e) {
      return getContext();
    }

    var updates = {};
    var source = params.get('source');
    var topic = params.get('topic');
    var type = params.get('type');
    var centre = params.get('centre');
    var instructor = params.get('instructor');
    var transmission = params.get('transmission');

    if (source) updates.origin_funnel = source;
    if (topic === 'adi-coaching') updates.origin_funnel = 'adi_coaching';
    if (type === 'mock' && !updates.origin_funnel) updates.origin_funnel = 'mock_test';
    if (centre) updates.centre = centre;
    if (instructor) updates.preferred_instructor = instructor;
    if (transmission) updates.transmission = transmission;

    if (Object.keys(updates).length > 0) {
      return setContext(updates);
    }
    return getContext();
  }

  hydrateFromQuery();

  global.PDSMetrics = {
    track: track,
    trackContact: trackContact,
    trackServiceCta: trackServiceCta,
    trackResourceClick: trackResourceClick,
    setContext: setContext,
    getContext: getContext,
    clearContext: clearContext,
    hydrateFromQuery: hydrateFromQuery
  };
})(window);