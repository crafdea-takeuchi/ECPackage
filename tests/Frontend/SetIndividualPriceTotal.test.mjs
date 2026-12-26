import assert from 'node:assert/strict';
import { test } from 'node:test';
import { computed, reactive } from 'vue';
import { individualPriceTotal } from '../../resources/js/Pages/Admin/SaleGroups/individualPriceTotal.js';

test('reference price reflects additions, quantity edits, and removals before saving', () => {
  const prices = new Map([[1, '500.0000'], [2, '800.0000']]);
  const items = reactive([]);
  const total = computed(() => individualPriceTotal(items, row => ({ default_sale_price: prices.get(row.product_id) })));

  assert.equal(total.value, null);
  items.push({ product_id: 1, quantity: '2' });
  assert.equal(total.value, '1,000');
  items.push({ product_id: 2, quantity: '1' });
  assert.equal(total.value, '1,800');
  items[0].quantity = '3';
  assert.equal(total.value, '2,300');
  items[0].quantity = '';
  assert.equal(total.value, null);
  items.shift();
  assert.equal(total.value, '800');
});

test('fractional quantities, zero prices, and large totals keep their precision', () => {
  const total = (quantity, price) => individualPriceTotal([{ quantity }], () => ({ default_sale_price: price }));

  assert.equal(total('0.3333', '999.0000'), '332.9667');
  assert.equal(total('1', '0.0000'), '0');
  assert.equal(total('12', '999999999999999.0000'), '11,999,999,999,999,988');
  assert.equal(total('1', null), null);
});
