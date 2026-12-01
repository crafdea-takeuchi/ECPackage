import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true, hmr: false }, appType: 'custom' });
const { default: Register } = await server.ssrLoadModule('/resources/js/Pages/Auth/Register.vue');
after(() => server.close());

test('registration form requires a kana name', async () => {
  let html;

  await createInertiaApp({
    page: {
      component: 'Auth/Register',
      url: '/register',
      version: null,
      props: {
        auth: { user: null },
        flash: { status: null },
        cart: { count: 0 },
        errors: {},
        systemName: 'EC02',
      },
    },
    render: () => '',
    resolve: () => Register,
    setup: async ({ App, props, plugin }) => {
      const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
      html = await renderToString(app);

      return app;
    },
  });

  assert.ok(html.includes('for="name_kana"'));
  assert.ok(html.includes('name="name_kana"'));
  assert.ok(html.includes('フリガナ'));
  assert.ok(html.includes('全角カタカナで入力してください。'));
  assert.ok(html.includes('placeholder=\"例：山田 太郎\"'));
  assert.ok(html.includes('placeholder=\"例：ヤマダ タロウ\"'));
});
