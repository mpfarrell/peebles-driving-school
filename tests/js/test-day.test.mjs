import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(v) {
  return JSON.parse(JSON.stringify(v));
}

function makeEl(tagName, attrs = {}) {
  const listeners = new Map();
  return {
    tagName: tagName.toUpperCase(),
    checked: Boolean(attrs.checked),
    attributes: Object.assign({}, attrs),
    getAttribute(k) {
      return Object.prototype.hasOwnProperty.call(this.attributes, k) ? this.attributes[k] : null;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type, eventObj = {}) {
      for (const fn of listeners.get(type) || []) fn(eventObj);
    }
  };
}

test('js/test-day-metrics.js: tracks mode_switch, checklist milestones/completion, and CTA handoff', () => {
  const storage = new Map();
  const beacons = [];
  const winListeners = new Map();

  const sessionStorage = {
    getItem: (k) => (storage.has(k) ? storage.get(k) : null),
    setItem: (k, v) => storage.set(k, String(v)),
    removeItem: (k) => storage.delete(k)
  };

  const cb1 = makeEl('input', { 'data-item': 'licence' });
  const cb2 = makeEl('input', { 'data-item': 'glasses' });
  const resetBtn = makeEl('button', { id: 'btn-reset-checklist' });
  const mockCta = makeEl('a', {
    'data-tdg-cta': 'book-mock-test',
    href: 'contact-us.html?type=mock&source=test-day#enquiry-form'
  });

  const document = {
    readyState: 'complete',
    getElementById: (id) => (id === 'btn-reset-checklist' ? resetBtn : null),
    querySelectorAll(sel) {
      if (sel === '.tdg-check-input') return [cb1, cb2];
      if (sel === '[data-tdg-cta]') return [mockCta];
      return [];
    },
    addEventListener() {}
  };

  const windowObj = {
    location: { origin: 'https://example.test', pathname: '/test-day.html', search: '' },
    sessionStorage,
    addEventListener(type, fn) {
      if (!winListeners.has(type)) winListeners.set(type, []);
      winListeners.get(type).push(fn);
    },
    dispatch(type, eventObj) {
      for (const fn of winListeners.get(type) || []) fn(eventObj);
    },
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
  vm.runInNewContext(fs.readFileSync(path.resolve('js/test-day-metrics.js'), 'utf8'), sandbox, { filename: 'js/test-day-metrics.js' });

  // Mode switch
  windowObj.dispatch('pds:test-day-stage-changed', { detail: { stage: 1, method: 'mode_all' } });
  assert.equal(beacons.at(-1).event, 'mode_switch');
  assert.equal(beacons.at(-1).dimension, 'full_guide');

  // Stage view
  windowObj.dispatch('pds:test-day-stage-changed', { detail: { stage: 3, method: 'stepper' } });
  assert.equal(beacons.at(-1).event, 'stage_view');
  assert.equal(beacons.at(-1).dimension, 'stage_3');

  // Checklist engage + 1/2 + 2/2 complete
  cb1.checked = true;
  cb1.dispatch('change');
  assert.equal(beacons.filter((b) => b.event === 'checklist_engage').length, 1);
  assert.equal(beacons.at(-1).event, 'checklist_item');
  assert.equal(beacons.at(-1).value, 1);

  cb2.checked = true;
  cb2.dispatch('change');
  assert.equal(beacons.filter((b) => b.event === 'checklist_engage').length, 1);
  assert.equal(beacons.at(-1).event, 'checklist_complete');
  assert.equal(beacons.at(-1).meta.completed_count, 2);

  // Reset
  resetBtn.dispatch('click');
  assert.equal(beacons.at(-1).event, 'checklist_reset');

  // Mock test CTA handoff sets context
  mockCta.dispatch('click');
  assert.equal(beacons.at(-1).event, 'cta_click');
  assert.equal(beacons.at(-1).dimension, 'book-mock-test');
  assert.equal(normalize(windowObj.PDSMetrics.getContext()).origin_funnel, 'test_day_funnel');
});