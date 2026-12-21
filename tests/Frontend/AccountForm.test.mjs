import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true, hmr: false }, appType: 'custom' });
const { default: Register } = await server.ssrLoadModule('/resources/js/Pages/Auth/Register.vue');
const { default: EditUser } = await server.ssrLoadModule('/resources/js/Pages/Admin/EditUser.vue');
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

async function renderEditUser(account) {
  let html;
  await createInertiaApp({
    page: {
      component: 'Admin/EditUser', url: `/admin/users/${account.id}/edit`, version: null,
      props: {
        auth: { user: { id: 1, name: '管理者', role: 'admin', email_verified_at: '2026-11-24' }, adminScreens: ['users'] },
        flash: { status: null }, cart: { count: 0 }, errors: {}, systemName: 'EC02',
        account, adminRoles: [{ id: 3, name: '出荷担当' }], canCreateAdmin: true,
        updateUrl: `/admin/users/${account.id}`, listQuery: { role: 'staff' }, listUrl: '/admin?role=staff',
      },
    },
    render: () => '',
    resolve: () => EditUser,
    setup: async ({ App, props, plugin }) => { html = await renderToString(createSSRApp({ render: () => h(App, props) }).use(plugin)); },
  });
  return html;
}

test('admin account edit form shows current details without password fields', async () => {
  const html = await renderEditUser({ id: 5, name: '出荷 次郎', name_kana: 'シュッカ ジロウ', email: 'jiro@example.test', role: 'staff', admin_role_id: 3, is_current_user: false });
  for (const text of ['アカウントを編集', 'value="出荷 次郎"', 'value="シュッカ ジロウ"', 'value="jiro@example.test"', '変更を保存', 'href="/admin?role=staff"', 'アカウント一覧に戻る']) {
    assert.ok(html.includes(text), text);
  }
  assert.match(html, /<option value="staff:3" selected/);
  assert.ok(!html.includes('name="password"'));
  assert.ok(!html.includes('パスワード（確認）'));
  assert.ok(!html.includes('<select id="role" class="field disabled:bg-slate-100" disabled'));
});

test('signed-in account cannot change its own role from the edit form', async () => {
  const html = await renderEditUser({ id: 1, name: '管理者', name_kana: 'カンリシャ', email: 'admin@example.test', role: 'admin', admin_role_id: null, is_current_user: true });
  assert.match(html, /<select id="role"[^>]*disabled/);
  assert.ok(html.includes('現在ログイン中のアカウントの権限は変更できません。'));
  assert.match(html, /<option value="admin" selected/);
});
