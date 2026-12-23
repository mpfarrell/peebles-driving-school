// ==========================================================================
// js/resources.js — Page-specific telemetry & attribution for resources.html
// Uses shared js/metrics.js (PDSMetrics, no PII).
// ==========================================================================
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var metrics = window.PDSMetrics;
    if (!metrics || (typeof metrics.trackResourceClick !== 'function' && typeof metrics.track !== 'function')) {
      return;
    }

    document.querySelectorAll('[data-res-track]').forEach(function (link) {
      link.addEventListener('click', function () {
        var eventName = link.getAttribute('data-res-track') || 'resource_click';
        var targetKey = link.getAttribute('data-res-target') || 'unknown';
        var href = link.getAttribute('href') || '';
        var isContactHandoff = href.indexOf('contact-us.html') !== -1;

        if (typeof metrics.trackResourceClick === 'function') {
          metrics.trackResourceClick({
            event: eventName,
            target: targetKey,
            href: href
          });
          return;
        }

        if (isContactHandoff && typeof metrics.setContext === 'function') {
          metrics.setContext({
            origin_funnel: 'resources_funnel',
            origin_page: 'resources.html',
            origin_card: targetKey
          });
        }

        var meta = {
          source_page: 'resources.html',
          target: targetKey
        };
        if (!isContactHandoff) {
          meta.origin_funnel = 'resources_funnel';
          meta.origin_page = 'resources.html';
          meta.origin_card = targetKey;
        }

        metrics.track({
          category: eventName === 'book_cta_click' ? 'book' : 'resources_funnel',
          event: eventName,
          page: 'resources.html',
          dimension: targetKey,
          meta: meta
        });
      });
    });
  });
})();