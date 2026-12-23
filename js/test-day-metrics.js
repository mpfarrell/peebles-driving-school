/**
 * js/test-day-metrics.js
 * Practical Test Day Guide telemetry & handoff attribution for test-day.html.
 */
(function () {
  'use strict';

  var ENGAGED_KEY = 'pds_test_day_checklist_engaged';
  var activeStage = 1;
  var highWater = 0;

  function emitTestDay(eventName, extra) {
    var metrics = window.PDSMetrics;
    if (!metrics || typeof metrics.track !== 'function') return;

    var opts = extra || {};
    var meta = Object.assign({
      origin_funnel: 'test_day_funnel',
      origin_page: 'test-day.html',
      stage: 'stage_' + activeStage
    }, opts.meta || {});

    var payload = {
      category: 'test_day_funnel',
      event: eventName,
      page: 'test-day.html',
      instructor: 'general',
      dimension: opts.dimension !== undefined ? String(opts.dimension) : ('stage_' + activeStage),
      meta: meta
    };
    if (opts.value !== undefined) payload.value = opts.value;

    metrics.track(payload);
  }

  function hasEngaged() {
    try {
      return window.sessionStorage.getItem(ENGAGED_KEY) === '1';
    } catch (e) {
      return false;
    }
  }

  function markEngaged() {
    try {
      window.sessionStorage.setItem(ENGAGED_KEY, '1');
    } catch (e) {}
  }

  function initTestDayMetrics() {
    var checkboxes = Array.prototype.slice.call(document.querySelectorAll('.tdg-check-input'));
    var resetBtn = document.getElementById('btn-reset-checklist');

    // Sync initial high-water mark from already-checked items (localStorage restore)
    highWater = checkboxes.filter(function (cb) { return cb.checked; }).length;

    window.addEventListener('pds:test-day-stage-changed', function (e) {
      var detail = (e && e.detail) || {};
      var nextStage = parseInt(detail.stage, 10) || activeStage;
      var method = detail.method || '';

      if (method === 'mode_step' || method === 'mode_all') {
        var mode = method === 'mode_all' ? 'full_guide' : 'stage_by_stage';
        emitTestDay('mode_switch', {
          dimension: mode,
          meta: {
            mode: mode,
            stage: mode === 'full_guide' ? 'all_stages' : ('stage_' + nextStage)
          }
        });
        return;
      }

      if (method === 'next_finish') {
        emitTestDay('cta_click', {
          dimension: 'mock-pitch',
          meta: {
            origin_card: 'next_finish',
            destination: 'mock-pitch',
            method: 'next_finish'
          }
        });
        return;
      }

      activeStage = nextStage;
      if (method) {
        emitTestDay('stage_view', {
          dimension: 'stage_' + activeStage,
          meta: {
            stage: 'stage_' + activeStage,
            method: method
          }
        });
      }
    });

    checkboxes.forEach(function (box) {
      box.addEventListener('change', function () {
        if (!hasEngaged()) {
          markEngaged();
          emitTestDay('checklist_engage', {
            dimension: 'stage_' + activeStage,
            meta: { origin_card: 'checklist' }
          });
        }

        var total = checkboxes.length;
        var checkedCount = checkboxes.filter(function (cb) { return cb.checked; }).length;
        var itemKey = box.getAttribute('data-item') || 'unknown';
        if (checkedCount > highWater) highWater = checkedCount;

        emitTestDay('checklist_item', {
          dimension: itemKey,
          value: checkedCount,
          meta: {
            origin_card: 'checklist_' + itemKey,
            item: itemKey,
            state: box.checked ? 'checked' : 'unchecked',
            progress: checkedCount + '_of_' + total,
            high_water: highWater
          }
        });

        if (total > 0 && checkedCount === total) {
          emitTestDay('checklist_complete', {
            dimension: total + '_of_' + total,
            value: checkedCount,
            meta: {
              origin_card: 'checklist_complete',
              completed_count: checkedCount,
              total_count: total
            }
          });
        }
      });
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        emitTestDay('checklist_reset', {
          dimension: 'stage_' + activeStage,
          meta: { origin_card: 'checklist_reset' }
        });
      });
    }

    document.querySelectorAll('[data-tdg-cta]').forEach(function (el) {
      el.addEventListener('click', function () {
        var dest = el.getAttribute('data-tdg-cta') || 'unknown';
        var href = el.getAttribute('href') || '';

        if (window.PDSMetrics && typeof window.PDSMetrics.setContext === 'function') {
          window.PDSMetrics.setContext({
            origin_funnel: 'test_day_funnel',
            origin_page: 'test-day.html',
            origin_card: dest
          });
        }

        emitTestDay('cta_click', {
          dimension: dest,
          meta: {
            origin_card: dest,
            destination: dest,
            href: href
          }
        });
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTestDayMetrics);
  } else {
    initTestDayMetrics();
  }
})();