import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(v) {
  return JSON.parse(JSON.stringify(v));
}

function makeEl(tagName, attrs = {}, parent = null) {
  const listeners = new Map();
  const classSet = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
  const children = [];
  const el = {
    tagName: tagName.toUpperCase(),
    parentElement: parent,
    children,
    open: Boolean(attrs.open),
    hidden: Boolean(attrs.hidden),
    attributes: Object.assign({}, attrs),
    classList: {
      contains: (c) => classSet.has(c),
      toggle: (c, force) => {
        if (force === undefined) {
          if (classSet.has(c)) classSet.delete(c);
          else classSet.add(c);
        } else if (force) {
          classSet.add(c);
        } else {
          classSet.delete(c);
        }
      }
    },
    setAttribute(k, v) { this.attributes[k] = String(v); },
    removeAttribute(k) { delete this.attributes[k]; },
    getAttribute(k) {
      return Object.prototype.hasOwnProperty.call(this.attributes, k) ? this.attributes[k] : null;
    },
    closest(sel) {
      if (sel === '[data-spotlight-card]') return attrs.card || null;
      if (sel === '.spotlight-action') return attrs.actionBox || null;
      return null;
    },
    querySelector(sel) {
      if (sel === '.spotlight-action') return attrs.actionBox || null;
      return null;
    },
    querySelectorAll() { return attrs.buttons || []; },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type, eventObj = {}) {
      for (const fn of listeners.get(type) || []) fn(eventObj);
    }
  };
  return el;
}

test('js/test-routes.js: gates spotlight CTA, deduplicates spotlight_open, and preserves centre handoff', () => {
  const storage = new Map();
  const beacons = [];

  const sessionStorage = {
    getItem: (k) => (storage.has(k) ? storage.get(k) : null),
    setItem: (k, v) => storage.set(k, String(v)),
    removeItem: (k) => storage.delete(k)
  };

  const peeblesBtn = makeEl('a', {
    href: 'contact-us.html?type=mock&centre=peebles#enquiry-form',
    'data-mock-cta': 'peebles'
  });
  const peeblesAction = makeEl('div', { className: 'spotlight-action', hidden: true, buttons: [peeblesBtn] });
  peeblesBtn.attributes.actionBox = peeblesAction;

  const peeblesCard = makeEl('article', { actionBox: peeblesAction });
  const peeblesDetails = makeEl('details', {
    'data-spotlight-centre': 'peebles',
    card: peeblesCard,
    actionBox: peeblesAction,
    open: false
  });

  const readinessLink = makeEl('a', { href: 'test-readiness.html' });

  const document = {
    readyState: 'complete',
    querySelectorAll(sel) {
      if (sel === '.spotlight-details[data-spotlight-centre]') return [peeblesDetails];
      if (sel === '[data-mock-cta]') return [peeblesBtn];
      if (sel === 'a[href*="test-readiness.html"]') return [readinessLink];
      return [];
    },
    addEventListener() {}
  };

  const windowObj = {
    location: { origin: 'https://example.test', pathname: '/test-routes.html', search: '' },
    sessionStorage,
    navigator: {
      sendBeacon(_url, blob) {
        beacons.push(JSON.parse(blob.parts.join('')));
        return true;
      }
    },
    fetch() { return Promise.resolve({ ok: true }); }
  };
  windowObj.window = windowObj;
  windowObj.document = document;

  const sandbox = {
    console,
    window: windowObj,
    document,
    sessionStorage,
    navigator: windowObj.navigator,
    fetch: windowObj.fetch,
    URLSearchParams,
    Blob: class Blob { constructor(parts, opts) { this.parts = parts; this.opts = opts; } },
    JSON,
    Math,
    Date
  };

  vm.runInNewContext(fs.readFileSync(path.resolve('js/metrics.js'), 'utf8'), sandbox, { filename: 'js/metrics.js' });
  vm.runInNewContext(fs.readFileSync(path.resolve('js/test-routes.js'), 'utf8'), sandbox, { filename: 'js/test-routes.js' });

  // Locked initially
  assert.equal(peeblesBtn.getAttribute('aria-disabled'), 'true');
  let prevented = false;
  peeblesBtn.dispatch('click', { preventDefault() { prevented = true; }, stopPropagation() {} });
  assert.equal(prevented, true);
  assert.equal(beacons.length, 0);

  // Open twice -> spotlight_open deduplicated per centre
  peeblesDetails.open = true;
  peeblesDetails.dispatch('toggle');
  peeblesDetails.open = false;
  peeblesDetails.dispatch('toggle');
  peeblesDetails.open = true;
  peeblesDetails.dispatch('toggle');

  const opens = beacons.filter((b) => b.event === 'spotlight_open');
  assert.equal(opens.length, 1);
  assert.equal(opens[0].dimension, 'peebles');
  assert.equal(peeblesBtn.getAttribute('aria-disabled'), 'false');

  // CTA click sets centre in context and preserves context_id
  peeblesBtn.dispatch('click', { preventDefault() {}, stopPropagation() {} });
  const ctaPayload = beacons.at(-1);
  assert.equal(ctaPayload.event, 'cta_click');
  assert.equal(ctaPayload.meta.centre, 'peebles');
  assert.equal(normalize(windowObj.PDSMetrics.getContext()).centre, 'peebles');

  // Readiness handoff
  readinessLink.dispatch('click', {});
  assert.equal(beacons.at(-1).event, 'readiness_link_click');
  assert.equal(beacons.at(-1).meta.origin_funnel, 'test_routes_funnel');
});