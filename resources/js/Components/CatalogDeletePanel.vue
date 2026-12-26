<script setup>
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
  url: { type: String, required: true },
  name: { type: String, required: true },
  kind: { type: String, required: true },
  lockVersion: { type: Number, required: true },
  blockedReasons: { type: Array, default: () => [] },
  disabled: Boolean,
});
const form = useForm({ lock_version: props.lockVersion });

function remove() {
  if (!window.confirm(`「${props.name}」を削除します。掲載設定や登録した画像も削除されます。この操作は取り消せません。削除してよろしいですか？`)) {
    return;
  }

  form.lock_version = props.lockVersion;
  form.delete(props.url, { preserveScroll: true });
}
</script>

<template>
  <section class="rounded-xl border border-slate-200 bg-white p-6">
    <h2 class="font-semibold">{{ kind }}の削除</h2>
    <p class="mt-2 text-sm text-slate-600">誤って登録した{{ kind }}を削除できます。履歴や関連データがある場合は、販売停止をご利用ください。</p>
    <button type="button" class="mt-4 rounded-lg border border-red-700 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-50"
      :disabled="disabled || form.processing || blockedReasons.length > 0"
      :aria-describedby="blockedReasons.length ? 'catalog-delete-reason' : undefined" @click="remove">
      {{ form.processing ? '削除中…' : kind + 'を削除' }}
    </button>
    <div v-if="blockedReasons.length" id="catalog-delete-reason" class="mt-2 space-y-1 text-sm text-slate-600">
      <p>次の理由で削除できません。</p>
      <ul class="list-disc pl-5"><li v-for="reason in blockedReasons" :key="reason">{{ reason }}</li></ul>
    </div>
    <div v-else-if="form.hasErrors" role="alert" class="mt-2 space-y-1 text-sm text-red-700">
      <p v-for="(error, field) in form.errors" :key="field">{{ error }}</p>
    </div>
  </section>
</template>
