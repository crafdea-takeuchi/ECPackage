<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AdminLayout from '../../Layouts/AdminLayout.vue';
const props = defineProps({ settings: Object, ranks: Array });
const settings = useForm({ ...props.settings });
const active = computed(() => props.ranks.filter(rank => rank.status === 'active'));
const query = ref('');
const editor = ref(null);
const filtered = computed(() => props.ranks.filter(r => (r.name + ' ' + r.code).toLowerCase().includes(query.value.trim().toLowerCase())));
const editing = ref(null);
const rank = useForm({ name: '', sort_order: 0, status: 'active' });
function edit(row) {
  editing.value = row?.id ?? null;
  rank.clearErrors();
  if (row) nextTick(() => editor.value?.focus());
  Object.assign(rank, { name: row?.name ?? '', sort_order: row?.sort_order ?? 0, status: row?.status ?? 'active' });
}
function save() {
  rank.post('/admin/member-pricing/ranks' + (editing.value ? '/' + editing.value : ''), { preserveScroll: true, onSuccess: () => { query.value = ''; edit(null); } });
}
function apply() {
  if (settings.member_pricing_enabled && !props.settings.member_pricing_enabled && !confirm('保存済みのランク別価格と期間中のランク限定セールが再び適用されます。有効にしますか？')) return;
  settings.put('/admin/member-pricing');
}
</script>
<template>
  <AdminLayout>
    <Head title="会員ランク・価格設定" />
    <Link href="/admin/settings" class="nav-link">← 各種設定</Link>
    <h1 class="my-6 text-3xl font-bold">会員ランク・価格設定</h1>
    <form class="space-y-4 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="apply">
      <label class="flex items-center gap-3 font-semibold"><input v-model="settings.member_pricing_enabled" type="checkbox" class="size-5 accent-emerald-700" />会員・ランク別価格を使用する</label>
      <p class="text-sm leading-6 text-slate-600">非ログイン時は通常価格、ログイン時は所属ランクの価格を使います。ランク価格が空欄の場合とOFF時は通常価格です。OFFでも価格とランクは保持され、全員向けセールは継続します。初期ランクは新規登録者とランク未設定のお客様に適用します。</p>
      <label class="block max-w-md text-sm">初期ランク<select v-model="settings.default_customer_rank_id" class="field"><option :value="null" disabled>下のフォームでランクを追加してください</option><option v-for="r in active" :key="r.id" :value="r.id">{{ r.name }}（{{ r.code }}）</option></select></label>
      <p v-for="error in settings.errors" :key="error" role="alert" class="text-red-700">{{ error }}</p>
      <button class="btn-primary" :disabled="settings.processing">{{ settings.processing ? '保存中…' : '設定を保存' }}</button>
    </form>
    <section class="mt-6 rounded-xl border border-slate-200 bg-white p-6">
      <h2 class="text-xl font-bold">ランク管理</h2>
      <p class="my-3 text-sm">初期ランクと所属中のお客様がいるランクは無効化できません。<Link href="/admin?role=customer" class="nav-link">アカウントで割り当てを変更</Link></p>
      <input v-if="ranks.length > 8" v-model="query" type="search" aria-label="ランクを絞り込み" class="field mb-3" placeholder="ランク名・コードで絞り込み" />
      <p v-if="query && !filtered.length" class="text-sm">該当するランクはありません。</p>
      <div class="max-h-80 overflow-y-auto">
      <button v-for="row in filtered" :key="row.id" type="button" class="flex w-full flex-wrap justify-between gap-3 border-b border-slate-100 py-4 text-sm hover:bg-slate-50" @click="edit(row)"><span class="min-w-0 break-all text-left">{{ row.sort_order }}　{{ row.name }}（{{ row.code }}）</span><span>{{ row.status === 'active' ? '有効' : '無効' }}　<span class="nav-link">編集</span></span></button>
      </div>
      <form class="mt-6 space-y-4" @submit.prevent="save">
        <h3 class="font-semibold">{{ editing ? 'ランクを編集' : 'ランクを追加' }}</h3>
        <div class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
          <label>名称<input ref="editor" v-model="rank.name" required maxlength="100" class="field" /><span v-if="rank.errors.name" role="alert" class="text-red-700">{{ rank.errors.name }}</span></label>
          <label>表示順<input v-model="rank.sort_order" type="number" required min="0" max="999999" class="field" /><span v-if="rank.errors.sort_order" role="alert" class="text-red-700">{{ rank.errors.sort_order }}</span></label>
          <label>状態<select v-model="rank.status" class="field"><option value="active">有効</option><option value="inactive">無効</option></select><span v-if="rank.errors.status" role="alert" class="text-red-700">{{ rank.errors.status }}</span></label>
        </div>
        <button class="btn-primary" :disabled="rank.processing">{{ rank.processing ? '保存中…' : editing ? '変更を保存' : '追加' }}</button>
        <button v-if="editing" type="button" class="nav-link ml-4" @click="edit(null)">編集をやめる</button>
      </form>
    </section>
  </AdminLayout>
</template>
