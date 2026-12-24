
<script setup>
import { ref, computed } from 'vue';

import {
    History,
    Search,
    Trash2,
    CheckCircle2,
    XCircle,
    Activity,
    Timer,
    ChevronDown,
    ChevronRight,
    Terminal,
    ShieldAlert,
} from 'lucide-vue-next';

const props = defineProps({
    operations: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['clear']);

const search = ref('');
const statusFilter = ref('all');
const commandFilter = ref('all');
const expandedId = ref(null);
const confirmClear = ref(false);

const availableCommands = computed(() => {
    return [...new Set(
        props.operations.map(
            operation => operation.command
        )
    )].sort();
});

const statistics = computed(() => {
    const total = props.operations.length;

    const successful = props.operations.filter(
        operation => operation.success === true
    ).length;

    const failed = total - successful;

    const latencies = props.operations
        .filter(operation =>
            operation.success === true
            && operation.latency_ms != null
            && Number.isFinite(
                Number(operation.latency_ms)
            )
        )
        .map(operation =>
            Number(operation.latency_ms)
        );

    const averageLatency = latencies.length
        ? latencies.reduce(
            (sum, latency) => sum + latency,
            0
        ) / latencies.length
        : null;

    return {
        total,
        successful,
        failed,
        averageLatency,
    };
});

const statCards = computed(() => [
    {
        title: 'Total Operations',
        value: statistics.value.total,
        icon: Activity,
        color: 'text-indigo-400',
    },
    {
        title: 'Successful',
        value: statistics.value.successful,
        icon: CheckCircle2,
        color: 'text-green-400',
    },
    {
        title: 'Failed',
        value: statistics.value.failed,
        icon: XCircle,
        color: 'text-red-400',
    },
    {
        title: 'Average Latency',
        value: formatLatency(
            statistics.value.averageLatency
        ),
        icon: Timer,
        color: 'text-cyan-400',
    },
]);

const filteredOperations = computed(() => {
    const keyword = search.value
        .trim()
        .toLowerCase();

    return props.operations.filter(operation => {
        const matchesSearch =
            !keyword
            || String(operation.command)
                .toLowerCase()
                .includes(keyword)
            || String(operation.key)
                .toLowerCase()
                .includes(keyword);

        const matchesStatus =
            statusFilter.value === 'all'
            || (
                statusFilter.value === 'success'
                && operation.success === true
            )
            || (
                statusFilter.value === 'failed'
                && operation.success === false
            );

        const matchesCommand =
            commandFilter.value === 'all'
            || operation.command === commandFilter.value;

        return matchesSearch
            && matchesStatus
            && matchesCommand;
    });
});

function formatLatency(latency) {
    if (
        latency === null
        || latency === undefined
        || !Number.isFinite(Number(latency))
    ) {
        return '—';
    }

    return `${Number(latency).toFixed(2)} ms`;
}

function formatTime(timestamp) {
    if (!timestamp) {
        return '—';
    }

    const date = new Date(timestamp);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleTimeString();
}

function formatDate(timestamp) {
    if (!timestamp) {
        return '—';
    }

    const date = new Date(timestamp);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleString();
}

function formatValue(value) {
    if (value === undefined) {
        return '—';
    }

    return JSON.stringify(value, null, 2)
        ?? '—';
}

function getCommandPreview(operation) {
    const args = Array.isArray(
        operation.arguments
    ) ? operation.arguments : [];

    return [
        operation.command,
        operation.key,
        ...args.map(argument =>
            JSON.stringify(argument)
        ),
    ].join(' ');
}

function getOperationResult(operation) {
    if (!operation.success) {
        return operation.error
            || 'Operation failed.';
    }

    if (
        Object.prototype.hasOwnProperty.call(
            operation,
            'result'
        )
    ) {
        return formatValue(operation.result);
    }

    if (operation.command === 'DEL') {
        return formatValue({
            deleted: operation.deleted,
        });
    }

    if (
        ['EXPIRE', 'PERSIST']
            .includes(operation.command)
    ) {
        return formatValue({
            updated: operation.updated,
            ttl: operation.ttl,
            exists: operation.exists,
            has_expiration:
                operation.has_expiration,
        });
    }

    return '—';
}

function toggleExpanded(id) {
    expandedId.value =
        expandedId.value === id
            ? null
            : id;
}

function resetFilters() {
    search.value = '';
    statusFilter.value = 'all';
    commandFilter.value = 'all';
}

function clearHistory() {
    emit('clear');

    expandedId.value = null;
    confirmClear.value = false;

    resetFilters();
}
</script>

<template>
    <section
        class="min-w-0 rounded-xl border
               border-slate-800 bg-surface-900 p-5"
    >
        <!-- Widget header -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex size-10 shrink-0
                           items-center justify-center
                           rounded-lg bg-indigo-500/10
                           text-indigo-400"
                >
                    <History class="size-5" />
                </div>

                <div>
                    <h2
                        class="font-semibold
                               text-slate-100"
                    >
                        Recent Operations
                    </h2>

                    <p
                        class="mt-1 text-xs
                               text-slate-400"
                    >
                        Monitor Redis command execution
                        and latency.
                    </p>
                </div>
            </div>

            <button
                type="button"
                :disabled="!operations.length"
                class="flex items-center gap-2
                       rounded-lg border
                       border-slate-700
                       px-3 py-2 text-xs
                       text-slate-400 transition
                       hover:border-red-500/30
                       hover:text-red-400
                       disabled:opacity-40"
                @click="confirmClear = true"
            >
                <Trash2 class="size-3.5" />

                Clear History
            </button>
        </div>

        <!-- Clear confirmation -->

        <div
            v-if="confirmClear"
            class="mt-4 space-y-3 rounded-lg
                   border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <div class="flex items-start gap-3">
                <ShieldAlert
                    class="size-5 shrink-0
                           text-red-400"
                />

                <div>
                    <p
                        class="text-sm font-medium
                               text-red-400"
                    >
                        Clear operation history?
                    </p>

                    <p
                        class="mt-1 text-xs
                               text-slate-400"
                    >
                        This removes the recorded
                        operations from this page.
                        It does not delete Redis keys.
                    </p>
                </div>
            </div>

            <div
                class="flex justify-end gap-2"
            >
                <button
                    type="button"
                    class="rounded-lg border
                           border-slate-700
                           px-3 py-2 text-xs
                           text-slate-300
                           hover:bg-slate-800"
                    @click="confirmClear = false"
                >
                    Cancel
                </button>

                <button
                    type="button"
                    class="rounded-lg bg-red-600
                           px-3 py-2 text-xs
                           font-medium text-white
                           hover:bg-red-500"
                    @click="clearHistory"
                >
                    Clear History
                </button>
            </div>
        </div>

        <!-- Operation statistics -->

        <div
            class="mt-5 grid grid-cols-2
                   gap-3 xl:grid-cols-4"
        >
            <div
                v-for="card in statCards"
                :key="card.title"
                class="min-w-0 rounded-lg
                       border border-slate-800
                       bg-slate-950/30 p-4"
            >
                <div
                    class="flex items-center
                           justify-between gap-2"
                >
                    <p
                        class="text-xs
                               text-slate-500"
                    >
                        {{ card.title }}
                    </p>

                    <component
                        :is="card.icon"
                        class="size-4 shrink-0"
                        :class="card.color"
                    />
                </div>

                <p
                    class="mt-2 text-lg
                           font-semibold
                           tabular-nums"
                    :class="card.color"
                >
                    {{ card.value }}
                </p>
            </div>
        </div>

        <!-- Search and filters -->

        <div
            class="mt-5 flex flex-col
                   gap-3 lg:flex-row"
        >
            <div class="relative min-w-0 flex-1">
                <Search
                    class="pointer-events-none
                           absolute left-3 top-1/2
                           size-4 -translate-y-1/2
                           text-slate-500"
                />

                <input
                    v-model="search"
                    type="search"
                    aria-label="Search operations"
                    placeholder="Search commands or keys..."
                    class="w-full rounded-lg
                           border border-slate-700
                           bg-slate-950/40
                           py-2.5 pl-9 pr-3
                           text-sm text-slate-200
                           outline-none
                           placeholder:text-slate-500
                           focus:border-indigo-500"
                />
            </div>

            <select
                v-model="statusFilter"
                aria-label="Filter operation status"
                class="rounded-lg border
                       border-slate-700
                       bg-slate-950/40
                       px-3 py-2.5 text-sm
                       text-slate-300 outline-none
                       focus:border-indigo-500"
            >
                <option value="all">
                    All Statuses
                </option>

                <option value="success">
                    Successful
                </option>

                <option value="failed">
                    Failed
                </option>
            </select>

            <select
                v-model="commandFilter"
                aria-label="Filter Redis command"
                class="rounded-lg border
                       border-slate-700
                       bg-slate-950/40
                       px-3 py-2.5 text-sm
                       text-slate-300 outline-none
                       focus:border-indigo-500"
            >
                <option value="all">
                    All Commands
                </option>

                <option
                    v-for="command in availableCommands"
                    :key="command"
                    :value="command"
                >
                    {{ command }}
                </option>
            </select>
        </div>

        <!-- Operation history table -->

        <div
            v-if="filteredOperations.length"
            class="mt-5 max-h-[500px]
                   overflow-auto rounded-lg
                   border border-slate-800"
        >
            <table
                class="w-full min-w-[650px]
                       text-left text-sm"
            >
                <thead
                    class="sticky top-0 z-10
                           bg-slate-950"
                >
                    <tr>
                        <th class="w-10 px-3 py-3">
                            <span class="sr-only">
                                Expand
                            </span>
                        </th>

                        <th
                            class="px-3 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Command
                        </th>

                        <th
                            class="px-3 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Key
                        </th>

                        <th
                            class="px-3 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Status
                        </th>

                        <th
                            class="px-3 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Latency
                        </th>

                        <th
                            class="px-3 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Time
                        </th>
                    </tr>
                </thead>

                <tbody
                    class="divide-y divide-slate-800"
                >
                    <template
                        v-for="operation
                            in filteredOperations"
                        :key="operation.id"
                    >
                        <!-- Operation row -->

                        <tr
                            class="transition
                                   hover:bg-slate-800/30"
                        >
                            <td class="px-3 py-3">
                                <button
                                    type="button"
                                    :aria-expanded="
                                        expandedId === operation.id
                                    "
                                    :aria-label="
                                        `Inspect ${operation.command} operation`
                                    "
                                    class="rounded p-1
                                           text-slate-500
                                           hover:bg-slate-800
                                           hover:text-white"
                                    @click="toggleExpanded(
                                        operation.id
                                    )"
                                >
                                    <ChevronDown
                                        v-if="expandedId
                                            === operation.id"
                                        class="size-4"
                                    />

                                    <ChevronRight
                                        v-else
                                        class="size-4"
                                    />
                                </button>
                            </td>

                            <td class="px-3 py-3">
                                <span
                                    class="rounded-md
                                           border
                                           border-indigo-500/20
                                           bg-indigo-500/10
                                           px-2 py-1
                                           font-mono text-xs
                                           text-indigo-400"
                                >
                                    {{ operation.command }}
                                </span>
                            </td>

                            <td class="px-3 py-3">
                                <span
                                    class="block max-w-48
                                           truncate font-mono
                                           text-xs
                                           text-slate-300"
                                    :title="operation.key"
                                >
                                    {{ operation.key }}
                                </span>
                            </td>

                            <td class="px-3 py-3">
                                <span
                                    v-if="operation.success"
                                    class="flex items-center
                                           gap-1.5 text-xs
                                           text-green-400"
                                >
                                    <CheckCircle2
                                        class="size-3.5"
                                    />

                                    Success
                                </span>

                                <span
                                    v-else
                                    class="flex items-center
                                           gap-1.5 text-xs
                                           text-red-400"
                                >
                                    <XCircle
                                        class="size-3.5"
                                    />

                                    Failed
                                </span>
                            </td>

                            <td
                                class="whitespace-nowrap
                                       px-3 py-3 text-xs
                                       tabular-nums
                                       text-cyan-400"
                            >
                                {{
                                    formatLatency(
                                        operation.latency_ms
                                    )
                                }}
                            </td>

                            <td
                                class="whitespace-nowrap
                                       px-3 py-3 text-xs
                                       text-slate-400"
                            >
                                {{
                                    formatTime(
                                        operation.executed_at
                                    )
                                }}
                            </td>
                        </tr>

                        <!-- Expanded operation details -->

                        <tr
                            v-if="expandedId
                                === operation.id"
                            class="bg-slate-950/30"
                        >
                            <td
                                colspan="6"
                                class="p-4"
                            >
                                <div class="space-y-4">

                                    <div>
                                        <p
                                            class="mb-2 text-xs
                                                   text-slate-500"
                                        >
                                            Executed Command
                                        </p>

                                        <pre
                                            class="max-h-40
                                                   overflow-auto
                                                   whitespace-pre-wrap
                                                   break-all
                                                   rounded-lg border
                                                   border-slate-800
                                                   bg-slate-950/50
                                                   p-3 font-mono
                                                   text-xs
                                                   text-indigo-400"
                                        >{{ getCommandPreview(operation) }}</pre>
                                    </div>

                                    <div>
                                        <p
                                            class="mb-2 text-xs
                                                   text-slate-500"
                                        >
                                            {{
                                                operation.success
                                                    ? 'Result'
                                                    : 'Error'
                                            }}
                                        </p>

                                        <pre
                                            class="max-h-52
                                                   overflow-auto
                                                   whitespace-pre-wrap
                                                   break-all
                                                   rounded-lg border
                                                   border-slate-800
                                                   bg-slate-950/50
                                                   p-3 font-mono
                                                   text-xs"
                                            :class="
                                                operation.success
                                                    ? 'text-green-400'
                                                    : 'text-red-400'
                                            "
                                        >{{ getOperationResult(operation) }}</pre>
                                    </div>

                                    <div
                                        class="grid grid-cols-1
                                               gap-3
                                               sm:grid-cols-2"
                                    >
                                        <div>
                                            <p
                                                class="text-xs
                                                       text-slate-500"
                                            >
                                                Executed At
                                            </p>

                                            <p
                                                class="mt-1
                                                       text-xs
                                                       text-slate-300"
                                            >
                                                {{
                                                    formatDate(
                                                        operation.executed_at
                                                    )
                                                }}
                                            </p>
                                        </div>

                                        <div>
                                            <p
                                                class="text-xs
                                                       text-slate-500"
                                            >
                                                Execution Latency
                                            </p>

                                            <p
                                                class="mt-1
                                                       text-xs
                                                       text-cyan-400"
                                            >
                                                {{
                                                    formatLatency(
                                                        operation.latency_ms
                                                    )
                                                }}
                                            </p>
                                        </div>
                                    </div>

                                    <p
                                        v-if="operation.status"
                                        class="text-xs
                                               text-slate-500"
                                    >
                                        HTTP Status:
                                        {{ operation.status }}
                                    </p>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Empty state -->

        <div
            v-else
            class="mt-5 flex min-h-52
                   flex-col items-center
                   justify-center rounded-lg
                   border border-dashed
                   border-slate-700/70
                   p-6 text-center"
        >
            <Terminal
                class="size-9 text-slate-600"
            />

            <p
                class="mt-3 text-sm
                       font-medium text-slate-300"
            >
                {{
                    operations.length
                        ? 'No matching operations'
                        : 'No operations recorded'
                }}
            </p>

            <p
                class="mt-2 max-w-sm
                       text-xs leading-relaxed
                       text-slate-500"
            >
                {{
                    operations.length
                        ? 'Try changing your search or filters.'
                        : 'Execute a Redis command using the Operations Playground to start recording activity.'
                }}
            </p>

            <button
                v-if="operations.length"
                type="button"
                class="mt-3 text-xs
                       text-indigo-400
                       hover:text-indigo-300"
                @click="resetFilters"
            >
                Clear Filters
            </button>
        </div>

        <!-- Footer -->

        <div
            class="mt-4 flex flex-wrap
                   items-center justify-between
                   gap-3 text-xs text-slate-500"
        >
            <p>
                Showing {{ filteredOperations.length }}
                of {{ operations.length }} operations
            </p>

            <p>
                Latest 100 operations · Session only
            </p>
        </div>
    </section>
</template>
