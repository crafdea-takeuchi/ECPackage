<script setup>
import { Link } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import AccountForm from '../../Components/AccountForm.vue';
defineProps({ adminRoles: { type: Array, default: () => [] }, canCreateAdmin: Boolean, customerOnly: Boolean, createUrl: String, listUrl: { type: String, default: '/admin' } });
</script>
<template><AuthLayout title="アカウントを作成" :description="customerOnly ? 'お客様のアカウントを作成します。' : 'お客様・管理者、または権限設定で追加したロールのアカウントを作成します。'" admin><AccountForm admin :customer-only="customerOnly" :admin-roles="adminRoles" :can-create-admin="canCreateAdmin" :create-url="createUrl" /><p class="mt-6 text-center text-sm"><Link :href="listUrl" class="nav-link">{{ customerOnly ? '顧客一覧に戻る' : 'アカウント一覧に戻る' }}</Link></p></AuthLayout></template>
