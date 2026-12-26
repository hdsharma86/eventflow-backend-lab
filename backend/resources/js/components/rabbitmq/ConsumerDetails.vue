<script setup>
import {
    ref,
    computed,
    watch,
    onUnmounted,
} from 'vue';

import {
    Users,
    Search,
    Eye,
    X,
    RefreshCw,
    AlertCircle,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    refreshKey: {
        type: [Date, Number, String],
        default: null,
    },
});

/*
|--------------------------------------------------------------------------
| Component state
|--------------------------------------------------------------------------
*/

const data = ref(null);

const loading = ref(true);
const refreshing = ref(false);
const error = ref(null);

const search = ref('');
const selectedFilter = ref('all');
const selectedConsumerId = ref(null);

let activeController = null;
let disposed = false;

/*
|--------------------------------------------------------------------------
| Computed properties
|--------------------------------------------------------------------------
*/

const consumers = computed(() => {
    return data.value?.consumers ?? [];
});

const stats = computed(() => {
    return data.value?.statistics ?? null;
});

const selectedConsumer = computed(() => {
    return consumers.value.find(
        consumer => consumer.id === selectedConsumerId.value
    ) ?? null;
});

const cards = computed(() => [
    {
        label: 'Registered Consumers',
        value: stats.value?.total_consumers,
        color: 'text-white',
    },
    {
        label: 'Active Consumers',
        value: stats.value?.active_consumers,
        color: 'text-green-400',
    },
    {
        label: 'Inactive Consumers',
        value: stats.value?.inactive_consumers,
        color: 'text-amber-400',
    },
    {
        label: 'Manual ACK',
        value: stats.value?.manual_acknowledgement,
        color: 'text-indigo-400',
    },
    {
        label: 'Automatic ACK',
        value: stats.value?.automatic_acknowledgement,
        color: 'text-orange-400',
    },
    {
        label: 'Exclusive Consumers',
        value: stats.value?.exclusive_consumers,
        color: 'text-sky-400',
    },
]);

/*
|--------------------------------------------------------------------------
| Fetch consumer details
|--------------------------------------------------------------------------
*/

async function fetchConsumers() {
    if (refreshing.value || disposed) {
        return;
    }

    refreshing.value = true;

    const controller = new AbortController();

    activeController = controller;

    try {
        const response = await rabbitmqApi.getConsumers(
            controller.signal
        );

        if (disposed) {
            return;
        }

        data.value = response;
        error.value = null;

        if (
            selectedConsumerId.value
            && !selectedConsumer.value
        ) {
            selectedConsumerId.value = null;
        }

    } catch (exception) {
        if (
            disposed
            || exception.name === 'AbortError'
        ) {
            return;
        }

        error.value = exception.message
            || 'Unable to retrieve consumer details.';

    } finally {
        if (activeController === controller) {
            activeController = null;
        }

        if (!disposed) {
            loading.value = false;
            refreshing.value = false;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Consumer filters
|--------------------------------------------------------------------------
*/

const filteredConsumers = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return consumers.value.filter(consumer => {
        const matchesSearch = !keyword || [
            consumer.consumer_tag,
            consumer.queue,
            consumer.channel?.name,
            consumer.connection?.name,
            consumer.connection?.user,
        ].some(value =>
            String(value ?? '')
                .toLowerCase()
                .includes(keyword)
        );

        let matchesFilter = true;

        switch (selectedFilter.value) {
            case 'active':
                matchesFilter = consumer.active === true;
                break;

            case 'inactive':
                matchesFilter = consumer.active === false;
                break;

            case 'manual':
                matchesFilter = consumer.ack_required === true;
                break;

            case 'automatic':
                matchesFilter = consumer.ack_required === false;
                break;

            case 'exclusive':
                matchesFilter = consumer.exclusive === true;
                break;

            case 'unlimited':
                matchesFilter = consumer.prefetch_count === 0;
                break;
        }

        return matchesSearch && matchesFilter;
    });
});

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

function formatBoolean(value) {
    if (value === true) {
        return 'Yes';
    }

    if (value === false) {
        return 'No';
    }

    return 'Unknown';
}

function formatPrefetch(value) {
    if (value === 0) {
        return 'Unlimited';
    }

    return value ?? '—';
}

function formatStatus(value) {
    if (value === true) {
        return 'Active';
    }

    if (value === false) {
        return 'Inactive';
    }

    return 'Unknown';
}

function statusClass(value) {
    if (value === true) {
        return 'bg-green-500/10 text-green-400';
    }

    if (value === false) {
        return 'bg-amber-500/10 text-amber-400';
    }

    return 'bg-slate-800 text-slate-400';
}

function formatTime(value) {
    if (!value) {
        return 'Not checked yet';
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : date.toLocaleTimeString();
}

/*
|--------------------------------------------------------------------------
| Lifecycle and dashboard synchronization
|--------------------------------------------------------------------------
*/

watch(
    () => props.refreshKey,
    () => fetchConsumers(),
    {
        immediate: true,
    }
);

onUnmounted(() => {
    disposed = true;

    activeController?.abort();
});
</script>

<template>
    <section
        class="min-w-0 space-y-5 rounded-xl
               border border-slate-800
               bg-surface-900 p-5"
    >

        <!-- Section heading -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <div>
                <div class="flex items-center gap-2">
                    <Users class="size-5 text-indigo-400" />

                    <h3 class="font-semibold text-white">
                        Individual Consumers
                    </h3>
                </div>

                <p class="mt-1 text-xs text-slate-400">
                    Monitor consumer subscriptions,
                    acknowledgements and AMQP connections.
                </p>
            </div>

            <button
                type="button"
                :disabled="refreshing"
                class="flex items-center gap-2 rounded-lg
                       border border-slate-700 px-3 py-2
                       text-xs text-slate-300
                       hover:bg-slate-800
                       disabled:opacity-40"
                @click="fetchConsumers"
            >
                <RefreshCw
                    class="size-4"
                    :class="{
                        'animate-spin': refreshing,
                    }"
                />

                Refresh
            </button>
        </div>

        <!-- Metadata -->

        <div
            class="flex flex-wrap items-center gap-4
                   rounded-lg border border-slate-800
                   bg-slate-800/20 p-3
                   text-xs text-slate-400"
        >
            <span>
                Virtual Host:

                <strong class="text-slate-200">
                    {{ data?.metadata?.vhost ?? '—' }}
                </strong>
            </span>

            <span>
                Last Checked:

                <strong class="text-slate-200">
                    {{ formatTime(data?.metadata?.checked_at) }}
                </strong>
            </span>

            <span>
                API Latency:

                <strong class="text-sky-400">
                    {{ data?.metadata?.latency_ms ?? '—' }} ms
                </strong>
            </span>
        </div>

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="flex items-start gap-3 rounded-lg
                   border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <AlertCircle
                class="size-5 shrink-0 text-red-400"
            />

            <div>
                <p class="text-sm text-red-400">
                    {{ error }}
                </p>

                <p
                    v-if="data"
                    class="mt-1 text-xs text-amber-400"
                >
                    Showing previously retrieved consumer data.
                </p>
            </div>
        </div>

        <!-- Statistics cards -->

        <div
            class="grid grid-cols-2 gap-3
                   lg:grid-cols-3 2xl:grid-cols-6"
        >
            <div
                v-for="card in cards"
                :key="card.label"
                class="min-w-0 rounded-lg border
                       border-slate-800
                       bg-slate-800/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    {{ card.label }}
                </p>

                <div
                    v-if="loading"
                    class="mt-3 h-7 w-16 animate-pulse
                           rounded bg-slate-700"
                />

                <p
                    v-else
                    class="mt-2 text-xl font-semibold
                           tabular-nums"
                    :class="card.color"
                >
                    {{ formatNumber(card.value) }}
                </p>
            </div>
        </div>

        <!-- Prefetch summary -->

        <div
            class="grid grid-cols-1 gap-3 sm:grid-cols-3"
        >
            <div
                v-for="item in [
                    {
                        label: 'Minimum Prefetch',
                        value: stats?.prefetch?.minimum,
                    },
                    {
                        label: 'Maximum Prefetch',
                        value: stats?.prefetch?.maximum,
                    },
                    {
                        label: 'Average Configured Prefetch',
                        value: stats?.prefetch?.average,
                    },
                ]"
                :key="item.label"
                class="rounded-lg border border-slate-800 p-4"
            >
                <p class="text-xs text-slate-400">
                    {{ item.label }}
                </p>

                <p class="mt-2 text-lg font-semibold text-sky-400">
                    {{ formatNumber(item.value) }}
                </p>
            </div>
        </div>

        <p class="text-xs text-slate-500">
            A prefetch value of zero represents no prefetch limit.
            The average above is the average configured value,
            not the average number of outstanding messages.
        </p>

        <!-- Search and filters -->

        <div class="flex flex-wrap items-center gap-3">
            <div
                class="flex min-w-0 flex-1 items-center
                       gap-2 rounded-lg border
                       border-slate-700 px-3 py-2.5"
            >
                <Search class="size-4 shrink-0 text-slate-500" />

                <input
                    v-model="search"
                    type="text"
                    placeholder="Search queue, consumer tag or connection..."
                    class="w-full min-w-0 bg-transparent
                           text-sm text-slate-200 outline-none"
                />
            </div>

            <select
                v-model="selectedFilter"
                class="rounded-lg border border-slate-700
                       bg-slate-900 px-3 py-2.5
                       text-sm text-slate-300"
            >
                <option value="all">All Consumers</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="manual">Manual ACK</option>
                <option value="automatic">Automatic ACK</option>
                <option value="exclusive">Exclusive</option>
                <option value="unlimited">Unlimited Prefetch</option>
            </select>
        </div>

        <!-- Consumer table -->

        <div
            class="overflow-hidden rounded-lg
                   border border-slate-800"
        >
            <div class="overflow-x-auto">
                <table
                    class="w-full min-w-max text-left text-sm"
                >
                    <thead class="bg-slate-800/40 text-xs text-slate-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">
                                Consumer
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Status
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Prefetch
                            </th>

                            <th class="px-4 py-3 font-medium">
                                ACK Mode
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Exclusive
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Action
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-800">
                        <tr
                            v-for="consumer in filteredConsumers"
                            :key="consumer.id"
                            class="hover:bg-slate-800/30"
                        >
                            <td class="px-4 py-4">
                                <p class="text-sm font-medium text-slate-200">
                                    {{ consumer.queue ?? '—' }}
                                </p>

                                <p
                                    class="mt-1 max-w-64 truncate
                                           text-xs text-slate-500"
                                    :title="consumer.consumer_tag"
                                >
                                    {{ consumer.consumer_tag ?? '—' }}
                                </p>
                            </td>

                            <td class="px-4 py-4">
                                <span
                                    class="rounded-md px-2 py-1 text-xs"
                                    :class="statusClass(consumer.active)"
                                >
                                    {{ formatStatus(consumer.active) }}
                                </span>
                            </td>

                            <td class="px-4 py-4 text-sky-400">
                                {{
                                    formatPrefetch(
                                        consumer.prefetch_count
                                    )
                                }}
                            </td>

                            <td class="px-4 py-4">
                                <span
                                    class="rounded-md px-2 py-1
                                           text-xs capitalize"
                                    :class="{
                                        'bg-indigo-500/10 text-indigo-400':
                                            consumer.ack_required === true,

                                        'bg-orange-500/10 text-orange-400':
                                            consumer.ack_required === false,

                                        'bg-slate-800 text-slate-400':
                                            consumer.ack_required == null,
                                    }"
                                >
                                    {{ consumer.acknowledgement_mode }}
                                </span>
                            </td>

                            <td class="px-4 py-4 text-slate-300">
                                {{ formatBoolean(consumer.exclusive) }}
                            </td>

                            <td class="px-4 py-4">
                                <button
                                    type="button"
                                    class="inline-flex items-center
                                           gap-2 rounded-lg border
                                           border-slate-700 px-3 py-2
                                           text-xs text-slate-300
                                           hover:bg-slate-800"
                                    @click="selectedConsumerId = consumer.id"
                                >
                                    <Eye class="size-4" />

                                    Inspect
                                </button>
                            </td>
                        </tr>

                        <!-- Empty state -->

                        <tr v-if="!filteredConsumers.length">
                            <td
                                colspan="6"
                                class="p-10 text-center
                                       text-sm text-slate-500"
                            >
                                {{
                                    loading
                                        ? 'Loading consumers...'
                                        : error
                                            ? 'Consumer information unavailable.'
                                            : 'No matching consumers found.'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <p class="text-xs text-slate-500">
            {{ filteredConsumers.length }}
            / {{ consumers.length }} consumers
        </p>

        <!-- Individual consumer inspection -->

        <div
            v-if="selectedConsumer"
            class="space-y-5 rounded-xl border
                   border-slate-700 p-5"
        >
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <h4 class="break-all font-semibold text-white">
                        {{ selectedConsumer.queue }}
                    </h4>

                    <p class="mt-1 break-all text-xs text-slate-500">
                        {{ selectedConsumer.consumer_tag }}
                    </p>
                </div>

                <button
                    type="button"
                    aria-label="Close consumer details"
                    class="text-slate-400 hover:text-white"
                    @click="selectedConsumerId = null"
                >
                    <X class="size-5" />
                </button>
            </div>

            <!-- Basic configuration -->

            <div
                class="grid grid-cols-1 gap-4
                       sm:grid-cols-2 lg:grid-cols-4"
            >
                <div
                    v-for="item in [
                        {
                            label: 'Status',
                            value: formatStatus(selectedConsumer.active),
                        },
                        {
                            label: 'Activity Status',
                            value: selectedConsumer.activity_status,
                        },
                        {
                            label: 'Prefetch',
                            value: formatPrefetch(selectedConsumer.prefetch_count),
                        },
                        {
                            label: 'Acknowledgement',
                            value: selectedConsumer.acknowledgement_mode,
                        },
                        {
                            label: 'ACK Required',
                            value: formatBoolean(selectedConsumer.ack_required),
                        },
                        {
                            label: 'Exclusive',
                            value: formatBoolean(selectedConsumer.exclusive),
                        },
                        {
                            label: 'Virtual Host',
                            value: selectedConsumer.vhost,
                        },
                    ]"
                    :key="item.label"
                    class="rounded-lg bg-slate-800/30 p-3"
                >
                    <p class="text-xs text-slate-500">
                        {{ item.label }}
                    </p>

                    <p class="mt-2 break-all text-sm text-slate-200">
                        {{ item.value ?? '—' }}
                    </p>
                </div>
            </div>

            <!-- Channel and connection -->

            <div class="grid gap-4 lg:grid-cols-2">
                <div
                    class="min-w-0 rounded-lg border
                           border-slate-800 p-4"
                >
                    <h5 class="text-sm font-semibold text-indigo-400">
                        Channel Details
                    </h5>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(value, key) in selectedConsumer.channel"
                            :key="key"
                        >
                            <p class="text-xs capitalize text-slate-500">
                                {{ key.replaceAll('_', ' ') }}
                            </p>

                            <p class="mt-1 break-all text-sm text-slate-300">
                                {{ value ?? '—' }}
                            </p>
                        </div>
                    </div>
                </div>

                <div
                    class="min-w-0 rounded-lg border
                           border-slate-800 p-4"
                >
                    <h5 class="text-sm font-semibold text-indigo-400">
                        Connection Details
                    </h5>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(value, key) in selectedConsumer.connection"
                            :key="key"
                        >
                            <p class="text-xs capitalize text-slate-500">
                                {{ key.replaceAll('_', ' ') }}
                            </p>

                            <p class="mt-1 break-all text-sm text-slate-300">
                                {{ value ?? '—' }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Consumer arguments -->

            <div>
                <h5 class="mb-3 text-sm font-medium text-slate-300">
                    Consumer Arguments
                </h5>

                <pre
                    class="max-h-64 overflow-auto rounded-lg
                           bg-slate-950 p-4 text-xs text-green-400"
                >{{ JSON.stringify(selectedConsumer.arguments, null, 2) }}</pre>
            </div>

            <!-- Raw data -->

            <details>
                <summary
                    class="cursor-pointer text-xs text-slate-400"
                >
                    Raw Consumer Information
                </summary>

                <pre
                    class="mt-3 max-h-96 overflow-auto
                           rounded-lg bg-slate-950
                           p-4 text-xs text-green-400"
                >{{ JSON.stringify(selectedConsumer, null, 2) }}</pre>
            </details>
        </div>
    </section>
</template>
