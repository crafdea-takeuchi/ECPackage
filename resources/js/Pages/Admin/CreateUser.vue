<script setup>
import { Link } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import AccountForm from '../../Components/AccountForm.vue';
defineProps({ adminRoles: { type: Array, default: () => [] }, canCreateAdmin: Boolean });
</script>
<template><AuthLayout title="アカウントを作成" description="お客様・管理者、または権限設定で追加したロールのアカウントを作成します。" admin><AccountForm admin :admin-roles="adminRoles" :can-create-admin="canCreateAdmin" /><p class="mt-6 text-center text-sm"><Link href="/admin" class="nav-link">管理画面に戻る</Link></p></AuthLayout></template>
