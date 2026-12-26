const yen = new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 8 });

function decimalUnits(value) {
  const parts = /^(\d{1,15})(?:\.(\d{1,4}))?$/.exec(String(value ?? '').trim());
  if (!parts) return null;

  return BigInt(parts[1] + (parts[2] ?? '').padEnd(4, '0'));
}

export function individualPriceTotal(items, productFor) {
  if (!items.length) return null;

  // Unit prices and quantities each have up to four decimal places.
  let total = 0n;
  for (const item of items) {
    const price = decimalUnits(productFor(item)?.default_sale_price);
    const quantity = decimalUnits(item.quantity);
    if (price === null || quantity === null || quantity === 0n) return null;

    total += price * quantity;
  }

  const decimal = total.toString().padStart(9, '0');
  return yen.format(decimal.slice(0, -8) + '.' + decimal.slice(-8));
}
