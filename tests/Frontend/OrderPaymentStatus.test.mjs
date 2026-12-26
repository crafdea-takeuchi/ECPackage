import assert from 'node:assert/strict';
import { test } from 'node:test';
import fs from 'node:fs';

const read = path => fs.readFileSync(new URL(`../../resources/js/Pages/${path}`, import.meta.url), 'utf8');

test('unpaid card orders show awaiting payment instead of the order status in history and details', () => {
  for (const page of ['Orders/Index.vue', 'Orders/Show.vue']) {
    const source = read(page);

    assert.match(source, /payment_status === 'pending' && (props\.)?order\.status !== 'cancelled'/, page);
    assert.match(source, /'お支払い待ち'/, page);
  }
});

test('card payment notices use the 30 minute payment window instead of 24 hours', () => {
  for (const page of ['Checkout/Create.vue', 'Orders/Show.vue']) {
    const source = read(page);

    assert.doesNotMatch(source, /24時間/, page);
    assert.match(source, /\{\{ paymentWindowMinutes \}\}分/, page);
  }
});
