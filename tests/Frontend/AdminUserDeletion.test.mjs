import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { createSSRApp, h } from 'vue';
import { renderToString } from '@vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';

const server = await createServer({ configFile: false, plugins: [vue()], server: { middlewareMode: true, hmr: false }, appType: 'custom' });
const { default: Dashboard } = await server.ssrLoadModule('/resources/js/Pages/Admin/Dashboard.vue');
const { default: Accounts } = await server.ssrLoadModule('/resources/js/Pages/Admin/Settings/Accounts.vue');
after(() => server.close());

async function renderAccounts(errors = {}, customersOnly = false) {
  let html;
  await createInertiaApp({
    page: {
      component: customersOnly ? 'Admin/Dashboard' : 'Admin/Settings/Accounts',
      url: customersOnly ? '/admin' : '/admin/settings/accounts',
      version: null,
      props: {
        auth: { user: { id: 1, name: '管理者', role: 'admin', email_verified_at: '2026-11-24' } },
        flash: { status: null },
        cart: { count: 0 },
        errors,
        adminSettingsUrl: '/admin/settings',
        systemName: 'EC02',
        counts: { all: 2, customers: 1, admins: 1, staff: 0 },
        ranks: [{ id: 1, name: '通常会員' }],
        filters: { role: 'all' },
        adminRoles: [],
        users: {
          data: [
            { id: 2, role_label: 'お客様', customer_rank_id: 1, name: '削除対象', name_kana: 'サクジョ タイショウ', email: 'customer@example.test', role: 'customer', email_verified_at: '2026-11-24', admin_password_reset_sent_at: '2026-11-25T01:00:00Z', is_current_user: false, password_reset_url: '/admin/users/2/password-reset', edit_url: '/admin/users/2/edit?role=customer' },
            ...(!customersOnly ? [{ id: 1, role_label: '管理者', name: '管理者', name_kana: 'カンリシャ', email: 'admin@example.test', role: 'admin', email_verified_at: '2026-11-24', admin_password_reset_sent_at: null, is_current_user: true, password_reset_url: '/admin/users/1/password-reset', edit_url: '/admin/users/1/edit' }] : []),
          ],
          total: customersOnly ? 1 : 2,
          current_page: 1,
          last_page: 1,
          prev_page_url: null,
          next_page_url: null,
        },
      },
    },
    render: () => '',
    resolve: () => customersOnly ? Dashboard : Accounts,
    setup: async ({ App, props, plugin }) => {
      const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
      html = await renderToString(app);

      return app;
    },
  });

  return html;
}

test('settings account list offers deletion only for another account', async () => {
  const html = await renderAccounts();
  assert.ok(html.includes('アカウントの確認・作成・編集・パスワード再設定・削除ができます。'));
  assert.ok(html.includes('aria-label="削除対象へパスワード再設定メールを送信"'));
  assert.ok(html.includes('サクジョ タイショウ'));
  assert.ok(html.includes('aria-label="管理者へパスワード再設定メールを送信"'));
  assert.equal((html.match(/>再設定メール送信<\/button>/g) ?? []).length, 2);
  assert.equal((html.match(/最終送信：/g) ?? []).length, 2);
  assert.ok(html.includes('最終送信：なし'));
  assert.ok(html.includes('grid grid-cols-[3rem_9rem_5rem] items-center'));
  assert.ok(html.includes('aria-label="削除対象を削除"'));
  assert.equal((html.match(/>削除<\/button>/g) ?? []).length, 1);
  assert.ok(html.includes('ログイン中'));
  assert.match(html, /<th[^>]*>会員ランク<\/th>/);
  assert.match(html, />通常会員<\/span>/);
  assert.doesNotMatch(html, /aria-label="削除対象のランク"/);
  assert.doesNotMatch(html, /aria-label="管理者のランク"/);
  assert.ok(html.includes('削除したアカウントはログインできなくなり、一覧から非表示になります。注文・入庫・操作履歴は保持されます。'));
});

test('settings account list displays account deletion errors', async () => {
  const message = '注文や操作履歴などが紐づいているため、このアカウントは削除できません。';
  const html = await renderAccounts({ user: message });
  assert.ok(html.includes('role="alert"'));
  assert.ok(html.includes(message));
});

test('settings account list links every account, including the signed-in one, to its edit page', async () => {
  const html = await renderAccounts();
  assert.match(html, /aria-label="削除対象を編集" href="\/admin\/users\/2\/edit\?role=customer">編集<\/a>/);
  assert.match(html, /aria-label="管理者を編集" href="\/admin\/users\/1\/edit">編集<\/a>/);
});

test('customer management keeps rank editing and does not offer a role filter', async () => {
  const html = await renderAccounts({}, true);
  assert.ok(html.includes('顧客一覧'));
  assert.match(html, /<select[^>]+aria-label="削除対象のランク"[^>]*value="1"[^>]*>[\s\S]*?<option value="1">通常会員<\/option>/);
  assert.doesNotMatch(html, /id="account-role"|aria-label="管理者を編集"/);
});
