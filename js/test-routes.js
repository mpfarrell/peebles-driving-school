/**
 * js/test-routes.js
 * Test route spotlight gating & mock-test funnel telemetry for test-routes.html.
 */
(function () {
  'use strict';

  var openedSpotlights = {};

  function normaliseCentre(raw) {
    var val = String(raw || 'general').toLowerCase().trim();
    if (val === 'peebles' || val === 'galashiels') return val;
    return 'general';
  }

  function setSpotlightActionLocked(actionBox, locked) {
    if (!actionBox) return;
    actionBox.hidden = false;
    actionBox.classList.toggle('is-locked', locked);
    actionBox.querySelectorAll('a.btn, button.btn').forEach(function (el) {
      el.setAttribute('aria-disabled', locked ? 'true' : 'false');
      if (locked) {
        el.setAttribute('tabindex', '-1');
      } else {
        el.removeAttribute('tabindex');
      }
    });
  }

  function trackMockEvent(eventName, centre, cardKey, href) {
    var metrics = window.PDSMetrics;
    if (!metrics || typeof metrics.track !== 'function') return;

    var meta = {
      origin_funnel: 'mock_funnel',
      origin_page: 'test-routes.html',
      origin_card: cardKey || centre,
      centre: centre
    };
    if (href) meta.href = href;

    metrics.track({
      category: 'mock_funnel',
      event: eventName,
      page: 'test-routes.html',
      instructor: 'general',
      dimension: centre,
      meta: meta
    });
  }

  function initTestRoutesTelemetry() {
    var detailsList = document.querySelectorAll('.spotlight-details[data-spotlight-centre]');

    detailsList.forEach(function (detailsEl) {
      var centre = normaliseCentre(detailsEl.getAttribute('data-spotlight-centre'));
      var card = detailsEl.closest ? detailsEl.closest('[data-spotlight-card]') : null;
      var actionBox = card && card.querySelector ? card.querySelector('.spotlight-action') : null;

      setSpotlightActionLocked(actionBox, !detailsEl.open);

      detailsEl.addEventListener('toggle', function () {
        if (detailsEl.open) {
          setSpotlightActionLocked(actionBox, false);

          if (!openedSpotlights[centre]) {
            openedSpotlights[centre] = true;
            trackMockEvent('spotlight_open', centre, 'spotlight_' + centre);
          }
        } else {
          setSpotlightActionLocked(actionBox, true);
        }
      });
    });

    document.querySelectorAll('[data-mock-cta]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        var actionBox = btn.closest ? btn.closest('.spotlight-action') : null;
        var isLocked = (actionBox && actionBox.classList && actionBox.classList.contains('is-locked'))
          || btn.getAttribute('aria-disabled') === 'true';

        if (isLocked) {
          if (e && typeof e.preventDefault === 'function') e.preventDefault();
          if (e && typeof e.stopPropagation === 'function') e.stopPropagation();
          return;
        }

        var centre = normaliseCentre(btn.getAttribute('data-mock-cta'));
        var href = btn.getAttribute('href') || '';
        var cardKey = 'mock_cta_' + centre;

        if (window.PDSMetrics && typeof window.PDSMetrics.setContext === 'function') {
          window.PDSMetrics.setContext({
            origin_funnel: 'mock_funnel',
            origin_page: 'test-routes.html',
            origin_card: cardKey,
            centre: centre
          });
        }

        trackMockEvent('cta_click', centre, cardKey, href);
      });
    });

    document.querySelectorAll('a[href*="test-readiness.html"]').forEach(function (link) {
      link.addEventListener('click', function () {
        if (window.PDSMetrics && typeof window.PDSMetrics.setContext === 'function') {
          window.PDSMetrics.setContext({
            origin_funnel: 'test_routes_funnel',
            origin_page: 'test-routes.html',
            origin_card: 'readiness_check'
          });
        }

        if (window.PDSMetrics && typeof window.PDSMetrics.track === 'function') {
          window.PDSMetrics.track({
            category: 'mock_funnel',
            event: 'readiness_link_click',
            page: 'test-routes.html',
            instructor: 'general',
            dimension: 'test-readiness.html',
            meta: {
              origin_funnel: 'test_routes_funnel',
              origin_page: 'test-routes.html',
              origin_card: 'readiness_check',
              destination: 'test-readiness.html'
            }
          });
        }
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTestRoutesTelemetry);
  } else {
    initTestRoutesTelemetry();
  }
})();