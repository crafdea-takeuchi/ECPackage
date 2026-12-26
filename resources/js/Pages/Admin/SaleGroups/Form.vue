<script setup>
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import CatalogDeletePanel from '../../../Components/CatalogDeletePanel.vue';
import ProductImageEditor from '../../../Components/ProductImageEditor.vue';
import PriceEditor from '../../../Components/PriceEditor.vue';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
import { individualPriceTotal } from './individualPriceTotal';

const props = defineProps({ group: Object, deleteBlockedReasons: Array, products: Object, selectedProducts: Array, taxRates: Array, pricing: Object });
const original = props.group;
const pageProps = usePage();
const inputNumber = value => value == null ? '' : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
const form = useForm({
  name: original?.name ?? '', type: original?.type ?? 'set', code: original?.code ?? '',
  description: original?.description ?? '', status: original?.status ?? 'active', lock_version: original?.lock_version ?? 0,
  regular_price: inputNumber(original?.regular_price), tax_rate_id: original?.tax_rate_id ?? '', shortage_policy: original?.shortage_policy ?? 'reject',
  attributes: (original?.attributes ?? []).map(a => ({ id: a.id, name: a.name, options: [...a.options] })),
  items: (original?.items ?? []).map(i => ({ product_id: i.product_id, quantity: inputNumber(i.quantity), selections: [...(i.selections ?? [])] })),
  pricing: props.pricing?.values,
  images: (original?.images ?? []).map(image => ({ ...image, file: null })),
});
const isSet = computed(() => form.type === 'set');
const search = ref('');
const page = ref(props.products);
const selected = new Map(props.selectedProducts.map(p => [p.id, p]));
const candidates = computed(() => page.value.data.filter(p => !form.items.some(i => i.product_id === p.id)));
const productFor = row => selected.get(row.product_id);
const referencePrice = computed(() => isSet.value ? individualPriceTotal(form.items, productFor) : null);
const loading = ref(false);
const failed = ref(false);
let timer;
let controller;
function loadPage(number, delay = 0) {
  clearTimeout(timer);
  controller?.abort();
  controller = new AbortController();
  const { signal } = controller;
  loading.value = true;
  failed.value = false;
  timer = setTimeout(async () => {
    try {
      const params = new URLSearchParams({ q: search.value, page: number });
      const response = await fetch('/admin/sale-groups/candidates?' + params, { signal, headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error();
      const result = await response.json();
      if (!signal.aborted) page.value = result;
    } catch {
      if (!signal.aborted) failed.value = true;
    } finally {
      if (!signal.aborted) loading.value = false;
    }
  }, delay);
}
watch(search, () => loadPage(1, 300));
onBeforeUnmount(() => {
  clearTimeout(timer);
  controller?.abort();
});
const names = rows => rows.map(row => productFor(row)?.name ?? '#' + row.product_id).join('、');
const incomplete = computed(() => !form.attributes.length || form.items.some(i => form.attributes.some((a, j) => !a.options.includes(i.selections[j]))));
function add(id) {
  const product = candidates.value.find(p => p.id === Number(id));
  if (!product) return;
  selected.set(product.id, product);
  form.items.push({ product_id: Number(id), quantity: '1', selections: form.attributes.map(() => null) });
}
function moveItem(index, direction) {
  const target = index + direction;
  if (target < 0 || target >= form.items.length) return;

  const [item] = form.items.splice(index, 1);
  form.items.splice(target, 0, item);
}
function removeAttribute(j) {
  if (!confirm('「' + form.attributes[j].name + '」を削除します。対象商品 ' + names(form.items))) return;
  const remaining = form.items.map(i => i.selections.filter((_, index) => index !== j));
  const complete = remaining.filter(row => row.every(v => v != null && v !== '')).map(row => JSON.stringify(row));
  if (new Set(complete).size !== complete.length) return alert('削除すると同じ組み合わせになる商品があります。');
  form.attributes.splice(j,1);
  form.items.forEach(i => i.selections.splice(j,1));
}
function removeOption(j,k) {
  const a = form.attributes[j];
  const used = form.items.filter(row => row.selections[j] === a.options[k]);
  if (used.length) return alert('使用中の候補です。先に割り当てを変更してください。対象商品 ' + names(used));
  a.options.splice(k,1);
}
function submit() {
  const attributes = isSet.value ? [] : form.attributes;
  const changed = original && JSON.stringify(attributes) !== JSON.stringify(original.attributes ?? []);
  const stop = original?.status === 'active' && form.status === 'inactive';
  if ((stop || changed) && !confirm((stop ? 'この販売形態の掲載を非公開にします。' : '選択項目・候補の変更を反映します。') + '対象 ' + form.items.length + '件　' + names(form.items) + '。保存しますか？')) return;
  form.transform(({ images, ...data }) => {
    const payload = { ...data, attributes, confirm_impact: Boolean(stop || changed),
      items: data.items.map(i => ({ ...i, quantity: isSet.value ? i.quantity : 1, selections: isSet.value ? [] : i.selections })),
      regular_price: isSet.value ? data.regular_price : null, tax_rate_id: isSet.value ? data.tax_rate_id : null,
      pricing: isSet.value ? data.pricing : undefined };
    return { payload: JSON.stringify(payload), images_present: true, images: images.map(row => ({ id: row.id ?? null, file: row.file, alt_text: row.alt_text ?? '' })), ...(original ? { _method: 'put' } : {}) };
  }).post('/admin/sale-groups' + (original ? '/' + original.id : ''), { preserveState: 'errors' });
}
</script>

<template>
  <AdminLayout inline-flash>
    <Head :title="original ? '販売形態を編集' : '販売形態を登録'" />
    <Link class="nav-link text-sm" href="/admin/sale-groups">← 販売形態一覧へ</Link>
    <div class="mt-5 mb-7">
      <p class="text-xs font-bold tracking-widest text-emerald-700">セット・バリエーションの詳細</p>
      <h1 class="mt-3 text-3xl font-bold">{{ original ? '販売形態を編集' : '販売形態を登録' }}</h1>
      <p class="mt-3 text-sm text-slate-500">登録済みの単体商品を組み合わせます。公開日時と分類は掲載管理で設定します。</p>
    </div>
    <p v-if="original?.legacy_live" class="mb-6 rounded-lg bg-amber-50 p-4 text-sm">移行前の掲載を使用中です。価格・構成・画像を確認してから掲載管理で切り替えてください。代表画像が空欄のときは旧画像を引き継ぎます。</p>
    <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
      <form class="contents" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6">
          <section class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="mb-6 font-semibold">基本情報</h2>
            <div v-if="form.hasErrors" class="mb-6 rounded-lg bg-red-50 p-4 text-sm text-red-700" role="alert"><p class="font-semibold">入力内容を確認してください。</p><ul class="mt-2 list-inside list-disc"><li v-for="(error,key) in form.errors" :key="key">{{ error }}</li></ul></div>
            <div class="space-y-6">
              <div class="grid gap-6 sm:grid-cols-2">
                <div><label for="sale-type" class="mb-2 block text-sm font-medium">種類 <span class="text-xs text-red-600">必須</span></label><select id="sale-type" v-model="form.type" :disabled="!!original" class="field"><option value="set">セット</option><option value="variation">バリエーション</option></select></div>
                <div><label for="sale-code" class="mb-2 block text-sm font-medium">コード <span class="text-xs text-slate-500">任意</span></label><input id="sale-code" v-model="form.code" class="field" maxlength="50" :placeholder="isSet ? (original?.code ? '空欄なら現在のコードを使用' : '空欄なら自動採番') : ''" /><p v-if="form.errors.code" class="mt-2 text-sm text-red-700">{{ form.errors.code }}</p></div>
              </div>
              <div><label for="sale-name" class="mb-2 block text-sm font-medium">名前 <span class="text-xs text-red-600">必須</span></label><input id="sale-name" v-model="form.name" required class="field" maxlength="200" /><p v-if="form.errors.name" class="mt-2 text-sm text-red-700">{{ form.errors.name }}</p></div>
              <div><label for="sale-description" class="mb-2 block text-sm font-medium">説明 <span class="text-xs text-slate-500">任意</span></label><textarea id="sale-description" v-model="form.description" class="field min-h-36 resize-y" maxlength="5000"></textarea><p v-if="form.errors.description" class="mt-2 text-sm text-red-700">{{ form.errors.description }}</p></div>
            </div>
          </section>
          <section v-if="!isSet" class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="font-semibold">選択項目・候補</h2><button type="button" class="nav-link" @click="form.attributes.push({ name: '', options: [''] }); form.items.forEach(i => i.selections.push(null))">＋ 項目を追加</button></div>
            <p class="text-sm text-slate-600">単体商品の価格を使います。全商品に候補が割り当てられるまでは、商品名で選択できます。</p>
            <div v-for="(a,j) in form.attributes" :key="j" class="space-y-3 rounded-xl bg-slate-50 p-4">
              <div class="flex flex-wrap items-center gap-3"><input v-model.trim="a.name" class="field max-w-sm" required maxlength="80" aria-label="項目名" placeholder="例　味、サイズ" /><button type="button" class="text-sm text-red-700" @click="removeAttribute(j)">項目を削除</button></div>
              <div class="flex flex-wrap items-center gap-3">
                <div v-for="(value,k) in a.options" :key="k" class="flex items-center gap-2"><input v-model.trim="a.options[k]" :readonly="!!value && form.items.some(i => i.selections[j] === value)" class="field max-w-40 read-only:bg-slate-100" maxlength="100" aria-label="候補" required placeholder="候補名" /><button type="button" aria-label="候補を削除" @click="removeOption(j,k)">×</button></div>
                <button type="button" class="nav-link text-sm" @click="a.options.push('')">＋ 候補</button>
              </div>
            </div>
          </section>
          <section class="@container space-y-4 rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="font-semibold">所属商品　{{ form.items.length }} 件</h2>
            <p v-if="!isSet" class="text-sm text-emerald-800">{{ incomplete ? '商品名で選択' : '項目別に選択' }} ・ 2商品以上必要です。</p>
            <div class="grid gap-3 sm:grid-cols-2"><input v-model="search" maxlength="200" type="search" class="field" placeholder="商品名・SKUで絞り込み" aria-label="商品検索" /><select :disabled="loading || failed || !candidates.length" class="field" aria-label="商品を追加" @change="add($event.target.value); $event.target.value = ''"><option value="">＋ 単体商品を選択</option><option v-for="p in candidates" :key="p.id" :value="p.id">{{ p.name }}（{{ p.sku }}）</option></select></div>
            <div class="flex flex-wrap items-center gap-4 text-sm" aria-live="polite">
              <span v-if="loading">検索中…</span>
              <template v-else-if="failed">検索に失敗しました。<button type="button" class="nav-link" @click="loadPage(1)">再試行</button></template>
              <template v-else>
                <button type="button" class="nav-link disabled:opacity-40" :disabled="page.current_page <= 1" @click="loadPage(page.current_page - 1)">前へ</button>
                {{ page.current_page }} / {{ page.last_page }} ページ（全 {{ page.total }} 件）
                <button type="button" class="nav-link disabled:opacity-40" :disabled="page.current_page >= page.last_page" @click="loadPage(page.current_page + 1)">次へ</button>
                <span v-if="!candidates.length">{{ page.total ? 'このページの商品はすべて選択済みです' : '該当商品がありません' }}</span>
              </template>
            </div>
            <div v-for="(row, index) in form.items" :key="row.product_id"
              class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-x-4 gap-y-3 border-t border-slate-100 pt-4 text-sm"
              :class="isSet ? '@min-[30rem]:grid-cols-[minmax(0,1fr)_8rem_auto]' : '@min-[30rem]:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]'"
            >
              <div class="col-span-2 min-w-0 self-center @min-[30rem]:col-span-1">
                <p class="font-semibold break-words">{{ productFor(row)?.name ?? '要確認 #' + row.product_id }}</p>
                <p v-if="productFor(row)?.sku" class="mt-1 text-xs break-words text-slate-500">{{ productFor(row).sku }}</p>
              </div>
              <label v-if="isSet" class="min-w-0 max-w-32">
                数量（{{ productFor(row)?.unit?.name }}）
                <input v-model="row.quantity" class="field" inputmode="decimal" required />
              </label>
              <div v-else class="grid min-w-0 gap-2">
                <label v-for="(attribute, attributeIndex) in form.attributes" :key="attributeIndex" class="min-w-0 break-words">
                  {{ attribute.name }}
                  <select v-model="row.selections[attributeIndex]" class="field">
                    <option :value="null">未割り当て</option>
                    <option v-for="value in attribute.options" :key="value" :value="value">{{ value }}</option>
                  </select>
                </label>
              </div>
              <div class="col-start-2 flex flex-wrap items-center justify-end gap-x-3 gap-y-1 py-2 @min-[30rem]:col-start-3">
                <button type="button" class="nav-link whitespace-nowrap disabled:opacity-40" :disabled="index === 0" @click="moveItem(index, -1)">↑ 上へ</button>
                <button type="button" class="nav-link whitespace-nowrap disabled:opacity-40" :disabled="index === form.items.length - 1" @click="moveItem(index, 1)">↓ 下へ</button>
                <button type="button" class="whitespace-nowrap text-red-700" @click="form.items.splice(index, 1)">外す</button>
              </div>
            </div>
          </section>
          <section v-if="isSet" class="space-y-6 rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
            <h2 class="font-semibold">価格・販売設定</h2>
            <div class="grid gap-4 text-sm sm:grid-cols-2">
              <div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                  <label for="sale-regular-price">通常価格（税抜・円）</label>
                  <span aria-live="polite" class="text-xs text-slate-600 tabular-nums" title="単品で購入した場合の合計">参考価格 {{ referencePrice === null ? '—' : referencePrice + '円' }}</span>
                </div>
                <input id="sale-regular-price" v-model="form.regular_price" class="field" inputmode="numeric" required />
                <span v-if="form.errors.regular_price" role="alert" class="block text-red-700">{{ form.errors.regular_price }}</span>
              </div>
              <label>税率<select v-model="form.tax_rate_id" class="field"><option value="">非課税</option><option v-for="rate in taxRates" :key="rate.id" :value="rate.id">{{ rate.name }}（{{ Number(rate.rate) }}%）</option></select></label>
              <label>在庫不足時<select v-model="form.shortage_policy" class="field"><option value="reject">注文不可</option><option value="backorder">取り寄せ</option></select></label>
            </div>
            <PriceEditor v-model="form.pricing" :errors="form.errors" :ranks="pricing.ranks" :regular="form.regular_price" />
          </section>
        </div>
        <aside class="self-stretch">
          <div class="space-y-5 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto">
            <section class="rounded-xl border border-slate-200 bg-white p-6">
              <h2 class="font-semibold">登録設定</h2>
              <p class="mt-4 text-sm">種類：<strong>{{ isSet ? 'セット' : 'バリエーション' }}</strong></p>
              <label for="sale-status" class="mt-6 mb-2 block text-sm font-medium">販売状態</label>
              <select id="sale-status" v-model="form.status" class="field"><option value="active">有効</option><option value="inactive">販売停止</option></select>
              <p class="mt-3 text-xs leading-6 text-slate-500">販売停止にすると掲載は非公開になります。公開設定・公開日時・分類は掲載管理で確認・変更できます。</p>
            </section>
            <section class="rounded-xl border border-emerald-100 bg-emerald-50 p-5 text-sm leading-7 text-emerald-900">
              <p class="font-semibold">登録前の確認</p>
              <p>セットは所属商品と通常価格、バリエーションは2商品以上を確認してください。</p>
            </section>
            <div class="space-y-3">
              <button type="submit" class="btn-primary w-full" :disabled="form.processing">{{ form.processing ? '保存中…' : original ? '変更を保存' : '販売形態を登録' }}</button>
              <div v-if="pageProps.props.flash?.status" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ pageProps.props.flash.status }}</div>
              <p v-if="form.hasErrors" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">保存できませんでした。入力内容を確認してください。</p>
            </div>
          </div>
        </aside>
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-6 sm:p-8 [&>fieldset]:mt-0 [&>fieldset]:border-t-0 [&>fieldset]:pt-0">
          <ProductImageEditor v-model="form.images" :max-images="1" title="代表画像" :disabled="form.processing" />
          <p class="mt-3 text-xs text-slate-500">画像は販売形態を保存したときに反映されます。</p>
        </section>
        <CatalogDeletePanel
          v-if="original && pageProps.props.auth?.user?.role === 'admin'"
          :url="'/admin/sale-groups/' + original.id"
          :name="original.name"
          kind="販売形態"
          :lock-version="original.lock_version"
          :blocked-reasons="deleteBlockedReasons"
          :disabled="form.processing"
        />
      </form>
    </div>
  </AdminLayout>
</template>
