<script setup>
import {
    ref,
    computed,
    watch,
} from 'vue';

import {
    Activity,
    GitBranch,
    Layers,
    Server,
    ListOrdered,
} from 'lucide-vue-next';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    dashboard: {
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
| Computed properties
|--------------------------------------------------------------------------
*/

const connection = computed(
    () => props.dashboard?.connection ?? {}
);

const exchanges = computed(
    () => props.dashboard?.exchange_distribution ?? []
);

const queues = computed(
    () => props.dashboard?.queue_distribution ?? []
);

const topQueues = computed(
    () => props.dashboard?.top_queues ?? []
);

const totalExchanges = computed(() =>
    exchanges.value.reduce(
        (total, item) => total + item.count,
        0
    )
);

const totalQueues = computed(() =>
    queues.value.reduce(
        (total, item) => total + item.count,
        0
    )
);

/*
|--------------------------------------------------------------------------
| Exchange colors
|--------------------------------------------------------------------------
*/

const exchangeColors = {
    direct: 'bg-indigo-500',
    fanout: 'bg-orange-500',
    topic: 'bg-green-500',
    headers: 'bg-violet-500',
};

/*
|--------------------------------------------------------------------------
| Queue category labels
|--------------------------------------------------------------------------
*/

const categoryLabels = {
    direct_lab: 'Direct Exchange',
    fanout_lab: 'Fanout Exchange',
    topic_lab: 'Topic Exchange',
    headers_lab: 'Headers Exchange',
    reliability_lab: 'Reliability',
    retry_lab: 'Automatic Retries',
    dead_letter: 'Dead-Letter Queues',
    priority_lab: 'Priority Queues',
    idempotency_lab: 'Idempotency',
    rpc_lab: 'RPC',
    interactive_lab: 'Interactive Lab',
    other: 'Other Queues',
};

/*
|--------------------------------------------------------------------------
| Message activity history
|--------------------------------------------------------------------------
*/

const MAX_SAMPLES = 20;

const samples = ref([]);

const series = [
    {
        key: 'publish_rate',
        label: 'Queue ingress',
        color: 'bg-orange-500',
    },
    {
        key: 'deliver_rate',
        label: 'Deliveries',
        color: 'bg-sky-500',
    },
    {
        key: 'ack_rate',
        label: 'Acknowledged',
        color: 'bg-green-500',
    },
];

/*
|--------------------------------------------------------------------------
| Record real dashboard samples
|--------------------------------------------------------------------------
*/

watch(
    () => props.dashboard,
    (dashboard) => {
        if (!dashboard?.metadata?.generated_at) {
            return;
        }

        const timestamp = dashboard.metadata.generated_at;

        const lastSample = samples.value.at(-1);

        if (lastSample?.timestamp === timestamp) {
            return;
        }

        samples.value = [
            ...samples.value,
            {
                timestamp,

                publish_rate:
                    dashboard.message_rates?.publish_rate ?? null,

                deliver_rate:
                    dashboard.message_rates?.deliver_rate ?? null,

                ack_rate:
                    dashboard.message_rates?.ack_rate ?? null,
            },
        ].slice(-MAX_SAMPLES);
    },
    {
        immediate: true,
    }
);

const chartMaximum = computed(() => {
    const values = samples.value.flatMap(sample =>
        series.map(item => sample[item.key])
    );

    const numericValues = values.filter(
        value => typeof value === 'number'
            && Number.isFinite(value)
    );

    return Math.max(1, ...numericValues);
});

const hasActivityData = computed(() =>
    samples.value.some(sample =>
        series.some(item =>
            typeof sample[item.key] === 'number'
                && Number.isFinite(sample[item.key])
        )
    )
);

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-IN', {
        maximumFractionDigits: 2,
    }).format(value);
}

function formatTime(timestamp) {
    return new Date(timestamp).toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

function percentage(value, total) {
    if (!total) {
        return 0;
    }

    return (value / total) * 100;
}

function barHeight(value) {
    if (
        typeof value !== 'number'
        || !Number.isFinite(value)
    ) {
        return '0%';
    }

    return `${percentage(
        Math.max(0, value),
        chartMaximum.value
    )}%`;
}
</script>

<template>
    <div class="min-w-0 space-y-6">

        <!-- Live message activity -->

        <section
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div
                class="flex flex-wrap items-start
                       justify-between gap-3"
            >
                <div class="flex items-start gap-3">
                    <div
                        class="flex size-10 shrink-0
                               items-center justify-center
                               rounded-lg bg-orange-500/10
                               text-orange-400"
                    >
                        <Activity class="size-5" />
                    </div>

                    <div>
                        <h3 class="font-semibold text-white">
                            Message Activity
                        </h3>

                        <p class="mt-1 text-xs text-slate-400">
                            Recent message rates per second
                        </p>
                    </div>
                </div>

                <span class="text-xs text-slate-500">
                    {{ samples.length }} / {{ MAX_SAMPLES }} samples
                </span>
            </div>

            <!-- Chart legend -->

            <div
                class="mt-5 flex flex-wrap
                       items-center gap-4"
            >
                <div
                    v-for="item in series"
                    :key="item.key"
                    class="flex items-center gap-2
                           text-xs text-slate-400"
                >
                    <span
                        class="size-2.5 rounded-sm"
                        :class="item.color"
                    />

                    {{ item.label }}
                </div>
            </div>

            <!-- Loading state -->

            <div
                v-if="loading"
                class="mt-5 h-56 animate-pulse
                       rounded-lg bg-slate-800/50"
            />

            <!-- Activity chart -->

            <div
                v-else-if="hasActivityData"
                class="mt-5"
            >
                <div
                    class="relative flex h-56 items-end
                           gap-1 overflow-hidden
                           border-b border-slate-700
                           bg-slate-800/20 p-2"
                >
                    <div
                        v-for="sample in samples"
                        :key="sample.timestamp"
                        class="flex h-full min-w-0 flex-1
                               items-end justify-center gap-px"
                    >
                        <div
                            v-for="item in series"
                            :key="item.key"
                            class="h-full min-w-0
                                   flex-1 flex items-end"
                        >
                            <div
                                v-if="sample[item.key] !== null"
                                class="w-full rounded-t-sm
                                       opacity-90
                                       transition-[height]
                                       hover:opacity-100"
                                :class="item.color"
                                :style="{
                                    height: barHeight(
                                        sample[item.key]
                                    ),
                                }"
                                :title="`${formatTime(sample.timestamp)} — ${item.label}: ${formatNumber(sample[item.key])} msg/s`"
                            />
                        </div>
                    </div>
                </div>

                <div
                    class="mt-2 flex justify-between
                           text-xs text-slate-500"
                >
                    <span>
                        {{
                            formatTime(
                                samples[0].timestamp
                            )
                        }}
                    </span>

                    <span>
                        {{
                            formatTime(
                                samples.at(-1).timestamp
                            )
                        }}
                    </span>
                </div>
            </div>

            <!-- Unavailable statistics -->

            <div
                v-else
                class="mt-5 flex h-56 items-center
                       justify-center rounded-lg
                       border border-dashed
                       border-slate-800"
            >
                <div class="text-center">
                    <Activity
                        class="mx-auto size-8
                               text-slate-600"
                    />

                    <p class="mt-3 text-sm text-slate-400">
                        No message rate data available
                    </p>

                    <p class="mt-1 text-xs text-slate-500">
                        Publish some messages and wait for
                        RabbitMQ to collect statistics.
                    </p>
                </div>
            </div>
        </section>

        <!-- Distribution panels -->

        <section
            class="grid grid-cols-1 gap-4 xl:grid-cols-2"
        >
            <!-- Exchange distribution -->

            <article
                class="min-w-0 rounded-xl
                       border border-slate-800
                       bg-surface-900 p-5"
            >
                <div
                    class="flex items-center
                           justify-between gap-3"
                >
                    <div class="flex items-center gap-2">
                        <GitBranch
                            class="size-5 text-orange-400"
                        />

                        <h3 class="font-semibold text-white">
                            Exchange Distribution
                        </h3>
                    </div>

                    <span class="text-sm text-slate-400">
                        {{ totalExchanges }}
                    </span>
                </div>

                <div
                    v-if="loading"
                    class="mt-6 h-40 animate-pulse
                           rounded-lg bg-slate-800/50"
                />

                <div v-else class="mt-6 space-y-5">
                    <div
                        v-for="item in exchanges"
                        :key="item.type"
                    >
                        <div
                            class="mb-2 flex items-center
                                   justify-between text-sm"
                        >
                            <span
                                class="capitalize text-slate-300"
                            >
                                {{ item.type }}
                            </span>

                            <span
                                class="font-medium text-slate-200"
                            >
                                {{ item.count }}
                            </span>
                        </div>

                        <div
                            class="h-2 overflow-hidden
                                   rounded-full bg-slate-800"
                        >
                            <div
                                class="h-full rounded-full
                                       transition-[width]"
                                :class="exchangeColors[item.type]
                                    ?? 'bg-slate-500'"
                                :style="{
                                    width: `${percentage(
                                        item.count,
                                        totalExchanges
                                    )}%`,
                                }"
                            />
                        </div>
                    </div>

                    <p
                        v-if="!exchanges.length"
                        class="text-sm text-slate-500"
                    >
                        No exchange statistics available.
                    </p>
                </div>
            </article>

            <!-- Queue distribution -->

            <article
                class="min-w-0 rounded-xl
                       border border-slate-800
                       bg-surface-900 p-5"
            >
                <div
                    class="flex items-center
                           justify-between gap-3"
                >
                    <div class="flex items-center gap-2">
                        <Layers
                            class="size-5 text-indigo-400"
                        />

                        <h3 class="font-semibold text-white">
                            Queue Distribution
                        </h3>
                    </div>

                    <span class="text-sm text-slate-400">
                        {{ totalQueues }}
                    </span>
                </div>

                <div
                    v-if="loading"
                    class="mt-6 h-40 animate-pulse
                           rounded-lg bg-slate-800/50"
                />

                <div
                    v-else
                    class="mt-5 max-h-80 space-y-4
                           overflow-y-auto pr-2"
                >
                    <div
                        v-for="item in queues"
                        :key="item.category"
                    >
                        <div
                            class="mb-2 flex items-center
                                   justify-between gap-3
                                   text-xs"
                        >
                            <span class="text-slate-300">
                                {{
                                    categoryLabels[item.category]
                                        ?? item.category
                                }}
                            </span>

                            <span class="text-slate-200">
                                {{ item.count }}
                            </span>
                        </div>

                        <div
                            class="h-2 overflow-hidden
                                   rounded-full bg-slate-800"
                        >
                            <div
                                class="h-full rounded-full
                                       bg-indigo-500
                                       transition-[width]"
                                :style="{
                                    width: `${percentage(
                                        item.count,
                                        totalQueues
                                    )}%`,
                                }"
                            />
                        </div>
                    </div>

                    <p
                        v-if="!queues.length"
                        class="text-sm text-slate-500"
                    >
                        No queue statistics available.
                    </p>
                </div>
            </article>
        </section>

        <!-- Top queues -->

        <section
            class="min-w-0 rounded-xl
                   border border-slate-800
                   bg-surface-900"
        >
            <div
                class="flex items-center gap-3
                       border-b border-slate-800 p-5"
            >
                <ListOrdered class="size-5 text-slate-400" />

                <div>
                    <h3 class="font-semibold text-white">
                        Top Queues
                    </h3>

                    <p class="mt-1 text-xs text-slate-500">
                        Queues ordered by total message count
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-max
                           text-left text-sm"
                >
                    <thead
                        class="bg-slate-800/40
                               text-xs text-slate-400"
                    >
                        <tr>
                            <th class="px-5 py-3 font-medium">
                                Queue
                            </th>

                            <th class="px-5 py-3 font-medium">
                                Ready
                            </th>

                            <th class="px-5 py-3 font-medium">
                                Unacked
                            </th>

                            <th class="px-5 py-3 font-medium">
                                Total
                            </th>

                            <th class="px-5 py-3 font-medium">
                                Consumers
                            </th>
                        </tr>
                    </thead>

                    <tbody v-if="loading">
                        <tr>
                            <td colspan="5" class="p-8 text-center text-slate-500">
                                Loading queue statistics...
                            </td>
                        </tr>
                    </tbody>

                    <tbody
                        v-else
                        class="divide-y divide-slate-800"
                    >
                        <tr
                            v-for="queue in topQueues"
                            :key="queue.name"
                            class="transition hover:bg-slate-800/30"
                        >
                            <td
                                class="px-5 py-3 text-xs
                                       font-medium text-slate-300"
                            >
                                {{ queue.name }}
                            </td>

                            <td class="px-5 py-3 text-amber-400">
                                {{ formatNumber(queue.messages_ready) }}
                            </td>

                            <td class="px-5 py-3 text-sky-400">
                                {{ formatNumber(queue.messages_unacknowledged) }}
                            </td>

                            <td class="px-5 py-3 text-slate-200">
                                {{ formatNumber(queue.messages) }}
                            </td>

                            <td class="px-5 py-3 text-green-400">
                                {{ formatNumber(queue.consumers) }}
                            </td>
                        </tr>

                        <tr v-if="!topQueues.length">
                            <td colspan="5" class="p-8 text-center text-slate-500">
                                No queues available.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Broker information -->

        <section
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div class="flex items-center gap-2">
                <Server class="size-5 text-orange-400" />

                <h3 class="font-semibold text-white">
                    Broker Information
                </h3>
            </div>

            <div
                class="mt-5 grid grid-cols-1 gap-5
                       sm:grid-cols-2 xl:grid-cols-4"
            >
                <div>
                    <p class="text-xs text-slate-500">
                        Host
                    </p>

                    <p class="mt-2 text-sm font-medium text-slate-200">
                        {{ connection.host ?? '—' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">
                        AMQP Port
                    </p>

                    <p class="mt-2 text-sm font-medium text-slate-200">
                        {{ connection.port ?? '—' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-slate-500">
                        Virtual Host
                    </p>

                    <p class="mt-2 text-sm font-medium text-slate-200">
                        {{ connection.vhost ?? '—' }}
                    </p>
                </div>

                <div class="min-w-0">
                    <p class="text-xs text-slate-500">
                        Cluster Name
                    </p>

                    <p
                        class="mt-2 break-all text-sm
                               font-medium text-slate-200"
                    >
                        {{ connection.cluster_name ?? '—' }}
                    </p>
                </div>
            </div>
        </section>

    </div>
</template>
