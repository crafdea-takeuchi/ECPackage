<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useUnsavedChangesGuard } from '../../../../unsavedChanges';
import AdminLayout from '../../../../Layouts/AdminLayout.vue';

const props = defineProps({ role: Object, screens: Array });
const form = useForm({
  name: props.role?.name ?? '',
  screens: [...(props.role?.screens ?? [])],
  lock_version: props.role?.lock_version ?? 0,
});
const groups = computed(() => {
  const grouped = [];
  for (const screen of props.screens) {
    let group = grouped.find(item => item.label === screen.group);
    if (!group) grouped.push(group = { label: screen.group, screens: [] });
    group.screens.push(screen);
  }
  return grouped;
});
const allSelected = computed(() => form.screens.length === props.screens.length);

function toggleAll() {
  form.screens = allSelected.value ? [] : props.screens.map(screen => screen.value);
}
function toggleGroup(group) {
  const values = group.screens.map(screen => screen.value);
  const selected = values.every(value => form.screens.includes(value));
  form.screens = selected ? form.screens.filter(value => !values.includes(value)) : [...new Set([...form.screens, ...values])];
}
function save() {
  if (form.processing) return;
  const options = { preserveScroll: true };
  if (props.role) form.put(`/admin/settings/roles/${props.role.id}`, options);
  else form.post('/admin/settings/roles', options);
}
useUnsavedChangesGuard(() => form.isDirty);
</script>

<template>
  <AdminLayout>
    <Head :title="role ? '権限ロールを編集' : '権限ロールを追加'" />
    <Link href="/admin/settings/roles" class="nav-link text-sm">← 権限設定へ</Link>
    <h1 class="mt-5 text-3xl font-bold">{{ role ? '権限ロールを編集' : '権限ロールを追加' }}</h1>
    <p class="mt-3 text-sm text-slate-600">ロールを割り当てたアカウントは、選択した管理画面だけを利用できます。</p>
    <form class="mt-7 max-w-3xl space-y-6 rounded-xl border border-slate-200 bg-white p-6 sm:p-8" novalidate @submit.prevent="save">
      <div v-if="form.hasErrors" role="alert" class="rounded-lg bg-red-50 p-4 text-sm text-red-700"><p class="font-semibold">入力内容を確認してください。</p><ul class="mt-2 list-inside list-disc"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul></div>
      <div>
        <label for="role-name" class="mb-2 block text-sm font-medium">ロール名 <span class="ml-2 text-xs text-red-600">必須</span></label>
        <input id="role-name" v-model="form.name" type="text" maxlength="50" class="field max-w-md" placeholder="例：出荷担当" :aria-invalid="Boolean(form.errors.name)" />
      </div>
      <fieldset>
        <legend class="sr-only">アクセスできる画面（必須）</legend>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
          <p aria-hidden="true" class="text-sm font-medium">アクセスできる画面 <span class="ml-2 text-xs text-red-600">必須</span></p>
          <button type="button" class="nav-link text-sm" @click="toggleAll">{{ allSelected ? 'すべて解除' : 'すべて選択' }}</button>
        </div>
        <div class="space-y-4">
          <section v-for="group in groups" :key="group.label" class="rounded-lg border border-slate-200 p-4">
            <div class="flex items-center justify-between gap-3">
              <h2 class="text-sm font-semibold text-emerald-950">{{ group.label }}</h2>
              <button type="button" class="text-xs text-slate-500 hover:underline" @click="toggleGroup(group)">まとめて切り替え</button>
            </div>
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
              <label v-for="screen in group.screens" :key="screen.value" class="flex cursor-pointer items-center gap-3 rounded-md px-2 py-1.5 text-sm hover:bg-slate-50">
                <input v-model="form.screens" type="checkbox" :value="screen.value" class="size-4 accent-emerald-700" />
                {{ screen.label }}
              </label>
            </div>
          </section>
        </div>
        <p class="mt-3 text-xs leading-6 text-slate-500">「アカウント」を許可すると、お客様と追加したロールのアカウントを作成できます（管理者アカウントは作成できません）。権限設定は管理者だけが利用できます。</p>
      </fieldset>
      <p v-if="role?.users_count" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">このロールは {{ role.users_count }} 件のアカウントに割り当てられています。保存すると、次の操作からすぐに反映されます。</p>
      <button type="submit" class="btn-primary" :disabled="form.processing">{{ form.processing ? '保存中…' : role ? '変更を保存' : 'ロールを作成' }}</button>
    </form>
  </AdminLayout>
</template>
