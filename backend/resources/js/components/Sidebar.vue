
<script setup>
import { RouterLink } from 'vue-router';

import {
    Workflow,
    LayoutDashboard,
    Package,
    ShoppingCart,
    Database,
    Layers,
    ChartNoAxesCombined,
    Activity,
    Network,
    PanelLeftClose,
    PanelLeftOpen,
} from 'lucide-vue-next';

defineProps({
    collapsed: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['toggle']);

const navigation = [
    {
        title: 'General',
        items: [
            {
                label: 'Overview',
                route: '/',
                icon: LayoutDashboard,
            },
            {
                label: 'Products',
                route: '/products',
                icon: Package,
            },
            {
                label: 'Orders',
                route: '/orders',
                icon: ShoppingCart,
            },
        ],
    },
    {
        title: 'Infrastructure',
        items: [
            {
                label: 'Redis Lab',
                route: '/redis',
                icon: Database,
            },
            {
                label: 'RabbitMQ Lab',
                route: '/rabbitmq',
                icon: Layers,
            },
            {
                label: 'Kafka Lab',
                route: '/kafka',
                icon: Workflow,
            },
        ],
    },
    {
        title: 'Observability',
        items: [
            {
                label: 'Performance Lab',
                route: '/performance',
                icon: ChartNoAxesCombined,
            },
            {
                label: 'Activity Monitor',
                route: '/activity',
                icon: Activity,
            },
            {
                label: 'Architecture',
                route: '/architecture',
                icon: Network,
            },
        ],
    },
];
</script>

<template>
    <aside
        class="sticky top-0 flex h-screen shrink-0 flex-col
               border-r border-surface-700 bg-surface-900
               transition-[width] duration-300"
        :class="collapsed ? 'w-20' : 'w-64'"
    >
        <!-- Branding -->
        <div
            class="flex h-20 shrink-0 items-center gap-3
                   border-b border-surface-700 px-4"
            :class="collapsed ? 'justify-center' : ''"
        >
            <div
                class="flex h-10 w-10 shrink-0 items-center
                       justify-center rounded-xl bg-brand-600"
            >
                <Workflow
                    :size="24"
                    class="text-white"
                />
            </div>

            <div v-if="!collapsed" class="min-w-0">
                <h1 class="text-lg font-bold tracking-tight text-white">
                    EventFlow
                </h1>

                <p class="truncate text-[10px] text-slate-400">
                    Backend Engineering Lab
                </p>
            </div>
        </div>

        <!-- Collapse control -->
        <div class="flex justify-end px-4 py-3">
            <button
                type="button"
                class="rounded-lg p-2 text-slate-400
                       transition-colors hover:bg-surface-800
                       hover:text-white"
                :title="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                :aria-expanded="!collapsed"
                @click="emit('toggle')"
            >
                <component
                    :is="collapsed ? PanelLeftOpen : PanelLeftClose"
                    :size="19"
                />
            </button>
        </div>

        <!-- Navigation -->
        <nav
            aria-label="Main navigation"
            class="flex-1 space-y-6 overflow-y-auto px-3 pb-4"
        >
            <div
                v-for="group in navigation"
                :key="group.title"
            >
                <!-- Group heading -->
                <p
                    v-if="!collapsed"
                    class="mb-2 px-3 text-[10px] font-semibold
                           uppercase tracking-widest text-slate-500"
                >
                    {{ group.title }}
                </p>

                <div
                    v-else
                    class="mx-2 mb-3 border-t border-surface-700"
                />

                <!-- Navigation items -->
                <div class="space-y-1">
                    <RouterLink
                        v-for="item in group.items"
                        :key="item.route"
                        :to="item.route"
                        :title="collapsed ? item.label : undefined"
                        :aria-label="item.label"
                        custom
                        v-slot="{ href, navigate, isExactActive }"
                    >
                        <a
                            :href="href"
                            :aria-current="isExactActive ? 'page' : undefined"
                            class="flex items-center gap-3 rounded-lg
                                   px-3 py-2.5 text-sm font-medium
                                   transition-colors duration-150"
                            :class="[
                                collapsed ? 'justify-center' : '',
                                isExactActive
                                    ? 'bg-brand-500/15 text-brand-400'
                                    : 'text-slate-400 hover:bg-surface-800 hover:text-white',
                            ]"
                            @click="navigate"
                        >
                            <component
                                :is="item.icon"
                                :size="19"
                                class="shrink-0"
                            />

                            <span
                                v-if="!collapsed"
                                class="flex-1 whitespace-nowrap"
                            >
                                {{ item.label }}
                            </span>

                            <span
                                v-if="isExactActive && !collapsed"
                                class="h-1.5 w-1.5 rounded-full bg-brand-400"
                            />
                        </a>
                    </RouterLink>
                </div>
            </div>
        </nav>

        <!-- Environment information -->
        <div class="shrink-0 border-t border-surface-700 p-4">
            <div
                class="flex items-center gap-3"
                :class="collapsed ? 'justify-center' : ''"
            >
                <span
                    class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"
                    title="Local development environment"
                />

                <div v-if="!collapsed">
                    <p class="text-xs font-medium text-slate-300">
                        Local Environment
                    </p>

                    <p class="mt-1 text-[10px] text-slate-500">
                        Development mode
                    </p>
                </div>
            </div>

            <p
                v-if="!collapsed"
                class="mt-4 text-[10px] text-slate-500"
            >
                EventFlow v0.1.0
            </p>
        </div>
    </aside>
</template>
