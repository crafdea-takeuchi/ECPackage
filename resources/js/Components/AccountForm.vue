<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useUnsavedChangesGuard } from '../unsavedChanges';
import FormField from './FormField.vue';
// account を渡すと管理画面でのアカウント編集になる。編集ではパスワードを扱わない（再設定メールで本人が変更する）。
const props = defineProps({ admin: Boolean, customerOnly: Boolean, adminRoles: { type: Array, default: () => [] }, canCreateAdmin: Boolean, account: { type: Object, default: null }, updateUrl: String, createUrl: { type: String, default: '/admin/users' }, listQuery: { type: Object, default: () => ({}) } });
const editing = computed(() => Boolean(props.account));
const canChooseRole = computed(() => props.admin && !props.customerOnly);
const account = props.account;
const form = useForm(account
  ? { name: account.name ?? '', name_kana: account.name_kana ?? '', email: account.email ?? '', ...(canChooseRole.value ? { role: account.role, admin_role_id: account.role === 'staff' ? account.admin_role_id : null } : {}), list_query: props.listQuery }
  : { name: '', name_kana: '', email: '', password: '', password_confirmation: '', ...(canChooseRole.value ? { role: 'customer', admin_role_id: null } : {}) });
// 権限の選択肢。追加したロールは「staff:ロールID」として選び、送信時に role と admin_role_id に分ける。
const initialRole = account ? (account.role === 'staff' ? `staff:${account.admin_role_id}` : account.role) : 'customer';
const selectedRole = ref(initialRole);
const roleError = computed(() => form.errors.role || form.errors.admin_role_id);
function submit() {
  if (canChooseRole.value) {
    const [role, roleId] = selectedRole.value.split(':');
    form.role = role;
    form.admin_role_id = roleId ? Number(roleId) : null;
  }
  if (editing.value) {
    form.put(props.updateUrl);
    return;
  }
  form.post(props.admin ? props.createUrl : '/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
useUnsavedChangesGuard(() => props.admin && (form.isDirty || selectedRole.value !== initialRole));
</script>
<template>
  <form class="space-y-5" @submit.prevent="submit">
    <FormField id="name" v-model="form.name" label="お名前" autocomplete="name" placeholder="例：山田 太郎" :error="form.errors.name" />
    <FormField id="name_kana" v-model="form.name_kana" label="フリガナ" placeholder="例：ヤマダ タロウ" hint="全角カタカナで入力してください。" :error="form.errors.name_kana" />
    <FormField id="email" v-model="form.email" label="メールアドレス" type="email" autocomplete="email" :error="form.errors.email" />
    <div v-if="canChooseRole">
      <label for="role" class="mb-2 block text-sm font-medium">権限</label>
      <select id="role" v-model="selectedRole" class="field disabled:bg-slate-100" :disabled="account?.is_current_user">
        <option value="customer">お客様</option>
        <option v-if="canCreateAdmin" value="admin">管理者</option>
        <optgroup v-if="adminRoles.length" label="追加したロール">
          <option v-for="adminRole in adminRoles" :key="adminRole.id" :value="`staff:${adminRole.id}`">{{ adminRole.name }}</option>
        </optgroup>
      </select>
      <p v-if="account?.is_current_user" class="mt-2 text-xs text-slate-500">現在ログイン中のアカウントの権限は変更できません。</p>
      <p v-if="roleError" role="alert" class="mt-2 text-sm text-red-700">{{ roleError }}</p>
    </div>
    <template v-if="!editing">
    <FormField id="password" v-model="form.password" label="パスワード" type="password" autocomplete="new-password" hint="英字と数字を含む12文字以上で設定してください。" :error="form.errors.password" />
    <FormField id="password_confirmation" v-model="form.password_confirmation" label="パスワード（確認）" type="password" autocomplete="new-password" />
    </template>
    <p v-if="editing" class="text-xs leading-6 text-slate-500">パスワードはここでは変更できません。変更が必要な場合は、アカウント一覧の「再設定メール送信」から本人に設定し直してもらってください。メールアドレスを変更した場合は、確認済みとして扱います。</p>
    <p v-else-if="admin" class="text-xs leading-6 text-slate-500">作成後、本人宛にメールアドレスの確認メールを送信します。設定したパスワードは安全な方法で本人に伝えてください。</p>
    <button :disabled="form.processing" class="btn-primary w-full">{{ editing ? (form.processing ? '保存中…' : '変更を保存') : form.processing ? '登録中…' : admin ? 'アカウントを作成' : 'アカウントを登録' }}</button>
  </form>
</template>
