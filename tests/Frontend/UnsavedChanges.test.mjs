import assert from 'node:assert/strict';
import { test } from 'node:test';
import fs from 'node:fs';
import { UNSAVED_CHANGES_MESSAGE, registerUnsavedChangesCheck } from '../../resources/js/unsavedChanges.js';

function environment(confirmAnswer) {
  const listeners = {};
  const asked = [];
  const win = {
    confirm: message => { asked.push(message); return confirmAnswer; },
    addEventListener: (type, listener) => { listeners[type] = listener; },
    removeEventListener: type => { delete listeners[type]; },
  };
  let before = null;
  const on = (type, callback) => {
    assert.equal(type, 'before');
    before = callback;
    return () => { before = null; };
  };
  const visit = (method, url, extra = {}) => before?.({ detail: { visit: { method, url: new URL(url, 'http://localhost'), only: [], except: [], prefetch: false, ...extra } } });
  return { win, on, visit, asked, listeners, hasBeforeListener: () => before !== null };
}

test('moving to another page with unsaved changes asks first and stays when cancelled', () => {
  const env = environment(false);
  const unregister = registerUnsavedChangesCheck(() => true, env.win, env.on);

  assert.equal(env.visit('get', '/admin/products'), false);
  assert.deepEqual(env.asked, [UNSAVED_CHANGES_MESSAGE]);
  assert.equal(UNSAVED_CHANGES_MESSAGE, '保存されていない項目があります。このページから移動しますか？');
  unregister();
});

test('moving is allowed when the confirmation is accepted', () => {
  const env = environment(true);
  const unregister = registerUnsavedChangesCheck(() => true, env.win, env.on);

  assert.equal(env.visit('get', '/admin/products'), undefined);
  assert.equal(env.asked.length, 1);
  unregister();
});

test('no confirmation without changes, when saving, prefetching or partially reloading', () => {
  const env = environment(false);
  let dirty = false;
  const unregister = registerUnsavedChangesCheck(() => dirty, env.win, env.on);

  assert.equal(env.visit('get', '/admin/products'), undefined);
  dirty = true;
  for (const method of ['post', 'put', 'patch', 'delete']) {
    assert.equal(env.visit(method, '/admin/products/1'), undefined, method);
  }
  assert.equal(env.visit('get', '/admin/products', { prefetch: true }), undefined);
  assert.equal(env.visit('get', '/admin/products/1/edit', { only: ['product'] }), undefined);
  assert.equal(env.asked.length, 0);
  unregister();
});

test('logging out with unsaved changes asks first', () => {
  const env = environment(false);
  const unregister = registerUnsavedChangesCheck(() => true, env.win, env.on);

  assert.equal(env.visit('post', '/logout'), false);
  assert.equal(env.asked.length, 1);
  unregister();
});

test('several forms on one screen ask only once and reload or close uses the browser warning', () => {
  const env = environment(false);
  const first = registerUnsavedChangesCheck(() => true, env.win, env.on);
  const second = registerUnsavedChangesCheck(() => true, env.win, env.on);

  env.visit('get', '/admin');
  assert.equal(env.asked.length, 1);

  const event = { prevented: false, preventDefault() { this.prevented = true; } };
  env.listeners.beforeunload(event);
  assert.ok(event.prevented);

  first();
  assert.ok(env.hasBeforeListener());
  second();
  assert.ok(!env.hasBeforeListener());
  assert.equal(env.listeners.beforeunload, undefined);
});

test('every admin editing screen registers the unsaved changes check', () => {
  const screens = [
    'Pages/Admin/Settings/SystemName.vue', 'Pages/Admin/Settings/Fees.vue', 'Pages/Admin/Settings/Shipping.vue',
    'Pages/Admin/Settings/BankTransfer.vue', 'Pages/Admin/Settings/GoogleAnalytics.vue', 'Pages/Admin/Settings/Roles/Form.vue',
    'Pages/Admin/Products/Form.vue', 'Pages/Admin/Suppliers/Form.vue', 'Pages/Admin/PurchaseReceipts/Form.vue',
    'Pages/Admin/ProductGroups/Form.vue', 'Pages/Admin/StockOperations/Create.vue', 'Pages/Admin/OrderSettings/Edit.vue',
    'Pages/Admin/Categories/Form.vue', 'Pages/Admin/Orders/Form.vue', 'Pages/Admin/Shipments/Form.vue',
    'Components/AccountForm.vue', 'Components/Admin/PostalCodeShippingGroups.vue',
  ];
  for (const screen of screens) {
    const source = fs.readFileSync(new URL(`../../resources/js/${screen}`, import.meta.url), 'utf8');
    assert.match(source, /useUnsavedChangesGuard\(\(\) => [^)]*isDirty/, screen);
  }
});
