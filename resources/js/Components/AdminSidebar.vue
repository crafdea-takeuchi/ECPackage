<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  groups: {
    type: Array,
    required: true,
  },
});

const emit = defineEmits(['close']);
const page = usePage();
const desktop = ref(false);
const menuVisible = computed(() => props.open || desktop.value);
let desktopMediaQuery;

function syncDesktop(event) {
  desktop.value = event.matches;
}

onMounted(() => {
  desktopMediaQuery = window.matchMedia('(min-width: 64rem)');
  syncDesktop(desktopMediaQuery);
  desktopMediaQuery.addEventListener('change', syncDesktop);
});

onBeforeUnmount(() => {
  desktopMediaQuery?.removeEventListener('change', syncDesktop);
});

function isActive(link) {
  const path = page.url.split('?')[0];

  if (link.inactiveOn === path) return false;
  if (link.screen === 'settings' && path === '/admin/member-pricing') return true;
  if (link.activePrefix && path.startsWith(link.activePrefix + '/')) return true;
  return link.exact ? path === link.href : path === link.href || path.startsWith(link.href + '/');
}

function linkClasses(link) {
  return [
    'sidebar-link flex min-h-11 items-center rounded-md px-3 py-2 text-sm transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700',
    isActive(link)
      ? 'bg-emerald-50 font-semibold text-emerald-950'
      : 'font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-900',
  ];
}
</script>

<template>
  <aside
    id="admin-navigation"
    aria-label="管理メニュー"
    :aria-hidden="menuVisible ? undefined : 'true'"
    :inert="!menuVisible"
    class="admin-sidebar fixed inset-y-0 left-0 z-50 flex w-72 flex-col overflow-y-auto border-r border-slate-200 bg-white p-4 shadow-xl transition-transform duration-200 lg:sticky lg:top-0 lg:bottom-auto lg:z-0 lg:h-dvh lg:w-64 lg:shrink-0 lg:self-start lg:translate-x-0 lg:shadow-none"
    :class="open ? 'translate-x-0' : '-translate-x-full'"
  >
    <div class="sidebar-heading flex items-center justify-between border-b border-slate-100 px-1 pb-3">
      <p class="sidebar-title text-base font-semibold text-slate-900">管理メニュー</p>
      <button
        type="button"
        class="rounded-md p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 lg:hidden"
        aria-label="管理メニューを閉じる"
        @click="emit('close')"
      >
        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <path d="M6 6l12 12M18 6 6 18" />
        </svg>
      </button>
    </div>

    <nav class="sidebar-groups mt-5 space-y-4">
      <section v-for="group in props.groups" :key="group.label" class="sidebar-group border-t border-slate-200 pt-4 first:border-t-0 first:pt-0">
        <h2 class="sidebar-group-title mb-1 rounded-md bg-slate-100 px-3 py-2 text-sm font-semibold text-slate-800">{{ group.label }}</h2>
        <div class="sidebar-links space-y-0.5">
          <Link
            v-for="link in group.links"
            :key="link.href"
            :href="link.href"
            :aria-current="isActive(link) ? 'page' : undefined"
            :class="linkClasses(link)"
            @click="emit('close')"
          >
            {{ link.label }}
          </Link>
        </div>
      </section>
    </nav>

    <!--
    <div class="mt-5 border-t border-slate-100 pt-4">
      <Link href="/" @click="emit('close')">お客様側を見る</Link>
    </div>
    -->
  </aside>
</template>

<style scoped>
@media (min-width: 64rem) and (max-height: 64rem) {
  .admin-sidebar {
    padding-block: 0.625rem;
  }

  .sidebar-heading {
    padding-bottom: 0.375rem;
  }

  .sidebar-title {
    font-size: 0.875rem;
    line-height: 1.25rem;
  }

  .sidebar-groups {
    display: grid;
    gap: 0.375rem;
    margin-top: 0.5rem;
  }

  .sidebar-group {
    margin-block: 0;
    padding-top: 0.375rem;
  }

  .sidebar-group-title {
    margin-bottom: 0.125rem;
    padding-block: 0.25rem;
    font-size: 0.8125rem;
    line-height: 1rem;
  }

  .sidebar-links > .sidebar-link {
    min-height: 2rem;
    margin-block: 0;
    padding-block: 0.25rem;
    font-size: 0.8125rem;
    line-height: 1.125rem;
  }
}

@media (min-width: 64rem) and (max-height: 47rem) {
  .admin-sidebar {
    padding-block: 0.5rem;
  }

  .sidebar-groups {
    gap: 0.25rem;
    margin-top: 0.375rem;
  }

  .sidebar-group {
    padding-top: 0.25rem;
  }

  .sidebar-links > .sidebar-link {
    min-height: clamp(1.625rem, calc(3.75dvh + 0.125rem), 1.875rem);
    padding-block: 0.125rem;
  }
}
</style>
