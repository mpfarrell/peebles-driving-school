import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function createMemoryStorage() {
  const store = new Map();
  return {
    getItem(k) { return store.has(k) ? store.get(k) : null; },
    setItem(k, v) { store.set(k, String(v)); },
    removeItem(k) { store.delete(k); },
    clear() { store.clear(); }
  };
}

function loadOffersHelpers({ pathname = '/index.html', sendBeaconImpl = null } = {}) {
  const code = fs.readFileSync(path.resolve('js/offers.js'), 'utf8');
  const beacons = [];
  const localStorage = createMemoryStorage();
  const sessionStorage = createMemoryStorage();

  const context = {
    window: {
      location: { pathname },
      addEventListener() {},
      dispatchEvent() {}
    },
    localStorage,
    sessionStorage,
    Blob: class Blob {
      constructor(parts, opts) { this.parts = parts; this.opts = opts; }
    },
    fetch: async () => ({ ok: true, json: async () => [] }),
    navigator: {
      sendBeacon: sendBeaconImpl || ((url, blob) => {
        beacons.push({ url, payload: JSON.parse(blob.parts[0]) });
        return true;
      })
    },
    console
  };
  context.window.window = context.window;

  vm.createContext(context);
  vm.runInContext(code, context);

  return {
    helpers: context.window.PDS_OFFER_HELPERS,
    beacons,
    sessionStorage
  };
}

test('js/offers.js: suppresses dismiss after claim, but allows separate whatsapp and phone events', () => {
  const { helpers, beacons } = loadOffersHelpers();
  const offerId = 'jan-2027-anniversary-offer';

  helpers.trackEvent(offerId, 'read_more');
  helpers.trackEvent(offerId, 'claim', 'ian');
  helpers.trackEvent(offerId, 'whatsapp', 'ian');
  helpers.trackEvent(offerId, 'phone', 'martin');
  helpers.trackEvent(offerId, 'dismiss');

  const events = beacons.map((b) => `${b.payload.event}:${b.payload.instructor}`);
  assert.deepEqual(events, [
    'read_more:general',
    'claim:ian',
    'whatsapp:ian',
    'phone:martin'
  ]);
});

test('js/offers.js: records dismiss when offer has not been claimed in session', () => {
  const { helpers, beacons } = loadOffersHelpers();
  const offerId = 'automatic_block_offer';

  helpers.trackEvent(offerId, 'read_more');
  helpers.trackEvent(offerId, 'dismiss');

  assert.equal(beacons.length, 2);
  assert.equal(beacons[1].payload.event, 'dismiss');
});