(function (window) {
  'use strict';

  const TIPS_OVERRIDES_KEY = 'pds_tips_config_overrides_v1';
  const CHECKLIST_OVERRIDES_KEY = 'pds_checklist_config_overrides_v1';
  const VOTES_KEY = 'pds_tip_votes_v1';

  /**
   * Tip definitions keyed by "<stage>.<tip>" (e.g., "1.1", "4.2").
   * Multiple tips can have `active: true` for the same stage.
   */
  const DEFAULT_TIPS = [
    {
      id: '1.1',
      stage: 1,
      pages: ['test-day.html'],
      active: true,
      title: 'Pack Licence & Glasses the Night Before',
      body: 'Put your UK provisional photocard driving licence and glasses or contact lenses by your keys the night before so morning nerves never trigger a last-minute search.'
    },
    {
      id: '1.2',
      stage: 1,
      pages: ['test-day.html'],
      active: true,
      title: 'Set Mirrors Before Leaving the Warm-Up Area',
      body: 'Check that your door mirrors show the rear door handles and kerb or bay lines cleanly before driving toward the test centre.'
    },
    {
      id: '3.1',
      stage: 3,
      pages: ['test-day.html', 'show-me-tell-me.html'],
      active: true,
      title: 'Keep Bonnet & Control Checks Calm and Clear',
      body: 'Speak steadily when explaining a "Tell Me" check and wait for a safe, straight stretch before operating a "Show Me" control on the move.'
    },
    {
      id: '4.1',
      stage: 4,
      pages: ['test-day.html'],
      active: true,
      title: 'Don’t Let a Minor Mistake Snowball on Test Day',
      body: 'If you stall, miss a sat-nav turn, or take a wrong exit on a roundabout, keep driving safely and legally. Going the wrong way safely is not a fault—examiners simply re-route you.'
    },
    {
      id: '4.2',
      stage: 4,
      pages: ['test-day.html'],
      active: true,
      title: 'Complete Full Blind-Spot Checks After Stopping',
      body: 'Whether pulling away after a manoeuvre or moving off after an emergency stop, check all around including your blind spots before easing out.'
    },
    {
      id: '5.1',
      stage: 5,
      pages: ['test-day.html'],
      active: true,
      title: 'Treat Sat-Nav Glances Like Mirror Checks',
      body: 'Take quick, purposeful glances at the sat nav and prioritize road signs, markings, and hazards ahead. If you take the wrong lane, commit safely and let the route update.'
    },
    {
      id: '6.1',
      stage: 6,
      pages: ['test-day.html'],
      active: true,
      title: 'Use the Debrief to Shape Your Next Step',
      body: 'Whether you pass or need a targeted follow-up session, use the examiner’s feedback together with your instructor to note clear takeaways right away.'
    }
  ];

  /**
   * Configurable Test Day Readiness checklist items.
   * Set `active: false` to hide an item; total count adjusts dynamically.
   */
  const DEFAULT_CHECKLIST_ITEMS = [
    {
      id: 'licence',
      label: 'UK provisional photocard driving licence packed',
      active: true
    },
    {
      id: 'glasses',
      label: 'Glasses or contact lenses ready (if needed for 20m plate check)',
      active: true
    },
    {
      id: 'footwear',
      label: 'Flat-soled, comfortable driving shoes chosen',
      active: true
    },
    {
      id: 'breakfast',
      label: 'Steady breakfast & water planned (avoid excess caffeine)',
      active: true
    },
    {
      id: 'mirrors',
      label: 'Warm-up mirror check (door handles & kerb/bay lines clear)',
      active: true
    },
    {
      id: 'arrival',
      label: 'Arrive no more than 10 mins early & visit facilities',
      active: true
    },
    {
      id: 'smtm',
      label: 'Practised “Show Me, Tell Me” & bonnet safety checks',
      active: true
    },
    {
      id: 'mocktest',
      label: 'Completed a full-route Mock Test on Peebles/Galashiels roads',
      active: true
    }
  ];

  function getCurrentPageName() {
    const path = (window.location.pathname || '').split('/').pop();
    return path || 'index.html';
  }

  function loadJsonStorage(key) {
    try {
      const raw = localStorage.getItem(key);
      return raw ? JSON.parse(raw) : {};
    } catch (err) {
      return {};
    }
  }

  function saveJsonStorage(key, obj) {
    try {
      localStorage.setItem(key, JSON.stringify(obj || {}));
    } catch (err) {}
  }

  function loadOverrides() {
    return loadJsonStorage(TIPS_OVERRIDES_KEY);
  }

  function saveOverrides(overridesMap) {
    saveJsonStorage(TIPS_OVERRIDES_KEY, overridesMap);
  }

  function resetOverrides() {
    try {
      localStorage.removeItem(TIPS_OVERRIDES_KEY);
    } catch (err) {}
  }

  function getAllTips() {
    const overrides = loadOverrides();
    return DEFAULT_TIPS.map(function (tip) {
      return Object.assign({}, tip, overrides[tip.id] || {}, { id: tip.id });
    });
  }

  function getActiveTips(options) {
    const opts = options || {};
    const pageName = opts.page || getCurrentPageName();
    const stageFilter = opts.stage != null ? Number(opts.stage) : null;

    return getAllTips().filter(function (tip) {
      if (!tip.active) return false;
      const pageMatch = !Array.isArray(tip.pages) || tip.pages.length === 0 || tip.pages.indexOf(pageName) !== -1;
      if (!pageMatch) return false;
      if (stageFilter !== null && Number(tip.stage) !== stageFilter) return false;
      return true;
    });
  }

  function loadChecklistOverrides() {
    return loadJsonStorage(CHECKLIST_OVERRIDES_KEY);
  }

  function saveChecklistOverrides(overridesMap) {
    saveJsonStorage(CHECKLIST_OVERRIDES_KEY, overridesMap);
  }

  function getAllChecklistItems() {
    const overrides = loadChecklistOverrides();
    return DEFAULT_CHECKLIST_ITEMS.map(function (item) {
      return Object.assign({}, item, overrides[item.id] || {}, { id: item.id });
    });
  }

  function getActiveChecklistItems() {
    return getAllChecklistItems().filter(function (item) {
      return item.active !== false;
    });
  }

  function loadVotes() {
    return loadJsonStorage(VOTES_KEY);
  }

  function saveVotes(votesMap) {
    saveJsonStorage(VOTES_KEY, votesMap);
  }

  function recordTipVote(tipId, voteType) {
    const votes = loadVotes();
    const current = votes[tipId] || { good: 0, bad: 0, lastVote: null };

    if (current.lastVote === voteType) {
      return current;
    }

    if (current.lastVote === 'good' && current.good > 0) current.good -= 1;
    if (current.lastVote === 'bad' && current.bad > 0) current.bad -= 1;

    if (voteType === 'good') {
      current.good += 1;
      current.lastVote = 'good';
    } else if (voteType === 'bad') {
      current.bad += 1;
      current.lastVote = 'bad';
    }

    votes[tipId] = current;
    saveVotes(votes);
    return current;
  }

  window.TestDayTips = {
    DEFAULT_TIPS: DEFAULT_TIPS,
    DEFAULT_CHECKLIST_ITEMS: DEFAULT_CHECKLIST_ITEMS,
    getAllTips: getAllTips,
    getActiveTips: getActiveTips,
    loadOverrides: loadOverrides,
    saveOverrides: saveOverrides,
    resetOverrides: resetOverrides,
    getAllChecklistItems: getAllChecklistItems,
    getActiveChecklistItems: getActiveChecklistItems,
    loadChecklistOverrides: loadChecklistOverrides,
    saveChecklistOverrides: saveChecklistOverrides,
    loadVotes: loadVotes,
    recordTipVote: recordTipVote
  };
})(window);