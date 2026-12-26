<script setup>
import { ref, computed } from 'vue';

import {
    History,
    Search,
    Trash2,
    Eye,
    X,
} from 'lucide-vue-next';

const props = defineProps({
    publications: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['clear']);

/*
|--------------------------------------------------------------------------
| Component state
|--------------------------------------------------------------------------
*/

const search = ref('');
const selectedStatus = ref('all');
const selectedPublication = ref(null);

/*
|--------------------------------------------------------------------------
| Publication statistics
|--------------------------------------------------------------------------
*/

const statistics = computed(() => {
    const publications = props.publications;

    const total = publications.length;

    const routed = publications.filter(
        item => item.status === 'routed'
    ).length;

    const confirmed = publications.filter(
        item => item.confirmed === true
    ).length;

    const unsuccessful = total - routed;

    const latencies = publications
        .map(item => item.latency_ms)
        .filter(value => Number.isFinite(value));

    const averageLatency = latencies.length
        ? latencies.reduce((sum, value) => sum + value, 0)
            / latencies.length
        : null;

    return {
        total,
        routed,
        confirmed,
        unsuccessful,
        success_rate: total
            ? (routed / total) * 100
            : null,
        average_latency: averageLatency,
    };
});

const cards = computed(() => [
    {
        label: 'Total Attempts',
        value: statistics.value.total,
        color: 'text-white',
    },
    {
        label: 'Routed',
        value: statistics.value.routed,
        color: 'text-green-400',
    },
    {
        label: 'Not Routed / Unknown',
        value: statistics.value.unsuccessful,
        color: 'text-amber-400',
    },
    {
        label: 'Broker ACKs',
        value: statistics.value.confirmed,
        color: 'text-indigo-400',
    },
    {
        label: 'Routing Success',
        value: statistics.value.success_rate === null
            ? '—'
            : `${statistics.value.success_rate.toFixed(1)}%`,
        color: 'text-green-400',
    },
    {
        label: 'Average Latency',
        value: statistics.value.average_latency === null
            ? '—'
            : `${statistics.value.average_latency.toFixed(2)} ms`,
        color: 'text-sky-400',
    },
]);

/*
|--------------------------------------------------------------------------
| Search and filters
|--------------------------------------------------------------------------
*/

const filteredPublications = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return props.publications.filter(item => {
        const matchesSearch = !keyword || [
            item.exchange,
            item.routing_key,
            item.message_id,
            item.correlation_id,
            item.status,
        ].some(value =>
            String(value ?? '')
                .toLowerCase()
                .includes(keyword)
        );

        const matchesStatus =
            selectedStatus.value === 'all'
            || item.status === selectedStatus.value;

        return matchesSearch && matchesStatus;
    });
});

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function statusClass(status) {
    switch (status) {
        case 'routed':
            return 'bg-green-500/10 text-green-400';

        case 'unroutable':
            return 'bg-amber-500/10 text-amber-400';

        case 'rejected':
            return 'bg-red-500/10 text-red-400';

        case 'unknown':
            return 'bg-orange-500/10 text-orange-400';

        default:
            return 'bg-slate-800 text-slate-400';
    }
}

function formatDate(value) {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleTimeString();
}

function formatLatency(value) {
    return Number.isFinite(value)
        ? `${value.toFixed(2)} ms`
        : '—';
}

function clearHistory() {
    selectedPublication.value = null;

    emit('clear');
}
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
                    <History class="size-5 text-indigo-400" />

                    <h3 class="font-semibold text-white">
                        Publication History
                    </h3>
                </div>

                <p class="mt-1 text-xs text-slate-400">
                    Track message publishing attempts
                    during this lab session.
                </p>
            </div>

            <button
                type="button"
                :disabled="!publications.length"
                class="flex items-center gap-2 rounded-lg
                       border border-slate-700 px-3 py-2
                       text-xs text-slate-400
                       hover:border-red-500/30
                       hover:text-red-400
                       disabled:opacity-40"
                @click="clearHistory"
            >
                <Trash2 class="size-4" />

                Clear History
            </button>
        </div>

        <!-- Statistics -->

        <div
            class="grid grid-cols-2 gap-3
                   md:grid-cols-3 2xl:grid-cols-6"
        >
            <div
                v-for="card in cards"
                :key="card.label"
                class="min-w-0 rounded-lg border
                       border-slate-800 bg-slate-800/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    {{ card.label }}
                </p>

                <p
                    class="mt-2 text-xl font-semibold
                           tabular-nums"
                    :class="card.color"
                >
                    {{ card.value }}
                </p>
            </div>
        </div>

        <!-- Search and filter -->

        <div
            class="flex flex-wrap items-center gap-3"
        >
            <div
                class="flex min-w-0 flex-1 items-center
                       gap-2 rounded-lg border
                       border-slate-700 px-3 py-2.5"
            >
                <Search class="size-4 shrink-0 text-slate-500" />

                <input
                    v-model="search"
                    type="text"
                    placeholder="Search publications..."
                    class="min-w-0 w-full bg-transparent
                           text-sm text-slate-200
                           outline-none
                           placeholder:text-slate-500"
                />
            </div>

            <select
                v-model="selectedStatus"
                class="rounded-lg border border-slate-700
                       bg-slate-900 px-3 py-2.5
                       text-sm text-slate-300"
            >
                <option value="all">All Statuses</option>
                <option value="routed">Routed</option>
                <option value="unroutable">Unroutable</option>
                <option value="rejected">Rejected</option>
                <option value="unknown">Unknown</option>
            </select>

            <span class="text-xs text-slate-500">
                {{ filteredPublications.length }}
                / {{ publications.length }} records
            </span>
        </div>

        <!-- History table -->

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
                                Time
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Exchange
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Routing Key
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Status
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Broker ACK
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Latency
                            </th>

                            <th class="px-4 py-3 font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-800">
                        <tr
                            v-for="item in filteredPublications"
                            :key="item.id"
                            class="hover:bg-slate-800/30"
                        >
                            <td class="px-4 py-3 text-xs text-slate-400">
                                {{
                                    formatDate(
                                        item.published_at
                                        ?? item.attempted_at
                                    )
                                }}
                            </td>

                            <td class="px-4 py-3 text-orange-400">
                                {{ item.exchange || 'Default Exchange' }}
                            </td>

                            <td class="px-4 py-3 text-slate-300">
                                {{ item.routing_key || '(empty)' }}
                            </td>

                            <td class="px-4 py-3">
                                <span
                                    class="rounded-md px-2 py-1
                                           text-xs capitalize"
                                    :class="statusClass(item.status)"
                                >
                                    {{ item.status }}
                                </span>
                            </td>

                            <td class="px-4 py-3">
                                <span
                                    :class="{
                                        'text-green-400':
                                            item.confirmed === true,
                                        'text-slate-500':
                                            item.confirmed !== true,
                                    }"
                                >
                                    {{
                                        item.confirmed === true
                                            ? 'ACK'
                                            : item.confirmed === false
                                                ? 'No ACK'
                                                : 'Unknown'
                                    }}
                                </span>
                            </td>

                            <td class="px-4 py-3 tabular-nums text-sky-400">
                                {{ formatLatency(item.latency_ms) }}
                            </td>

                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    class="inline-flex items-center
                                           gap-2 rounded-lg border
                                           border-slate-700
                                           px-3 py-1.5 text-xs
                                           text-slate-300
                                           hover:bg-slate-800"
                                    @click="selectedPublication = item"
                                >
                                    <Eye class="size-3.5" />

                                    Details
                                </button>
                            </td>
                        </tr>

                        <!-- Empty state -->

                        <tr v-if="!filteredPublications.length">
                            <td
                                colspan="7"
                                class="py-12 text-center
                                       text-sm text-slate-500"
                            >
                                <History
                                    class="mx-auto mb-3
                                           size-8 text-slate-700"
                                />

                                {{
                                    publications.length
                                        ? 'No matching publications.'
                                        : 'No messages published yet.'
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Publication details -->

        <div
            v-if="selectedPublication"
            class="rounded-lg border border-slate-700 p-4"
        >
            <div class="flex items-center justify-between">
                <h4 class="font-medium text-white">
                    Publication Details
                </h4>

                <button
                    type="button"
                    aria-label="Close publication details"
                    class="text-slate-400 hover:text-white"
                    @click="selectedPublication = null"
                >
                    <X class="size-5" />
                </button>
            </div>

            <div
                class="mt-4 rounded-lg border
                       border-indigo-500/20 bg-indigo-500/5
                       p-3"
            >
                <p class="text-xs text-slate-400">
                    Message ID
                </p>

                <p class="mt-1 break-all text-sm text-indigo-400">
                    {{ selectedPublication.message_id ?? '—' }}
                </p>
            </div>

            <div
                class="mt-3 rounded-lg border
                       border-slate-800 p-3"
            >
                <p class="text-xs text-slate-400">
                    Correlation ID
                </p>

                <p class="mt-1 break-all text-sm text-slate-200">
                    {{ selectedPublication.correlation_id ?? '—' }}
                </p>
            </div>

            <h5 class="mb-2 mt-5 text-xs font-medium text-slate-400">
                Publication Record
            </h5>

            <pre
                class="max-h-96 overflow-auto rounded-lg
                       bg-slate-950 p-4 text-xs text-green-400"
            >{{ JSON.stringify(selectedPublication, null, 2) }}</pre>
        </div>

        <!-- Footer -->

        <p class="text-xs text-slate-500">
            History contains up to 100 recent publication attempts.
            Clearing history does not delete RabbitMQ messages.
        </p>

    </section>
</template>
