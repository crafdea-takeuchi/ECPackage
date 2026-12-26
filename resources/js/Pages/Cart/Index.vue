<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
import ProductImage from '../../Components/ProductImage.vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({ missing: Array, items: Array, cartErrors: { type: Array, default: () => [] }, subtotal: String, taxes: Array, taxAmount: String, total: String });
const page = usePage();
const quantities = reactive(Object.fromEntries(props.items.map(item => [item.product.id, Number(item.quantity)])));
const busy = reactive({ productId: null });
const money = value => new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 4 }).format(Number(value) || 0);
function update(item) { busy.productId = item.product.id; router.patch(`/cart/${item.product.id}`, { quantity: quantities[item.product.id] }, { preserveScroll: true, onFinish: () => { busy.productId = null; } }); }
function remove(item) { busy.productId = item.product.id; router.delete(`/cart/${item.product.id}`, { preserveScroll: true, onFinish: () => { busy.productId = null; } }); }
</script>

<template>
  <Head title="カート" />
  <AppLayout>
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <p class="text-xs font-bold tracking-widest text-emerald-700">SHOPPING CART</p>
        <h1 class="mt-3 text-3xl font-bold">カート</h1>
      </div>
      <Link href="/shop" class="nav-link">← 商品一覧へ戻る</Link>
    </div>

    <div v-if="page.props.errors.cart || page.props.errors.quantity || page.props.errors.product_id" role="alert" class="mt-6 rounded-xl bg-red-50 p-4 text-sm text-red-700">
      {{ page.props.errors.cart || page.props.errors.quantity || page.props.errors.product_id }}
    </div>
    <ul v-if="cartErrors.length" role="alert" class="mt-5 rounded-lg bg-red-50 p-4 text-sm text-red-700">
      <li v-for="error in cartErrors" :key="error">{{ error }}</li>
      <li v-for="key in missing" :key="key"><button type="button" class="mt-2 underline" @click="router.delete('/cart/' + encodeURIComponent(key))">購入できない商品（{{ key }}）を削除</button></li>
    </ul>

    <section v-if="items.length" class="mt-7 overflow-hidden rounded-xl border border-slate-200 bg-white">
      <div data-testid="cart-mobile-list" class="divide-y divide-slate-200 md:hidden">
        <article v-for="item in items" :key="item.product.id" class="p-4 sm:p-5">
          <div class="flex min-w-0 gap-4">
            <ProductImage :image="item.product.images?.[0]" :name="item.product.name" class="w-20 shrink-0 sm:w-24" />
            <div class="min-w-0 grow">
              <p class="break-words font-semibold text-emerald-950">{{ item.product.name }}</p>
              <p class="mt-1 break-all text-xs text-slate-500">{{ item.product.sku }}</p>
              <p class="mt-1 text-xs text-slate-500">{{ item.product.tax_rate ? `${item.product.tax_rate.name}（${Number(item.product.tax_rate.rate)}%）` : '非課税' }}</p>
              <p class="mt-1 text-xs text-slate-500">在庫 {{ money(item.product.available_quantity) }} {{ item.product.unit.name }}</p>
              <p v-if="item.product.shortage_policy === 'backorder' && Number(item.quantity) > Number(item.product.available_quantity)" class="mt-1 text-xs text-amber-700">不足分は取り寄せ</p>
            </div>
          </div>

          <p v-if="item.purchase_error" class="mt-3 rounded-lg bg-red-50 p-3 text-xs text-red-600">{{ item.purchase_error }}</p>

          <dl class="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 text-sm">
            <div>
              <dt class="text-xs text-slate-500">単価</dt>
              <dd class="mt-1 tabular-nums">{{ money(item.product.default_sale_price) }} 円</dd>
            </div>
            <div class="text-right">
              <dt class="text-xs text-slate-500">金額</dt>
              <dd class="mt-1 font-semibold tabular-nums">{{ money(item.amount) }} 円</dd>
            </div>
          </dl>

          <div class="mt-4">
            <label :for="`cart-quantity-mobile-${item.product.id}`" class="mb-2 block text-sm font-medium">数量</label>
            <div class="grid grid-cols-[minmax(0,1fr)_auto_auto] items-center gap-2">
              <input :id="`cart-quantity-mobile-${item.product.id}`" v-model="quantities[item.product.id]" type="number" :min="10 ** -item.product.unit.quantity_scale" :step="10 ** -item.product.unit.quantity_scale" class="field min-w-0 w-full" />
              <span class="whitespace-nowrap text-sm text-slate-600">{{ item.product.unit.name }}</span>
              <button type="button" @click="update(item)" :disabled="busy.productId === item.product.id" class="min-h-11 w-28 whitespace-nowrap rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold disabled:opacity-50">
                {{ busy.productId === item.product.id ? '処理中…' : '数量を変更' }}
              </button>
            </div>
          </div>

          <button
            type="button"
            @click="remove(item)"
            :disabled="busy.productId === item.product.id"
            :aria-label="`${item.product.name}をカートから削除`"
            class="mt-4 ml-auto block min-h-11 w-28 rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 disabled:opacity-50"
          >
            {{ busy.productId === item.product.id ? '処理中…' : '削除' }}
          </button>
        </article>
      </div>

      <div data-testid="cart-desktop-table" class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-sm">
          <thead class="bg-slate-50 text-slate-500">
            <tr>
              <th class="px-5 py-4">商品</th>
              <th class="px-5 py-4 text-right">単価</th>
              <th class="px-5 py-4">数量</th>
              <th class="px-5 py-4 text-right">金額</th>
              <th class="px-5 py-4"><span class="sr-only">操作</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in items" :key="item.product.id" class="border-t border-slate-100">
              <td class="px-5 py-5">
                <ProductImage :image="item.product.images?.[0]" :name="item.product.name" class="mb-3 w-20" />
                <p class="font-semibold text-emerald-950">{{ item.product.name }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ item.product.tax_rate ? `${item.product.tax_rate.name}（${Number(item.product.tax_rate.rate)}%）` : '非課税' }}</p>
                <p class="mt-1 text-xs text-slate-500">
                  {{ item.product.sku }} ／ 在庫 {{ money(item.product.available_quantity) }} {{ item.product.unit.name }}
                  <span v-if="item.product.shortage_policy === 'backorder' && Number(item.quantity) > Number(item.product.available_quantity)" class="ml-2 text-amber-700">不足分は取り寄せ</span>
                </p>
                <p v-if="item.purchase_error" class="mt-2 text-xs text-red-600">{{ item.purchase_error }}</p>
              </td>
              <td class="px-5 py-5 text-right tabular-nums">{{ money(item.product.default_sale_price) }}</td>
              <td class="px-5 py-5">
                <div class="flex items-center gap-2">
                  <input v-model="quantities[item.product.id]" type="number" :min="10 ** -item.product.unit.quantity_scale" :step="10 ** -item.product.unit.quantity_scale" class="field w-28" />
                  <span>{{ item.product.unit.name }}</span>
                  <button type="button" @click="update(item)" :disabled="busy.productId === item.product.id" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold disabled:opacity-50">変更</button>
                </div>
              </td>
              <td class="px-5 py-5 text-right font-semibold tabular-nums">{{ money(item.amount) }}</td>
              <td class="px-5 py-5">
                <button type="button" @click="remove(item)" :disabled="busy.productId === item.product.id" :aria-label="`${item.product.name}をカートから削除`" class="text-sm text-red-700 disabled:opacity-50">削除</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <dl class="space-y-3 border-t border-slate-200 p-4 text-sm sm:p-6">
        <div class="flex items-start justify-between gap-4">
          <dt class="text-slate-500">小計（税抜）</dt>
          <dd class="whitespace-nowrap tabular-nums">{{ money(subtotal) }} 円</dd>
        </div>
        <div v-for="tax in taxes" :key="`${tax.name}-${tax.rate}`" class="flex items-start justify-between gap-4">
          <dt class="text-slate-500">{{ tax.name }}（{{ Number(tax.rate) }}%）対象 {{ money(tax.taxable_amount) }} 円</dt>
          <dd class="whitespace-nowrap text-right tabular-nums">消費税 {{ money(tax.tax_amount) }} 円</dd>
        </div>
      </dl>
      <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 p-4 sm:p-6">
        <span class="text-sm text-slate-500">合計（税込）</span>
        <strong class="text-2xl tabular-nums">{{ money(total) }} 円</strong>
      </div>
    </section>

    <div v-if="items.length && !cartErrors.length" class="mt-6 flex justify-end">
      <Link v-if="page.props.auth.user" href="/checkout" class="btn-primary w-full text-center sm:w-auto sm:min-w-48">購入手続きへ</Link>
      <Link v-else href="/login" class="btn-primary w-full text-center sm:w-auto sm:min-w-48">ログインして購入</Link>
    </div>

    <section v-if="!items.length" class="mt-7 rounded-xl border border-slate-200 bg-white p-8 text-center sm:p-12">
      <p class="text-lg font-semibold">カートに商品はありません。</p>
      <Link href="/shop" class="btn-primary mt-6 inline-block">商品を見る</Link>
    </section>
  </AppLayout>
</template>
