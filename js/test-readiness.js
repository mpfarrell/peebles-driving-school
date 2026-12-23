(function (window) {
  'use strict';

  var STORAGE_KEY = 'pds_test_readiness_v1';
  var ENGAGED_KEY = 'pds_test_readiness_engaged';
  var FUNNEL_NAME = 'test_readiness_funnel';
  var PAGE_NAME = 'test-readiness.html';

  var TIERS = {
    0: {
      badge: '0 of 6 Checkpoints Met',
      title: 'Tick Your Current Strengths Above',
      copy: 'Select each statement above that applies to your recent drives to see where you stand and which preparation step will give you the biggest boost before test day.',
      actions: [
        { label: 'Explore Test Route Guidance', href: 'test-routes.html', style: 'btn-sage', dest: 'test-routes' },
        { label: 'Practise \u201cShow Me, Tell Me\u201d', href: 'show-me-tell-me.html', style: 'btn-secondary', dest: 'show-me-tell-me' }
      ]
    },
    low: {
      badgeSuffix: ' of 6 Checkpoints Met \u2014 Building Foundations',
      title: 'Keep Building Core Test Standards',
      copy: 'You have solid building blocks in place, so focus on regular lessons and targeted practice around junctions, manoeuvres, and safety checks before booking a mock test.',
      actions: [
        { label: 'Book a Lesson or Assessment', href: 'contact-us.html', style: 'btn-sage', dest: 'contact-us' },
        { label: 'Practise \u201cShow Me, Tell Me\u201d', href: 'show-me-tell-me.html', style: 'btn-secondary', dest: 'show-me-tell-me' }
      ]
    },
    mid: {
      badgeSuffix: ' of 6 Checkpoints Met \u2014 Getting Close',
      title: 'Nearly There \u2014 Polish Your Gaps & Mock Test',
      copy: 'Most of your core routines are coming together. Target your remaining unchecked items on Peebles and Galashiels roads and complete a full mock test under examiner conditions.',
      actions: [
        { label: 'Explore Test Route Guidance', href: 'test-routes.html', style: 'btn-sage', dest: 'test-routes' },
        { label: 'Read Test Day Guide', href: 'test-day.html', style: 'btn-secondary', dest: 'test-day' }
      ]
    },
    high: {
      badgeSuffix: ' of 6 Checkpoints Met \u2014 Test-Ready Standard',
      title: 'Strong Test Readiness \u2014 Confirm With Your Instructor',
      copy: 'You are meeting the core DVSA standards consistently. Review the Practical Test Day Guide and confirm final test-day logistics with Ian or Martin.',
      actions: [
        { label: 'Read Test Day Guide', href: 'test-day.html', style: 'btn-sage', dest: 'test-day' },
        { label: 'Contact Peebles Driving School', href: 'contact-us.html', style: 'btn-secondary', dest: 'contact-us' }
      ]
    }
  };

  function getTierKey(count) {
    if (count <= 0) return 'zero';
    if (count <= 2) return 'low';
    if (count <= 4) return 'mid';
    return 'high';
  }

  function readStorage(key) {
    try {
      return window.localStorage.getItem(key);
    } catch (e) {
      return null;
    }
  }

  function writeStorage(key, value) {
    try {
      window.localStorage.setItem(key, value);
    } catch (e) {}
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

  function emitMetric(eventName, extra) {
    var metrics = window.PDSMetrics;
    if (!metrics || typeof metrics.track !== 'function') return;

    var opts = extra || {};
    var payload = {
      category: FUNNEL_NAME,
      event: eventName,
      page: PAGE_NAME,
      instructor: 'general',
      dimension: opts.dimension !== undefined ? String(opts.dimension) : 'readiness',
      meta: Object.assign({
        origin_funnel: FUNNEL_NAME,
        origin_page: PAGE_NAME
      }, opts.meta || {})
    };
    if (opts.value !== undefined) payload.value = opts.value;

    metrics.track(payload);
  }

  function setHandoffContext(dest) {
    var metrics = window.PDSMetrics;
    if (metrics && typeof metrics.setContext === 'function') {
      metrics.setContext({
        origin_funnel: FUNNEL_NAME,
        origin_page: PAGE_NAME,
        origin_card: dest
      });
    }
  }

  function loadSavedState() {
    var raw = readStorage(STORAGE_KEY);
    if (!raw) return {};
    try {
      var parsed = JSON.parse(raw);
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch (e) {
      return {};
    }
  }

  function saveState(checkboxes) {
    var state = {};
    checkboxes.forEach(function (box) {
      var key = box.value || box.id;
      if (key) state[key] = Boolean(box.checked);
    });
    writeStorage(STORAGE_KEY, JSON.stringify(state));
  }

  function renderActions(actionsEl, actions) {
    if (!actionsEl) return;
    actionsEl.innerHTML = actions.map(function (act) {
      return '<a href="' + act.href + '" class="btn ' + act.style + '" data-readiness-nav="' + act.dest + '">' + act.label + ' &rarr;</a>';
    }).join('');
  }

  function initTestReadiness(doc) {
    var d = doc || document;
    var checkboxes = Array.prototype.slice.call(d.querySelectorAll('.readiness-checkbox'));
    var badgeEl = d.getElementById('readinessTierBadge');
    var titleEl = d.getElementById('readinessVerdictTitle');
    var copyEl = d.getElementById('readinessVerdictCopy');
    var actionsEl = d.getElementById('readinessActions');
    var resetBtn = d.getElementById('readinessResetBtn');
    var checklistEl = d.getElementById('readinessChecklist');

    var saved = loadSavedState();
    checkboxes.forEach(function (box) {
      var key = box.value || box.id;
      if (key && saved[key]) {
        box.checked = true;
      }
    });

    var highWater = checkboxes.filter(function (cb) { return cb.checked; }).length;

    function syncUI() {
      var total = checkboxes.length;
      var checkedCount = 0;

      checkboxes.forEach(function (box) {
        if (box.checked) checkedCount += 1;
        var card = box.closest('.readiness-item');
        if (card) card.classList.toggle('is-checked', box.checked);
      });

      if (checkedCount > highWater) highWater = checkedCount;

      var tierKey = getTierKey(checkedCount);
      var tier = tierKey === 'zero' ? TIERS[0] : TIERS[tierKey];

      if (badgeEl) {
        badgeEl.textContent = tierKey === 'zero'
          ? tier.badge
          : (checkedCount + tier.badgeSuffix);
      }
      if (titleEl) titleEl.textContent = tier.title;
      if (copyEl) copyEl.textContent = tier.copy;
      if (resetBtn) resetBtn.hidden = checkedCount === 0;
      renderActions(actionsEl, tier.actions);

      return { checkedCount: checkedCount, total: total, tier: tierKey, highWater: highWater };
    }

    var initial = syncUI();

    checkboxes.forEach(function (box) {
      box.addEventListener('change', function () {
        saveState(checkboxes);
        var summary = syncUI();

        if (!hasEngaged()) {
          markEngaged();
          emitMetric('readiness_engage', {
            dimension: 'checkpoint_' + (box.value || box.id),
            meta: { origin_card: 'readiness_checklist' }
          });
        }

        emitMetric('readiness_item', {
          dimension: 'checkpoint_' + (box.value || box.id),
          value: summary.checkedCount,
          meta: {
            origin_card: 'checkpoint_' + (box.value || box.id),
            checkpoint: box.value || box.id,
            state: box.checked ? 'checked' : 'unchecked',
            score: summary.checkedCount + '_of_' + summary.total,
            tier: summary.tier,
            high_water: summary.highWater
          }
        });

        if (summary.total > 0 && summary.checkedCount === summary.total) {
          emitMetric('readiness_complete', {
            dimension: summary.total + '_of_' + summary.total,
            value: summary.checkedCount,
            meta: {
              origin_card: 'readiness_complete',
              tier: summary.tier
            }
          });
        }

        if (window.dispatchEvent && typeof window.CustomEvent === 'function') {
          window.dispatchEvent(new window.CustomEvent('pds:test-readiness-changed', {
            detail: summary
          }));
        }
      });
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        checkboxes.forEach(function (box) { box.checked = false; });
        saveState(checkboxes);
        var summary = syncUI();

        emitMetric('readiness_reset', {
          dimension: '0_of_' + summary.total,
          value: 0,
          meta: { origin_card: 'readiness_reset' }
        });

        if (window.dispatchEvent && typeof window.CustomEvent === 'function') {
          window.dispatchEvent(new window.CustomEvent('pds:test-readiness-changed', {
            detail: summary
          }));
        }
      });
    }

    if (checklistEl) {
      checklistEl.addEventListener('click', function (e) {
        var link = e.target.closest('[data-readiness-card-link]');
        if (!link) return;
        var dest = link.getAttribute('data-readiness-card-link') || 'unknown';
        setHandoffContext(dest);
        emitMetric('cta_click', {
          dimension: dest,
          meta: {
            origin_card: 'card_' + dest,
            destination: dest,
            href: link.getAttribute('href') || ''
          }
        });
      });
    }

    if (actionsEl) {
      actionsEl.addEventListener('click', function (e) {
        var link = e.target.closest('[data-readiness-nav]');
        if (!link) return;
        var dest = link.getAttribute('data-readiness-nav') || 'unknown';
        setHandoffContext(dest);
        emitMetric('cta_click', {
          dimension: dest,
          meta: {
            origin_card: 'action_' + dest,
            destination: dest,
            href: link.getAttribute('href') || ''
          }
        });
      });
    }

    return initial;
  }

  window.PDSTestReadiness = { init: initTestReadiness };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { initTestReadiness(document); });
  } else {
    initTestReadiness(document);
  }
})(window);