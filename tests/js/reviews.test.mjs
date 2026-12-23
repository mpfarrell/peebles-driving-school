import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normalize(value) {
  return JSON.parse(JSON.stringify(value));
}

function extractLastInlineScript(htmlPath) {
  const html = fs.readFileSync(htmlPath, 'utf8');
  const matches = [...html.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/gi)];
  const inlineScripts = matches
    .filter((m) => !/\bsrc=|\btype=["']application\/ld\+json["']/i.test(m[0]))
    .map((m) => m[1]);
  assert.ok(inlineScripts.length > 0, `Expected an inline script in ${htmlPath}`);
  return inlineScripts.at(-1);
}

function createReviewsDom(initialHref) {
  const listeners = new Map();
  const cta = {
    id: 'google-profile-cta',
    attributes: { href: initialHref },
    getAttribute(name) {
      return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
    },
    addEventListener(type, fn) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(fn);
    },
    dispatchEvent(ev) {
      const fns = listeners.get(ev.type) || [];
      for (const fn of fns) fn.call(this, ev);
    }
  };

  return {
    getElementById(id) { return id === 'google-profile-cta' ? cta : null; },
    _cta: cta
  };
}

function loadReviewsScript(dom, metricsCalls = []) {
  const context = {
    console,
    PDSMetrics: {
      setContext(ctx) { metricsCalls.push({ kind: 'context', ctx }); },
      track(payload) { metricsCalls.push({ kind: 'track', payload }); }
    }
  };
  context.window = context;
  context.globalThis = context;
  context.document = dom;

  const htmlPath = path.resolve(process.cwd(), 'reviews.html');
  const code = extractLastInlineScript(htmlPath);
  vm.runInNewContext(code, context, { filename: 'reviews.html (inline script)' });
}

test('reviews.html: tracks outbound Google profile click with google_profile dimension', () => {
  const googleUrl = 'https://www.google.com/search?q=Peebles+Driving+School';
  const dom = createReviewsDom(googleUrl);
  const metricsCalls = [];
  loadReviewsScript(dom, metricsCalls);

  dom._cta.dispatchEvent({ type: 'click' });

  assert.deepStrictEqual(normalize(metricsCalls), [
    {
      kind: 'context',
      ctx: {
        origin_funnel: 'reviews_funnel',
        origin_page: 'reviews.html',
        origin_card: 'google_profile_cta',
        destination: googleUrl
      }
    },
    {
      kind: 'track',
      payload: {
        category: 'reviews_funnel',
        event: 'outbound_google_reviews',
        page: 'reviews.html',
        instructor: 'general',
        dimension: 'google_profile',
        meta: {
          origin_funnel: 'reviews_funnel',
          origin_page: 'reviews.html',
          origin_card: 'google_profile_cta',
          href: googleUrl
        }
      }
    }
  ]);
});

test('reviews.html: flags unhydrated fallback href when link has not been rewritten', () => {
  const dom = createReviewsDom('reviews.html');
  const metricsCalls = [];
  loadReviewsScript(dom, metricsCalls);

  dom._cta.dispatchEvent({ type: 'click' });

  const tracks = normalize(metricsCalls).filter((c) => c.kind === 'track').map((c) => c.payload);
  assert.equal(tracks.length, 1);
  assert.equal(tracks[0].event, 'outbound_google_reviews');
  assert.equal(tracks[0].dimension, 'unhydrated_fallback');
  assert.equal(tracks[0].meta.href, 'reviews.html');
});