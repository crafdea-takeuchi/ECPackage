<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import CategoryPicker from '../../Components/CategoryPicker.vue';
const props = defineProps({ entries: Object, categories: Array, q: String, periods: Object });
const query = ref(props.q);
const current = ref(null);
const form = useForm({ display_name: '', display_order: '', is_visible: false, category_ids: [], lock_version: 0, confirm_switch: false, ...Object.fromEntries(Object.keys(props.periods).map(k => [k, ''])) });
const name = row => row.product?.name ?? row.sale_group?.name;
function toggleEditor(row) {
  if (current.value?.id === row.id) {
    current.value = null;
    return;
  }

  current.value = row;
  form.clearErrors();
  for (const key of Object.keys(form.data())) form[key] = row[key] ?? '';
  form.category_ids = row.categories.map(c => c.id);
  form.confirm_switch = false;
}
function save() {
  if (form.is_visible && (current.value.sale_starts_at || current.value.sale_ends_at)
    && !confirm('これまでの販売期間を解除し、公開期間中に購入できるようにします。保存しますか？')) return;
  if (current.value.is_visible && !form.is_visible && !confirm(name(current.value) + 'をお客様の一覧から非公開にします。よろしいですか？')) return;
  if (current.value.sale_group?.legacy_live && !form.is_visible && form.confirm_switch && !confirm('旧掲載を終了し、非公開のまま新しい掲載管理に切り替えます。よろしいですか？')) return;
  if (current.value.sale_group?.legacy_live && form.is_visible) {
    form.confirm_switch = confirm('旧掲載を終了し、現在の構成と掲載期間で販売します。旧商品の個別期間・非公開設定は引き継がれません。所属商品と期間をすべて確認しましたか？');
    if (!form.confirm_switch) return;
  }
  form.put('/admin/catalog-entries/' + current.value.id, { preserveScroll: true, onSuccess: () => current.value = null });
}
</script>
<template>
  <AdminLayout>
    <Head title="掲載管理" />
    <header class="mb-7">
      <p class="text-xs font-bold tracking-widest text-emerald-700">ショップの商品一覧</p>
      <h1 class="mt-3 text-3xl font-bold">掲載管理</h1>
      <p class="mt-3 text-sm text-slate-500">各商品の公開状態や表示順は「編集」から設定できます。</p>
    </header>
    <form class="mb-5 flex gap-3" @submit.prevent="router.get('/admin/catalog-entries',{ q: query })"><input v-model="query" class="field max-w-md" type="search" aria-label="掲載を検索" placeholder="表示名・商品名・コードで検索" /><button class="btn-primary">検索</button></form>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div class="border-b border-slate-200 px-5 py-4 text-sm font-semibold">
        検索結果 <span class="ml-2 text-slate-500">{{ entries.total }} 件</span>
      </div>
      <div aria-hidden="true" class="hidden items-center gap-3 bg-slate-50 px-5 py-4 text-sm font-semibold text-slate-500 lg:grid lg:grid-cols-[5rem_8rem_minmax(0,1fr)_7rem_8rem]">
        <span>表示順</span>
        <span>種類</span>
        <span>表示名</span>
        <span>公開状態</span>
        <span>操作</span>
      </div>
      <article v-for="row in entries.data" :key="row.id" class="border-t border-slate-100">
        <button type="button" :aria-expanded="current?.id === row.id" @click="toggleEditor(row)" class="group grid w-full grid-cols-[6rem_minmax(0,1fr)] items-center gap-3 break-words px-5 py-4 text-left text-sm hover:bg-slate-50 lg:grid-cols-[5rem_8rem_minmax(0,1fr)_7rem_8rem]">
          <span class="text-slate-500 lg:sr-only">表示順</span>
          <span>{{ row.display_order ?? '順不同' }}</span>
          <span class="text-slate-500 lg:sr-only">種類</span>
          <span>{{ row.product ? '単体商品' : row.sale_group.type === 'set' ? 'セット' : 'バリエーション' }}</span>
          <span class="text-slate-500 lg:sr-only">表示名</span>
          <div class="min-w-0">
            <strong>{{ row.display_name || name(row) }}</strong>
            <small v-if="row.display_name && row.display_name !== name(row)" class="block text-slate-600">登録名：{{ name(row) }}</small>
            <small v-if="row.sale_group?.legacy_live" class="block text-amber-800">旧掲載を使用中</small>
          </div>
          <span class="text-slate-500 lg:sr-only">公開状態</span>
          <span>{{ row.is_visible ? '公開' : '非公開' }}</span>
          <span class="text-slate-500 lg:sr-only">操作</span>
          <span class="inline-flex min-h-9 w-fit items-center justify-center whitespace-nowrap rounded-lg border border-emerald-700 px-3 py-1.5 text-xs font-semibold text-emerald-800 transition-colors"
            :class="current?.id === row.id ? 'bg-emerald-100 group-hover:bg-emerald-200' : 'bg-white group-hover:bg-emerald-50'"
          >{{ current?.id === row.id ? '閉じる' : '編集' }}</span>
        </button>
        <form v-if="current?.id === row.id" class="mx-5 mb-5 space-y-5 rounded-xl bg-slate-50 p-5 text-sm" @submit.prevent="save">
          <p v-for="error in form.errors" :key="error" class="text-red-700" role="alert">{{ error }}</p>
          <div class="grid gap-4 sm:grid-cols-2"><label>表示名<input v-model="form.display_name" class="field" :placeholder="name(row)" /></label><label>表示順<input v-model="form.display_order" type="number" min="1" class="field" /></label></div>
          <label class="flex items-center gap-2 font-semibold"><input v-model="form.is_visible" type="checkbox" class="size-4 accent-emerald-700" />ショップに公開する</label>
          <label v-if="row.sale_group?.legacy_live && !form.is_visible" class="flex items-center gap-2 text-amber-900"><input v-model="form.confirm_switch" type="checkbox" />旧掲載を終了し、非公開で切り替える（単品のみの掲載へ移す場合など）</label>
          <p>公開期間は日本時間で設定します。公開期間中は購入できます。空欄にした側は日時の制限がありません。</p>
          <p v-if="row.sale_starts_at || row.sale_ends_at" class="text-amber-800">保存すると、以前設定した販売期間は解除されます。</p>
          <div class="grid gap-4 sm:grid-cols-2"><label v-for="(label,key) in periods" :key="key">{{ label }}<input v-model="form[key]" type="datetime-local" step="1" class="field" /></label></div>
          <CategoryPicker v-model="form.category_ids" :categories="categories" :retained-ids="row.categories.map(c => c.id)" />
          <button class="btn-primary" :disabled="form.processing">掲載設定を保存</button><button type="button" class="nav-link ml-4" @click="current=null">閉じる</button>
        </form>
      </article>
      <nav aria-label="掲載一覧のページ切り替え" class="flex items-center justify-between border-t border-slate-200 px-5 py-4 text-sm">
        <span>{{ entries.current_page }} / {{ entries.last_page }} ページ</span>
        <div class="flex gap-5">
          <Link v-if="entries.prev_page_url" :href="entries.prev_page_url" class="nav-link">← 前へ</Link>
          <Link v-if="entries.next_page_url" :href="entries.next_page_url" class="nav-link">次へ →</Link>
        </div>
      </nav>
    </section>
  </AdminLayout>
</template>
