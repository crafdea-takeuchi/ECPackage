<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';

defineProps({ roles: Array, screenCount: Number });
const page = usePage();

function remove(role) {
  if (!window.confirm(`ロール「${role.name}」を削除します。よろしいですか？`)) return;
  router.delete(`/admin/settings/roles/${role.id}`, { preserveScroll: true });
}
</script>

<template>
  <AdminLayout>
    <Head title="権限設定" />
    <Link href="/admin/settings" class="nav-link text-sm">← 各種設定へ</Link>
    <div class="mt-5 flex flex-wrap items-end justify-between gap-4">
      <div><h1 class="text-3xl font-bold">権限設定</h1><p class="mt-3 text-sm text-slate-600">ロールごとに、利用できる管理画面を設定します。作成したロールは、アカウント作成時に割り当てられます。</p></div>
      <Link href="/admin/settings/roles/create" class="btn-primary">＋ ロールを追加</Link>
    </div>
    <p v-if="page.props.errors?.role" role="alert" class="mt-6 rounded-lg bg-red-50 p-4 text-sm text-red-700">{{ page.props.errors.role }}</p>
    <section class="mt-7 overflow-hidden rounded-xl border border-slate-200 bg-white">
      <h2 class="border-b border-slate-200 px-6 py-5 font-semibold">ロール一覧</h2>
      <div class="overflow-x-auto"><table class="w-full text-left text-sm">
        <thead class="bg-slate-50 text-slate-500"><tr><th class="px-6 py-4 whitespace-nowrap">ロール名</th><th class="px-6 py-4">アクセスできる画面</th><th class="px-6 py-4 whitespace-nowrap">アカウント数</th><th class="px-6 py-4"><span class="sr-only">操作</span></th></tr></thead>
        <tbody>
          <tr class="border-t border-slate-100 bg-slate-50/50">
            <td class="px-6 py-4 font-semibold whitespace-nowrap">管理者 <span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-normal text-slate-500">標準</span></td>
            <td class="px-6 py-4 text-slate-600">すべての管理画面と権限設定</td>
            <td class="px-6 py-4 text-slate-400">—</td>
            <td class="px-6 py-4 text-xs text-slate-400 whitespace-nowrap">変更できません</td>
          </tr>
          <tr class="border-t border-slate-100 bg-slate-50/50">
            <td class="px-6 py-4 font-semibold whitespace-nowrap">お客様 <span class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-normal text-slate-500">標準</span></td>
            <td class="px-6 py-4 text-slate-600">管理画面は利用できません（お買い物・注文履歴のみ）</td>
            <td class="px-6 py-4 text-slate-400">—</td>
            <td class="px-6 py-4 text-xs text-slate-400 whitespace-nowrap">変更できません</td>
          </tr>
          <tr v-for="role in roles" :key="role.id" class="border-t border-slate-100 hover:bg-slate-50">
            <td class="px-6 py-4 whitespace-nowrap"><Link :href="`/admin/settings/roles/${role.id}/edit`" class="font-semibold text-emerald-900">{{ role.name }}</Link></td>
            <td class="px-6 py-4">
              <p v-if="role.screens.length === screenCount" class="text-slate-600">すべての管理画面（権限設定を除く）</p>
              <ul v-else class="flex flex-wrap gap-1.5"><li v-for="screen in role.screens" :key="screen" class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs text-emerald-800">{{ screen }}</li></ul>
            </td>
            <td class="px-6 py-4 tabular-nums whitespace-nowrap">{{ role.users_count }} 件</td>
            <td class="px-6 py-4 whitespace-nowrap">
              <Link :href="`/admin/settings/roles/${role.id}/edit`" class="nav-link" :aria-label="`${role.name}を編集`">編集</Link>
              <button v-if="role.users_count === 0" type="button" class="ml-4 text-sm text-red-700 hover:underline" :aria-label="`${role.name}を削除`" @click="remove(role)">削除</button>
            </td>
          </tr>
          <tr v-if="!roles.length"><td colspan="4" class="px-6 py-10 text-center text-sm text-slate-500">追加したロールはまだありません。「＋ ロールを追加」から作成できます。</td></tr>
        </tbody>
      </table></div>
      <p class="border-t border-slate-200 p-5 text-xs leading-6 text-slate-500">権限設定の画面と管理者アカウントの作成は、管理者だけが利用できます。アカウントを割り当てているロールは削除できません。</p>
    </section>
  </AdminLayout>
</template>
