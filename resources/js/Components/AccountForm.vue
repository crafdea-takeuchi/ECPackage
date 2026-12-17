<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useUnsavedChangesGuard } from '../unsavedChanges';
import FormField from './FormField.vue';
const props = defineProps({ admin: Boolean, adminRoles: { type: Array, default: () => [] }, canCreateAdmin: Boolean });
const form = useForm({ name: '', name_kana: '', email: '', password: '', password_confirmation: '', ...(props.admin ? { role: 'customer', admin_role_id: null } : {}) });
// 権限の選択肢。追加したロールは「staff:ロールID」として選び、送信時に role と admin_role_id に分ける。
const selectedRole = ref('customer');
const roleError = computed(() => form.errors.role || form.errors.admin_role_id);
function submit() {
  if (props.admin) {
    const [role, roleId] = selectedRole.value.split(':');
    form.role = role;
    form.admin_role_id = roleId ? Number(roleId) : null;
  }
  form.post(props.admin ? '/admin/users' : '/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
useUnsavedChangesGuard(() => props.admin && (form.isDirty || selectedRole.value !== 'customer'));
</script>
<template>
  <form class="space-y-5" @submit.prevent="submit">
    <FormField id="name" v-model="form.name" label="お名前" autocomplete="name" placeholder="例：山田 太郎" :error="form.errors.name" />
    <FormField id="name_kana" v-model="form.name_kana" label="フリガナ" placeholder="例：ヤマダ タロウ" hint="全角カタカナで入力してください。" :error="form.errors.name_kana" />
    <FormField id="email" v-model="form.email" label="メールアドレス" type="email" autocomplete="email" :error="form.errors.email" />
    <div v-if="admin">
      <label for="role" class="mb-2 block text-sm font-medium">権限</label>
      <select id="role" v-model="selectedRole" class="field">
        <option value="customer">お客様</option>
        <option v-if="canCreateAdmin" value="admin">管理者</option>
        <optgroup v-if="adminRoles.length" label="追加したロール">
          <option v-for="adminRole in adminRoles" :key="adminRole.id" :value="`staff:${adminRole.id}`">{{ adminRole.name }}</option>
        </optgroup>
      </select>
      <p v-if="roleError" role="alert" class="mt-2 text-sm text-red-700">{{ roleError }}</p>
    </div>
    <FormField id="password" v-model="form.password" label="パスワード" type="password" autocomplete="new-password" hint="英字と数字を含む12文字以上で設定してください。" :error="form.errors.password" />
    <FormField id="password_confirmation" v-model="form.password_confirmation" label="パスワード（確認）" type="password" autocomplete="new-password" />
    <p v-if="admin" class="text-xs leading-6 text-slate-500">作成後、本人宛にメールアドレスの確認メールを送信します。設定したパスワードは安全な方法で本人に伝えてください。</p>
    <button :disabled="form.processing" class="btn-primary w-full">{{ form.processing ? '登録中…' : admin ? 'アカウントを作成' : 'アカウントを登録' }}</button>
  </form>
</template>
