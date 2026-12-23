<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useUnsavedChangesGuard } from '../../../unsavedChanges';
import CatalogDeletePanel from '../../../Components/CatalogDeletePanel.vue';
import ProductImageEditor from '../../../Components/ProductImageEditor.vue';
import PriceEditor from '../../../Components/PriceEditor.vue';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
const props = defineProps({ impact: Object, deleteBlockedReasons: Array, pricing: Object, product: Object, imagesUrl: String, selectedGroupId: [String, Number], returnGroup: Object, saveUrl: String, scheduleValues: Object, units: Array, categories: Array, groups: Array, componentProducts: Array, taxRates: Array });
const page = usePage();
const confirmed = computed(() => props.product?.registration_status === 'confirmed');
const inputPrice = value => value == null ? '' : String(value).replace(/\.0+$/, '');
const initialValues = Object.fromEntries((props.product?.attribute_values ?? []).map(value => [value.product_attribute_definition_id, value.value]));
const images = ref((props.product?.images ?? []).map(image => ({ ...image })));
const initialGroup = props.groups.find(group => group.id === Number(props.product?.product_group_id ?? props.selectedGroupId));
const form = useForm({ pricing: props.pricing.values, ...props.scheduleValues, from_product_group_id: props.returnGroup?.id ?? null, images_present: true, kind: props.product?.kind ?? 'single', name: props.product?.name ?? '', description: props.product?.description ?? '', display_order: props.product?.display_order ?? '', group_display_order: initialGroup?.display_order ?? '', group_lock_version: initialGroup?.lock_version ?? null, sku: props.product?.sku ?? '', product_group_id: props.product?.product_group_id ?? props.selectedGroupId ?? '', unit_id: props.product?.unit_id ?? props.units.find(unit => unit.code === 'piece')?.id ?? props.units[0]?.id ?? '', default_sale_price: inputPrice(props.product?.default_sale_price), tax_rate_id: props.product?.tax_rate_id ?? props.taxRates.find(taxRate => taxRate.code === 'reduced')?.id ?? '', registration_status: props.product?.registration_status ?? 'provisional', publication_status: props.product?.publication_status ?? 'private', shortage_policy: props.product?.shortage_policy ?? 'reject', lock_version: props.product?.lock_version ?? 0, category_ids: props.product?.categories?.map(category => category.id) ?? [], attribute_values: initialValues, bundle_components: props.product?.bundle_components?.map(component => ({ component_product_id: component.component_product_id, quantity: component.quantity })) ?? [] });
const selectedGroup = computed(() => props.groups.find(group => group.id === Number(form.product_group_id)));
function stop() {
  const changes = props.impact.changes;
  if (confirm(props.product.name + 'を販売停止し、単品掲載を非公開にします。影響する販売形態 ' + changes.length + '件\n' + changes.join('\n') + '\n販売停止を実行しますか？')) {
    router.post('/admin/products/' + props.product.id + '/stop', { version: props.impact.version });
  }
}
function save(status) {
  form.registration_status = status;
  if (status === 'provisional') form.publication_status = 'private';
  form.transform(data => ({
    ...data,
    ...(selectedGroup.value ? { display_order: null } : {}),
    ...(props.product ? { _method: 'put' } : {}),
  }));
  const options = { preserveScroll: true, onSuccess: () => {
    if (!props.product) return;
    form.lock_version = props.product.lock_version;
    form.sku = props.product.sku;
    form.group_display_order = selectedGroup.value?.display_order ?? '';
    form.group_lock_version = selectedGroup.value?.lock_version ?? null;
    Object.assign(form, props.scheduleValues);
    form.pricing = props.pricing.values;
    form.defaults();
  } };
  form.post(props.saveUrl, options);
}
useUnsavedChangesGuard(() => form.isDirty);
</script>
<template>
  <AdminLayout inline-flash>
    <Head :title="product ? '単体商品を編集' : '単体商品を登録'" />
    <Link href="/admin/products" class="nav-link text-sm">← 単体商品一覧へ</Link>
    <div class="mt-5 mb-7"><p class="text-xs font-bold tracking-widest text-emerald-700">単体商品の詳細</p><h1 class="mt-3 text-3xl font-bold">{{ product ? '単体商品を編集' : '単体商品を登録' }}</h1><p class="mt-3 text-sm text-slate-500">単体商品の価格と在庫単位を登録します。セットと選択項目は販売形態管理で設定します。</p></div>
    <Link v-if="returnGroup" :href="returnGroup.url" class="nav-link mb-5 inline-block">← {{ returnGroup.name }}の単体商品一覧へ戻る</Link>
    <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
    <form data-testid="product-form" class="contents" novalidate @submit.prevent="save(confirmed ? 'confirmed' : 'provisional')">
      <section class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8">
        <h2 class="mb-6 font-semibold">基本情報</h2>
        <div v-if="form.hasErrors" role="alert" class="mb-6 rounded-lg bg-red-50 p-4 text-sm text-red-700"><p class="font-semibold">入力内容を確認してください。</p><ul class="mt-2 list-inside list-disc"><li v-for="(error, key) in form.errors" :key="key">{{ error }}</li></ul></div>
        <div class="space-y-6">

          <div><label for="name" class="mb-2 block text-sm font-medium">単体商品名 <span class="ml-2 text-xs text-red-600">必須</span></label><input id="name" v-model="form.name" class="field" maxlength="200" placeholder="単体商品名を入力" /><p v-if="form.errors.name" class="mt-2 text-sm text-red-600">{{ form.errors.name }}</p></div>
          <div><label for="description" class="mb-2 block text-sm font-medium">商品説明 <span class="ml-2 text-xs font-normal text-slate-500">任意</span></label><textarea id="description" v-model="form.description" class="field min-h-36 resize-y" maxlength="5000" placeholder="商品の特徴や使い方などを入力"></textarea><div class="mt-2 flex justify-between gap-3 text-xs text-slate-500"><span>商品詳細画面に改行を保ったまま表示します。</span><span>{{ form.description.length }} / 5000</span></div><p v-if="form.errors.description" class="mt-2 text-sm text-red-600">{{ form.errors.description }}</p></div>
          <div><label for="sku" class="mb-2 block text-sm font-medium">商品コード</label><input id="sku" v-model="form.sku" class="field" maxlength="50" placeholder="空欄の場合は自動採番" /><p class="mt-2 text-xs text-slate-500">半角英数字・ハイフン・アンダースコアが使えます。</p></div>
          <div class="grid gap-6 sm:grid-cols-2"><div><label for="unit" class="mb-2 block text-sm font-medium">数量の単位 <span class="ml-2 text-xs text-red-600">必須</span></label><select id="unit" v-model="form.unit_id" :disabled="confirmed" class="field disabled:bg-slate-100"><option value="" disabled>選択してください</option><option v-for="unit in units" :key="unit.id" :value="unit.id">{{ unit.name }}</option></select><p class="mt-2 text-xs text-slate-500">本登録後は変更できません。</p></div><div><label for="price" class="mb-2 block text-sm font-medium">通常価格 <span class="ml-2 text-xs text-slate-500">本登録時必須</span></label><input id="price" v-model="form.default_sale_price" type="text" inputmode="numeric" class="field" placeholder="例：1200" /><p class="mt-2 text-xs text-slate-500">税抜の通常価格を円単位の整数で入力します。</p><p v-if="form.errors.default_sale_price" role="alert" class="mt-2 text-sm text-red-700">{{ form.errors.default_sale_price }}</p></div><div><label for="tax-rate" class="mb-2 block text-sm font-medium">税率区分</label><select id="tax-rate" v-model="form.tax_rate_id" class="field"><option value="">設定しない</option><option v-for="taxRate in taxRates" :key="taxRate.id" :value="taxRate.id">{{ taxRate.name }}（{{ Number(taxRate.rate) }}%）</option></select><p v-if="form.errors.tax_rate_id" class="mt-2 text-sm text-red-600">{{ form.errors.tax_rate_id }}</p></div></div>
          <PriceEditor v-model="form.pricing" :errors="form.errors" :ranks="pricing.ranks" :regular="form.default_sale_price" />
        </div>
      </section>
      <!-- 右側の設定と保存ボタンは商品情報の範囲でスクロールに追従し、画像フォームの横までは追従しない。 -->
      <aside class="self-stretch"><div data-testid="product-sticky-panel" class="space-y-5 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto"><section class="rounded-xl border border-slate-200 bg-white p-6"><h2 class="font-semibold">登録設定</h2><p class="mt-4 text-sm">現在の状態：<strong>{{ product ? (confirmed ? '本登録' : '仮登録') : '未保存' }}</strong></p><p class="mt-4 text-sm">分類・公開・販売期間は掲載管理で設定します。</p><label for="shortage-policy" class="mt-6 mb-2 block text-sm font-medium">在庫不足時の扱い</label><select id="shortage-policy" v-model="form.shortage_policy" class="field"><option value="reject">在庫数を超える注文は受け付けない</option><option value="backorder">不足分を取り寄せとして受け付ける</option></select><p class="mt-3 text-xs leading-6 text-slate-500">取り寄せ分は在庫をマイナスにせず、注文明細へ不足数を記録します。</p></section>
      <section v-if="product && impact" class="rounded-xl border border-slate-200 bg-white p-6 text-sm">
        <h2 class="font-semibold">販売状態</h2>
        <p v-if="product.sale_stopped" class="mt-3">販売停止中　<button type="button" class="nav-link" @click="router.post('/admin/products/' + product.id + '/resume', {}, {preserveState: false})">停止を解除（非公開）</button></p>
        <template v-else><p class="my-3">影響する販売形態 {{ impact.changes.length }}件</p>
        <ul><li v-for="change in impact.changes" :key="change">{{ change }}</li></ul>
        <button type="button" class="mt-4 text-red-700" @click="stop">影響を確認して販売停止</button></template>
        <p v-if="page.props.errors.stop" class="mt-2 text-red-700">{{ page.props.errors.stop }}</p>
      </section>
      <section class="rounded-xl border border-emerald-100 bg-emerald-50 p-5 text-sm leading-7 text-emerald-900"><p class="font-semibold">登録前の確認</p><p>仮登録は単体商品名だけで保存できます。本登録では単位・通常価格を確認してください。</p></section>
        <div data-testid="product-save-actions" class="space-y-3">
          <button type="button" @click="save('confirmed')" :disabled="form.processing || !units.length" class="btn-primary w-full">{{ form.processing ? '保存中…' : confirmed ? '変更を保存' : '本登録する' }}</button>
          <button v-if="!confirmed" type="submit" :disabled="form.processing || !units.length" class="w-full rounded-lg border border-slate-300 bg-white px-5 py-3 text-sm font-semibold disabled:opacity-50">仮登録する</button>
          <div v-if="page.props.flash.status" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ page.props.flash.status }}</div>
          <p v-if="form.hasErrors" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">保存できませんでした。入力内容を確認してください。</p>
        </div>
      </div></aside>
    </form>
    <!-- 画像は操作した時点で保存するため、商品情報とは別のフォームにする。 -->
    <form data-testid="product-image-form" class="min-w-0 rounded-xl border border-slate-200 bg-white p-6 sm:p-8 [&>fieldset]:mt-0 [&>fieldset]:border-t-0 [&>fieldset]:pt-0" novalidate @submit.prevent>
      <ProductImageEditor v-if="product" v-model="images" :images-url="imagesUrl" />
      <fieldset v-else class="min-w-0">
        <legend class="px-1 text-lg font-semibold">商品画像</legend>
        <p class="rounded-lg bg-slate-50 p-5 text-sm leading-6 text-slate-500">画像は単体商品を保存したあとに登録できます。仮登録で一度保存すると、編集画面から画像を追加できます。</p>
      </fieldset>
    </form>
    <CatalogDeletePanel
      v-if="product && page.props.auth?.user?.role === 'admin'"
      :url="'/admin/products/' + product.id"
      :name="product.name"
      kind="商品"
      :lock-version="product.lock_version"
      :blocked-reasons="deleteBlockedReasons"
      :disabled="form.processing"
    />
    </div>
  </AdminLayout>
</template>
