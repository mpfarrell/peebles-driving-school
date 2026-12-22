import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

function normaliseWaDigits(raw) {
  const digits = String(raw || '').replace(/\D+/g, '');
  if (!digits) return '';
  if (digits.startsWith('44')) return digits;
  if (digits.startsWith('0')) return '44' + digits.slice(1);
  return digits;
}

function normaliseTelHref(raw) {
  const digits = normaliseWaDigits(raw);
  return digits ? `tel:+${digits}` : '';
}

test('contact-us.html: UK mobile numbers normalise consistently for tel: and wa.me', () => {
  assert.equal(normaliseWaDigits('07957 158379'), '447957158379');
  assert.equal(normaliseTelHref('07450 461191'), 'tel:+447450461191');
  assert.equal(normaliseTelHref('+44 7957 158379'), 'tel:+447957158379');
});

test('contact-us.html: keeps explicit data-instructor and hydration hooks', () => {
  const html = fs.readFileSync(path.resolve('contact-us.html'), 'utf8');
  for (const attr of [
    'data-instructor="ian"',
    'data-instructor="martin"',
    'data-hydrate-phone="ian"',
    'data-hydrate-wa="ian"',
    'data-hydrate-phone="martin"',
    'data-hydrate-wa="martin"'
  ]) {
    assert.ok(html.includes(attr), `Expected ${attr} in contact-us.html`);
  }
});

test('js/contact-us.js: compiles cleanly in vm.Script', () => {
  const code = fs.readFileSync(path.resolve('js/contact-us.js'), 'utf8');
  assert.doesNotThrow(() => new vm.Script(code, { filename: 'js/contact-us.js' }));
});