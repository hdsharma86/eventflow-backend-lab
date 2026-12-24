
<script setup>
import {
    ref,
    watch,
    provide,
    readonly,
    onMounted,
    onUnmounted,
} from 'vue';

import { RouterView, useRoute } from 'vue-router';

import Sidebar from '../components/Sidebar.vue';
import Header from '../components/Header.vue';

const route = useRoute();

const STORAGE_KEY = 'eventflow.sidebar.collapsed';

/*
|--------------------------------------------------------------------------
| Layout state
|--------------------------------------------------------------------------
*/

const collapsed = ref(false);
const refreshing = ref(false);
const refreshKey = ref(0);
const isMobile = ref(false);
const mobileSidebarOpen = ref(false);

/*
|--------------------------------------------------------------------------
| Sidebar management
|--------------------------------------------------------------------------
*/

const updateViewport = () => {
    isMobile.value = window.innerWidth < 768;

    if (!isMobile.value) {
        mobileSidebarOpen.value = false;
    }
};

const toggleSidebar = () => {
    if (isMobile.value) {
        mobileSidebarOpen.value = !mobileSidebarOpen.value;
        return;
    }

    collapsed.value = !collapsed.value;
};

const closeMobileSidebar = () => {
    mobileSidebarOpen.value = false;
};

/*
|--------------------------------------------------------------------------
| Persist sidebar preference
|--------------------------------------------------------------------------
*/

watch(collapsed, (value) => {
    try {
        localStorage.setItem(STORAGE_KEY, String(value));
    } catch {
        // Storage may be unavailable in some browsers.
    }
});

/*
|--------------------------------------------------------------------------
| Page refresh management
|--------------------------------------------------------------------------
*/

const refreshPage = () => {
    if (refreshing.value) {
        return;
    }

    refreshKey.value++;
};

const setRefreshing = (value) => {
    refreshing.value = Boolean(value);
};

// Allow child pages to observe refresh requests
// and report their loading state.
provide('pageRefresh', {
    refreshKey: readonly(refreshKey),
    refreshing: readonly(refreshing),
    setRefreshing,
});

/*
|--------------------------------------------------------------------------
| Route changes
|--------------------------------------------------------------------------
*/

watch(
    () => route.fullPath,
    () => {
        closeMobileSidebar();
        refreshing.value = false;
    }
);

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        closeMobileSidebar();
    }
};

onMounted(() => {
    try {
        collapsed.value =
            localStorage.getItem(STORAGE_KEY) === 'true';
    } catch {
        collapsed.value = false;
    }

    updateViewport();

    window.addEventListener('resize', updateViewport);
    window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener('resize', updateViewport);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        class="flex min-h-screen bg-surface-950
               text-slate-200"
    >
        <!-- Desktop sidebar -->
        <div class="hidden shrink-0 md:block">
            <Sidebar
                :collapsed="collapsed"
                @toggle="toggleSidebar"
            />
        </div>

        <!-- Mobile overlay -->
        <Transition name="fade">
            <div
                v-if="isMobile && mobileSidebarOpen"
                class="fixed inset-0 z-40 bg-black/60
                       backdrop-blur-sm md:hidden"
                aria-hidden="true"
                @click="closeMobileSidebar"
            />
        </Transition>

        <!-- Mobile sidebar -->
        <Transition name="slide">
            <div
                v-if="isMobile && mobileSidebarOpen"
                class="fixed inset-y-0 left-0 z-50
                       md:hidden"
            >
                <Sidebar
                    :collapsed="false"
                    @toggle="closeMobileSidebar"
                />
            </div>
        </Transition>

        <!-- Main application area -->
        <div class="flex min-w-0 flex-1 flex-col">

            <!-- Application header -->
            <Header
                :collapsed="isMobile ? !mobileSidebarOpen : collapsed"
                :refreshing="refreshing"
                @toggle-sidebar="toggleSidebar"
                @refresh="refreshPage"
            />

            <!-- Dynamic page content -->
            <main class="flex-1 px-4 py-6 sm:px-6">
                <RouterView />
            </main>

            <!-- Application footer -->
            <footer
                class="flex flex-wrap items-center
                       justify-between gap-2
                       border-t border-surface-700
                       px-4 py-4 text-xs
                       text-slate-500 sm:px-6"
            >
                <span>
                    EventFlow — Backend Engineering Lab
                </span>

                <span>
                    Version 0.1.0
                </span>
            </footer>

        </div>
    </div>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 200ms ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}

.slide-enter-active,
.slide-leave-active {
    transition: transform 250ms ease;
}

.slide-enter-from,
.slide-leave-to {
    transform: translateX(-100%);
}
</style>
