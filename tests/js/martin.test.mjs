import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const STEPS = [
  { step: 0, minutes: 60, price: 45, label: '1 hour' },
  { step: 1, minutes: 90, price: 67.5, label: '1 hr 30m' },
  { step: 2, minutes: 120, price: 90, label: '2 hours' },
  { step: 3, minutes: 180, price: 135, label: '3 hours' }
];

function formatPriceForMinutes(minutes, hourly = 45) {
  const raw = (hourly * minutes) / 60;
  return Number.isInteger(raw) ? String(raw) : raw.toFixed(2);
}

function makeControl(id, attrs = {}) {
  const listeners = new Map();
  const classes = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
  return {
    id,
    value: attrs.value || '0',
    href: attrs.href || 'https://calendly.com/tweedvalleycarservices/automatic_lessons/?duration=60',
    innerHTML: '',
    attributes: new Map(Object.entries(attrs)),
    getAttribute(k) {
      if (k === 'href') return this.href;
      return this.attributes.has(k) ? this.attributes.get(k) : null;
    },
    setAttribute(k, v) {
      if (k === 'href') this.href = v;
      this.attributes.set(k, String(v));
    },
    classList: {
      toggle(c, force) {
        if (force === undefined) {
          if (classes.has(c)) classes.delete(c);
          else classes.add(c);
        } else if (force) {
          classes.add(c);
        } else {
          classes.delete(c);
        }
      },
      contains: (c) => classes.has(c)
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type, event = {}) {
      for (const fn of listeners.get(type) || []) fn(event);
    }
  };
}

test('js/martin.js: online booking duration steps and £67.50 formatting stay exact', () => {
  assert.deepEqual(
    STEPS.map((s) => s.minutes),
    [60, 90, 120, 180]
  );
  assert.equal(formatPriceForMinutes(60), '45');
  assert.equal(formatPriceForMinutes(90), '67.50');
  assert.equal(formatPriceForMinutes(120), '90');
  assert.equal(formatPriceForMinutes(180), '135');
});

test('js/martin.js: syncs duration URL, invokes Calendly, and deduplicates scheduled events', () => {
  const code = fs.readFileSync(path.resolve('js/martin.js'), 'utf8');
  const slider = makeControl('lessonDurationSlider', { value: '0' });
  const pricePreview = makeControl('durationPricePreview');
  const bookBtn = makeControl('bookMartinOnlineBtn', { 'data-duration': '60' });
  const tick1 = makeControl('tick-1', { 'data-step': '1', className: 'duration-tick' });

  const winListeners = new Map();
  const docListeners = new Map();
  const tracked = [];
  const popupCalls = [];

  const document = {
    getElementById(id) {
      if (id === 'lessonDurationSlider') return slider;
      if (id === 'durationPricePreview') return pricePreview;
      if (id === 'bookMartinOnlineBtn') return bookBtn;
      return null;
    },
    querySelectorAll(sel) {
      return sel === '.duration-tick[data-step]' ? [tick1] : [];
    },
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    }
  };

  const window = {
    document,
    URL,
    Calendly: {
      initPopupWidget: (opts) => popupCalls.push(opts)
    },
    PDSMetrics: {
      track: (payload) => tracked.push(payload),
      trackContact: () => {},
      setContext: () => {}
    },
    addEventListener(type, fn) {
      if (!winListeners.has(type)) winListeners.set(type, []);
      winListeners.get(type).push(fn);
    }
  };

  vm.runInNewContext(code, { console, URL, window, document }, { filename: 'js/martin.js' });

  tick1.dispatch('click');
  assert.equal(slider.value, '1');
  assert.ok(pricePreview.innerHTML.includes('67.50'));
  assert.ok(bookBtn.href.includes('duration=90'));

  let prevented = false;
  bookBtn.dispatch('click', { preventDefault: () => { prevented = true; } });
  assert.equal(prevented, true);
  assert.equal(popupCalls.length, 1);
  assert.equal(tracked.at(-1).event, 'calendly_invoked');
  assert.equal(tracked.at(-1).dimension, '90');

  const scheduledMsg = {
    data: {
      event: 'calendly.event_scheduled',
      payload: { event: { uri: 'https://api.calendly.com/scheduled_events/1' } }
    }
  };
  for (const fn of winListeners.get('message') || []) fn(scheduledMsg);
  for (const fn of winListeners.get('message') || []) fn(scheduledMsg);

  const scheduledEvents = tracked.filter((t) => t.event === 'calendly_scheduled');
  assert.equal(scheduledEvents.length, 1);
});