<script setup>
import { ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';

defineProps({ users: Object, counts: Object });

const page = usePage();
const deletingId = ref(null);
const resettingId = ref(null);
const dateTime = value => value ? new Intl.DateTimeFormat('ja-JP', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value)) : '';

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
  <div class="flex flex-wrap items-end justify-between gap-5"><div><p class="text-xs font-bold tracking-widest text-emerald-700">ADMINISTRATION</p><h1 class="mt-3 text-3xl font-bold">管理画面</h1><p class="mt-3 text-sm text-slate-500">アカウントの確認・作成・パスワード再設定・削除ができます。</p></div><Link href="/admin/users/create" class="btn-primary">＋ アカウントを作成</Link></div>
  <div v-if="page.props.errors?.user" role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{{ page.props.errors.user }}</div>
  <div class="my-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div v-for="item in [{label:'全アカウント',value:counts.all},{label:'お客様',value:counts.customers},{label:'管理者',value:counts.admins},{label:'追加したロール',value:counts.staff}]" :key="item.label" class="rounded-xl border border-slate-200 bg-white p-6"><p class="text-sm text-slate-500">{{ item.label }}</p><p class="mt-3 text-3xl font-semibold">{{ item.value }}</p></div></div>
  <section class="overflow-hidden rounded-xl border border-slate-200 bg-white"><h2 class="border-b border-slate-200 px-6 py-5 font-semibold">アカウント一覧</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-500"><tr><th class="px-6 py-4">お名前</th><th class="px-6 py-4">メールアドレス</th><th class="px-6 py-4">権限</th><th class="px-6 py-4">メール確認</th><th class="px-6 py-4">操作</th></tr></thead><tbody><tr v-for="user in users.data" :key="user.id" class="border-t border-slate-100"><td class="px-6 py-4"><p>{{ user.name }}</p><p v-if="user.name_kana" class="mt-1 text-xs text-slate-500">{{ user.name_kana }}</p></td><td class="px-6 py-4">{{ user.email }}</td><td class="px-6 py-4"><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs text-emerald-800">{{ user.role_label }}</span></td><td class="px-6 py-4 text-slate-500">{{ user.email_verified_at ? '確認済み' : '未確認' }}</td><td class="px-6 py-4"><div class="grid grid-cols-[9rem_5rem] items-start gap-4"><div class="w-36"><button type="button" class="whitespace-nowrap text-sm font-semibold text-emerald-700 hover:text-emerald-900 disabled:opacity-50" :disabled="resettingId !== null || deletingId !== null" :aria-label="user.name + 'へパスワード再設定メールを送信'" @click="sendPasswordReset(user)">{{ resettingId === user.id ? '送信中…' : '再設定メール送信' }}</button><p class="mt-1 whitespace-nowrap text-[11px] text-slate-500">最終送信：{{ user.admin_password_reset_sent_at ? dateTime(user.admin_password_reset_sent_at) : 'なし' }}</p></div><span v-if="user.is_current_user" class="whitespace-nowrap pt-0.5 text-xs text-slate-500">ログイン中</span><button v-else type="button" class="whitespace-nowrap text-sm font-semibold text-red-700 hover:text-red-900 disabled:opacity-50" :disabled="deletingId !== null || resettingId !== null" :aria-label="user.name + 'を削除'" @click="deleteUser(user)">{{ deletingId === user.id ? '削除中…' : '削除' }}</button></div></td></tr><tr v-if="!users.data.length"><td colspan="5" class="p-8 text-center text-slate-500">アカウントはまだありません。</td></tr></tbody></table></div><nav aria-label="ページ切り替え" class="flex items-center justify-between border-t border-slate-200 px-6 py-4 text-sm"><Link v-if="users.prev_page_url" :href="users.prev_page_url" class="nav-link">← 前へ</Link><span>{{ users.current_page }} / {{ users.last_page }} ページ</span><Link v-if="users.next_page_url" :href="users.next_page_url" class="nav-link">次へ →</Link></nav></section>
  <p class="mt-4 text-xs leading-6 text-slate-500">削除したアカウントはログインできなくなり、一覧から非表示になります。注文・入庫・操作履歴は保持されます。</p>
</AdminLayout></template>
