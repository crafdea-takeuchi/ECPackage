import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import fs from 'node:fs';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true }, appType: 'custom' });
const load = async name => (await server.ssrLoadModule('/resources/js/Pages/' + name + '.vue')).default;
const [Home, ShopIndex, CategoryForm] = await Promise.all([load('Home'), load('Shop/Index'), load('Admin/Categories/Form')]);
after(() => server.close());

async function render(component, props, url = '/') {
  let html;
  await createInertiaApp({
    page: { component: 'Test', url, version: null, props: {
      auth: { user: null }, cart: { count: 0 }, flash: { status: null }, errors: {}, systemName: 'EC02', ...props,
    } },
    render: () => '',
    resolve: () => component,
    setup: async ({ App, props: inertiaProps, plugin }) => {
      html = await renderToString(createSSRApp({ render: () => h(App, inertiaProps) }).use(plugin));
    },
  });
  return html;
}

const child = { id: 2, name: '歯ブラシ', path: 'オーラルケア > 歯ブラシ', product_count: 2, shop_url: '/shop?category_id=2', image: null, children: [] };
const root = { id: 1, name: 'オーラルケア', path: 'オーラルケア', product_count: 3, shop_url: '/shop?category_id=1', image: { thumbnail_url: '/category.webp', alt_text: 'カテゴリー画像' }, children: [child] };
const products = { data: [], total: 0, current_page: 1, last_page: 1, prev_page_url: null, next_page_url: null };

test('home shows only root category cards at the bottom', async () => {
  const html = await render(Home, { categories: [root] });
  for (const text of ['INFORMATION', 'CATEGORY', '商品カテゴリーから探す', 'オーラルケア', '3件の商品', 'src="/category.webp"', 'href="/shop?category_id=1"', 'sm:grid-cols-2', 'xl:grid-cols-4']) {
    assert.ok(html.includes(text), text);
  }
  assert.ok(!html.includes('歯ブラシ'));
  assert.ok(!html.includes('href="/shop?category_id=2"'));
  assert.ok(!html.includes('repeating-linear-gradient'));
  assert.ok(html.includes('border-slate-200'));
  assert.ok(html.includes('text-emerald-700'));
  assert.ok(html.indexOf('CATEGORY') > html.indexOf('INFORMATION'));
});

test('home hero shows the brand image with green buttons instead of the dark green panel', async () => {
  const html = await render(Home, { categories: [] });
  const start = html.indexOf('data-testid="home-hero"');
  const hero = html.slice(html.lastIndexOf('<section', start), html.indexOf('</section>', start));
  assert.match(hero, /^<section[^>]*class="relative"/);
  assert.match(hero, /<img src="[^"]*home-hero\.webp"/);
  assert.ok(!hero.includes('bg-emerald-950'));
  assert.ok(!hero.includes('へようこそ'));
  assert.match(hero, /data-testid="home-hero-actions" class="[^"]*md:absolute[^"]*"/);
  assert.ok(hero.indexOf('home-hero-actions') > hero.indexOf('home-hero.webp'));
  const signedIn = await render(Home, { categories: [], auth: { user: { id: 1, name: '購入 太郎', role: 'customer', email_verified_at: '2026-11-18' } } });
  assert.ok(!signedIn.includes('おかえりなさい'));
  assert.ok(signedIn.includes('ログイン中'));
  assert.match(hero, /class="[^"]*bg-\[#1a5e32\][^"]*text-white[^"]*" href="\/shop"/);
  assert.match(hero, /class="[^"]*bg-\[#1a5e32\][^"]*text-white[^"]*" href="\/register"/);
  assert.match(hero, /class="[^"]*border-\[#0c2813\][^"]*bg-white[^"]*text-\[#0c2813\][^"]*" href="\/login"/);
});

test('shop index shows the same category section after its product list', async () => {
  const html = await render(ShopIndex, { products, filters: {}, categories: [], categoryTree: [root] }, '/shop');
  assert.ok(html.includes('条件に一致する商品がありません。'));
  assert.ok(html.includes('商品カテゴリーから探す'));
  assert.ok(html.indexOf('CATEGORY') > html.indexOf('条件に一致する商品がありません。'));
});

test('embedded category section has a clear empty state', async () => {
  const html = await render(Home, { categories: [] });
  assert.ok(html.includes('現在ご案内できるカテゴリーはありません。'));
  assert.ok(html.includes('href="/shop"'));
});

test('admin category form supports one optional icon', async () => {
  const category = { id: 1, name: 'オーラルケア', parent_id: null, sort_order: 0, status: 'active', lock_version: 0, images: [{ id: 7, thumbnail_url: '/icon.webp', alt_text: 'アイコン' }] };
  const html = await render(CategoryForm, { category, parents: [], imagesUrl: '/admin/categories/1/images' }, '/admin/categories/1/edit');
  for (const text of ['商品分類のアイコン', 'src="/icon.webp"', '差し替える', '削除', 'カテゴリー一覧に表示する任意の画像']) {
    assert.ok(html.includes(text), text);
  }
  assert.ok(html.includes('操作した時点で保存されます'));
  assert.ok(!html.includes('変更は商品分類を保存したときに反映されます'));
  assert.ok(!html.includes(' multiple'));
});

test('category icon is edited in a form separate from the category details', async () => {
  const category = { id: 1, name: 'オーラルケア', parent_id: null, sort_order: 0, status: 'active', lock_version: 0, images: [] };
  const html = await render(CategoryForm, { category, parents: [], imagesUrl: '/admin/categories/1/images' }, '/admin/categories/1/edit');
  const section = testId => {
    const start = html.indexOf(`data-testid="${testId}"`);
    assert.ok(start >= 0, testId);
    return html.slice(start, html.indexOf('</form>', start));
  };
  assert.ok(section('category-form').includes('商品分類名'));
  assert.ok(section('category-form').includes('変更を保存'));
  assert.ok(!section('category-form').includes('商品分類のアイコン'));
  assert.ok(section('category-image-form').includes('商品分類のアイコン'));
  assert.ok(!section('category-image-form').includes('変更を保存'));
});

test('category preview and save button follow the scroll and show the save result below the button', async () => {
  const category = { id: 1, name: 'オーラルケア', parent_id: null, sort_order: 0, status: 'active', lock_version: 0, images: [] };
  const html = await render(CategoryForm, { category, parents: [], imagesUrl: '/admin/categories/1/images', auth: { user: { id: 1, name: '管理者', role: 'admin', email_verified_at: '2026-11-18' }, adminScreens: ['categories'] }, flash: { status: '商品分類を保存しました。' } }, '/admin/categories/1/edit');
  const start = html.indexOf('data-testid="category-sticky-panel"');
  assert.ok(start >= 0);
  const panel = html.slice(html.lastIndexOf('<div', start), html.indexOf('</aside>', start));
  assert.match(panel, /class="[^"]*lg:sticky[^"]*"/);
  for (const text of ['保存後の分類', '変更を保存']) assert.ok(panel.includes(text), text);
  assert.ok(panel.indexOf('商品分類を保存しました。') > panel.indexOf('変更を保存'));
  assert.equal(html.split('商品分類を保存しました。').length - 1, 1);
});

test('new category waits until it is created before accepting an icon', async () => {
  const html = await render(CategoryForm, { category: null, parents: [] }, '/admin/categories/create');
  assert.ok(html.includes('商品分類を作成したあと、編集画面から画像を登録できます。'));
  assert.ok(!html.includes('画像を選択'));
});

test('dedicated category navigation is removed without changing the header', () => {
  const sidebar = fs.readFileSync(new URL('../../resources/js/Components/CustomerSidebar.vue', import.meta.url), 'utf8');
  const layout = fs.readFileSync(new URL('../../resources/js/Layouts/AppLayout.vue', import.meta.url), 'utf8');
  assert.ok(!sidebar.includes('href="/categories"'));
  assert.ok(!layout.includes('href="/categories"'));
});
