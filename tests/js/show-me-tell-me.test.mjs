import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(value) {
  return JSON.parse(JSON.stringify(value));
}

function createMemoryStorage() {
  const store = new Map();
  return {
    getItem(k) { return store.has(k) ? store.get(k) : null; },
    setItem(k, v) { store.set(k, String(v)); },
    removeItem(k) { store.delete(k); },
    clear() { store.clear(); }
  };
}

function createFakeDom() {
  const elementsById = new Map();
  const docListeners = new Map();

  function makeClassList() {
    const set = new Set();
    return {
      add(cls) { set.add(cls); },
      toggle(cls, force) {
        if (force === undefined) {
          if (set.has(cls)) set.delete(cls);
          else set.add(cls);
        } else if (force) {
          set.add(cls);
        } else {
          set.delete(cls);
        }
      },
      contains(cls) { return set.has(cls); }
    };
  }

  function makeElement(tag, id = '', attrs = {}) {
    const el = {
      tagName: tag.toUpperCase(),
      id,
      hidden: false,
      disabled: false,
      style: {},
      textContent: '',
      innerHTML: '',
      attributes: { ...attrs },
      classList: makeClassList(),
      _listeners: new Map(),
      parent: null,
      addEventListener(type, fn) {
        if (!this._listeners.has(type)) this._listeners.set(type, []);
        this._listeners.get(type).push(fn);
      },
      dispatchEvent(ev) {
        ev.target = ev.target || this;
        const fns = this._listeners.get(ev.type) || [];
        for (const fn of fns) fn.call(this, ev);
      },
      getAttribute(name) {
        return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
      },
      setAttribute(name, val) {
        this.attributes[name] = String(val);
      },
      removeAttribute(name) {
        delete this.attributes[name];
      },
      closest(selector) {
        let cur = this;
        const attrMatch = /^#([A-Za-z0-9_-]+)\s+\[([^\]]+)\]$/.exec(selector);
        if (attrMatch) {
          const [, parentId, attrName] = attrMatch;
          while (cur) {
            if (cur.getAttribute(attrName) !== null) {
              let p = cur.parent;
              while (p) {
                if (p.id === parentId) return cur;
                p = p.parent;
              }
            }
            cur = cur.parent;
          }
          return null;
        }
        const simpleAttr = /^\[([^\]]+)\]$/.exec(selector);
        if (simpleAttr) {
          const attrName = simpleAttr[1];
          while (cur) {
            if (cur.getAttribute(attrName) !== null) return cur;
            cur = cur.parent;
          }
          return null;
        }
        return null;
      }
    };
    if (id) elementsById.set(id, el);
    return el;
  }

  const ctaMount = makeElement('div', 'smtmConfidenceCta');
  const grid = makeElement('div', 'smtmGrid');
  const modeSwitch = makeElement('button', 'smtmModeSwitch');
  const modeLabel = makeElement('span', 'smtmModeSwitchLabel');
  const pairBtn = makeElement('button', 'smtmMockPairBtn');
  const resetBtn = makeElement('button', 'smtmResetConfidenceBtn');
  const badge = makeElement('span', 'smtmConfidenceBadge');
  const progressFill = makeElement('div', 'smtmProgressFill');
  const matrixChips = makeElement('div', 'smtmMatrixChips');

  const document = {
    readyState: 'complete',
    __pdsSmtmControllerBound: false,
    getElementById(id) { return elementsById.get(id) || null; },
    querySelectorAll() { return []; },
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    dispatchEvent(ev) {
      ev.target = ev.target || null;
      const fns = docListeners.get(ev.type) || [];
      for (const fn of fns) fn.call(document, ev);
    },
    _ctaMount: ctaMount,
    _grid: grid,
    _modeSwitch: modeSwitch,
    _modeLabel: modeLabel,
    _pairBtn: pairBtn,
    _resetBtn: resetBtn,
    _badge: badge,
    _progressFill: progressFill,
    _matrixChips: matrixChips,
    _makeElement: makeElement
  };

  return document;
}

function loadScript(dom, metricsCalls = [], preseedLocal = {}) {
  const localStorage = createMemoryStorage();
  const sessionStorage = createMemoryStorage();
  const windowListeners = new Map();

  for (const [k, v] of Object.entries(preseedLocal)) {
    localStorage.setItem(k, JSON.stringify(v));
  }

  class CustomEvent {
    constructor(type, init = {}) {
      this.type = type;
      this.detail = init.detail;
    }
  }

  const context = {
    console,
    CustomEvent,
    localStorage,
    sessionStorage,
    PDSMetrics: {
      setContext(ctx) { metricsCalls.push({ kind: 'context', ctx }); },
      track(payload) { metricsCalls.push({ kind: 'track', payload }); }
    },
    addEventListener(type, fn) {
      if (!windowListeners.has(type)) windowListeners.set(type, []);
      windowListeners.get(type).push(fn);
    },
    dispatchEvent(ev) {
      const fns = windowListeners.get(ev.type) || [];
      for (const fn of fns) fn.call(context, ev);
    }
  };
  context.window = context;
  context.document = dom;

  const scriptPath = path.resolve(process.cwd(), 'js/show-me-tell-me.js');
  const code = fs.readFileSync(scriptPath, 'utf8');
  vm.runInNewContext(code, context, { filename: 'js/show-me-tell-me.js' });

  // Trigger DOMContentLoaded handlers explicitly
  dom.dispatchEvent({ type: 'DOMContentLoaded' });

  return { context, localStorage, sessionStorage };
}

test('js/show-me-tell-me.js: separates confidence localStorage from session metrics storage and tracks mode switches', () => {
  const dom = createFakeDom();
  const metricsCalls = [];
  const { context, localStorage, sessionStorage } = loadScript(dom, metricsCalls);

  // Switch from Test Day (sim) to Full List (all)
  dom._modeSwitch.dispatchEvent({ type: 'click' });
  assert.equal(dom._modeLabel.textContent, 'Full List (21)');

  const modeEvents = normalize(metricsCalls)
    .filter((c) => c.kind === 'track' && c.payload.event === 'mode_switch');
  assert.equal(modeEvents.length, 1);
  assert.equal(modeEvents[0].payload.category, 'smtm_funnel');
  assert.equal(modeEvents[0].payload.dimension, 'full_list');

  // Persist a confident item via storage helper
  context.PDS_SMTM_STORAGE.saveConfidentSet(new Set(['tm-01', 'sm-01']));
  assert.deepStrictEqual(
    JSON.parse(localStorage.getItem('pds_smtm_confidence_v1')),
    ['tm-01', 'sm-01']
  );
  const sessionState = JSON.parse(sessionStorage.getItem('pds_smtm_session_metrics_v1'));
  assert.equal(sessionState.highWater, 2);
});

test('js/show-me-tell-me.js: renders lessons_under_70 CTA below 70% and hands off context to contact-us.html', () => {
  const dom = createFakeDom();
  const metricsCalls = [];
  loadScript(dom, metricsCalls, {
    pds_smtm_confidence_v1: ['tm-01', 'tm-02'] // 2 / 21 (< 70%)
  });

  assert.ok(dom._ctaMount.innerHTML.includes('lessons_under_70'));
  assert.ok(dom._ctaMount.innerHTML.includes('contact-us.html?type=assessment&source=smtm&choice=lessons_under_70#enquiry-form'));

  const ctaLink = dom._makeElement('a', '', { 'data-smtm-cta': 'lessons_under_70' });
  ctaLink.parent = dom._ctaMount;
  dom.dispatchEvent({ type: 'click', target: ctaLink });

  assert.deepStrictEqual(normalize(metricsCalls), [
    {
      kind: 'context',
      ctx: {
        origin_funnel: 'smtm_funnel',
        origin_page: 'show-me-tell-me.html',
        origin_card: 'lessons_under_70',
        destination: 'contact-us.html'
      }
    },
    {
      kind: 'track',
      payload: {
        category: 'smtm_funnel',
        event: 'cta_click',
        page: 'show-me-tell-me.html',
        instructor: 'general',
        dimension: 'lessons_under_70',
        meta: {
          origin_funnel: 'smtm_funnel',
          origin_page: 'show-me-tell-me.html',
          origin_card: 'lessons_under_70',
          choice: 'lessons_under_70',
          destination: 'contact-us.html'
        }
      }
    }
  ]);
});

test('js/show-me-tell-me.js: renders mock_70_plus CTA at >= 70% (15/21) and tracks contact-us.html lead handoff', () => {
  const dom = createFakeDom();
  const metricsCalls = [];
  const fifteenIds = [
    'tm-01', 'tm-02', 'tm-03', 'tm-04', 'tm-05',
    'tm-06', 'tm-07', 'tm-08', 'tm-09', 'tm-10',
    'tm-11', 'tm-12', 'tm-13', 'tm-14', 'sm-01'
  ];
  loadScript(dom, metricsCalls, {
    pds_smtm_confidence_v1: fifteenIds
  });

  assert.ok(dom._ctaMount.innerHTML.includes('mock_70_plus'));
  assert.ok(dom._ctaMount.innerHTML.includes('contact-us.html?type=mock&source=smtm&choice=mock_70_plus#enquiry-form'));

  const ctaLink = dom._makeElement('a', '', { 'data-smtm-cta': 'mock_70_plus' });
  ctaLink.parent = dom._ctaMount;
  dom.dispatchEvent({ type: 'click', target: ctaLink });

  const lastTrack = normalize(metricsCalls).filter((c) => c.kind === 'track').at(-1);
  assert.equal(lastTrack.payload.event, 'cta_click');
  assert.equal(lastTrack.payload.dimension, 'mock_70_plus');
  assert.equal(lastTrack.payload.meta.destination, 'contact-us.html');
});