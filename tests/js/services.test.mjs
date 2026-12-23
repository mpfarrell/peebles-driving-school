import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function makeNode(tagName, attrs = {}, parent = null) {
  const listeners = new Map();
  const children = [];
  const node = {
    tagName: tagName.toUpperCase(),
    parentElement: parent,
    children,
    dataset: {},
    innerHTML: '',
    textContent: '',
    href: '',
    className: '',
    id: '',
    style: {},
    attributes: Object.assign({}, attrs),
    setAttribute(k, v) { this.attributes[k] = String(v); },
    getAttribute(k) {
      if (k === 'href' && this.href) return this.href;
      return Object.prototype.hasOwnProperty.call(this.attributes, k) ? this.attributes[k] : null;
    },
    appendChild(child) {
      child.parentElement = this;
      children.push(child);
      return child;
    },
    contains(child) {
      return child === this || children.includes(child);
    },
    querySelector(sel) {
      if (sel === '.eyebrow') return { textContent: '', remove() {} };
      if (sel === 'h2') return { textContent: '' };
      if (sel === 'p') return { textContent: '' };
      if (sel === 'a') {
        const link = makeNode('a', {}, this);
        children.push(link);
        return link;
      }
      return null;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatchClick(target) {
      const event = { target, preventDefault() {} };
      for (const fn of listeners.get('click') || []) fn(event);
    }
  };
  return node;
}

function createSandbox(search = '') {
  const storageMap = new Map();
  const beacons = [];
  const sessionStorage = {
    getItem: (k) => (storageMap.has(k) ? storageMap.get(k) : null),
    setItem: (k, v) => storageMap.set(k, String(v)),
    removeItem: (k) => storageMap.delete(k)
  };

  const grid = makeNode('div', { id: 'services-grid' });
  grid.closest = () => null;
  const introEl = makeNode('p', { id: 'services-banner-intro' });
  const schemaEl = makeNode('script', { id: 'pds-services-schema' });
  schemaEl.textContent = JSON.stringify({
    '@context': 'https://schema.org',
    '@type': 'DrivingSchool',
    hasOfferCatalog: { name: 'Tuition' }
  });

  const document = {
    readyState: 'complete',
    getElementById(id) {
      if (id === 'services-banner-intro') return introEl;
      if (id === 'services-grid') return grid;
      if (id === 'pds-services-schema') return schemaEl;
      return null;
    },
    querySelectorAll() { return []; },
    createElement(tag) { return makeNode(tag); },
    addEventListener() {}
  };

  const navigator = {
    sendBeacon(url, blob) {
      beacons.push({ url, payload: JSON.parse(blob.parts.join('')) });
      return true;
    }
  };

  const window = {
    location: {
      origin: 'https://www.peeblesdrivingschool.com',
      pathname: '/services.html',
      search
    },
    navigator,
    sessionStorage,
    document,
    PDS_SITE_CONFIG: { hourlyRate: 45, servicesIntro: 'Borders tuition' },
    PDS_SERVICES: [
      {
        id: 'automatic',
        pill: 'EV Automatic',
        heading: 'Automatic Driving Lessons',
        description: 'Renault Zoe lessons',
        price: 45,
        perHour: true,
        ctaText: 'Book Automatic',
        instructorId: 'martin',
        whatsappText: 'Hi Martin'
      }
    ]
  };

  const sandbox = {
    console,
    document,
    URLSearchParams,
    Blob: class Blob {
      constructor(parts, opts) {
        this.parts = parts;
        this.opts = opts;
      }
    },
    navigator,
    window
  };

  return { sandbox, beacons, grid, introEl, schemaEl };
}

function loadServicesWithMetrics() {
  const storage = new Map();
  const sent = [];

  const sessionStorage = {
    getItem: (k) => (storage.has(k) ? storage.get(k) : null),
    setItem: (k, v) => storage.set(k, String(v)),
    removeItem: (k) => storage.delete(k)
  };

  function makeEl(tag, id = '', attrs = {}) {
    const listeners = new Map();
    const classSet = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
    const el = {
      tagName: tag.toUpperCase(),
      id,
      parentElement: null,
      hidden: Boolean(attrs.hidden),
      innerHTML: '',
      textContent: attrs.textContent || '',
      dataset: Object.assign({}, attrs.dataset || {}),
      children: [],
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
      getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attributes, k) ? this.attributes[k] : null; },
      appendChild(child) {
        child.parentElement = this;
        this.children.push(child);
        return child;
      },
      querySelector(sel) {
        if (sel === '.eyebrow') return makeEl('span');
        if (sel === 'h2') return makeEl('h2');
        if (sel === 'p') return makeEl('p');
        if (sel === 'a') return makeEl('a');
        return null;
      },
      querySelectorAll(sel) {
        if (sel === '.selector-choice[data-choice]') return attrs.choiceButtons || [];
        return [];
      },
      contains(node) { return node === this || this.children.includes(node); },
      closest(sel) {
        if (sel === '[data-service-cta]' && attrs.isCta) return this;
        if (sel === '.selector-choice[data-choice]' && attrs.choice) return this;
        return null;
      },
      addEventListener(type, fn) {
        if (!listeners.has(type)) listeners.set(type, []);
        listeners.get(type).push(fn);
      },
      dispatch(type, target = this) {
        for (const fn of listeners.get(type) || []) fn({ target });
      }
    };
    return el;
  }

  const choiceManual = makeEl('button', '', { choice: 'manual', 'data-choice': 'manual' });
  const choiceAuto = makeEl('button', '', { choice: 'automatic', 'data-choice': 'automatic' });
  const choiceUnsure = makeEl('button', '', { choice: 'unsure', 'data-choice': 'unsure' });
  const selectorResult = makeEl('div', 'selector-result', { hidden: true });
  const selectorSection = makeEl('section', 'transmission-selector', {
    choiceButtons: [choiceManual, choiceAuto, choiceUnsure]
  });
  selectorSection.appendChild(choiceManual);
  selectorSection.appendChild(choiceAuto);
  selectorSection.appendChild(choiceUnsure);

  const grid = makeEl('div', 'services-grid');
  const schemaEl = makeEl('script', 'pds-services-schema', {
    textContent: JSON.stringify({ '@context': 'https://schema.org', '@type': 'DrivingSchool' })
  });

  const byId = {
    'transmission-selector': selectorSection,
    'selector-result': selectorResult,
    'services-grid': grid,
    'pds-services-schema': schemaEl
  };

  const docListeners = new Map();
  const document = {
    readyState: 'complete',
    createElement: (tag) => makeEl(tag),
    getElementById: (id) => byId[id] || null,
    querySelectorAll: () => [],
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    }
  };

  const windowObj = {
    location: { origin: 'https://example.test', pathname: '/services.html', search: '' },
    sessionStorage,
    navigator: {
      sendBeacon(_url, blob) {
        sent.push(JSON.parse(blob.parts[0]));
        return true;
      }
    },
    fetch() { return Promise.resolve({ ok: true }); },
    PDS_SITE_CONFIG: { hourlyRate: 45, servicesIntro: 'Intro' },
    PDS_SERVICES: [
      { id: 'manual', price: 45, perHour: true, heading: 'Manual', instructorId: 'ian', whatsappText: 'Hi Ian' },
      { id: 'automatic', price: 45, perHour: true, heading: 'Auto', instructorId: 'martin', whatsappText: 'Hi Martin' },
      { id: 'mockTest', price: 45, perHour: true, heading: 'Mock', instructorId: '', whatsappText: 'Hi Mock' }
    ]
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

  const metricsCode = fs.readFileSync(path.resolve('js/metrics.js'), 'utf8');
  const servicesCode = fs.readFileSync(path.resolve('js/services.js'), 'utf8');
  vm.runInNewContext(metricsCode, sandbox, { filename: 'js/metrics.js' });
  vm.runInNewContext(servicesCode, sandbox, { filename: 'js/services.js' });

  return { windowObj, makeEl, selectorSection, choiceAuto, choiceUnsure, grid, sent };
}

test('services.js: selector stores transmission & 1..N enquiries keep context_id and origin_card', () => {
  const { windowObj, makeEl, selectorSection, choiceAuto, choiceUnsure, grid, sent } = loadServicesWithMetrics();

  selectorSection.dispatch('click', choiceAuto);
  assert.equal(windowObj.PDSMetrics.getContext().transmission, 'automatic');
  assert.equal(sent.at(-1).event, 'transmission_select');

  selectorSection.dispatch('click', choiceUnsure);
  assert.equal(windowObj.PDSMetrics.getContext().transmission, 'switch');

  const cta = makeEl('a', '', {
    isCta: true,
    'data-service-cta': '1',
    'data-service-id': 'mockTest',
    'data-instructor-id': 'general',
    href: 'contact-us.html?service=mockTest#enquiry-form'
  });
  grid.appendChild(cta);
  grid.dispatch('click', cta);

  const ctaPayload = sent.at(-1);
  const sessionCtxId = ctaPayload.context_id;
  assert.ok(sessionCtxId);
  assert.equal(ctaPayload.meta.origin_card, 'mockTest');

  // Simulate 3 downstream enquiries (Ian WhatsApp, Martin tel, Form lead)
  windowObj.PDSMetrics.trackContact({ method: 'whatsapp', instructor: 'ian', event: 'divert_whatsapp' });
  windowObj.PDSMetrics.trackContact({ method: 'tel', instructor: 'martin', event: 'divert_tel' });
  windowObj.PDSMetrics.trackContact({ method: 'form', instructor: 'ian', event: 'lead_submitted' });

  const enquiries = sent.slice(-3);
  assert.equal(enquiries.length, 3);
  for (const ev of enquiries) {
    assert.equal(ev.context_id, sessionCtxId);
    assert.equal(ev.meta.origin_funnel, 'services_funnel');
    assert.equal(ev.meta.origin_card, 'mockTest');
  }
  assert.deepEqual(
    enquiries.map((e) => `${e.event}:${e.instructor}`),
    ['divert_whatsapp:ian', 'divert_tel:martin', 'lead_submitted:ian']
  );
});

test('js/services.js: preserves api/track.php, context_id, hydrateFromQuery, trackContact, and adds service/resource helpers', () => {
  const { sandbox, beacons } = createSandbox('?source=adi_portal&centre=galashiels&instructor=ian');
  const metricsCode = fs.readFileSync(path.resolve('js/metrics.js'), 'utf8');
  vm.runInNewContext(metricsCode, sandbox, { filename: 'js/metrics.js' });

  const api = sandbox.window.PDSMetrics;
  const ctx = api.getContext();
  assert.ok(ctx && ctx.context_id.startsWith('ctx_'));
  assert.equal(ctx.origin_funnel, 'adi_portal');
  assert.equal(ctx.centre, 'galashiels');

  api.trackResourceClick({
    event: 'book_cta_click',
    target: 'amazon_uk',
    href: 'https://www.amazon.co.uk/dp/B0GTN595B6'
  });
  assert.equal(beacons.at(-1).url, 'api/track.php');
  assert.equal(beacons.at(-1).payload.category, 'book');
  assert.equal(beacons.at(-1).payload.context_id, ctx.context_id);
  assert.equal(beacons.at(-1).payload.meta.target, 'amazon_uk');

  api.trackContact({
    method: 'whatsapp',
    instructor: 'invalid_name',
    dimension: 'header_wa'
  });
  assert.equal(beacons.at(-1).payload.category, 'contact');
  assert.equal(beacons.at(-1).payload.instructor, 'unknown');
});

test('js/services.js: hydrates cards, updates OfferCatalog schema, and tracks CTA clicks via PDSMetrics.trackServiceCta', () => {
  const { sandbox, beacons, grid, introEl, schemaEl } = createSandbox();
  const metricsCode = fs.readFileSync(path.resolve('js/metrics.js'), 'utf8');
  const servicesCode = fs.readFileSync(path.resolve('js/services.js'), 'utf8');

  vm.runInNewContext(metricsCode, sandbox, { filename: 'js/metrics.js' });
  vm.runInNewContext(servicesCode, sandbox, { filename: 'js/services.js' });

  assert.equal(introEl.textContent, 'Borders tuition');
  assert.equal(grid.children.length, 1);

  const schema = JSON.parse(schemaEl.textContent);
  assert.equal(schema.hasOfferCatalog.itemListElement.length, 1);
  assert.equal(schema.hasOfferCatalog.itemListElement[0].price, '45');

  const cta = makeNode('a', {
    'data-service-cta': '1',
    'data-service-id': 'automatic',
    'data-instructor-id': 'martin',
    href: 'contact-us.html?service=automatic&instructor=martin#enquiry-form'
  }, grid);
  cta.closest = (sel) => (sel === '[data-service-cta]' ? cta : null);
  grid.appendChild(cta);

  grid.dispatchClick(cta);

  const last = beacons.at(-1);
  assert.equal(last.url, 'api/track.php');
  assert.equal(last.payload.category, 'services_funnel');
  assert.equal(last.payload.event, 'cta_click');
  assert.equal(last.payload.instructor, 'martin');
  assert.equal(last.payload.meta.origin_card, 'automatic');
  assert.ok(last.payload.context_id.startsWith('ctx_'));
});