(function (window) {
  'use strict';

  // ====================================================================
  // 1. Dynamic Sticky Header & Stepper Offset Synchronisation
  // ====================================================================
  const stepperBar = document.querySelector('.tdg-stepper-bar');

  function syncStickyOffsets() {
    const header = document.querySelector('.site-header');
    const headerHeight = header ? Math.round(header.getBoundingClientRect().height) : 77;
    const stepperHeight = stepperBar ? Math.round(stepperBar.getBoundingClientRect().height) : 58;

    document.documentElement.style.setProperty('--pds-header-height', headerHeight + 'px');
    document.documentElement.style.setProperty('--pds-stepper-height', stepperHeight + 'px');
    return headerHeight + stepperHeight + 32;
  }

  syncStickyOffsets();
  window.addEventListener('resize', syncStickyOffsets);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(syncStickyOffsets);
  }

  // ====================================================================
  // 2. Stage-Specific Instructor Tips (Unified via PDS_TIP_HELPERS)
  // ====================================================================
  const TIPS_STORAGE_KEY = 'pds_instructor_tips_v1';
  const tipHelpers = window.PDS_TIP_HELPERS || null;
  const stagesContainer = document.getElementById('stages-container');

  const DEFAULT_TIPS = [
    { id: '1.1', stage: 1, minor: 1, active: true, title: 'Warm-Up Perspective', body: 'Don\u2019t treat the warm-up hour like a mini-test. If you make a silly mistake on the drive to the test centre, let it go\u2014better to get it out of your system before the examiner gets in!' },
    { id: '1.2', stage: 1, minor: 2, active: true, title: 'Mirror Check Habit', body: 'Set your mirrors in the exact seat position you will drive in, not slouched or stretched\u2014small posture shifts change blind spots.' },
    { id: '2.1', stage: 2, minor: 1, active: true, title: 'Calm Arrival', body: 'Remember that the examiner isn\u2019t trying to catch you out\u2014they\u2019re simply assessing whether you can drive safely and independently. Take a slow breath when they call your name.' },
    { id: '3.1', stage: 3, minor: 1, active: true, title: 'Keep Moving Forward', body: 'If you\u2019re unsure of the exact wording on the \u2018Tell Me\u2019 question, don\u2019t panic\u2014it\u2019s only a single driving fault (minor), not a test fail. Keep your head up and move straight on to getting settled in the seat.' },
    { id: '4.1', stage: 4, minor: 1, active: true, title: 'Observation Over Speed', body: 'During any manoeuvre, observation beats speed every single time. If a pedestrian walks behind you or a car approaches, pause, let them clear, and take a fresh look around before continuing.' },
    { id: '5.1', stage: 5, minor: 1, active: true, title: 'Eyes Up on Sat Nav', body: 'Don\u2019t glue your eyes to the sat nav screen. Glance at it the same way you check your speedometer\u2014quick look, then eyes back up scanning far down the road for hazards and road markings.' },
    { id: '6.1', stage: 6, minor: 1, active: true, title: 'Value the Debrief', body: 'Whether it\u2019s a pass or a \u2018not quite yet\u2019, listen carefully to the debrief\u2014it\u2019s gold dust for either your first few weeks driving solo or for nailing your next test.' }
  ];

  function getTips() {
    let baseTips = DEFAULT_TIPS.slice();
    try {
      const raw = localStorage.getItem(TIPS_STORAGE_KEY);
      if (raw) {
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed) && parsed.length) {
          baseTips = parsed.filter(function (t) {
            return t && t.title !== 'Build Calm, Independent Driving Habits Before Test Day';
          });
        }
      }
    } catch (e) { }

    if (!tipHelpers || !tipHelpers.getManagedTip) return baseTips;

    return baseTips.map(function (t) {
      const managed = tipHelpers.getManagedTip(String(t.id));
      if (!managed) return t;
      return Object.assign({}, t, {
        title: managed.title || t.title,
        body: managed.body || t.body,
        ab_enabled: Boolean(managed.ab_enabled),
        title_b: managed.title_b || '',
        body_b: managed.body_b || '',
        active: managed.active !== false
      });
    });
  }

  function renderStageTips() {
    if (!tipHelpers || !tipHelpers.renderTipCardHtml) return;

    const openIds = new Set();
    if (stagesContainer) {
      stagesContainer.querySelectorAll('.instructor-tip-wrap[data-tip-id]').forEach(function (wrap) {
        const panel = wrap.querySelector('.instructor-tip-panel');
        if (panel && !panel.hidden) {
          openIds.add(wrap.getAttribute('data-tip-id'));
        }
      });
    }

    const allTips = getTips();

    document.querySelectorAll('.tdg-stage-tips').forEach(function (slot) {
      const stageNum = parseInt(slot.getAttribute('data-stage-tips'), 10);
      const stageTips = allTips
        .filter(function (t) { return t && t.active !== false && parseInt(t.stage, 10) === stageNum; })
        .sort(function (a, b) { return (a.minor || 0) - (b.minor || 0); });

      if (!stageTips.length) {
        slot.innerHTML = '';
        return;
      }

      slot.innerHTML = stageTips.map(function (tip, idx) {
        const tipKey = String(tip.id || ('tdg-s' + stageNum + '-' + (idx + 1)));
        return tipHelpers.renderTipCardHtml({
          id: tipKey,
          heading: tip.title || ('Stage ' + stageNum + ' Tip'),
          body: tip.body,
          page: 'test-day.html',
          scope: 'test_day',
          extraClass: 'tdg-stage-tip-card',
          bodyIdPrefix: 'tdg-tip-body-',
          ariaLabel: 'Instructor Tip for Stage ' + stageNum,
          startOpen: openIds.has(tipKey),
          managed: tip
        });
      }).join('');
    });
  }

  if (tipHelpers && tipHelpers.bindTipContainer && stagesContainer) {
    tipHelpers.bindTipContainer(stagesContainer);
  }
  window.addEventListener('pds:managed-tips-updated', renderStageTips);

  // ====================================================================
  // 3. Stage Stepper & View Mode Controller
  // ====================================================================
  let currentStage = 1;
  let viewMode = 'step';
  const totalStages = 6;

  const stageCards = document.querySelectorAll('.tdg-stage-card');
  const stepPills = document.querySelectorAll('.tdg-step-pill');
  const btnModeStep = document.getElementById('btn-mode-step');
  const btnModeAll = document.getElementById('btn-mode-all');
  const btnPrevStage = document.getElementById('btn-prev-stage');
  const btnNextStage = document.getElementById('btn-next-stage');
  const stepNavControls = document.getElementById('step-nav-controls');
  const stepIndicatorText = document.getElementById('step-indicator-text');

  function dispatchStageStateChanged(method) {
    window.dispatchEvent(new CustomEvent('pds:test-day-stage-changed', {
      detail: {
        stage: currentStage,
        mode: viewMode,
        method: method || null
      }
    }));
  }

  function renderStages(shouldScroll) {
    stepPills.forEach(function (pill) {
      const stepNum = parseInt(pill.getAttribute('data-step'), 10);
      const isActive = viewMode === 'step' && stepNum === currentStage;
      pill.setAttribute('aria-selected', isActive ? 'true' : 'false');
      pill.classList.toggle('is-active', isActive);
    });

    stageCards.forEach(function (card) {
      const stageNum = parseInt(card.getAttribute('data-stage'), 10);
      card.classList.toggle('is-hidden', !(viewMode === 'all' || stageNum === currentStage));
    });

    if (viewMode === 'step') {
      if (btnModeStep) {
        btnModeStep.className = 'btn btn-sm btn-sage';
        btnModeStep.setAttribute('aria-pressed', 'true');
      }
      if (btnModeAll) {
        btnModeAll.className = 'btn btn-sm btn-secondary';
        btnModeAll.setAttribute('aria-pressed', 'false');
      }
      if (stepNavControls) {
        stepNavControls.classList.remove('is-hidden');
      }
    } else {
      if (btnModeAll) {
        btnModeAll.className = 'btn btn-sm btn-sage';
        btnModeAll.setAttribute('aria-pressed', 'true');
      }
      if (btnModeStep) {
        btnModeStep.className = 'btn btn-sm btn-secondary';
        btnModeStep.setAttribute('aria-pressed', 'false');
      }
      if (stepNavControls) {
        stepNavControls.classList.add('is-hidden');
      }
    }

    if (btnPrevStage) {
      btnPrevStage.disabled = currentStage <= 1;
    }
    if (stepIndicatorText) {
      stepIndicatorText.textContent = 'Stage ' + currentStage + ' of ' + totalStages;
    }

    if (shouldScroll) {
      const targetEl = document.getElementById('stage-' + currentStage);
      if (targetEl) {
        const y = targetEl.getBoundingClientRect().top + window.pageYOffset - syncStickyOffsets();
        window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
      }
    }
  }

  function goToStage(stageNum, shouldScroll, method) {
    currentStage = Math.max(1, Math.min(totalStages, stageNum));
    if (viewMode !== 'step') {
      viewMode = 'step';
    }
    renderStages(shouldScroll);

    if (method) {
      dispatchStageStateChanged(method);
    }

    const activePill = document.querySelector('.tdg-step-pill[data-step="' + currentStage + '"]');
    if (activePill && activePill.scrollIntoView) {
      activePill.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
    }
  }

  stepPills.forEach(function (pill) {
    pill.addEventListener('click', function () {
      goToStage(parseInt(this.getAttribute('data-step'), 10), true, 'stepper');
    });
  });

  if (btnModeStep) {
    btnModeStep.addEventListener('click', function () {
      if (viewMode === 'step') return;
      viewMode = 'step';
      renderStages(false);
      dispatchStageStateChanged('mode_step');
    });
  }

  if (btnModeAll) {
    btnModeAll.addEventListener('click', function () {
      if (viewMode === 'all') return;
      viewMode = 'all';
      renderStages(false);
      dispatchStageStateChanged('mode_all');
    });
  }

  if (btnPrevStage) {
    btnPrevStage.addEventListener('click', function () {
      if (currentStage > 1) {
        goToStage(currentStage - 1, true, 'prev');
      }
    });
  }

  if (btnNextStage) {
    btnNextStage.addEventListener('click', function () {
      if (currentStage < totalStages) {
        goToStage(currentStage + 1, true, 'next');
      } else {
        dispatchStageStateChanged('next_finish');
        const pitchSection = document.getElementById('mock-test-pitch');
        if (pitchSection) {
          pitchSection.scrollIntoView({ behavior: 'smooth' });
        }
      }
    });
  }

  // ====================================================================
  // 4. Test Day Readiness Checklist (localStorage Persisted)
  // ====================================================================
  const CHECKLIST_KEY = 'pds_test_day_checklist_v1';
  const checkboxes = document.querySelectorAll('.tdg-check-input');
  const checklistBadge = document.getElementById('checklist-badge');
  const checklistProgressBar = document.getElementById('checklist-progress-bar');
  const checklistCompleteMsg = document.getElementById('checklist-complete-msg');
  const btnResetChecklist = document.getElementById('btn-reset-checklist');
  const progressTrack = document.querySelector('.tdg-progress-track');

  function loadChecklist() {
    try {
      const saved = JSON.parse(localStorage.getItem(CHECKLIST_KEY) || '{}');
      checkboxes.forEach(function (box) {
        const key = box.getAttribute('data-item');
        if (key && saved[key]) {
          box.checked = true;
        }
      });
    } catch (e) { }
    updateChecklist();
  }

  function saveChecklist() {
    try {
      const state = {};
      checkboxes.forEach(function (box) {
        const key = box.getAttribute('data-item');
        if (key) {
          state[key] = box.checked;
        }
      });
      localStorage.setItem(CHECKLIST_KEY, JSON.stringify(state));
    } catch (e) { }
  }

  function updateChecklist() {
    const total = checkboxes.length;
    let checked = 0;

    checkboxes.forEach(function (box) {
      const label = box.closest('.tdg-check-label');
      if (box.checked) {
        checked++;
        if (label) label.classList.add('is-checked');
      } else {
        if (label) label.classList.remove('is-checked');
      }
    });

    const pct = total > 0 ? Math.round((checked / total) * 100) : 0;
    const isComplete = total > 0 && checked === total;

    if (progressTrack) {
      progressTrack.setAttribute('aria-valuenow', String(pct));
    }
    if (checklistBadge) {
      checklistBadge.textContent = checked + ' / ' + total + ' Ready';
    }
    if (checklistProgressBar) {
      checklistProgressBar.style.width = pct + '%';
    }
    if (checklistCompleteMsg) {
      checklistCompleteMsg.hidden = !isComplete;
    }
  }

  checkboxes.forEach(function (box) {
    box.addEventListener('change', function () {
      saveChecklist();
      updateChecklist();
    });
  });

  if (btnResetChecklist) {
    btnResetChecklist.addEventListener('click', function () {
      checkboxes.forEach(function (box) {
        box.checked = false;
      });
      saveChecklist();
      updateChecklist();
    });
  }

  // Initial render
  renderStageTips();
  loadChecklist();
  renderStages(false);
})(window);