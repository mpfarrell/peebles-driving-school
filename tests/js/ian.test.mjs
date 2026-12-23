import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(value) {
  return JSON.parse(JSON.stringify(value));
}

function makeElement(tagName, attrs = {}, parent = null) {
  const listeners = new Map();
  const classSet = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
  const el = {
    tagName: tagName.toUpperCase(),
    href: attrs.href || '',
    parentElement: parent,
    dataset: attrs.dataset || {},
    classList: {
      contains: (c) => classSet.has(c),
      add: (c) => classSet.add(c),
      remove: (c) => classSet.delete(c)
    },
    getAttribute(name) {
      if (name === 'href') return this.href;
      return Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null;
    },
    closest(selector) {
      const selectors = selector.split(',').map((s) => s.trim());
      let cur = this;
      while (cur) {
        for (const sel of selectors) {
          if (sel === '[data-book-track]' && cur.getAttribute('data-book-track') !== null) return cur;
          if (sel === 'a[href*="wa.me"]' && cur.tagName === 'A' && cur.href.includes('wa.me')) return cur;
          if (sel === 'a[href^="tel:"]' && cur.tagName === 'A' && cur.href.startsWith('tel:')) return cur;
          if (sel === 'a[href*="contact-us.html"]' && cur.tagName === 'A' && cur.href.includes('contact-us.html')) return cur;
          if (sel === '.direct-contact-box' && cur.classList.contains('direct-contact-box')) return cur;
        }
        cur = cur.parentElement;
      }
      return null;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatch(type, target) {
      const event = { target, preventDefault() {} };
      for (const fn of listeners.get(type) || []) fn(event);
    }
  };
  return el;
}

function loadIanModule() {
  const code = fs.readFileSync(path.resolve('js/ian.js'), 'utf8');
  const docListeners = new Map();
  const tracked = [];
  const contacts = [];
  const contexts = [];

  const document = {
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    click(target) {
      const event = { target, preventDefault() {} };
      for (const fn of docListeners.get('click') || []) fn(event);
    }
  };

  const sandbox = {
    console,
    document,
    window: {
      PDSMetrics: {
        track: (payload) => tracked.push(Object.assign({}, payload)),
        trackContact: (payload) => contacts.push(Object.assign({}, payload)),
        setContext: (ctx) => contexts.push(Object.assign({}, ctx))
      }
    }
  };
  sandbox.window.document = document;

  vm.runInNewContext(code, sandbox, { filename: 'js/ian.js' });
  return { document, tracked, contacts, contexts };
}

test('js/ian.js: tracks book CTA, WhatsApp, tel, and contact-us slot attribution', () => {
  const { document, tracked, contacts, contexts } = loadIanModule();

  const bookLink = makeElement('a', {
    href: 'https://www.amazon.co.uk/dp/B0GTN595B6',
    'data-book-track': 'amazon_uk'
  });
  document.click(bookLink);
  assert.deepEqual(normalize(tracked.at(-1)), {
    category: 'book',
    event: 'book_cta_click',
    instructor: 'ian',
    page: 'ian.html',
    dimension: 'amazon_uk',
    meta: {
      origin_funnel: 'instructor_page',
      origin_page: 'ian.html',
      origin_card: 'amazon_uk'
    }
  });

  const waLink = makeElement('a', { href: 'https://wa.me/447957158379' });
  document.click(waLink);
  assert.equal(contacts.at(-1).method, 'whatsapp');
  assert.equal(contacts.at(-1).instructor, 'ian');

  const telLink = makeElement('a', { href: 'tel:+447957158379' });
  document.click(telLink);
  assert.equal(contacts.at(-1).method, 'tel');
  assert.equal(contacts.at(-1).instructor, 'ian');

  const directBox = makeElement('div', { className: 'direct-contact-box' });
  const directCta = makeElement('a', { href: 'contact-us.html?instructor=ian' }, directBox);
  document.click(directCta);
  assert.equal(contexts.at(-1).origin_card, 'direct_box_cta');
  assert.equal(tracked.at(-1).dimension, 'direct_box_cta');

  const heroCta = makeElement('a', { href: 'contact-us.html?instructor=ian' });
  document.click(heroCta);
  assert.equal(contexts.at(-1).origin_card, 'hero_or_bio_cta');
  assert.equal(tracked.at(-1).dimension, 'hero_or_bio_cta');
});