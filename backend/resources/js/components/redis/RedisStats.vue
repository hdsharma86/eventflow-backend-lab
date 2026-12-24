
<script setup>
import { computed } from 'vue';

import {
    MemoryStick,
    KeyRound,
    Activity,
    Users,
    Zap,
    Timer,
} from 'lucide-vue-next';

import StatCard from '../dashboard/StatCard.vue';

const props = defineProps({
    stats: {
        type: Object,
        default: null,
    },

    loading: {
        type: Boolean,
        default: false,
    },
});

function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat().format(value);
}

function formatPercentage(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return `${Number(value).toFixed(1)}%`;
}

function formatLatency(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return `${Number(value).toFixed(2)} ms`;
}

const cards = computed(() => {
    const stats = props.stats;

    return [
        {
            title: 'Memory Usage',

            value:
                stats?.memory?.used_human ?? '—',

            description:
                `Peak: ${stats?.memory?.peak_human ?? '—'}`,

            icon: MemoryStick,
            color: 'indigo',
        },

        {
            title: 'Total Keys',

            value: formatNumber(
                stats?.database?.total_keys
            ),

            description:
                `Database ${stats?.database?.index ?? '—'}`,

            icon: KeyRound,
            color: 'blue',
        },

        {
            title: 'Cache Hit Rate',

            value: formatPercentage(
                stats?.performance?.hit_rate
            ),

            description:
                'Server-wide hit rate',

            icon: Activity,
            color: 'green',
        },

        {
            title: 'Connected Clients',

            value: formatNumber(
                stats?.clients?.connected
            ),

            description:
                `${formatNumber(stats?.clients?.blocked)} blocked clients`,

            icon: Users,
            color: 'purple',
        },

        {
            title: 'Operations / Second',

            value: formatNumber(
                stats?.performance?.operations_per_second
            ),

            description:
                'Redis command throughput',

            icon: Zap,
            color: 'amber',
        },

        {
            title: 'Response Latency',

            value: formatLatency(
                stats?.latency_ms
            ),

            description:
                'Statistics collection time',

            icon: Timer,
            color: 'cyan',
        },
    ];
});
</script>

<template>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <StatCard
        v-for="card in cards"
        :key="card.title"
        :title="card.title"
        :value="card.value"
        :description="card.description"
        :icon="card.icon"
        :color="card.color"
        :loading="loading"
        class="h-full min-w-0"
    />
</div>
</template>
