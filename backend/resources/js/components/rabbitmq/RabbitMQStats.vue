<script setup>
import { computed } from 'vue';

import {
    Layers,
    GitBranch,
    Users,
    Package,
    Clock,
    Activity,
    ArrowDownToLine,
    ArrowUpFromLine,
    CheckCircle2,
} from 'lucide-vue-next';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    stats: {
        type: Object,
        default: null,
    },

    rates: {
        type: Object,
        default: null,
    },

    loading: {
        type: Boolean,
        default: false,
    },
});

/*
|--------------------------------------------------------------------------
| Statistics cards
|--------------------------------------------------------------------------
*/

const cards = computed(() => [
    {
        title: 'Total Queues',
        value: props.stats?.total_queues,
        description: 'Queues in the configured virtual host',
        icon: Layers,
        color: 'text-indigo-400 bg-indigo-500/10',
    },
    {
        title: 'Total Exchanges',
        value: props.stats?.total_exchanges,
        description: 'Built-in and custom exchanges',
        icon: GitBranch,
        color: 'text-orange-400 bg-orange-500/10',
    },
    {
        title: 'Active Consumers',
        value: props.stats?.total_consumers,
        description: 'Registered message consumers',
        icon: Users,
        color: 'text-green-400 bg-green-500/10',
    },
    {
        title: 'Ready Messages',
        value: props.stats?.messages_ready,
        description: 'Waiting for consumer delivery',
        icon: Package,
        color: 'text-amber-400 bg-amber-500/10',
    },
    {
        title: 'Unacknowledged',
        value: props.stats?.messages_unacknowledged,
        description: 'Awaiting consumer acknowledgement',
        icon: Clock,
        color: 'text-sky-400 bg-sky-500/10',
    },
    {
        title: 'Total Messages',
        value: props.stats?.total_messages,
        description: 'Ready and unacknowledged messages',
        icon: Activity,
        color: 'text-violet-400 bg-violet-500/10',
    },
]);

/*
|--------------------------------------------------------------------------
| Message rate cards
|--------------------------------------------------------------------------
*/

const rateCards = computed(() => [
    {
        title: 'Queue Ingress Rate',
        value: props.rates?.publish_rate,
        description: 'Messages entering queues',
        icon: ArrowDownToLine,
        color: 'text-orange-400 bg-orange-500/10',
    },
    {
        title: 'Delivery Rate',
        value: props.rates?.deliver_rate,
        description: 'Messages delivered or fetched',
        icon: ArrowUpFromLine,
        color: 'text-sky-400 bg-sky-500/10',
    },
    {
        title: 'Acknowledgement Rate',
        value: props.rates?.ack_rate,
        description: 'Messages acknowledged',
        icon: CheckCircle2,
        color: 'text-green-400 bg-green-500/10',
    },
]);

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-IN').format(value);
}

function formatRate(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-IN', {
        maximumFractionDigits: 2,
    }).format(value);
}
</script>

<template>
    <section class="min-w-0 space-y-4">

        <!-- Infrastructure statistics -->

        <div
            class="grid grid-cols-1 gap-4
                   sm:grid-cols-2 xl:grid-cols-3"
        >
            <article
                v-for="card in cards"
                :key="card.title"
                class="min-w-0 rounded-xl
                       border border-slate-800
                       bg-surface-900 p-5
                       transition hover:border-slate-700"
            >
                <div
                    class="flex items-center
                           justify-between gap-3"
                >
                    <p
                        class="text-sm font-medium
                               text-slate-400"
                    >
                        {{ card.title }}
                    </p>

                    <div
                        class="flex size-10 shrink-0
                               items-center justify-center
                               rounded-lg"
                        :class="card.color"
                    >
                        <component
                            :is="card.icon"
                            class="size-5"
                        />
                    </div>
                </div>

                <!-- Loading state -->

                <div
                    v-if="loading"
                    class="mt-3 h-8 w-20
                           animate-pulse rounded
                           bg-slate-800"
                />

                <!-- Metric value -->

                <p
                    v-else
                    class="mt-3 break-words text-3xl
                           font-semibold tracking-tight
                           text-white tabular-nums"
                >
                    {{ formatNumber(card.value) }}
                </p>

                <p class="mt-2 text-xs text-slate-500">
                    {{ card.description }}
                </p>
            </article>
        </div>

        <!-- Message rates -->

        <div
            class="grid grid-cols-1 gap-4
                   sm:grid-cols-2 xl:grid-cols-3"
        >
            <article
                v-for="card in rateCards"
                :key="card.title"
                class="flex min-w-0 items-center gap-4
                       rounded-xl border border-slate-800
                       bg-surface-900 p-4"
            >
                <div
                    class="flex size-11 shrink-0
                           items-center justify-center
                           rounded-lg"
                    :class="card.color"
                >
                    <component
                        :is="card.icon"
                        class="size-5"
                    />
                </div>

                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-400">
                        {{ card.title }}
                    </p>

                    <div
                        v-if="loading"
                        class="mt-2 h-6 w-20
                               animate-pulse rounded
                               bg-slate-800"
                    />

                    <div
                        v-else
                        class="mt-1 flex flex-wrap
                               items-baseline gap-1"
                    >
                        <span
                            class="text-xl font-semibold
                                   text-white tabular-nums"
                        >
                            {{ formatRate(card.value) }}
                        </span>

                        <span
                            v-if="card.value !== null
                                && card.value !== undefined"
                            class="text-xs text-slate-500"
                        >
                            msg/s
                        </span>
                    </div>

                    <p class="mt-1 text-xs text-slate-500">
                        {{ card.description }}
                    </p>
                </div>
            </article>
        </div>

    </section>
</template>
