import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function loadMetrics(initialSearch = '') {
  const code = fs.readFileSync(path.resolve('js/metrics.js'), 'utf8');
  const sent = [];
  const storage = new Map();

  const sandbox = {
    console,
    Date,
    JSON,
    URLSearchParams,
    Blob: class Blob {
      constructor(parts, opts) {
        this.parts = parts;
        this.opts = opts;
      }
    },
    window: {
      location: {
        pathname: '/contact-us.html',
        search: initialSearch
      },
      PDS_INSTRUCTORS: {
        ian: { id: 'ian', name: 'Ian', phone: '07957 158379', whatsapp: '447957158379' },
        martin: { id: 'martin', name: 'Martin', phone: '07450 461191', whatsapp: '447450461191' }
      }
    },
    navigator: {
      sendBeacon(url, blob) {
        sent.push({ transport: 'beacon', url, body: JSON.parse(blob.parts[0]) });
        return true;
      }
    },
    sessionStorage: {
      getItem: (k) => (storage.has(k) ? storage.get(k) : null),
      setItem: (k, v) => storage.set(k, String(v)),
      removeItem: (k) => storage.delete(k)
    },
    fetch: async () => ({ ok: true })
  };
  sandbox.window.navigator = sandbox.navigator;
  sandbox.window.sessionStorage = sandbox.sessionStorage;

  vm.runInNewContext(code, sandbox, { filename: 'js/metrics.js' });
  return { PDSMetrics: sandbox.window.PDSMetrics, sent, storage };
}

test('PDSMetrics.track emits normalized payload without legacy form_submit', () => {
  const { PDSMetrics, sent } = loadMetrics();
  assert.ok(PDSMetrics && typeof PDSMetrics.track === 'function');

  PDSMetrics.track({
    category: 'adi_coaching',
    event: 'expand_competency',
    instructor: 'ian',
    page: 'instructor-coaching.html',
    dimension: 'lesson-planning'
  });

  assert.equal(sent.length, 1);
  assert.equal(sent[0].url, 'api/track.php');
  assert.equal(sent[0].body.category, 'adi_coaching');
  assert.equal(sent[0].body.event, 'expand_competency');
  assert.equal(sent[0].body.instructor, 'ian');
  assert.notEqual(sent[0].body.event, 'form_submit');
});

test('PDSMetrics.setContext + trackContact preserve instructor and method attribution', () => {
  const { PDSMetrics, sent } = loadMetrics();
  PDSMetrics.setContext({
    origin_funnel: 'adi_coaching',
    origin_page: 'instructor-coaching.html',
    origin_card: 'cta_whatsapp'
  });

  PDSMetrics.trackContact({
    method: 'whatsapp',
    instructor: 'ian',
    event: 'contact_whatsapp',
    dimension: 'coaching_page_whatsapp'
  });

  assert.equal(sent.length, 1);
  assert.equal(sent[0].body.category, 'contact');
  assert.equal(sent[0].body.instructor, 'ian');
  assert.equal(sent[0].body.method, 'whatsapp');
});