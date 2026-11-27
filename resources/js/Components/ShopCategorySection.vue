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
    class="mt-12 rounded-3xl border border-sky-100 p-4 sm:p-8"
    aria-labelledby="shop-category-heading"
    style="background-image: repeating-linear-gradient(135deg, rgba(125, 180, 220, 0.16) 0, rgba(125, 180, 220, 0.16) 1px, transparent 1px, transparent 10px)"
  >
    <div class="rounded-2xl bg-white px-5 py-8 shadow-sm sm:px-8 sm:py-10">
      <div class="mb-8 flex flex-wrap items-baseline gap-x-5 gap-y-2 border-b border-slate-200 pb-6">
        <p class="font-serif text-3xl tracking-wide text-sky-800">CATEGORY</p>
        <h2 id="shop-category-heading" class="text-sm font-medium text-slate-600">商品カテゴリーから探す</h2>
      </div>

      <div v-if="categories.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <article v-for="category in categories" :key="category.id" class="border-b border-dotted border-slate-300 pb-5">
          <Link
            :href="category.shop_url"
            class="group flex min-h-16 items-center gap-4 rounded-lg p-2 transition hover:bg-sky-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-700"
          >
            <img
              v-if="category.image"
              :src="category.image.thumbnail_url"
              :alt="category.image.alt_text || ''"
              class="size-14 shrink-0 rounded-lg bg-slate-50 object-contain"
            >
            <span v-else class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-sky-700" aria-hidden="true">
              <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                <path d="M4 6.5h6l2 2H20v9H4z" />
                <path d="M4 9h16" />
              </svg>
            </span>
            <span>
              <span class="block font-semibold leading-6 text-slate-800 transition group-hover:text-sky-900">{{ category.name }}</span>
              <span class="mt-1 block text-xs text-slate-400">{{ category.product_count }}件の商品</span>
            </span>
          </Link>
        </article>
      </div>

      <div v-else class="rounded-xl bg-slate-50 px-6 py-12 text-center">
        <p class="font-semibold text-slate-700">現在ご案内できるカテゴリーはありません。</p>
        <Link href="/shop" class="nav-link mt-4 inline-block">商品一覧を見る</Link>
      </div>
    </div>
  </section>
</template>
