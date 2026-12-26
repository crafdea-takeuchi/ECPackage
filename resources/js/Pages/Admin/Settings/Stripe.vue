<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useUnsavedChangesGuard } from '../../../unsavedChanges';
import AdminLayout from '../../../Layouts/AdminLayout.vue';

const props = defineProps({ publishableKey: Object, secretKey: Object, webhookSecret: Object, webhookUrl: String, updatedAt: String, saveUrl: String, deleteUrl: String, settingsUrl: String });
// 登録済みのキーはサーバーから受け取らない。入力欄は常に空から始め、入力した項目だけを上書きする。
// password型にするとブラウザがログインパスワードの保存・変更を提案するため、text型のまま文字を伏せ字で表示する。
const form = useForm({ stripe_publishable_key: '', stripe_secret_key: '', stripe_webhook_secret: '' });
form.setError(usePage().props.errors ?? {});
const fields = [
  { key: 'stripe_publishable_key', status: () => props.publishableKey, label: '公開可能キー', placeholder: 'pk_test_… または pk_live_…' },
  { key: 'stripe_secret_key', status: () => props.secretKey, label: 'シークレットキー', placeholder: 'sk_test_… または sk_live_…' },
  { key: 'stripe_webhook_secret', status: () => props.webhookSecret, label: 'Webhook署名シークレット', placeholder: 'whsec_…' },
];
const modeLabel = mode => ({ test: 'テストモード', live: '本番モード' })[mode] ?? '';
const anyRegistered = () => props.publishableKey?.registered || props.secretKey?.registered || props.webhookSecret?.registered;

function save() {
  if (form.processing) return;
  form.put(props.saveUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}
function removeKeys() {
  if (form.processing || !window.confirm('登録済みのStripe APIキーを削除しますか？削除するとStripeを使った決済ができなくなります。')) return;
  router.delete(props.deleteUrl, { preserveScroll: true, onSuccess: () => form.reset() });
}
useUnsavedChangesGuard(() => form.isDirty);
</script>

<template>
  <AdminLayout>
    <Head title="決済代行設定" />
    <Link :href="settingsUrl" class="nav-link text-sm">← 各種設定へ</Link>
    <h1 class="mt-5 text-3xl font-bold">決済代行設定</h1>
    <p class="mt-3 text-sm text-slate-600">クレジットカード決済に使うStripeのAPIキーを登録します。キーは暗号化して保存し、登録後は画面に表示しません。</p>
    <form class="mt-7 max-w-3xl rounded-xl border border-slate-200 bg-white p-6 sm:p-8" novalidate @submit.prevent="save">
      <div class="space-y-6">
        <div v-for="field in fields" :key="field.key">
          <div class="mb-2 flex flex-wrap items-center gap-2">
            <label :for="field.key" class="text-sm font-medium">{{ field.label }}</label>
            <span v-if="field.status()?.registered" :id="field.key + '-status'" class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-800">登録済み<template v-if="field.status().mode">（{{ modeLabel(field.status().mode) }}）</template></span>
            <span v-else :id="field.key + '-status'" class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800">未登録</span>
          </div>
          <input
            :id="field.key"
            v-model="form[field.key]"
            type="text"
            maxlength="255"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            data-1p-ignore
            data-lpignore="true"
            data-bwignore
            data-form-type="other"
            style="-webkit-text-security: disc"
            :placeholder="field.status()?.registered ? '変更する場合のみ入力してください' : field.placeholder"
            class="field font-mono"
            :disabled="form.processing"
            :aria-invalid="Boolean(form.errors[field.key])"
            :aria-describedby="[field.key + '-status', form.errors[field.key] ? field.key + '-error' : null].filter(Boolean).join(' ')"
          />
          <p v-if="form.errors[field.key]" :id="field.key + '-error'" role="alert" class="mt-2 text-sm text-red-700">{{ form.errors[field.key] }}</p>
        </div>
      </div>
      <div class="mt-5 space-y-1 text-xs leading-6 text-slate-500">
        <p>Stripeダッシュボードの「開発者 → APIキー」に表示されるキーを入力してください。</p>
        <p>Webhook署名シークレットは、Stripeダッシュボードの「開発者 → Webhook」で次のURLを送信先に登録すると表示されます。イベントは checkout.session.completed / checkout.session.async_payment_succeeded / checkout.session.async_payment_failed / checkout.session.expired を選んでください。</p>
        <p class="break-all font-mono text-slate-700">{{ webhookUrl }}</p>
        <p>クレジットカード決済は、シークレットキーとWebhook署名シークレットの両方を登録すると購入手続きに表示されます。</p>
        <p>空欄の項目は登録済みのキーをそのまま残します。公開可能キーとシークレットキーは同じモード（テストまたは本番）のものを登録してください。</p>
      </div>
      <p v-if="updatedAt" class="mt-3 text-xs text-slate-500">最終更新：{{ updatedAt }}（日本時間）</p>
      <div class="mt-6 flex flex-wrap items-center gap-3">
        <button type="submit" class="btn-primary" :disabled="form.processing">{{ form.processing ? '保存中…' : '保存' }}</button>
        <button v-if="anyRegistered()" type="button" class="rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50" :disabled="form.processing" @click="removeKeys">登録済みのキーを削除</button>
      </div>
    </form>
  </AdminLayout>
</template>
