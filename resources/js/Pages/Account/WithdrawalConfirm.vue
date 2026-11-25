<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import FormField from '../../Components/FormField.vue';

const form = useForm({
  password: '',
  confirmation: true,
});

function submit() {
  form.delete('/account/withdrawal', {
    preserveScroll: true,
    onFinish: () => form.reset('password'),
  });
}
</script>

<template>
  <Head title="退会手続き" />
  <AppLayout>
    <div class="mx-auto max-w-lg">
      <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm md:p-8">
        <h1 class="text-2xl font-bold text-slate-900">退会手続きを実行してもよろしいでしょうか？</h1>
        <p class="mt-4 text-sm leading-7 text-slate-600">退会後はアカウントにログインできなくなります。よろしければ現在のパスワードを入力し、「はい、退会します」を押してください。</p>

        <form class="mt-6 space-y-6" @submit.prevent="submit">
          <FormField
            id="password"
            v-model="form.password"
            label="現在のパスワード"
            type="password"
            autocomplete="current-password"
            :error="form.errors.password"
          />

          <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-5">
            <Link
              href="/account/withdrawal"
              class="rounded-md border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-600"
            >
              いいえ、退会しません
            </Link>
            <button
              type="submit"
              class="rounded-md bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="form.processing"
            >
              {{ form.processing ? '処理中…' : 'はい、退会します' }}
            </button>
          </div>
        </form>
      </section>
    </div>
  </AppLayout>
</template>
