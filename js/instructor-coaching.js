/**
 * js/instructor-coaching.js
 * Competency card toggles & ADI coaching funnel telemetry for instructor-coaching.html.
 */
(function () {
  'use strict';

  var grid = document.getElementById('competency-cards-grid');

  function emitCoaching(payload) {
    if (!window.PDSMetrics || typeof window.PDSMetrics.track !== 'function') return;
    window.PDSMetrics.track(Object.assign({
      category: 'adi_coaching',
      instructor: 'ian',
      page: 'instructor-coaching.html'
    }, payload));
  }

  function syncCompetencyToggles() {
    if (!grid) return;
    grid.querySelectorAll('.competency-card').forEach(function (card) {
      var wrap = card.querySelector('.competency-body-wrap');
      var btn = card.querySelector('.competency-toggle');
      if (!wrap || !btn) return;
      if (btn.getAttribute('aria-expanded') === 'true') return;

      wrap.classList.remove('is-expanded');
      wrap.classList.add('is-clamped');

      if (wrap.scrollHeight > wrap.clientHeight + 2) {
        btn.hidden = false;
        btn.innerHTML = 'Read More &darr;';
      } else {
        wrap.classList.remove('is-clamped');
        btn.hidden = true;
      }
    });
  }

  if (grid) {
    grid.addEventListener('click', function (e) {
      var btn = e.target.closest('.competency-toggle');
      if (!btn || !grid.contains(btn)) return;

      var wrap = document.getElementById(btn.getAttribute('aria-controls'));
      if (!wrap) return;

      var willExpand = btn.getAttribute('aria-expanded') !== 'true';
      wrap.classList.toggle('is-clamped', !willExpand);
      wrap.classList.toggle('is-expanded', willExpand);
      btn.setAttribute('aria-expanded', willExpand ? 'true' : 'false');
      btn.innerHTML = willExpand ? 'Read Less &uarr;' : 'Read More &darr;';

      if (willExpand) {
        emitCoaching({
          event: 'expand_competency',
          dimension: btn.getAttribute('data-competency') || 'unknown'
        });
      }
    });
  }

  document.addEventListener('click', function (e) {
    var funnelEl = e.target.closest('[data-funnel-step]');
    if (!funnelEl) return;

    var step = funnelEl.getAttribute('data-funnel-step') || 'unknown';

    if (window.PDSMetrics && typeof window.PDSMetrics.setContext === 'function') {
      window.PDSMetrics.setContext({
        origin_funnel: 'adi_coaching',
        origin_page: 'instructor-coaching.html',
        origin_card: step
      });
    }

    if (step === 'cta_whatsapp' && window.PDSMetrics && typeof window.PDSMetrics.trackContact === 'function') {
      window.PDSMetrics.trackContact({
        method: 'whatsapp',
        instructor: 'ian',
        event: 'contact_whatsapp',
        dimension: 'coaching_page_whatsapp',
        meta: { origin_funnel: 'adi_coaching' }
      });
      return;
    }

    emitCoaching({
      event: 'funnel_step',
      dimension: step
    });
  });

  syncCompetencyToggles();
  requestAnimationFrame(syncCompetencyToggles);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(syncCompetencyToggles);
  }
  window.addEventListener('resize', syncCompetencyToggles);
})();