// ==========================================================================
// js/show-me-tell-me.js
// 1. Confidence measure for determining which service to offer based on results
//    Confidence threshold (`70%` out of 21 questions = `15` or more marked confident)
//      Confidence `>= 70%` (`>= 15 / 21`): Show a **Mock Driving Test** CTA linking
//      to `contact-us.html?type=mock&source=smtm&choice=mock_70_plus#enquiry-form`
//      (and logging `smtm_funnel` / `cta_click` with `choice: 'mock_70_plus'`).
//
//      Confidence `< 70%` (`< 15 / 21`): Show a **Driving Lessons / Coaching**
//      CTA linking to `contact-us.html?type=assessment&source=smtm&choice=lessons_under_70#enquiry-form`
//      (and logging `smtm_funnel` / `cta_click` with `choice: 'lessons_under_70'`).
//
// 2. Official DVSA "Show Me, Tell Me" Question Bank
//    - 14 "Tell Me" questions (asked at the start of the practical test)
//    - 7 "Show Me" questions (asked while driving on the practical test)
//
// 3. Interactive Trainer Controller & Telemetry (Sticky top bar, 1x2 Test-Day /
//    3x7 Full List, 3-stage bank filter, TM-n/SM-n matrix, reveal, layout.js
//    tip voting, confidence persistence, and smtm_funnel analytics)
// ==========================================================================


(function () {
  const THRESHOLD = 0.70;
  const CONFIDENCE_STORAGE_KEY = 'pds_smtm_confidence_v1';
  const METRICS_SESSION_KEY = 'pds_smtm_session_metrics_v1';
  const FUNNEL_NAME = 'smtm_funnel';
  const PAGE_NAME = 'show-me-tell-me.html';

  function readJsonStorage(storage, key, fallback) {
    try {
      const raw = storage.getItem(key);
      if (!raw) return fallback;
      const parsed = JSON.parse(raw);
      return parsed ?? fallback;
    } catch (e) {
      return fallback;
    }
  }

  function writeJsonStorage(storage, key, value) {
    try {
      storage.setItem(key, JSON.stringify(value));
    } catch (e) {
      // Ignore storage errors in restricted browsing modes
    }
  }

  function getSessionMetricsState() {
    const state = readJsonStorage(sessionStorage, METRICS_SESSION_KEY, {});
    return {
      engaged: Boolean(state.engaged),
      highWater: Number.isFinite(state.highWater) ? state.highWater : 0,
      revealedIds: Array.isArray(state.revealedIds) ? state.revealedIds : []
    };
  }

  function saveSessionMetricsState(patch) {
    const next = Object.assign(getSessionMetricsState(), patch);
    writeJsonStorage(sessionStorage, METRICS_SESSION_KEY, next);
    return next;
  }

  function trackMetric(eventName, dimension, extraMeta) {
    const metrics = window.PDSMetrics;
    if (!metrics || typeof metrics.track !== 'function') return;

    const meta = Object.assign({
      origin_funnel: FUNNEL_NAME,
      origin_page: PAGE_NAME
    }, extraMeta || {});

    metrics.track({
      category: FUNNEL_NAME,
      event: eventName,
      page: PAGE_NAME,
      instructor: 'general',
      dimension: String(dimension || 'general'),
      meta: meta
    });
  }

  function setHandoffContext(originCard, destination) {
    const metrics = window.PDSMetrics;
    if (metrics && typeof metrics.setContext === 'function') {
      metrics.setContext({
        origin_funnel: FUNNEL_NAME,
        origin_page: PAGE_NAME,
        origin_card: originCard,
        destination: destination
      });
    }
  }

  function getValidQuestionIds() {
    const questions = Array.isArray(window.PDS_SMTM_QUESTIONS) ? window.PDS_SMTM_QUESTIONS : [];
    return new Set(questions.map((q) => q.id));
  }

  function loadConfidentSet() {
    const raw = readJsonStorage(localStorage, CONFIDENCE_STORAGE_KEY, []);
    if (!Array.isArray(raw)) return new Set();
    const validIds = getValidQuestionIds();
    if (validIds.size === 0) return new Set(raw);
    return new Set(raw.filter((id) => validIds.has(id)));
  }

  function saveConfidentSet(set) {
    const questions = Array.isArray(window.PDS_SMTM_QUESTIONS) ? window.PDS_SMTM_QUESTIONS : [];
    const total = questions.length;
    const validIds = getValidQuestionIds();
    const filtered = Array.from(set).filter((id) => validIds.size === 0 || validIds.has(id));
    const count = Math.min(filtered.length, total);
    const pct = total > 0 ? Math.round((count / total) * 100) : 0;

    writeJsonStorage(localStorage, CONFIDENCE_STORAGE_KEY, filtered);

    const sessionState = getSessionMetricsState();
    if (count > sessionState.highWater) {
      saveSessionMetricsState({ highWater: count });
    }

    window.dispatchEvent(new CustomEvent('pds:smtm-confidence-changed', {
      detail: { count, total, pct }
    }));
  }

  function buildCtaConfig(confidentCount, totalQuestions) {
    const ratio = totalQuestions > 0 ? confidentCount / totalQuestions : 0;
    const pct = Math.round(ratio * 100);

    if (ratio >= THRESHOLD) {
      return {
        tierKey: 'mock_70_plus',
        eyebrow: `Confidence: ${pct}% (${confidentCount}/${totalQuestions}) — Ready to Test Under Pressure`,
        title: 'Book a Mock Driving Test Around Peebles or Galashiels',
        copy: 'You are scoring 70% or higher on your Show Me, Tell Me checks. Put your knowledge and local road skills together in a realistic mock test.',
        href: 'contact-us.html?type=mock&source=smtm&choice=mock_70_plus#enquiry-form',
        label: 'Book a Mock Test',
        btnClass: 'btn-primary'
      };
    }

    return {
      tierKey: 'lessons_under_70',
      eyebrow: `Confidence: ${pct}% (${confidentCount}/${totalQuestions}) — Build Steady Foundations`,
      title: 'Book Driving Lessons or a Targeted Coaching Session',
      copy: 'Under 70% marked confident so far—pick off the remaining checks a few at a time and book lessons tailored to build calm, consistent habits.',
      href: 'contact-us.html?type=assessment&source=smtm&choice=lessons_under_70#enquiry-form',
      label: 'Enquire About Driving Lessons',
      btnClass: 'btn-sage'
    };
  }

  function renderSmtmConfidenceCta() {
    const mount = document.getElementById('smtmConfidenceCta');
    const questions = window.PDS_SMTM_QUESTIONS;
    if (!mount || !Array.isArray(questions) || questions.length === 0) return;

    const total = questions.length;
    const confidentCount = loadConfidentSet().size;
    const cfg = buildCtaConfig(confidentCount, total);

    mount.innerHTML = `
      <div class="card card-accent-top smtm-confidence-cta-card">
        <div class="mock-pitch-body">
          <div class="mock-pitch-copy">
            <span class="eyebrow">${cfg.eyebrow}</span>
            <h3>${cfg.title}</h3>
            <p>${cfg.copy}</p>
          </div>
          <div class="mock-pitch-cta">
            <a href="${cfg.href}"
               class="btn ${cfg.btnClass}"
               data-smtm-cta="${cfg.tierKey}">${cfg.label} &rarr;</a>
          </div>
        </div>
      </div>
    `;
  }

  document.addEventListener('DOMContentLoaded', () => {
    renderSmtmConfidenceCta();

    document.addEventListener('click', (e) => {
      const link = e.target.closest('#smtmConfidenceCta [data-smtm-cta]');
      if (!link) return;
      const choiceVal = link.getAttribute('data-smtm-cta') || 'general';
      setHandoffContext(choiceVal, 'contact-us.html');
      trackMetric('cta_click', choiceVal, {
        origin_card: choiceVal,
        choice: choiceVal,
        destination: 'contact-us.html'
      });
    });

    window.addEventListener('pds:smtm-confidence-changed', renderSmtmConfidenceCta);
  });

  window.PDS_SMTM_STORAGE = {
    CONFIDENCE_STORAGE_KEY,
    METRICS_SESSION_KEY,
    loadConfidentSet,
    saveConfidentSet,
    getSessionMetricsState,
    saveSessionMetricsState,
    trackMetric,
    setHandoffContext
  };
})();

// 2. Question bank rendered into show-me-tell-me.html
window.PDS_SMTM_QUESTIONS = [
  // TELL ME QUESTIONS (14) — Asked before you start driving
  {
    id: 'tm-01',
    type: 'tell',
    number: 1,
    question: 'Tell me how you’d check that the brakes are working before starting a journey.',
    answer: 'Brakes should not feel spongy or slack. Brakes should be tested as you set off. Vehicle should not pull to one side.',
    tip: 'On test day, simply explain the check verbally—you do not need to drive forward to demonstrate it unless asked.'
  },
  {
    id: 'tm-02',
    type: 'tell',
    number: 2,
    question: 'Tell me where you’d find the information for the recommended tyre pressures for this car and how tyre pressures should be checked.',
    answer: 'Manufacturer’s guide (or the sticker inside the driver/passenger door sill or fuel filler flap). Use a reliable pressure gauge, check and adjust pressures when tyres are cold, don’t forget the spare tyre (if fitted), and remember to refit valve caps.',
    tip: 'Electric vehicles like the Renault Zoe often carry slightly higher front/rear pressures due to battery weight—always check the door-pillar plate.'
  },
  {
    id: 'tm-03',
    type: 'tell',
    number: 3,
    question: 'Tell me how you make sure your head restraint is correctly adjusted so it provides the best protection in the event of a crash.',
    answer: 'The head restraint should be adjusted so the rigid part of the head restraint is at least as high as the eye or top of the ears, and as close to the back of the head as is comfortable. Note: Some restraints might not be adjustable.',
    tip: 'Adjust yours during your cockpit drill before starting—the examiner may ask this right after you get settled.'
  },
  {
    id: 'tm-04',
    type: 'tell',
    number: 4,
    question: 'Tell me how you’d check the tyres to ensure that they have sufficient tread depth and that their general condition is safe to use on the road.',
    answer: 'No cuts and bulges, 1.6mm of tread depth across the central three-quarters of the breadth of the tyre, and around the entire outer circumference of the tyre.',
    tip: 'You can mention checking the built-in tread wear indicator bars inside the main grooves.'
  },
  {
    id: 'tm-05',
    type: 'tell',
    number: 5,
    question: 'Tell me how you’d check that the headlights and tail lights are working. You don’t need to exit the vehicle.',
    answer: 'Explain you’d operate the switch (turn on ignition if necessary), then walk round vehicle to check them (or check reflection in a garage door/window).',
    tip: 'Because this is a "Tell Me" question, say what you would do—you do not need to leave your seat.'
  },
  {
    id: 'tm-06',
    type: 'tell',
    number: 6,
    question: 'Tell me how you’d know if there was a problem with your anti-lock braking system.',
    answer: 'Warning light should illuminate on the dashboard instrument panel if there is a fault with the anti-lock braking system (ABS).',
    tip: 'The amber ABS light briefly illuminates during ignition start-up as a bulb check and should go out within a couple of seconds.'
  },
  {
    id: 'tm-07',
    type: 'tell',
    number: 7,
    question: 'Tell me how you’d check the direction indicators are working. You don’t need to exit the vehicle.',
    answer: 'Explain you’d operate the switch (turn on ignition if necessary), or press the hazard warning lights switch, and then walk round vehicle to check all indicators are flashing.',
    tip: 'Using the hazard switch lets you check all four corners in a single walk-around.'
  },
  {
    id: 'tm-08',
    type: 'tell',
    number: 8,
    question: 'Tell me how you’d check the brake lights are working on this car.',
    answer: 'Explain you’d operate the brake pedal, make use of reflections in windows or doors, or ask someone to help.',
    tip: 'Remember the ignition must be switched on for brake lights to illuminate on most modern cars.'
  },
  {
    id: 'tm-09',
    type: 'tell',
    number: 9,
    question: 'Tell me how you’d check the power-assisted steering is working before starting a journey.',
    answer: 'If the steering becomes heavy, the system may not be working properly. Before starting a journey, 2 simple checks can be made: gentle pressure on the steering wheel, maintained while the engine/motor is started, should result in a slight but noticeable movement as the system begins to operate. Alternatively, turning the steering wheel just after moving off will give an immediate indication that the power assistance is functioning.',
    tip: 'Both methods are equally valid—pick whichever explanation feels easiest for you to remember.'
  },
  {
    id: 'tm-10',
    type: 'tell',
    number: 10,
    question: 'Tell me how you’d switch on the rear fog light(s) and explain when you’d use it/them. You don’t need to exit the vehicle.',
    answer: 'Operate switch (turn on dipped headlights and ignition if necessary). Check warning light is on. Explain use: when visibility is seriously reduced (generally less than 100 metres), and switch off when visibility improves so you don’t dazzle drivers behind.',
    tip: 'Mentioning the 100-metre visibility rule and switching them off afterwards shows full understanding.'
  },
  {
    id: 'tm-11',
    type: 'tell',
    number: 11,
    question: 'Tell me how you switch your headlight from dipped to main beam and explain how you’d know the main beam is on.',
    answer: 'Operate switch (with ignition or engine on), check with main beam warning light (the blue headlamp symbol on the dashboard).',
    tip: 'Be ready to demonstrate pushing or pulling the indicator stalk if asked, then return it to dipped beam immediately.'
  },
  {
    id: 'tm-12',
    type: 'tell',
    number: 12,
    question: 'Open the bonnet and tell me how you’d check that the engine has sufficient oil.',
    answer: 'Identify dipstick/oil level indicator, describe check of oil level against the high and low markers (wipe clean, re-insert fully, withdraw and check level is between min and max on level ground with a cold/settled engine).',
    tip: 'If taking your test in an electric vehicle (like the Renault Zoe), this question won’t be selected as EVs have no engine oil dipstick.'
  },
  {
    id: 'tm-13',
    type: 'tell',
    number: 13,
    question: 'Open the bonnet and tell me how you’d check that you have a safe level of hydraulic brake fluid.',
    answer: 'Identify brake fluid reservoir and check the fluid level against the high and low (MAX / MIN) markings on the translucent tank.',
    tip: 'Never unscrew the brake fluid cap during the check—point to the MAX/MIN markings on the side of the reservoir.'
  },
  {
    id: 'tm-14',
    type: 'tell',
    number: 14,
    question: 'Open the bonnet and tell me how you’d check that you have a safe level of engine coolant.',
    answer: 'Identify high and low (MAX / MIN) level markings on the header tank where fitted or radiator filler cap, and describe how to top up to correct level (only when the engine/system is completely cold).',
    tip: 'Always emphasise waiting until cold before removing a pressurised coolant cap.'
  },

  // SHOW ME QUESTIONS (7) — Asked while driving
  {
    id: 'sm-01',
    type: 'show',
    number: 1,
    question: 'When it’s safe to do so, can you show me how you wash and clean the rear windscreen?',
    answer: 'Operate the rear wiper/washer control stalk to spray washer fluid and wipe the rear glass, then switch off once clear.',
    tip: 'Wait for a straight, clear stretch of road—never rush a Show Me action while approaching a roundabout, junction, or bend.'
  },
  {
    id: 'sm-02',
    type: 'show',
    number: 2,
    question: 'When it’s safe to do so, can you show me how you wash and clean the front windscreen?',
    answer: 'Pull/operate the windscreen washer stalk towards you (or press the end button, depending on the car) to spray fluid and wipe the front screen clean.',
    tip: 'Keep your eyes on the road ahead—use peripheral vision and muscle memory rather than looking down at the stalk.'
  },
  {
    id: 'sm-03',
    type: 'show',
    number: 3,
    question: 'When it’s safe to do so, can you show me how you’d switch on your dipped headlights?',
    answer: 'Turn the rotary headlight switch (on the stalk or dashboard dial) to the dipped beam symbol and check the green dashboard indicator.',
    tip: 'If the car is set to AUTO lights, rotate the switch manually to the dipped-beam position so you clearly demonstrate control.'
  },
  {
    id: 'sm-04',
    type: 'show',
    number: 4,
    question: 'When it’s safe to do so, can you show me how you’d set the rear demister?',
    answer: 'Press the rear heated windscreen button (rectangular symbol with three wavy upward arrows) on the climate control panel, then switch off once demonstrated.',
    tip: 'Familiarise yourself with its exact position before test day so you only need a split-second glance when the road ahead is clear.'
  },
  {
    id: 'sm-05',
    type: 'show',
    number: 5,
    question: 'When it’s safe to do so, can you show me how you’d operate the horn?',
    answer: 'Press the centre pad (or horn symbol area) of the steering wheel firmly for a brief tap when safe and legal to do so.',
    tip: 'Avoid sounding the horn near horses, cyclists, pedestrians, or in stationary queues where it could startle someone.'
  },
  {
    id: 'sm-06',
    type: 'show',
    number: 6,
    question: 'When it’s safe to do so, can you show me how you’d demist the front windscreen?',
    answer: 'Set the air-direction dial/button to the front windscreen symbol (fan-shaped icon with three wavy arrows), turn fan speed up, and set temperature/A/C to clear mist quickly.',
    tip: 'On cars with a dedicated MAX front demist button, pressing that single button sets fan, heat, and airflow automatically.'
  },
  {
    id: 'sm-07',
    type: 'show',
    number: 7,
    question: 'When it’s safe to do so, can you show me how you’d open and close the side window?',
    answer: 'Press down briefly on the driver’s electric window switch on the door armrest to lower the glass, then pull up to close it smoothly.',
    tip: 'You only need to open it a couple of inches before closing it again.'
  }
];


// 3. Interactive Trainer Controller (Sticky Top Bar + 1x2 Test-Day / 3x7 Full List + layout.js Tips + Telemetry)
(function () {
  const CONFIDENCE_STORAGE_KEY = 'pds_smtm_confidence_v1';
  const SESSION_METRICS_KEY = 'pds_smtm_session_metrics_v1';
  const BANK_LABELS = {
    tell: 'Tell Me (14)',
    show: 'Show Me (7)',
    all: 'All (21)'
  };

  let mode = 'sim';             // 'sim' | 'all'
  let bankFilter = 'all';       // 'all' | 'show' | 'tell'
  let currentPair = [];         // [tellQuestion, showQuestion]
  const revealedIds = new Set();

  function getQuestions() {
    return Array.isArray(window.PDS_SMTM_QUESTIONS) ? window.PDS_SMTM_QUESTIONS : [];
  }

  function loadConfidentSet() {
    try {
      const raw = JSON.parse(localStorage.getItem(CONFIDENCE_STORAGE_KEY) || '[]');
      return new Set(Array.isArray(raw) ? raw : []);
    } catch (e) {
      return new Set();
    }
  }

  function updateSessionHighWater(count) {
    try {
      const prev = JSON.parse(sessionStorage.getItem(SESSION_METRICS_KEY) || '{}');
      const highWater = Math.max(Number(prev.highWater) || 0, count);
      sessionStorage.setItem(SESSION_METRICS_KEY, JSON.stringify({ ...prev, highWater }));
    } catch (e) {
      // Ignore storage errors in restricted browsing modes
    }
  }

  function saveConfidentSet(set) {
    const questions = getQuestions();
    const total = questions.length;
    const validIds = new Set(questions.map((q) => q.id));
    const filtered = [];
    set.forEach((id) => {
      if (validIds.size === 0 || validIds.has(id)) filtered.push(id);
    });
    const count = filtered.length;
    const pct = total > 0 ? Math.round((count / total) * 100) : 0;

    try {
      localStorage.setItem(CONFIDENCE_STORAGE_KEY, JSON.stringify(filtered));
      updateSessionHighWater(count);
    } catch (e) {
      // Ignore storage errors in restricted browsing modes
    }
    window.dispatchEvent(new CustomEvent('pds:smtm-confidence-changed', {
      detail: { count, total, pct }
    }));
  }

  function emitSmtmEvent(eventName, choiceVal, extraMeta = {}) {
    const dimension = choiceVal || 'general';
    if (typeof window.PDS_TRACK_METRIC === 'function') {
      window.PDS_TRACK_METRIC({
        category: 'smtm_funnel',
        event: eventName,
        choice: dimension,
        instructor: 'general',
        page: 'show-me-tell-me.html',
        skip_page: true,
        meta: extraMeta
      });
      return;
    }
    if (window.PDSMetrics && typeof window.PDSMetrics.track === 'function') {
      window.PDSMetrics.track({
        category: 'smtm_funnel',
        event: eventName,
        page: 'show-me-tell-me.html',
        instructor: 'general',
        dimension,
        meta: extraMeta
      });
    }
  }

  window.PDS_SMTM_STORAGE = {
    loadConfidentSet,
    saveConfidentSet
  };

  function pickRandomPair({ prioritiseUnconfident = false } = {}) {
    const questions = getQuestions();
    const confidentSet = prioritiseUnconfident ? loadConfidentSet() : new Set();

    const pickFrom = (type) => {
      const pool = questions.filter((q) => q.type === type);
      if (pool.length === 0) return null;
      const remaining = prioritiseUnconfident
        ? pool.filter((q) => !confidentSet.has(q.id))
        : pool;
      const candidates = remaining.length > 0 ? remaining : pool;
      return candidates[Math.floor(Math.random() * candidates.length)];
    };

    currentPair = [pickFrom('tell'), pickFrom('show')].filter(Boolean);
  }

  function getVisibleQuestions() {
    if (mode === 'sim') {
      if (currentPair.length === 0) pickRandomPair();
      return currentPair;
    }
    const questions = getQuestions();
    if (bankFilter === 'all') return questions;
    return questions.filter((q) => q.type === bankFilter);
  }

  function updateSummaryUI(confidentSet) {
    const questions = getQuestions();
    const total = questions.length;
    const validIds = new Set(questions.map((q) => q.id));
    let count = 0;
    confidentSet.forEach((id) => { if (validIds.has(id)) count++; });
    const pct = total > 0 ? Math.round((count / total) * 100) : 0;

    const badge = document.getElementById('smtmConfidenceBadge');
    if (badge) badge.textContent = `${count} / ${total} (${pct}%)`;

    const fill = document.getElementById('smtmProgressFill');
    if (fill) {
      fill.style.width = `${pct}%`;
      const track = fill.closest('[role="progressbar"]');
      if (track) track.setAttribute('aria-valuenow', String(pct));
    }
  }

  function renderChipButton(q, isConfident) {
    const prefix = q.type === 'tell' ? 'TM' : 'SM';
    return `
      <button
        type="button"
        class="smtm-chip${isConfident ? ' is-confident' : ''}"
        data-smtm-jump="${q.id}"
        title="${q.question.replace(/"/g, '&quot;')}"
        aria-pressed="${isConfident ? 'true' : 'false'}"
      >${prefix}-${q.number}</button>
    `;
  }

  function renderMatrix(confidentSet) {
    const questions = getQuestions();
    const matrixMount = document.getElementById('smtmMatrixChips');
    if (matrixMount) {
      matrixMount.innerHTML = questions.map((q) => renderChipButton(q, confidentSet.has(q.id))).join('');
    }

    const tellMount = document.getElementById('smtmTellChips');
    const showMount = document.getElementById('smtmShowChips');
    if (tellMount) {
      tellMount.innerHTML = questions
        .filter((q) => q.type === 'tell')
        .map((q) => renderChipButton(q, confidentSet.has(q.id)))
        .join('');
    }
    if (showMount) {
      showMount.innerHTML = questions
        .filter((q) => q.type === 'show')
        .map((q) => renderChipButton(q, confidentSet.has(q.id)))
        .join('');
    }
  }

  function syncGridLayout() {
    const grid = document.getElementById('smtmGrid');
    if (!grid) return;
    const isSim = mode === 'sim';
    grid.classList.add('smtm-grid');
    grid.classList.toggle('smtm-grid--1x2', isSim);
    grid.classList.toggle('smtm-grid--3x7', !isSim);
  }

  function buildTipHtml(q, tipHelpers) {
    const managed = tipHelpers && typeof tipHelpers.getManagedTip === 'function'
      ? tipHelpers.getManagedTip(q.id)
      : null;
    if (managed && managed.active === false) return '';

    const labelPrefix = q.type === 'tell' ? `Tell Me #${q.number}` : `Show Me #${q.number}`;
    const bodyRaw = (managed && managed.body) ? managed.body : q.tip;
    if (!bodyRaw) return '';

    if (tipHelpers && typeof tipHelpers.renderTipCardHtml === 'function') {
      return tipHelpers.renderTipCardHtml({
        id: 'smtm-' + q.id,
        heading: (managed && managed.title) ? managed.title : `${labelPrefix} — Test-Day Tip`,
        body: bodyRaw,
        page: 'show-me-tell-me.html',
        scope: 'smtm_card',
        extraClass: 'smtm-question-tip',
        bodyIdPrefix: 'smtm-tip-body-',
        ariaLabel: `Instructor Tip for ${labelPrefix}`,
        startOpen: false,
        managed: managed || undefined
      });
    }

    return `<p style="margin-bottom: 0; font-size: 0.88rem; color: var(--text-muted, #5C534B);"><strong>Tip:</strong> ${bodyRaw}</p>`;
  }

  function renderCards(confidentSet) {
    const grid = document.getElementById('smtmGrid');
    if (!grid) return;

    const list = getVisibleQuestions();
    const tipHelpers = window.PDS_TIP_HELPERS;

    grid.innerHTML = list.map((q) => {
      const isConfident = confidentSet.has(q.id);
      const isOpen = revealedIds.has(q.id);
      const badgeLabel = q.type === 'tell' ? `Tell Me #${q.number}` : `Show Me #${q.number}`;
      const tipHtml = buildTipHtml(q, tipHelpers);

      return `
        <article id="smtm-card-${q.id}" class="card ${isConfident ? 'smtm-card-mastered' : 'smtm-card-unconfident'}" data-smtm-id="${q.id}">
          <div class="service-card-header">
            <span class="area-tag">${badgeLabel}</span>
            <button
              type="button"
              class="smtm-master-btn${isConfident ? ' is-mastered' : ''}"
              data-smtm-toggle="${q.id}"
              aria-pressed="${isConfident ? 'true' : 'false'}"
            >${isConfident ? '✓ Confident' : 'Mark Confident'}</button>
          </div>
          <p class="smtm-question-quote">&ldquo;${q.question}&rdquo;</p>
          <div id="smtm-ans-${q.id}" class="smtm-answer-box"${isOpen ? '' : ' hidden'}>
            <p style="margin-bottom: 0.65rem;"><strong>Model answer:</strong> ${q.answer}</p>
            ${tipHtml}
          </div>
          <div class="hero-actions" style="width: 100%; margin-top: auto;">
            <button
              type="button"
              class="btn btn-sm btn-secondary"
              data-smtm-reveal="${q.id}"
              aria-controls="smtm-ans-${q.id}"
              aria-expanded="${isOpen ? 'true' : 'false'}"
            >${isOpen ? 'Hide Model Answer &uarr;' : 'Reveal Model Answer &darr;'}</button>
          </div>
        </article>
      `;
    }).join('');

    if (tipHelpers) {
      if (typeof tipHelpers.bindTipContainer === 'function') {
        tipHelpers.bindTipContainer(grid);
      }
      if (typeof tipHelpers.syncTipContainerUI === 'function') {
        tipHelpers.syncTipContainerUI(grid);
      }
    }
  }

  function syncControls() {
    const modeSwitch = document.getElementById('smtmModeSwitch');
    const modeLabel = document.getElementById('smtmModeSwitchLabel');
    const pairBtn = document.getElementById('smtmMockPairBtn');
    const isAll = mode === 'all';

    if (modeSwitch) {
      modeSwitch.setAttribute('aria-checked', String(isAll));
    }
    if (modeLabel) {
      modeLabel.textContent = isAll ? 'Full List (21)' : 'Test Day';
    }
    if (pairBtn) {
      pairBtn.hidden = isAll;
    }

    document.querySelectorAll('[data-smtm-bank]').forEach((btn) => {
      const val = btn.getAttribute('data-smtm-bank');
      const active = isAll && bankFilter === val;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-pressed', String(active));
      btn.disabled = !isAll;
    });
  }

  function renderAll() {
    const confidentSet = loadConfidentSet();
    syncControls();
    syncGridLayout();
    renderCards(confidentSet);
    renderMatrix(confidentSet);
    updateSummaryUI(confidentSet);
  }

  document.addEventListener('DOMContentLoaded', () => {
    if (document.__pdsSmtmControllerBound) return;
    document.__pdsSmtmControllerBound = true;

    pickRandomPair();
    renderAll();

    const modeSwitch = document.getElementById('smtmModeSwitch');
    if (modeSwitch) {
      modeSwitch.addEventListener('click', () => {
        mode = mode === 'all' ? 'sim' : 'all';
        emitSmtmEvent('mode_switch', mode === 'all' ? 'full_list' : 'sim', { mode });
        renderAll();
      });
    }

    const pairBtn = document.getElementById('smtmMockPairBtn');
    if (pairBtn) {
      pairBtn.addEventListener('click', () => {
        mode = 'sim';
        pickRandomPair();
        emitSmtmEvent('simulate_pair', 'random_pair', { mode: 'sim' });
        renderAll();
      });
    }

    const resetBtn = document.getElementById('smtmResetConfidenceBtn');
    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        saveConfidentSet(new Set());
        emitSmtmEvent('reset_confidence', 'all');
        renderAll();
      });
    }

    document.querySelectorAll('[data-smtm-nav]').forEach((navLink) => {
      navLink.addEventListener('click', () => {
        emitSmtmEvent(navLink.getAttribute('data-smtm-nav') || 'nav_link', 'callout', {
          destination: navLink.getAttribute('href') || ''
        });
      });
    });

    window.addEventListener('pds:managed-tips-updated', renderAll);

    document.addEventListener('click', (e) => {
      const bankBtn = e.target.closest('[data-smtm-bank]');
      if (bankBtn) {
        const nextFilter = bankBtn.getAttribute('data-smtm-bank') || 'all';
        bankFilter = BANK_LABELS[nextFilter] ? nextFilter : 'all';
        mode = 'all';
        emitSmtmEvent('filter_select', bankFilter);
        renderAll();
        return;
      }

      const revealBtn = e.target.closest('[data-smtm-reveal]');
      if (revealBtn) {
        e.preventDefault();
        const raw = revealBtn.getAttribute('data-smtm-reveal') || '';
        const id = raw.replace(/^smtm-ans-/, '');
        if (!id) return;

        const nextOpen = !revealedIds.has(id);
        if (nextOpen) {
          revealedIds.add(id);
          emitSmtmEvent('reveal_answer', id);
        } else {
          revealedIds.delete(id);
        }

        const box = document.getElementById(`smtm-ans-${id}`);
        if (box) {
          if (nextOpen) {
            box.removeAttribute('hidden');
            box.hidden = false;
          } else {
            box.setAttribute('hidden', '');
            box.hidden = true;
          }
        }
        revealBtn.setAttribute('aria-expanded', String(nextOpen));
        revealBtn.innerHTML = nextOpen ? 'Hide Model Answer &uarr;' : 'Reveal Model Answer &darr;';
        return;
      }

      const toggleBtn = e.target.closest('[data-smtm-toggle]');
      if (toggleBtn) {
        const id = toggleBtn.getAttribute('data-smtm-toggle');
        const set = loadConfidentSet();
        const nowConfident = !set.has(id);
        if (nowConfident) {
          set.add(id);
        } else {
          set.delete(id);
        }
        saveConfidentSet(set);
        emitSmtmEvent(nowConfident ? 'mark_confident' : 'unmark_confident', id);
        renderAll();
        return;
      }

      const jumpBtn = e.target.closest('[data-smtm-jump]');
      if (jumpBtn) {
        const id = jumpBtn.getAttribute('data-smtm-jump');
        if (mode !== 'all' || bankFilter !== 'all') {
          mode = 'all';
          bankFilter = 'all';
          renderAll();
        }
        const card = document.getElementById(`smtm-card-${id}`);
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });
})();