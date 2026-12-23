import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(value) {
  return JSON.parse(JSON.stringify(value));
}

function createFakeDom() {
  const docListeners = new Map();
  const elementsById = new Map();

  function makeElement(tag, id = '', attrs = {}) {
    const el = {
      tagName: tag.toUpperCase(),
      id,
      textContent: '',
      innerHTML: '',
      className: '',
      children: [],
      attributes: { ...attrs },
      parent: null,
      appendChild(child) {
        child.parent = this;
        this.children.push(child);
        return child;
      },
      getAttribute(name) {
        return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
      },
      closest(selector) {
        let cur = this;
        while (cur) {
          if (selector === 'a' && cur.tagName === 'A') return cur;
          if (selector.startsWith('#') && cur.id === selector.slice(1)) return cur;
          cur = cur.parent;
        }
        return null;
      }
    };
    if (id) elementsById.set(id, el);
    return el;
  }

  const coverageContainer = makeElement('div', 'home-coverage-areas');
  const heroBadge = makeElement('div', 'hero-rating-badge');

  return {
    getElementById(id) { return elementsById.get(id) || null; },
    createElement(tag) { return makeElement(tag); },
    addEventListener(type, fn) {
      if (!docListeners.has(type)) docListeners.set(type, []);
      docListeners.get(type).push(fn);
    },
    dispatchEvent(ev) {
      const fns = docListeners.get(ev.type) || [];
      for (const fn of fns) fn.call(this, ev);
    },
    _coverageContainer: coverageContainer,
    _heroBadge: heroBadge,
    _makeElement: makeElement
  };
}

function loadIndexScript(dom, metricsCalls = [], areas = ['Peebles', 'Galashiels']) {
  const context = {
    console,
    PDS_AREAS: areas,
    PDSMetrics: {
      setContext(ctx) { metricsCalls.push({ kind: 'context', ctx }); },
      track(payload) { metricsCalls.push({ kind: 'track', payload }); }
    }
  };
  context.window = context;
  context.globalThis = context;
  context.document = dom;

  const scriptPath = path.resolve(process.cwd(), 'js/index.js');
  const code = fs.readFileSync(scriptPath, 'utf8');
  vm.runInNewContext(code, context, { filename: 'js/index.js' });
}

test('index.html: hydrates coverage areas from window.PDS_AREAS', () => {
  const dom = createFakeDom();
  loadIndexScript(dom, [], ['Peebles', 'Innerleithen', 'Galashiels']);

  assert.equal(dom._coverageContainer.children.length, 3);
  assert.deepStrictEqual(
    dom._coverageContainer.children.map((el) => el.textContent),
    ['Peebles', 'Innerleithen', 'Galashiels']
  );
  assert.equal(dom._coverageContainer.children[0].className, 'area-tag');
});

test('index.html: tracks Meet Ian CTA, Resources navigation, Reviews link, and Amazon book click', () => {
  const dom = createFakeDom();
  const metricsCalls = [];
  loadIndexScript(dom, metricsCalls);

  // 1. Meet Ian CTA
  const ianLink = dom._makeElement('a', '', { href: 'ian.html' });
  dom.dispatchEvent({ type: 'click', target: ianLink });

  // 2. More Learner Resources
  const resourcesLink = dom._makeElement('a', '', {
    href: 'resources.html#dvsa-resources',
    'data-book-track': 'more_resources'
  });
  dom.dispatchEvent({ type: 'click', target: resourcesLink });

  // 3. Reviews badge link
  const reviewsLink = dom._makeElement('a', '', { href: 'reviews.html' });
  reviewsLink.parent = dom._heroBadge;
  dom.dispatchEvent({ type: 'click', target: reviewsLink });

  // 4. Amazon UK book link
  const amazonLink = dom._makeElement('a', '', {
    href: 'https://www.amazon.co.uk/Practice-makes-perfect-supervising-driver/dp/B0GTN595B6',
    'data-book-track': 'amazon_uk'
  });
  dom.dispatchEvent({ type: 'click', target: amazonLink });

  const normalized = normalize(metricsCalls);
  const tracks = normalized.filter((c) => c.kind === 'track').map((c) => c.payload);

  assert.equal(tracks.length, 4);

  assert.equal(tracks[0].category, 'home_funnel');
  assert.equal(tracks[0].event, 'cta_click');
  assert.equal(tracks[0].instructor, 'ian');
  assert.equal(tracks[0].dimension, 'meet_ian');

  assert.equal(tracks[1].event, 'nav_resources');
  assert.equal(tracks[1].dimension, 'resources');
  assert.equal(tracks[1].meta.destination, 'resources.html#dvsa-resources');

  assert.equal(tracks[2].event, 'nav_reviews');
  assert.equal(tracks[2].dimension, 'reviews');
  assert.equal(tracks[2].meta.destination, 'reviews.html');

  assert.equal(tracks[3].event, 'outbound_book_click');
  assert.equal(tracks[3].dimension, 'amazon_uk');

  const contexts = normalized.filter((c) => c.kind === 'context').map((c) => c.ctx);
  assert.equal(contexts.length, 4);
  assert.equal(contexts[0].origin_page, 'index.html');
  assert.equal(contexts[0].destination, 'ian.html');
});