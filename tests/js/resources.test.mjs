import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function makeLink(attrs = {}) {
  const listeners = new Map();
  return {
    tagName: 'A',
    getAttribute(name) {
      return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type) {
      for (const fn of listeners.get(type) || []) fn({ target: this, preventDefault() {} });
    }
  };
}

function normalize(value) {
  return JSON.parse(JSON.stringify(value));
}

function loadResourcesModule(links = []) {
  const code = fs.readFileSync(path.resolve('js/resources.js'), 'utf8');
  const docListeners = new Map();
  const tracked = [];
  const contexts = [];

  const document = {
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    querySelectorAll(selector) {
      if (selector === '[data-res-track]') return links;
      return [];
    },
    dispatchDOMContentLoaded() {
      for (const fn of docListeners.get('DOMContentLoaded') || []) fn({});
    }
  };

  const sandbox = {
    console,
    document,
    window: {
      PDSMetrics: {
        track: (payload) => tracked.push(Object.assign({}, payload)),
        setContext: (ctx) => contexts.push(Object.assign({}, ctx))
      }
    }
  };
  sandbox.window.document = document;

  vm.runInNewContext(code, sandbox, { filename: 'js/resources.js' });
  document.dispatchDOMContentLoaded();
  return { tracked, contexts };
}

test('js/resources.js: tracks book CTA, outbound DVSA links, and contact-us attribution context', () => {
  const bookLink = makeLink({
    href: 'https://www.amazon.co.uk/dp/B0GTN595B6',
    'data-res-track': 'book_cta_click',
    'data-res-target': 'amazon_uk'
  });
  const dvsaLink = makeLink({
    href: 'https://www.gov.uk/book-driving-test',
    'data-res-track': 'dvsa_outbound_click',
    'data-res-target': 'book_driving_test'
  });
  const enquiryLink = makeLink({
    href: 'contact-us.html?source=resources#enquiry-form',
    'data-res-track': 'service_cta_click',
    'data-res-target': 'general_enquiry'
  });

  const { tracked, contexts } = loadResourcesModule([bookLink, dvsaLink, enquiryLink]);
bookLink.dispatch('click');
  assert.deepEqual(normalize(tracked.at(-1)), {
    category: 'book',
    event: 'book_cta_click',
    page: 'resources.html',
    dimension: 'amazon_uk',
    meta: {
      source_page: 'resources.html',
      target: 'amazon_uk',
      origin_funnel: 'resources_funnel',
      origin_page: 'resources.html',
      origin_card: 'amazon_uk'
    }
  });
  
  dvsaLink.dispatch('click');
  assert.equal(normalize(tracked.at(-1).category), 'resources_funnel');
  assert.equal(normalize(tracked.at(-1).event), 'dvsa_outbound_click');
  assert.equal(normalize(tracked.at(-1).dimension), 'book_driving_test');

  enquiryLink.dispatch('click');
  assert.deepEqual(normalize(contexts.at(-1)), {
    origin_funnel: 'resources_funnel',
    origin_page: 'resources.html',
    origin_card: 'general_enquiry'
  });
  assert.equal(normalize(tracked.at(-1).event), 'service_cta_click');
  });