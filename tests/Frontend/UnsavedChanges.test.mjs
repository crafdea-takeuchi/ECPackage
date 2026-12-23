import assert from 'node:assert/strict';
import { test } from 'node:test';
import fs from 'node:fs';
import { UNSAVED_CHANGES_MESSAGE, markUnsavedFields, registerUnsavedChangesCheck } from '../../resources/js/unsavedChanges.js';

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

function field(attributes = {}, label = null) {
  const element = {
    type: 'text', value: '', checked: false, multiple: false, ignored: false, attributes: new Set(),
    ...attributes,
    closest: selector => selector === 'label' ? label : (selector === '[data-unsaved-ignore]' && element.ignored ? element : null),
    setAttribute: name => element.attributes.add(name),
    removeAttribute: name => element.attributes.delete(name),
  };
  return element;
}

function page(...fields) {
  return { fields, querySelectorAll(selector) {
    const elements = [...this.fields, ...this.fields.map(item => item.closest('label')).filter(Boolean)];
    return selector === '[data-unsaved]' ? elements.filter(element => element.attributes.has('data-unsaved')) : this.fields;
  } };
}

test('only fields changed since the last save get the unsaved background', () => {
  const env = environment(true);
  let dirty = false;
  const unregister = registerUnsavedChangesCheck(() => dirty, env.win, env.on);
  const name = field({ value: '有機ジャガイモ' });
  const price = field({ value: '1200' });
  const label = { attributes: new Set(), setAttribute(n) { this.attributes.add(n); }, removeAttribute(n) { this.attributes.delete(n); } };
  const active = field({ type: 'checkbox', checked: false }, label);
  const search = field({ value: '', ignored: true });
  const root = page(name, price, active, search);

  markUnsavedFields(root);
  assert.equal(name.attributes.size + price.attributes.size + label.attributes.size, 0);

  dirty = true;
  name.value = '新じゃが';
  active.checked = true;
  search.value = '野菜';
  markUnsavedFields(root);
  assert.ok(name.attributes.has('data-unsaved'));
  assert.ok(!price.attributes.has('data-unsaved'));
  assert.ok(label.attributes.has('data-unsaved'), 'checkbox marks its label');
  assert.ok(!active.attributes.has('data-unsaved'));
  assert.ok(!search.attributes.has('data-unsaved'), 'ignored fields are never marked');

  name.value = '有機ジャガイモ';
  const addedLine = field({ value: '2' });
  root.fields.push(addedLine);
  markUnsavedFields(root);
  assert.ok(!name.attributes.has('data-unsaved'), 'restoring the saved value removes the mark');
  assert.ok(addedLine.attributes.has('data-unsaved'), 'fields added while editing are unsaved');

  dirty = false;
  markUnsavedFields(root);
  for (const element of [name, price, label, addedLine]) assert.equal(element.attributes.size, 0);
  dirty = true;
  markUnsavedFields(root);
  assert.ok(!label.attributes.has('data-unsaved'), 'saved values become the new baseline');
  unregister();
});

test('a value entered through Japanese input conversion is marked after it is confirmed', () => {
  const env = environment(true);
  let dirty = false;
  const unregister = registerUnsavedChangesCheck(() => dirty, env.win, env.on);
  const price = field({ value: '1200' });
  const root = page(price);
  markUnsavedFields(root);

  // 変換中は入力欄の値だけが変わり、フォームの値はまだ変わらない。
  price.value = '１５００';
  markUnsavedFields(root, { rebaseline: false });
  price.value = '1500';
  markUnsavedFields(root, { rebaseline: false });
  assert.ok(price.attributes.has('data-unsaved'));

  // 確定するとフォームの値が変わる。
  dirty = true;
  markUnsavedFields(root, { rebaseline: false });
  assert.ok(price.attributes.has('data-unsaved'));
  unregister();
});

test('unsaved field background is a light non-gray color', () => {
  const css = fs.readFileSync(new URL('../../resources/css/app.css', import.meta.url), 'utf8');
  assert.match(css, /input\[data-unsaved\], select\[data-unsaved\], textarea\[data-unsaved\], label\[data-unsaved\] \{ background-color: oklch\(97\.3% 0\.071 103\.193\); \}/);
});

test('every admin editing screen registers the unsaved changes check', () => {
  const screens = [
    'Pages/Admin/Settings/SystemName.vue', 'Pages/Admin/Settings/Fees.vue', 'Pages/Admin/Settings/Shipping.vue',
    'Pages/Admin/Settings/BankTransfer.vue', 'Pages/Admin/Settings/GoogleAnalytics.vue', 'Pages/Admin/Settings/Stripe.vue', 'Pages/Admin/Settings/Roles/Form.vue',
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
