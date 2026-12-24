
<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    value: {
        type: [String, Number],
        default: '—',
    },
    description: {
        type: String,
        default: '',
    },
    icon: {
        type: [Object, Function],
        default: null,
    },
    color: {
        type: String,
        default: 'indigo',
    },
    status: {
        type: String,
        default: 'neutral',
        validator: (value) => [
            'success',
            'warning',
            'danger',
            'neutral',
        ].includes(value),
    },
    statusLabel: {
        type: String,
        default: '',
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

/*
|--------------------------------------------------------------------------
| Icon color variants
|--------------------------------------------------------------------------
*/

const colorVariants = {
    indigo: 'bg-indigo-500/15 text-indigo-400',
    blue: 'bg-blue-500/15 text-blue-400',
    green: 'bg-emerald-500/15 text-emerald-400',
    red: 'bg-red-500/15 text-red-400',
    amber: 'bg-amber-500/15 text-amber-400',
    purple: 'bg-purple-500/15 text-purple-400',
    cyan: 'bg-cyan-500/15 text-cyan-400',
    slate: 'bg-slate-500/15 text-slate-400',
};

const iconClasses = computed(() => {
    return colorVariants[props.color]
        || colorVariants.indigo;
});

/*
|--------------------------------------------------------------------------
| Status variants
|--------------------------------------------------------------------------
*/

const statusVariants = {
    success: {
        dot: 'bg-emerald-500',
        text: 'text-emerald-400',
    },
    warning: {
        dot: 'bg-amber-500',
        text: 'text-amber-400',
    },
    danger: {
        dot: 'bg-red-500',
        text: 'text-red-400',
    },
    neutral: {
        dot: 'bg-slate-500',
        text: 'text-slate-400',
    },
};

const statusClasses = computed(() => {
    return statusVariants[props.status]
        || statusVariants.neutral;
});
</script>

<template>
    <article
        class="flex h-full min-w-0 flex-col
               rounded-xl border border-surface-700
               bg-surface-800/50 p-5
               transition-colors duration-200
               hover:border-brand-500/40"
        :aria-busy="loading"
    >
        <!-- Card header -->
        <div class="mb-4 flex items-center justify-between">

            <!-- Dynamic icon -->
            <div
                v-if="icon"
                class="flex h-11 w-11 shrink-0
                       items-center justify-center rounded-xl"
                :class="iconClasses"
            >
                <component
                    :is="icon"
                    :size="22"
                    aria-hidden="true"
                />
            </div>

            <!-- Status indicator -->
            <span
                v-if="statusLabel && !loading"
                class="ml-auto h-2.5 w-2.5 rounded-full"
                :class="statusClasses.dot"
                :title="statusLabel"
                aria-hidden="true"
            />
        </div>

        <!-- Card title -->
        <p class="text-sm font-medium text-slate-400">
            {{ title }}
        </p>

        <!-- Loading state -->
        <div
            v-if="loading"
            class="mt-3 flex-1 animate-pulse space-y-3"
            role="status"
        >
            <span class="sr-only">Loading {{ title }}</span>

            <div class="h-8 w-2/3 rounded bg-surface-700" />

            <div class="h-3 w-4/5 rounded bg-surface-700" />
        </div>

        <!-- Card content -->
        <div v-else class="mt-2 flex-1">
            <p
                class="break-words text-2xl font-bold
                       tracking-tight text-white
                       tabular-nums"
            >
                {{ value }}
            </p>

            <p
                v-if="description"
                class="mt-2 text-xs leading-relaxed
                       text-slate-400"
            >
                {{ description }}
            </p>
        </div>

        <!-- Card footer -->
        <div
            v-if="statusLabel || $slots.footer"
            class="mt-4 flex items-center justify-between
                   gap-2 border-t border-surface-700 pt-3"
        >
            <div
                v-if="loading"
                class="h-3 w-24 animate-pulse
                       rounded bg-surface-700"
            />

            <template v-else>
                <span
                    v-if="statusLabel"
                    class="text-xs font-medium"
                    :class="statusClasses.text"
                >
                    {{ statusLabel }}
                </span>

                <slot name="footer" />
            </template>
        </div>
    </article>
</template>
