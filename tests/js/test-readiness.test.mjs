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

function createFakeDom(html) {
  const listeners = new Map();
  const elementsById = new Map();
  const checkboxes = [];

  function makeClassList(initial = []) {
    const set = new Set(initial);
    return {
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
      checked: false,
      hidden: false,
      value: attrs.value || '',
      textContent: '',
      innerHTML: '',
      attributes: { ...attrs },
      classList: makeClassList(attrs.class ? attrs.class.split(/\s+/) : []),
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
      closest(selector) {
        let cur = this;
        const cls = selector.startsWith('.') ? selector.slice(1) : null;
        const attrMatch = /^\[([^\]]+)\]$/.exec(selector);
        const attrName = attrMatch ? attrMatch[1] : null;
        while (cur) {
          if (cls && cur.classList.contains(cls)) return cur;
          if (attrName && cur.getAttribute(attrName) !== null) return cur;
          cur = cur.parent;
        }
        return null;
      }
    };
    if (id) elementsById.set(id, el);
    return el;
  }

  const checklist = makeElement('div', 'readinessChecklist');
  const cardLink = makeElement('a', '', {
    href: 'show-me-tell-me.html',
    'data-readiness-card-link': 'show-me-tell-me'
  });
  cardLink.parent = checklist;

  for (let i = 1; i <= 6; i++) {
    const card = makeElement('label', '', { class: 'card readiness-item' });
    card.parent = checklist;
    const cb = makeElement('input', `ready-${i}`, { class: 'readiness-checkbox', value: String(i) });
    cb.parent = card;
    checkboxes.push(cb);
  }

  const badge = makeElement('span', 'readinessTierBadge');
  const title = makeElement('h2', 'readinessVerdictTitle');
  const copy = makeElement('p', 'readinessVerdictCopy');
  const resetBtn = makeElement('button', 'readinessResetBtn');
  const actions = makeElement('div', 'readinessActions');

  const document = {
    readyState: 'complete',
    getElementById(id) { return elementsById.get(id) || null; },
    querySelectorAll(sel) {
      if (sel === '.readiness-checkbox') return checkboxes;
      return [];
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    _cardLink: cardLink,
    _checkboxes: checkboxes,
    _resetBtn: resetBtn,
    _actions: actions,
    _badge: badge,
    _title: title,
    _copy: copy
  };

  void html;
  return document;
}

function loadScript(dom, metricsCalls = []) {
  const localStorage = createMemoryStorage();
  const sessionStorage = createMemoryStorage();
  const windowListeners = new Map();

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

  const scriptPath = path.resolve(process.cwd(), 'js/test-readiness.js');
  const code = fs.readFileSync(scriptPath, 'utf8');
  vm.runInNewContext(code, context, { filename: 'js/test-readiness.js' });
  return { context, localStorage, sessionStorage };
}

test('initialises 0/6 state, persists checks, emits metrics, and resets cleanly', () => {
  const dom = createFakeDom('');
  const metricsCalls = [];
  const { localStorage } = loadScript(dom, metricsCalls);

  assert.equal(dom._badge.textContent, '0 of 6 Checkpoints Met');
  assert.equal(dom._resetBtn.hidden, true);
  assert.ok(dom._actions.innerHTML.includes('test-routes.html'));

  // Toggle checkpoint 1
  dom._checkboxes[0].checked = true;
  dom._checkboxes[0].dispatchEvent({ type: 'change' });

  assert.equal(dom._resetBtn.hidden, false);
  assert.match(dom._badge.textContent, /^1 of 6 Checkpoints Met/);
  assert.equal(JSON.parse(localStorage.getItem('pds_test_readiness_v1'))['1'], true);

  const events = metricsCalls.filter((c) => c.kind === 'track').map((c) => c.payload.event);
  assert.deepEqual(events, ['readiness_engage', 'readiness_item']);

  // Reset checklist
  dom._resetBtn.dispatchEvent({ type: 'click' });
  assert.equal(dom._badge.textContent, '0 of 6 Checkpoints Met');
  assert.equal(dom._resetBtn.hidden, true);
  assert.equal(metricsCalls.at(-1).payload.event, 'readiness_reset');
});

test('emits readiness_complete when all 6 checkpoints are ticked', () => {
  const dom = createFakeDom('');
  const metricsCalls = [];
  loadScript(dom, metricsCalls);

  for (const cb of dom._checkboxes) {
    cb.checked = true;
    cb.dispatchEvent({ type: 'change' });
  }

  assert.match(dom._badge.textContent, /^6 of 6 Checkpoints Met/);
  const events = metricsCalls.filter((c) => c.kind === 'track').map((c) => c.payload.event);
  assert.ok(events.includes('readiness_complete'));
});

test('tracks card link handoff and sets PDSMetrics context', () => {
  const dom = createFakeDom('');
  const metricsCalls = [];
  loadScript(dom, metricsCalls);

  const checklist = dom.getElementById('readinessChecklist');
  checklist.dispatchEvent({ type: 'click', target: dom._cardLink });

  assert.deepStrictEqual(normalize(metricsCalls), [
    {
      kind: 'context',
      ctx: {
        origin_funnel: 'test_readiness_funnel',
        origin_page: 'test-readiness.html',
        origin_card: 'show-me-tell-me'
      }
    },
    {
      kind: 'track',
      payload: {
        category: 'test_readiness_funnel',
        event: 'cta_click',
        page: 'test-readiness.html',
        instructor: 'general',
        dimension: 'show-me-tell-me',
        meta: {
          origin_funnel: 'test_readiness_funnel',
          origin_page: 'test-readiness.html',
          origin_card: 'card_show-me-tell-me',
          destination: 'show-me-tell-me',
          href: 'show-me-tell-me.html'
        }
      }
    }
  ]);
});