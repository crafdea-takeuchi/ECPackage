<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import ProductImage from '../../../Components/ProductImage.vue';
import AdminLayout from '../../../Layouts/AdminLayout.vue';

const props = defineProps({ groups: Object, filters: Object, counts: Object, indexUrl: String });
const search = reactive({ q: props.filters.q ?? '', type: props.filters.type ?? '', status: props.filters.status ?? '' });
watch(() => props.filters, value => Object.assign(search, { q: value.q ?? '', type: value.type ?? '', status: value.status ?? '' }));
function submit() { router.get(props.indexUrl, { ...search }, { preserveState: true, replace: true }); }
const price = value => value == null ? '未設定' : new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 4 }).format(value) + '円';
function groupPrice(row) {
  if (row.type === 'set') return price(row.regular_price);

  const { min_product_price: min, max_product_price: max } = row;
  return min === max ? price(min) : price(min) + '～' + price(max);
}
</script>

<template>
  <AdminLayout>
    <Head title="販売形態管理" />
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-xs font-bold tracking-widest text-emerald-700">セット・バリエーション</p>
        <h1 class="mt-3 text-3xl font-bold">販売形態管理</h1>
        <p class="mt-3 text-sm text-slate-500">登録済みの単体商品からセットやバリエーションを作成します。公開設定・公開日時・分類は掲載管理で確認・変更できます。</p>
      </div>
      <Link href="/admin/sale-groups/create" class="btn-primary">＋ 販売形態を登録</Link>
    </div>
    <p class="my-5 text-sm text-slate-500">
      全 {{ counts.all }} 件 ・ セット {{ counts.set }} 件 ・ バリエーション {{ counts.variation }} 件
    </p>
    <form class="mb-6 grid items-end gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-3" @submit.prevent="submit">
      <div><label for="sale-group-q" class="mb-2 block text-sm font-medium">販売形態名・コード</label><input id="sale-group-q" v-model="search.q" class="field" maxlength="200" placeholder="キーワードで検索" /></div>
      <div><label for="sale-group-type" class="mb-2 block text-sm font-medium">種類</label><select id="sale-group-type" v-model="search.type" class="field"><option value="">すべて</option><option value="set">セット</option><option value="variation">バリエーション</option></select></div>
      <div><label for="sale-group-state" class="mb-2 block text-sm font-medium">販売状態</label><select id="sale-group-state" v-model="search.status" class="field"><option value="">すべて</option><option value="active">有効</option><option value="inactive">販売停止</option></select></div>
      <div class="flex items-center gap-3"><button class="btn-primary">検索</button><Link :href="indexUrl" class="nav-link text-sm">解除</Link></div>
    </form>
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div class="border-b border-slate-200 px-5 py-4 text-sm font-semibold">検索結果 <span class="ml-2 text-slate-500">{{ groups.total }} 件</span></div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-500"><tr>
            <th scope="col" class="px-5 py-4">販売形態</th><th scope="col" class="whitespace-nowrap px-5 py-4">種類</th><th scope="col" class="whitespace-nowrap px-5 py-4">商品数</th><th scope="col" class="whitespace-nowrap px-5 py-4 text-right">通常価格</th><th scope="col" class="whitespace-nowrap px-5 py-4">販売状態</th><th scope="col" class="px-5 py-4">操作</th>
          </tr></thead>
          <tbody>
            <tr v-for="row in groups.data" :key="row.id" class="border-t border-slate-100 hover:bg-slate-50">
              <td class="min-w-52 px-5 py-3">
                <div class="flex items-start gap-3">
                  <ProductImage v-if="row.images?.[0]" :image="row.images[0]" :name="row.name" class="w-10 shrink-0" />
                  <div v-else aria-hidden="true" class="size-10 shrink-0 rounded-lg bg-slate-50"></div>
                  <div class="min-w-0">
                    <Link :href="'/admin/sale-groups/' + row.id + '/edit'" class="font-semibold break-words hover:text-emerald-800 hover:underline">{{ row.name }}</Link>
                    <p class="mt-1 text-xs break-words text-slate-500">{{ row.code || 'コード未設定' }}</p>
                  </div>
                </div>
              </td>
              <td class="whitespace-nowrap px-5 py-3">{{ row.type === 'set' ? 'セット' : 'バリエーション' }}</td>
              <td class="whitespace-nowrap px-5 py-3">{{ row.items_count }} 件</td>
              <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ groupPrice(row) }}</td>
              <td class="whitespace-nowrap px-5 py-3"><span :class="{ 'text-red-700': row.status === 'inactive' }">{{ row.status === 'inactive' ? '販売停止' : '有効' }}</span></td>
              <td class="px-5 py-3">
                <Link :href="'/admin/sale-groups/' + row.id + '/edit'" class="inline-flex min-h-9 items-center justify-center whitespace-nowrap rounded-lg border border-emerald-700 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 transition-colors hover:bg-emerald-50 focus-visible:bg-emerald-50">編集</Link>
              </td>
            </tr>
            <tr v-if="!groups.data.length"><td colspan="6" class="px-6 py-14 text-center"><p class="font-semibold">{{ counts.all ? '条件に一致する販売形態がありません。' : '販売形態はまだ登録されていません。' }}</p><p class="mt-2 text-sm text-slate-500">{{ counts.all ? '検索条件を変更してください。' : '「販売形態を登録」から最初のセットやバリエーションを追加しましょう。' }}</p></td></tr>
          </tbody>
        </table>
      </div>
      <nav aria-label="販売形態一覧のページ切り替え" class="flex items-center justify-between border-t border-slate-200 px-5 py-4 text-sm">
        <span>{{ groups.current_page }} / {{ groups.last_page }} ページ</span>
        <div class="flex gap-5"><Link v-if="groups.prev_page_url" :href="groups.prev_page_url" class="nav-link">← 前へ</Link><Link v-if="groups.next_page_url" :href="groups.next_page_url" class="nav-link">次へ →</Link></div>
      </nav>
    </section>
  </AdminLayout>
</template>
