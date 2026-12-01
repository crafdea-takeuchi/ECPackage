<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
</script>

<template>
  <Head title="退会の確認" />
  <AppLayout>
    <div class="mx-auto max-w-lg">
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
        <h1 class="text-2xl font-bold text-slate-900">退会の確認</h1>
        <p class="mt-4 text-sm leading-7 text-slate-600">
          退会後はアカウントをご利用いただけなくなります。受付済みの注文はキャンセルされませんので、内容をご確認のうえ退会手続きへお進みください。
        </p>

        <div class="mt-7 flex items-center justify-end gap-3 border-t border-slate-100 pt-5">
          <Link
            href="/"
            class="rounded-md border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-600"
          >
            戻る
          </Link>
          <Link
            href="/account/withdrawal/confirm"
            class="rounded-md bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700"
          >
            退会手続きへ
          </Link>
        </div>
      </section>
    </div>
  </AppLayout>
</template>
