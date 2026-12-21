<script setup>
import { Link } from '@inertiajs/vue3';
import AuthLayout from '../../Layouts/AuthLayout.vue';
import AccountForm from '../../Components/AccountForm.vue';
defineProps({ account: Object, adminRoles: { type: Array, default: () => [] }, canCreateAdmin: Boolean, updateUrl: String, listQuery: { type: Object, default: () => ({}) }, listUrl: String });
</script>
<template><AuthLayout title="アカウントを編集" description="お名前・フリガナ・メールアドレス・権限を変更できます。" admin><AccountForm admin :account="account" :admin-roles="adminRoles" :can-create-admin="canCreateAdmin" :update-url="updateUrl" :list-query="listQuery" /><p class="mt-6 text-center text-sm"><Link :href="listUrl" class="nav-link">アカウント一覧に戻る</Link></p></AuthLayout></template>
