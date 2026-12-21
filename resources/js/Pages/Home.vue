<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import ShopCategorySection from '../Components/ShopCategorySection.vue';
import AppLayout from '../Layouts/AppLayout.vue';
import heroImage from '../../images/home-hero.webp';
defineProps({ categories: { type: Array, default: () => [] } });
const page = usePage();
</script>
<template>
  <Head title="ホーム" />
  <AppLayout>
    <!-- 768px以上ではボタンを画像の左下の空いた部分に、見出しの文字と左端をそろえて重ねる。それより狭い画面では画像の下に並べる。 -->
    <section data-testid="home-hero" class="relative">
      <h1 class="sr-only">{{ page.props.systemName }}｜毎日に新しい楽しみを。</h1>
      <img :src="heroImage" width="1920" height="1000" alt="ようこそコクリエへ Cocrea online store 毎日に新しい楽しみを。くらしをちょっと豊かにする雑貨と、つくる人の想いが詰まった農産物をお届けします。" class="block h-auto w-full rounded-3xl" />
      <div data-testid="home-hero-actions" class="mt-6 flex flex-wrap items-center gap-3 md:absolute md:top-[72%] md:left-[4.95%] md:mt-0 md:gap-4 xl:gap-6"><Link href="/shop" class="rounded-lg bg-[#1a5e32] px-6 py-3 text-sm font-semibold text-white hover:bg-[#144d29] xl:px-10 xl:text-base">商品を見る</Link>
        <template v-if="!page.props.auth.user"><Link href="/register" class="rounded-lg bg-[#1a5e32] px-6 py-3 text-sm font-semibold text-white hover:bg-[#144d29] xl:px-10 xl:text-base">新規登録する</Link><Link href="/login" class="rounded-lg border border-[#0c2813] bg-white px-6 py-3 text-sm text-[#0c2813] hover:bg-slate-50 xl:px-10 xl:text-base">ログイン</Link></template>
        <Link v-else-if="page.props.auth.adminScreens?.length" href="/admin" class="rounded-lg border border-[#0c2813] bg-white px-6 py-3 text-sm font-semibold text-[#0c2813] hover:bg-slate-50 xl:px-10 xl:text-base">管理画面へ</Link>
        <span v-else class="rounded-full bg-slate-100 px-4 py-2 text-sm text-slate-700">ログイン中</span>
      </div>
    </section>
    <section class="mt-8 rounded-2xl border border-slate-200 bg-white p-8">
      <p class="text-xs font-semibold tracking-widest text-emerald-700">INFORMATION</p>
      <h2 class="mt-3 text-lg font-semibold">オンラインショップを公開しました</h2>
      <p class="mt-3 text-sm leading-7 text-slate-500">商品一覧から在庫を確認し、そのままカートへ追加できます。</p>
    </section>
    <ShopCategorySection :categories="categories" />
  </AppLayout>
</template>
