import assert from 'node:assert/strict';
import { test } from 'node:test';
import fs from 'node:fs';

test('stripe key inputs are masked without triggering the browser password manager', () => {
  const source = fs.readFileSync(new URL('../../resources/js/Pages/Admin/Settings/Stripe.vue', import.meta.url), 'utf8');

  assert.doesNotMatch(source, /type="password"/);
  assert.match(source, /type="text"/);
  assert.match(source, /autocomplete="off"/);
  assert.match(source, /-webkit-text-security: disc/);
  assert.match(source, /data-1p-ignore/);
  assert.match(source, /data-lpignore="true"/);
});
