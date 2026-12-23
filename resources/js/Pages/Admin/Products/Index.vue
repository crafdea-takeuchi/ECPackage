<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';
import ProductImage from '../../../Components/ProductImage.vue';
import AdminLayout from '../../../Layouts/AdminLayout.vue';
const props = defineProps({ products: Object, filters: Object, counts: Object, categories: Array, groups: Array, attributeDefinitions: Array, indexUrl: String });
const toSearch = filters => ({ q: filters.q ?? '', registration_status: filters.registration_status ?? '', kind: filters.kind ?? '', category: Number(filters.uncategorized) === 1 ? 'uncategorized' : filters.category_id ?? '', product_group_id: Number(filters.ungrouped) === 1 ? 'ungrouped' : filters.product_group_id ?? '', availability: filters.availability ?? '', attribute_definition_id: filters.attribute_definition_id ?? '', attribute_value: filters.attribute_value ?? '' });
const search = reactive(toSearch(props.filters));
watch(() => props.filters, value => Object.assign(search, toSearch(value)));
function submit() { const { category, ...filters } = search; router.get(props.indexUrl, { ...filters, product_group_id: filters.product_group_id === 'ungrouped' ? '' : filters.product_group_id, ungrouped: filters.product_group_id === 'ungrouped' ? 1 : 0, category_id: category === 'uncategorized' ? '' : category, uncategorized: category === 'uncategorized' ? 1 : 0 }, { preserveState: true, replace: true }); }
const categoryPaths = computed(() => Object.fromEntries(props.categories.map(category => [category.id, category.path])));
const money = value => value === null ? '未設定' : new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 4 }).format(value);
</script>
<template>
  <AdminLayout>
    <Head title="商品管理" />
    <div class="flex flex-wrap items-end justify-between gap-4 lg:flex-nowrap">
      <div class="min-w-0">
        <p class="text-xs font-bold tracking-widest text-emerald-700">単体商品</p>
        <h1 class="mt-3 text-3xl font-bold">商品管理</h1>
        <p class="mt-3 text-sm text-slate-500">単体商品の通常価格・在庫・販売形態への登録状況を確認できます。ショップの表示順と公開設定は掲載管理で確認・変更できます。</p>
      </div>
      <div class="flex flex-wrap gap-3 lg:shrink-0">
        <Link href="/admin/products/csv-imports/create" class="whitespace-nowrap rounded-lg border border-emerald-700 bg-white px-4 py-3 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50">CSVで一括登録</Link>
        <Link href="/admin/products/create" class="btn-primary whitespace-nowrap">＋ 単体商品を登録</Link>
      </div>
    </div>
    <p class="my-5 text-sm text-slate-500">
      全 {{ counts.all }} 件 ・ 仮登録 {{ counts.provisional }} 件 ・ 本登録 {{ counts.confirmed }} 件
    </p>
    <form @submit.prevent="submit" class="mb-6 grid items-end gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-3">
      <div><label for="q" class="mb-2 block text-sm font-medium">単体商品名・商品コード</label><input id="q" v-model="search.q" class="field" maxlength="200" placeholder="キーワードで検索" /></div>
      <div><label for="registration" class="mb-2 block text-sm font-medium">登録状態</label><select id="registration" v-model="search.registration_status" class="field"><option value="">すべて</option><option value="provisional">仮登録</option><option value="confirmed">本登録</option></select></div>
      <div><label for="availability" class="mb-2 block text-sm font-medium">在庫状態</label><select id="availability" v-model="search.availability" class="field"><option value="">すべて</option><option value="available">在庫あり</option><option value="sold_out">在庫なし</option><option value="backorder">在庫なし・取り寄せ可能</option></select></div>
      <div class="sm:col-span-2"><label for="category-filter" class="mb-2 block text-sm font-medium">商品分類（配下も含む）</label><select id="category-filter" v-model="search.category" class="field"><option value="">すべて</option><option value="uncategorized">未分類</option><option v-for="category in categories" :key="category.id" :value="category.id">{{ category.path }}{{ category.effective_active ? '' : '（無効な階層）' }}</option></select></div>
      <div class="flex items-center gap-3"><button class="btn-primary">検索</button><Link href="/admin/products" class="nav-link text-sm">解除</Link></div>
    </form>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white"><div class="border-b border-slate-200 px-5 py-4 text-sm font-semibold">検索結果 <span class="ml-2 text-slate-500">{{ products.total }} 件</span></div><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-500"><tr><th class="px-5 py-4">単体商品</th><th class="px-5 py-4">販売形態</th><th class="px-5 py-4 whitespace-nowrap">登録状態</th><th class="whitespace-nowrap px-5 py-4">販売状態</th><th class="px-5 py-4">在庫状態</th><th class="px-5 py-4 text-right whitespace-nowrap">通常価格</th><th class="px-5 py-4">操作</th></tr></thead><tbody>
      <tr v-for="product in products.data" :key="product.id" class="border-t border-slate-100 hover:bg-slate-50">
        <td class="min-w-56 px-5 py-3">
          <div class="flex items-start gap-3">
            <ProductImage v-if="product.images?.[0]" :image="product.images[0]" :name="product.name" class="w-10 shrink-0" />
            <div v-else aria-hidden="true" class="size-10 shrink-0 rounded-lg bg-slate-50"></div>
            <div class="min-w-0">
              <Link :href="'/admin/products/' + product.id + '/edit'" class="font-semibold break-words hover:text-emerald-800 hover:underline">{{ product.name }}</Link>
              <p class="mt-1 text-xs break-words text-slate-500">{{ product.sku }}</p>
              <p class="mt-1 text-xs break-words text-slate-500">{{ product.categories.length ? product.categories.map(category => categoryPaths[category.id] ?? category.name).join('、') : '未分類' }}</p>
            </div>
          </div>
        </td>
        <td class="whitespace-nowrap px-5 py-3">{{ product.sale_groups_count }} 件</td>
        <td class="whitespace-nowrap px-5 py-3">{{ product.registration_status === 'confirmed' ? '本登録' : '仮登録' }}</td>
        <td class="whitespace-nowrap px-5 py-3">
          <span :class="{ 'text-red-700': product.sale_stopped }">{{ product.sale_stopped ? '販売停止' : '有効' }}</span>
        </td>
        <td class="whitespace-nowrap px-5 py-3">
          <p>{{ money(product.available_quantity) }} {{ product.unit.name }}</p>
          <span class="mt-1 block text-xs text-slate-500">{{ Number(product.available_quantity) > 0 ? '在庫あり' : product.shortage_policy === 'backorder' ? '取り寄せ可能' : '在庫切れ' }}</span>
        </td>
        <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ money(product.default_sale_price) }}</td>
        <td class="px-5 py-3">
          <Link :href="'/admin/products/' + product.id + '/edit'" class="inline-flex min-h-9 items-center justify-center whitespace-nowrap rounded-lg border border-emerald-700 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 transition-colors hover:bg-emerald-50 focus-visible:bg-emerald-50">編集</Link>
        </td>
      </tr>
      <tr v-if="!products.data.length"><td colspan="7" class="px-6 py-14 text-center"><p class="font-semibold">{{ counts.all ? '条件に一致する単体商品がありません。' : '単体商品はまだ登録されていません。' }}</p><p class="mt-2 text-sm text-slate-500">{{ counts.all ? '検索条件を変更してください。' : '「単体商品を登録」から最初の単体商品を追加しましょう。' }}</p></td></tr>
    </tbody></table></div><nav aria-label="単体商品一覧のページ切り替え" class="flex items-center justify-between border-t border-slate-200 px-5 py-4 text-sm"><span>{{ products.current_page }} / {{ products.last_page }} ページ</span><div class="flex gap-5"><Link v-if="products.prev_page_url" :href="products.prev_page_url" class="nav-link">← 前へ</Link><Link v-if="products.next_page_url" :href="products.next_page_url" class="nav-link">次へ →</Link></div></nav></section>
  </AdminLayout>
</template>
