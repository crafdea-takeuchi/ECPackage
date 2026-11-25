import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true, hmr: false }, appType: 'custom' });
const { default: Withdrawal } = await server.ssrLoadModule('/resources/js/Pages/Account/Withdrawal.vue');
const { default: WithdrawalConfirm } = await server.ssrLoadModule('/resources/js/Pages/Account/WithdrawalConfirm.vue');
after(() => server.close());

async function renderPage(component, componentName, url) {
  let html;

  await createInertiaApp({
    page: {
      component: componentName,
      url,
      version: null,
      props: {
        auth: { user: { id: 2, name: '利用者', role: 'customer', email_verified_at: '2026-11-25' } },
        flash: { status: null },
        cart: { count: 0 },
        errors: {},
        systemName: 'EC02',
      },
    },
    render: () => '',
    resolve: () => component,
    setup: async ({ App, props, plugin }) => {
      const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
      html = await renderToString(app);

      return app;
    },
  });

  return html;
}

test('withdrawal information page links to the final procedure', async () => {
  const html = await renderPage(Withdrawal, 'Account/Withdrawal', '/account/withdrawal');

  assert.ok(html.includes('退会の確認'));
  assert.ok(html.includes('退会後はアカウントをご利用いただけなくなります。'));
  assert.ok(html.includes('受付済みの注文はキャンセルされませんので、内容をご確認のうえ退会手続きへお進みください。'));
  assert.ok(html.includes('href="/account/withdrawal/confirm"'));
  assert.ok(html.includes('退会手続きへ'));
  assert.ok(!html.includes('type="password"'));
});

test('withdrawal confirmation page shows password and yes or no choice', async () => {
  const html = await renderPage(WithdrawalConfirm, 'Account/WithdrawalConfirm', '/account/withdrawal/confirm');

  assert.ok(html.includes('退会手続きを実行してもよろしいでしょうか？'));
  assert.ok(html.includes('退会後はアカウントにログインできなくなります。よろしければ現在のパスワードを入力し、「はい、退会します」を押してください。'));
  assert.ok(html.includes('現在のパスワード'));
  assert.ok(html.includes('type="password"'));
  assert.ok(html.includes('autocomplete="current-password"'));
  assert.ok(html.includes('href="/account/withdrawal"'));
  assert.ok(html.includes('いいえ、退会しません'));
  assert.ok(html.includes('>はい、退会します</button>'));
});
