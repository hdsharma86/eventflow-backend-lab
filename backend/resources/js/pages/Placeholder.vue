
<script setup>
import { computed } from 'vue';
import { useRoute, RouterLink } from 'vue-router';

import {
    Package,
    ShoppingCart,
    Database,
    Layers,
    Workflow,
    ChartNoAxesCombined,
    Activity,
    Network,
    Construction,
    CircleCheck,
    ArrowLeft,
} from 'lucide-vue-next';

const route = useRoute();

/*
|--------------------------------------------------------------------------
| Available module icons
|--------------------------------------------------------------------------
*/

const icons = {
    products: Package,
    orders: ShoppingCart,
    redis: Database,
    rabbitmq: Layers,
    kafka: Workflow,
    performance: ChartNoAxesCombined,
    activity: Activity,
    architecture: Network,
};

/*
|--------------------------------------------------------------------------
| Module color variants
|--------------------------------------------------------------------------
*/

const colors = {
    products: 'bg-blue-500/15 text-blue-400',
    orders: 'bg-emerald-500/15 text-emerald-400',
    redis: 'bg-red-500/15 text-red-400',
    rabbitmq: 'bg-orange-500/15 text-orange-400',
    kafka: 'bg-purple-500/15 text-purple-400',
    performance: 'bg-cyan-500/15 text-cyan-400',
    activity: 'bg-amber-500/15 text-amber-400',
    architecture: 'bg-indigo-500/15 text-indigo-400',
};

/*
|--------------------------------------------------------------------------
| Dynamic module information
|--------------------------------------------------------------------------
*/

const moduleKey = computed(() => {
    return String(route.name || '');
});

const moduleTitle = computed(() => {
    return route.meta.title || 'Upcoming Module';
});

const moduleDescription = computed(() => {
    return route.meta.description
        || 'This module is planned for a future phase.';
});

const moduleIcon = computed(() => {
    return icons[moduleKey.value] || Construction;
});

const moduleColor = computed(() => {
    return colors[moduleKey.value]
        || 'bg-brand-500/15 text-brand-400';
});

const features = computed(() => {
    return Array.isArray(route.meta.features)
        ? route.meta.features
        : [];
});
</script>

<template>
    <section
        class="flex min-h-[60vh] items-center
               justify-center rounded-xl
               border border-surface-700
               bg-surface-800/30 p-6 sm:p-10"
    >
        <div class="w-full max-w-lg text-center">

            <!-- Module icon -->
            <div
                class="mx-auto mb-6 flex h-20 w-20
                       items-center justify-center
                       rounded-2xl"
                :class="moduleColor"
            >
                <component
                    :is="moduleIcon"
                    :size="38"
                    aria-hidden="true"
                />
            </div>

            <!-- Development status -->
            <div
                class="mb-4 inline-flex items-center gap-2
                       rounded-full border border-amber-500/20
                       bg-amber-500/10 px-3 py-1.5"
            >
                <Construction
                    :size="13"
                    class="text-amber-400"
                />

                <span
                    class="text-[10px] font-semibold
                           uppercase tracking-wider
                           text-amber-400"
                >
                    Planned Module
                </span>
            </div>

            <!-- Module title -->
            <h2
                class="text-2xl font-bold
                       tracking-tight text-white"
            >
                {{ moduleTitle }}
            </h2>

            <!-- Module description -->
            <p
                class="mx-auto mt-3 max-w-md
                       text-sm leading-relaxed
                       text-slate-400"
            >
                {{ moduleDescription }}
            </p>

            <!-- Planned capabilities -->
            <div
                v-if="features.length"
                class="mt-8 rounded-xl
                       border border-surface-700
                       bg-surface-900/60 p-5 text-left"
            >
                <h3
                    class="mb-4 text-sm font-semibold
                           text-slate-200"
                >
                    Planned Capabilities
                </h3>

                <ul class="space-y-3">
                    <li
                        v-for="feature in features"
                        :key="feature"
                        class="flex items-start gap-3"
                    >
                        <CircleCheck
                            :size="17"
                            class="mt-0.5 shrink-0
                                   text-slate-500"
                        />

                        <span
                            class="text-sm leading-relaxed
                                   text-slate-300"
                        >
                            {{ feature }}
                        </span>
                    </li>
                </ul>
            </div>

            <!-- Navigation -->
            <RouterLink
                to="/"
                class="mt-8 inline-flex items-center
                       justify-center gap-2 rounded-lg
                       bg-brand-600 px-5 py-2.5
                       text-sm font-medium text-white
                       transition-colors
                       hover:bg-brand-700"
            >
                <ArrowLeft :size="16" />
                Back to Overview
            </RouterLink>

            <!-- Footer note -->
            <p class="mt-5 text-xs text-slate-500">
                Part of the EventFlow development roadmap.
            </p>

        </div>
    </section>
</template>
