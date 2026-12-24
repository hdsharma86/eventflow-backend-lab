
<script setup>
import { computed } from 'vue';
import { useRoute, RouterLink } from 'vue-router';

import {
    PanelLeft,
    House,
    ChevronRight,
    RefreshCw,
    Terminal,
} from 'lucide-vue-next';

defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
    refreshing: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'toggle-sidebar',
    'refresh',
]);

const route = useRoute();

const pageTitle = computed(() => {
    return route.meta.title || 'Overview';
});

const pageDescription = computed(() => {
    return route.meta.description || '';
});
</script>

<template>
    <header
        class="sticky top-0 z-30 shrink-0
               border-b border-surface-700
               bg-surface-900/95 backdrop-blur-md"
    >
        <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6">

            <!-- Left section -->
            <div class="flex min-w-0 items-center gap-3">

                <!-- Sidebar toggle -->
                <button
                    type="button"
                    class="rounded-lg p-2 text-slate-400
                           transition-colors hover:bg-surface-800
                           hover:text-white"
                    :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-expanded="!collapsed"
                    @click="emit('toggle-sidebar')"
                >
                    <PanelLeft :size="20" />
                </button>

                <!-- Separator -->
                <div class="h-6 w-px bg-surface-700" />

                <!-- Breadcrumbs -->
                <nav
                    aria-label="Breadcrumb"
                    class="flex min-w-0 items-center gap-2 text-sm"
                >
                    <RouterLink
                        to="/"
                        aria-label="Home"
                        class="text-slate-400 transition-colors
                               hover:text-brand-400"
                    >
                        <House :size="17" />
                    </RouterLink>

                    <ChevronRight
                        :size="14"
                        class="shrink-0 text-slate-600"
                    />

                    <span
                        aria-current="page"
                        class="truncate font-medium text-slate-200"
                    >
                        {{ pageTitle }}
                    </span>
                </nav>
            </div>

            <!-- Right section -->
            <div class="flex shrink-0 items-center gap-3">

                <!-- Environment indicator -->
                <div
                    class="hidden items-center gap-2 rounded-lg
                           border border-surface-700 bg-surface-800/60
                           px-3 py-1.5 sm:flex"
                >
                    <span
                        class="h-2 w-2 rounded-full bg-emerald-500"
                    />

                    <span class="text-xs font-medium text-slate-300">
                        Local Environment
                    </span>
                </div>

                <!-- Refresh button -->
                <button
                    type="button"
                    :disabled="refreshing"
                    :aria-busy="refreshing"
                    title="Refresh page data"
                    aria-label="Refresh page data"
                    class="flex h-9 w-9 items-center justify-center
                           rounded-lg border border-surface-700
                           text-slate-400 transition-colors
                           hover:bg-surface-800 hover:text-white
                           disabled:opacity-50"
                    @click="emit('refresh')"
                >
                    <RefreshCw
                        :size="17"
                        :class="{ 'animate-spin': refreshing }"
                    />
                </button>

                <!-- Developer indicator -->
                <div
                    title="EventFlow Developer Lab"
                    class="flex h-9 w-9 items-center justify-center
                           rounded-full border border-brand-500/20
                           bg-brand-500/15 text-brand-400"
                >
                    <Terminal :size="18" />
                </div>

            </div>
        </div>
    </header>

    <!-- Page heading -->
    <section class="px-4 pb-2 pt-6 sm:px-6">
        <h1 class="text-2xl font-bold tracking-tight text-white">
            {{ pageTitle }}
        </h1>

        <p
            v-if="pageDescription"
            class="mt-1.5 text-sm leading-relaxed text-slate-400"
        >
            {{ pageDescription }}
        </p>
    </section>
</template>
