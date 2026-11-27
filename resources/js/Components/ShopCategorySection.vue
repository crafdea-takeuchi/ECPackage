<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
  categories: {
    type: Array,
    default: () => [],
  },
});
</script>

<template>
  <section
    class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 sm:p-8"
    aria-labelledby="shop-category-heading"
  >
    <div>
      <p class="text-xs font-semibold tracking-widest text-emerald-700">CATEGORY</p>
      <h2 id="shop-category-heading" class="mt-3 text-xl font-semibold text-slate-900">商品カテゴリーから探す</h2>
      <p class="mt-2 text-sm leading-7 text-slate-500">カテゴリーを選択すると、該当する商品を表示します。</p>

      <div v-if="categories.length" class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <article v-for="category in categories" :key="category.id">
          <Link
            :href="category.shop_url"
            class="group flex h-full min-h-24 items-center gap-4 rounded-xl border border-slate-200 bg-white p-4 transition hover:border-emerald-300 hover:bg-emerald-50/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
          >
            <img
              v-if="category.image"
              :src="category.image.thumbnail_url"
              :alt="category.image.alt_text || ''"
              class="size-14 shrink-0 rounded-lg bg-slate-50 object-contain"
            >
            <span v-else class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700" aria-hidden="true">
              <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                <path d="M4 6.5h6l2 2H20v9H4z" />
                <path d="M4 9h16" />
              </svg>
            </span>
            <span>
              <span class="block font-semibold leading-6 text-slate-800 transition group-hover:text-emerald-900">{{ category.name }}</span>
              <span class="mt-1 block text-xs text-slate-400">{{ category.product_count }}件の商品</span>
            </span>
          </Link>
        </article>
      </div>

      <div v-else class="mt-6 rounded-xl bg-slate-50 px-6 py-12 text-center">
        <p class="font-semibold text-slate-700">現在ご案内できるカテゴリーはありません。</p>
        <Link href="/shop" class="nav-link mt-4 inline-block">商品一覧を見る</Link>
      </div>
    </div>
  </section>
</template>
