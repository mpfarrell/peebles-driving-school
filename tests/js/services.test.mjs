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