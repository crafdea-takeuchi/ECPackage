import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true, hmr: false }, appType: 'custom' });
const load = async name => (await server.ssrLoadModule('/resources/js/Pages/Admin/' + name + '.vue')).default;
const [Show, Index, GroupForm, ProductForm, Products] = await Promise.all(['ProductGroups/Show', 'ProductGroups/Index', 'ProductGroups/Form', 'Products/Form', 'Products/Index'].map(load));
after(() => server.close());
async function render(component, props) {
  let html;
  await createInertiaApp({
    page: { component: 'Test', url: '/admin/product-groups/1', version: null, props: {
      auth: { user: { id: 1, name: '管理者', role: 'admin', email_verified_at: '2026-11-18' } },
      cart: { count: 0 }, flash: { status: null }, errors: {}, ...props,
    } },
    render: () => '', resolve: () => component,
    setup: async ({ App, props, plugin }) => {
      html = await renderToString(createSSRApp({ render: () => h(App, props) }).use(plugin));
    },
  });
  return html;
}
const definition = { id: 1, name: 'サイズ', status: 'active', is_required: true, input_type: 'select', options: ['20cm', '24cm'] };
const group = { id: 1, name: '鉄フライパン', description: '共通説明', display_order: 5, status: 'active', definitions: [definition], products_count: 3, lock_version: 0 };
const product = { id: 2, name: '鉄フライパン20cm', sku: 'PAN-20', product_group_id: 1, display_order: 7, images: [], attribute_values: [{ id: 1, definition, product_attribute_definition_id: 1, value: '20cm' }], default_sale_price: '3000.0000', tax_rate: { name: '標準税率', rate: '10.0000' }, unit: { name: '個', quantity_scale: 0 }, available_quantity: '2.0000', shortage_policy: 'reject', registration_status: 'confirmed', publication_status: 'public', edit_url: '/admin/products/2/edit?from_product_group_id=1' };
const productFormProps = {
  pricing: { ranks: [], values: { prices: [], sales: [] } },
  scheduleValues: { publication_starts_at: '', publication_ends_at: '', sale_starts_at: '', sale_ends_at: '' },
  groups: [group], units: [{ id: 1, code: 'piece', name: '個' }], taxRates: [], componentProducts: [], categories: [],
};
const urls = { indexUrl: '/admin/product-groups', editUrl: '/admin/product-groups/1/edit', createProductUrl: '/admin/products/create?product_group_id=1&from_product_group_id=1' };
const page = data => ({ data, total: data.length, current_page: 1, last_page: 1, next_page_url: null, prev_page_url: null });

test('basic product detail shows member attributes, stock, price, statuses, images and navigation', async () => {
  const html = await render(Show, { productGroup: group, products: page([product, { ...product, id: 3, images: [{ thumbnail_url: '/image.webp', alt_text: '画像' }], available_quantity: 0, shortage_policy: 'backorder', publication_status: 'private' }]), ...urls });
  for (const text of ['基本商品情報', '共通説明', '販売商品・バリエーション', 'サイズ：20cm', '3,000円', '標準税率（10%）', '在庫あり', '取り寄せ可能', '本登録', '公開', '非公開', '画像なし', 'src="/image.webp"', '基本商品を編集', '販売商品を追加', 'href="/admin/products/2/edit?from_product_group_id=1"', 'overflow-x-auto']) assert.ok(html.includes(text), text);
});

test('empty and inactive parents have clear empty states and no add link for inactive parent', async () => {
  const empty = await render(Show, { productGroup: group, products: page([]), ...urls });
  assert.ok(empty.includes('この基本商品には販売商品が登録されていません。'));
  assert.ok(empty.includes('最初の販売商品を追加'));
  const inactive = await render(Show, { productGroup: { ...group, status: 'inactive' }, products: page([product]), ...urls, createProductUrl: null });
  assert.ok(inactive.includes('基本商品が無効のため追加できません。'));
  assert.ok(!inactive.includes('販売商品を追加</a>'));
  assert.ok(inactive.includes(product.edit_url));
});

test('basic product summary shows counts and a price range without decimal padding', async () => {
  const html = await render(Index, { groups: [{ ...group, definitions_count: 1, public_products_count: 2, private_products_count: 1, stocked_products_count: 1, products_min_default_sale_price: '3000.0000', products_max_default_sale_price: '4500.0000', show_url: '/admin/product-groups/1', edit_url: '/admin/product-groups/1/edit' }] });
  for (const text of ['3 件', '2件／1件', '3,000', '～4,500', '在庫あり 1件', 'href="/admin/product-groups/1"', 'サイズ']) assert.ok(html.includes(text), text);
});

test('inactive parent edit warns that child publication is unchanged', async () => {
  const html = await render(GroupForm, { productGroup: { ...group, status: 'inactive' }, showUrl: '/admin/product-groups/1' });
  assert.ok(html.includes('この基本商品には3件の販売商品があります。'));
  assert.ok(html.includes('販売商品の公開状態は変更されません。'));
  assert.ok(html.includes('販売商品・バリエーションを確認'));
  assert.match(html, /id="group-display-order"[^>]*value="5"/);
  assert.ok(html.includes('小さい数ほど先に表示し、未設定は設定済み商品の後です。'));
});

test('product registration from a legacy parent retains the return link', async () => {
  const html = await render(ProductForm, {
    ...productFormProps, product: null, selectedGroupId: 1,
    returnGroup: { id: 1, name: group.name, url: '/admin/product-groups/1' }, saveUrl: '/admin/products',
  });
  assert.match(html, /href="\/admin\/product-groups\/1"[^>]*>[^<]*鉄フライパンの単体商品一覧へ戻る/);
  assert.match(html, /id="name"/);
  assert.doesNotMatch(html, /id="product-group"/);
});

test('product management lists registration and sale status without publication or display order controls', async () => {
  const html = await render(Products, {
    products: page([
      { ...product, categories: [], sale_groups_count: 0, sale_stopped: false },
      { ...product, id: 3, name: '販売停止の商品', sku: 'PAN-OLD', categories: [], sale_groups_count: 1, sale_stopped: true },
    ]),
    filters: {}, groups: [], categories: [], attributeDefinitions: [],
    counts: { all: 2, provisional: 0, confirmed: 2 }, indexUrl: '/admin/products',
  });
  for (const text of ['登録状態', '本登録', '販売状態', '有効', '販売停止', '在庫状態', '在庫あり', 'PAN-20', '/admin/products/2/edit']) {
    assert.ok(html.includes(text), text);
  }
  assert.doesNotMatch(html, /id="publication"|>公開<\/th>|>表示順<\/th>|display-orders\/csv-imports/);
});

test('parent image editor shows saved preview, single-image limit and clickable selection control', async () => {
  const html = await render(GroupForm, { productGroup: { ...group, images: [{ id: 7, thumbnail_url: '/group.webp', alt_text: '親商品画像' }] }, showUrl: '/admin/product-groups/1' });
  for (const text of ['基本商品の代表画像', '最大1枚', 'src="/group.webp"', '差し替える', '削除']) assert.ok(html.includes(text), text);
  const empty = await render(GroupForm, { productGroup: null });
  for (const text of ['画像を選択', 'cursor-pointer', 'hover:bg-indigo-100', 'hover:border-indigo-500']) assert.ok(empty.includes(text), text);
  assert.ok(!empty.includes(' multiple'));
});

test('product editing directs publication and schedule settings to the listing screen', async () => {
  const html = await render(ProductForm, {
    ...productFormProps, product: { ...product, description: '' }, saveUrl: '/admin/products/2',
  });
  const details = formSection(html, 'product-form');
  assert.ok(details.includes('分類・公開・販売期間は掲載管理で設定します。'));
  assert.doesNotMatch(details, /type="datetime-local"|id="visibility"|id="(?:group-)?display-order"/);
});

function formSection(html, testId) {
  const start = html.indexOf(`data-testid="${testId}"`);
  assert.ok(start >= 0, testId);
  return html.slice(start, html.indexOf('</form>', start));
}

test('product images are edited in a form separate from the product details', async () => {
  const edit = await render(ProductForm, { ...productFormProps, product: { ...product, description: '', categories: [], images: [] }, saveUrl: '/admin/products/2', imagesUrl: '/admin/products/2/images' });
  const details = formSection(edit, 'product-form');
  const images = formSection(edit, 'product-image-form');
  assert.ok(details.includes('単体商品名'));
  assert.ok(details.includes('仮登録する') || details.includes('変更を保存') || details.includes('本登録する'));
  assert.ok(!details.includes('画像を選択'));
  assert.ok(images.includes('商品画像'));
  assert.ok(images.includes('画像を選択'));
  assert.ok(!images.includes('単体商品名'));

  const create = await render(ProductForm, { ...productFormProps, product: null, saveUrl: '/admin/products' });
  assert.ok(!formSection(create, 'product-form').includes('画像は単体商品を保存したあとに登録できます。'));
  assert.ok(formSection(create, 'product-image-form').includes('画像は単体商品を保存したあとに登録できます。'));
});

test('product settings and save buttons follow the scroll and show the save result below the buttons', async () => {
  const html = await render(ProductForm, { ...productFormProps, product: { ...product, description: '', categories: [], images: [] }, saveUrl: '/admin/products/2', imagesUrl: '/admin/products/2/images', flash: { status: '販売商品を保存しました。' } });
  const start = html.indexOf('data-testid="product-sticky-panel"');
  assert.ok(start >= 0);
  const panel = html.slice(html.lastIndexOf('<div', start), html.indexOf('</aside>', start));
  assert.match(panel, /class="[^"]*lg:sticky[^"]*"/);
  for (const text of ['登録設定', '在庫不足時の扱い', '変更を保存']) assert.ok(panel.includes(text), text);
  assert.ok(panel.indexOf('販売商品を保存しました。') > panel.indexOf('変更を保存'));
  assert.equal(html.split('販売商品を保存しました。').length - 1, 1);
  assert.ok(start < html.indexOf('data-testid="product-image-form"'));
});

test('sale-before and sale-ended detail pages explain why purchase is disabled', async () => {
  const { default: ShopShow } = await server.ssrLoadModule('/resources/js/Pages/Shop/Show.vue');
  for (const reason of ['販売開始前です。12月1日 10:00から販売開始', '販売は終了しました。']) {
    const html = await render(ShopShow, { product: { ...product, unit: { name: '個', quantity_scale: 0 }, categories: [], purchase_unavailable_reason: reason }, variants: [] });
    assert.ok(html.includes(reason));
    assert.match(html, /<button[^>]*disabled[^>]*>\s*カートに追加/);
  }
});

test('cart exposes quantity and removal controls without horizontal scrolling on mobile', async () => {
  const { default: Cart } = await server.ssrLoadModule('/resources/js/Pages/Cart/Index.vue');
  const html = await render(Cart, { items: [{ product, quantity: '1', amount: '3000', purchase_error: null }], cartErrors: [], subtotal: '3000', taxes: [], taxAmount: '0', total: '3000' });
  for (const text of ['data-testid=\"cart-mobile-list\"', 'md:hidden', 'cart-quantity-mobile-2', '数量を変更', 'カートから削除', 'aria-label=\"鉄フライパン20cmをカートから削除\"', 'data-testid=\"cart-desktop-table\"', 'hidden overflow-x-auto md:block']) {
    assert.ok(html.includes(text), text);
  }
  const checkout = html.match(/<a\b[^>]*href="\/checkout"[^>]*>/)?.[0];
  assert.ok(checkout, 'checkout link');
  const classes = checkout.match(/class="([^"]*)"/)?.[1].split(/\s+/) ?? [];
  assert.ok(classes.includes('w-full') && classes.includes('sm:w-auto'));
});

test('cart explains unavailable product and hides checkout navigation', async () => {
  const { default: Cart } = await server.ssrLoadModule('/resources/js/Pages/Cart/Index.vue');
  const html = await render(Cart, { items: [{ product, quantity: '1', amount: '3000', purchase_error: '販売は終了しました。' }], cartErrors: ['鉄フライパン20cm：販売は終了しました。'], subtotal: '3000', taxes: [], taxAmount: '0', total: '3000' });
  assert.ok(html.includes('鉄フライパン20cm：販売は終了しました。'));
  assert.ok(!html.includes('href="/checkout"'));
});

test('product edit initializes whole-yen prices without decimal padding', async () => {
  const html = await render(ProductForm, {
    ...productFormProps, product: { ...product, product_group_id: null, categories: [] }, saveUrl: '/admin/products/2',
  });
  assert.match(html, /<input\b[^>]*id="price"[^>]*value="3000"/);
  assert.doesNotMatch(html, /value="3000\.0000"/);
});
