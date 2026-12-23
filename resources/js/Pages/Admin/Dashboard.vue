<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';

function assignRank(user, event) {
  const id = Number(event.target.value);
  event.target.value = user.customer_rank_id ?? '';
  if (id && confirm(user.name + 'さんのランクを変更しますか？')) {
    router.put('/admin/member-pricing/users/' + user.id, { customer_rank_id: id }, { preserveScroll: true });
  }
}
const props = defineProps({ ranks: Array, users: Object, counts: Object, filters: Object, adminRoles: Array });

const page = usePage();
const deletingId = ref(null);
const resettingId = ref(null);
// ロールの選択肢は「role:ID」で追加したロールを個別に指定し、送信時に role と admin_role_id に分ける。
const search = reactive({
  q: props.filters?.q ?? '',
  role: props.filters?.admin_role_id ? `role:${props.filters.admin_role_id}` : (props.filters?.role ?? ''),
  verified: props.filters?.verified ?? '',
});
const isFiltered = computed(() => Boolean(props.filters?.q || props.filters?.role || props.filters?.admin_role_id || props.filters?.verified));

function submit() {
  const params = {};
  if (search.q.trim()) params.q = search.q.trim();
  if (search.role.startsWith('role:')) params.admin_role_id = search.role.slice(5);
  else if (search.role) params.role = search.role;
  if (search.verified) params.verified = search.verified;
  router.get('/admin', params, { preserveState: true, preserveScroll: true, replace: true });
}

function reset() {
  Object.assign(search, { q: '', role: '', verified: '' });
  router.get('/admin', {}, { preserveState: true, preserveScroll: true, replace: true });
}

const dateTime =value => value ? new Intl.DateTimeFormat('ja-JP', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value)) : '';

function sendPasswordReset(user) {
  if (!window.confirm(user.name + '（' + user.email + '）へパスワード再設定メールを送信します。よろしいですか？')) return;

  resettingId.value = user.id;
  router.post(user.password_reset_url, {}, {
    preserveScroll: true,
    onFinish: () => { resettingId.value = null; },
  });
}

function deleteUser(user) {
  if (user.is_current_user || !window.confirm(`${user.name}（${user.email}）を削除します。\nこの操作は取り消せません。よろしいですか？`)) return;

  deletingId.value = user.id;
  router.delete(`/admin/users/${user.id}`, {
    preserveScroll: true,
    onFinish: () => { deletingId.value = null; },
  });
}
</script>

<template><Head title="管理画面" /><AdminLayout>
  <div class="flex flex-wrap items-end justify-between gap-5"><div><p class="text-xs font-bold tracking-widest text-emerald-700">ADMINISTRATION</p><h1 class="mt-3 text-3xl font-bold">管理画面</h1><p class="mt-3 text-sm text-slate-500">アカウントの確認・作成・編集・パスワード再設定・削除ができます。</p></div><Link href="/admin/users/create" class="btn-primary">＋ アカウントを作成</Link></div>
  <div v-if="page.props.errors?.user" role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ page.props.errors.user }}</div>
  <div class="my-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div v-for="item in [{label:'全アカウント',value:counts.all},{label:'お客様',value:counts.customers},{label:'管理者',value:counts.admins},{label:'追加したロール',value:counts.staff}]" :key="item.label" class="rounded-xl border border-slate-200 bg-white p-6"><p class="text-sm text-slate-500">{{ item.label }}</p><p class="mt-3 text-3xl font-semibold">{{ item.value }}</p></div></div>
  <form data-testid="account-search" class="mb-6 grid gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="submit">
    <div><label for="account-q" class="mb-2 block text-sm font-medium">お名前・フリガナ・メールアドレス</label><input id="account-q" v-model="search.q" type="search" class="field" maxlength="150" placeholder="キーワードを入力" /></div>
    <div><label for="account-role" class="mb-2 block text-sm font-medium">権限</label><select id="account-role" v-model="search.role" class="field"><option value="">お客様以外</option><option value="all">すべて</option><option value="customer">お客様</option><option value="admin">管理者</option><option value="staff">追加したロールすべて</option><option v-for="adminRole in adminRoles" :key="adminRole.id" :value="`role:${adminRole.id}`">{{ adminRole.name }}</option></select></div>
    <div><label for="account-verified" class="mb-2 block text-sm font-medium">メール確認</label><select id="account-verified" v-model="search.verified" class="field"><option value="">すべて</option><option value="verified">確認済み</option><option value="unverified">未確認</option></select></div>
    <div class="flex items-end gap-3"><button type="submit" class="btn-primary">検索</button><button type="button" class="nav-link px-2 py-3" @click="reset">解除</button></div>
  </form>
  <section class="overflow-hidden rounded-xl border border-slate-200 bg-white"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-6 py-5"><h2 class="font-semibold">アカウント一覧</h2><p class="text-sm text-slate-500">{{ users.total }}件</p></div><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-500"><tr><th class="px-6 py-4">お名前</th><th class="px-6 py-4">メールアドレス</th><th class="px-6 py-4">権限</th>
    <th scope="col" class="whitespace-nowrap px-6 py-4">会員ランク</th>
    <th class="px-6 py-4">メール確認</th><th class="px-6 py-4">操作</th></tr></thead><tbody><tr v-for="user in users.data" :key="user.id" class="border-t border-slate-100"><td class="px-6 py-4"><p v-if="user.name_kana" class="mb-0.5 text-[11px] leading-4 text-slate-500">{{ user.name_kana }}</p><p>{{ user.name }}</p></td><td class="px-6 py-4">{{ user.email }}</td><td class="px-6 py-4"><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs text-emerald-800">{{ user.role_label }}</span></td>
    <td class="px-6 py-4">
      <select v-if="user.role === 'customer' && ranks.length" class="field min-w-32" :aria-label="user.name + 'のランク'" :value="user.customer_rank_id ?? ''" @change="assignRank(user, $event)"><option disabled value="">未設定</option><option v-for="r in ranks" :key="r.id" :value="r.id">{{ r.name }}</option></select>
      <span v-else class="whitespace-nowrap text-slate-500">{{ user.role === 'customer' ? '未設定' : '対象外' }}</span>
    </td>
    <td class="px-6 py-4 text-slate-500">{{ user.email_verified_at ? '確認済み' : '未確認' }}</td><td class="px-6 py-4"><div class="grid grid-cols-[3rem_9rem_5rem] items-center gap-4"><Link :href="user.edit_url" class="whitespace-nowrap text-sm font-semibold text-emerald-700 hover:text-emerald-900" :aria-label="user.name + 'を編集'">編集</Link><div class="w-36"><button type="button" class="whitespace-nowrap text-sm font-semibold text-emerald-700 hover:text-emerald-900 disabled:opacity-50" :disabled="resettingId !== null || deletingId !== null" :aria-label="user.name + 'へパスワード再設定メールを送信'" @click="sendPasswordReset(user)">{{ resettingId === user.id ? '送信中…' : '再設定メール送信' }}</button><p class="mt-1 whitespace-nowrap text-[11px] text-slate-500">最終送信：{{ user.admin_password_reset_sent_at ? dateTime(user.admin_password_reset_sent_at) : 'なし' }}</p></div><span v-if="user.is_current_user" class="whitespace-nowrap text-xs text-slate-500">ログイン中</span><button v-else type="button" class="whitespace-nowrap text-sm font-semibold text-red-700 hover:text-red-900 disabled:opacity-50" :disabled="deletingId !== null || resettingId !== null" :aria-label="user.name + 'を削除'" @click="deleteUser(user)">{{ deletingId === user.id ? '削除中…' : '削除' }}</button></div></td></tr><tr v-if="!users.data.length"><td colspan="6" class="p-8 text-center text-slate-500">{{ isFiltered ? '条件に一致するアカウントはありません。' : '表示できるアカウントはありません。お客様は権限で「お客様」または「すべて」を選ぶと表示されます。' }}</td></tr></tbody></table></div><nav aria-label="ページ切り替え" class="flex items-center justify-between border-t border-slate-200 px-6 py-4 text-sm"><Link v-if="users.prev_page_url" :href="users.prev_page_url" class="nav-link">← 前へ</Link><span>{{ users.current_page }} / {{ users.last_page }} ページ</span><Link v-if="users.next_page_url" :href="users.next_page_url" class="nav-link">次へ →</Link></nav></section>
  <p class="mt-4 text-xs leading-6 text-slate-500">削除したアカウントはログインできなくなり、一覧から非表示になります。注文・入庫・操作履歴は保持されます。</p>
</AdminLayout></template>
