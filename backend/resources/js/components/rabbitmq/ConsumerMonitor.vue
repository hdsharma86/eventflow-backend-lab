<script setup>
import { ref, computed } from 'vue';

import {
    Users,
    Search,
    Activity,
    AlertTriangle,
    CheckCircle2,
    Layers,
} from 'lucide-vue-next';

const props = defineProps({
    queues: {
        type: Array,
        default: () => [],
    },
    loading: {
        type: Boolean,
        default: false,
    },
});

/*
|--------------------------------------------------------------------------
| Component state
|--------------------------------------------------------------------------
*/

const search = ref('');
const selectedFilter = ref('all');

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

function sumField(field) {
    const values = props.queues.map(queue => queue[field]);

    if (values.some(value => !Number.isFinite(value))) {
        return null;
    }

    return values.reduce((sum, value) => sum + value, 0);
}

/*
|--------------------------------------------------------------------------
| Consumer statistics
|--------------------------------------------------------------------------
*/

const queuesWithConsumers = computed(() => {
    return props.queues.filter(queue => queue.consumers > 0);
});

const queuesWithoutConsumers = computed(() => {
    return props.queues.filter(queue => queue.consumers === 0);
});

const stalledQueues = computed(() => {
    return props.queues.filter(queue =>
        queue.consumers === 0
        && queue.messages_ready > 0
    );
});

const statistics = computed(() => [
    {
        title: 'Registered Consumers',
        value: sumField('consumers'),
        color: 'text-indigo-400',
    },
    {
        title: 'Queues With Consumers',
        value: queuesWithConsumers.value.length,
        color: 'text-green-400',
    },
    {
        title: 'Queues Without Consumers',
        value: queuesWithoutConsumers.value.length,
        color: 'text-slate-300',
    },
    {
        title: 'Ready Messages',
        value: sumField('messages_ready'),
        color: 'text-amber-400',
    },
    {
        title: 'Unacknowledged',
        value: sumField('messages_unacknowledged'),
        color: 'text-sky-400',
    },
    {
        title: 'Backlogs Without Consumers',
        value: stalledQueues.value.length,
        color: 'text-red-400',
    },
]);

/*
|--------------------------------------------------------------------------
| Queue health
|--------------------------------------------------------------------------
*/

function getQueueStatus(queue) {
    if (!Number.isFinite(queue.consumers)) {
        return 'Unknown';
    }

    if (queue.consumers > 0) {
        return 'Consumers Registered';
    }

    if (queue.messages_ready > 0) {
        return 'No Consumer / Backlog';
    }

    if (!Number.isFinite(queue.messages_ready)) {
        return 'Unknown';
    }

    return 'Idle';
}

function getStatusClass(queue) {
    const status = getQueueStatus(queue);

    switch (status) {
        case 'Consumers Registered':
            return 'bg-green-500/10 text-green-400';

        case 'No Consumer / Backlog':
            return 'bg-red-500/10 text-red-400';

        case 'Idle':
            return 'bg-slate-800 text-slate-400';

        default:
            return 'bg-amber-500/10 text-amber-400';
    }
}

/*
|--------------------------------------------------------------------------
| Search and filters
|--------------------------------------------------------------------------
*/

const filteredQueues = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return props.queues.filter(queue => {
        const matchesSearch = !keyword
            || queue.name.toLowerCase().includes(keyword);

        let matchesFilter = true;

        switch (selectedFilter.value) {
            case 'active':
                matchesFilter = queue.consumers > 0;
                break;

            case 'inactive':
                matchesFilter = queue.consumers === 0;
                break;

            case 'stalled':
                matchesFilter =
                    queue.consumers === 0
                    && queue.messages_ready > 0;
                break;

            case 'unacknowledged':
                matchesFilter =
                    queue.messages_unacknowledged > 0;
                break;
        }

        return matchesSearch && matchesFilter;
    });
});

/*
|--------------------------------------------------------------------------
| Workload distribution
|--------------------------------------------------------------------------
*/

const workloadQueues = computed(() => {
    return props.queues
        .filter(queue =>
            Number.isFinite(queue.messages_ready)
            && Number.isFinite(queue.messages_unacknowledged)
        )
        .map(queue => ({
            ...queue,
            workload:
                queue.messages_ready
                + queue.messages_unacknowledged,
        }))
        .filter(queue => queue.workload > 0)
        .sort((a, b) => b.workload - a.workload)
        .slice(0, 8);
});

const maximumWorkload = computed(() => {
    return Math.max(
        1,
        ...workloadQueues.value.map(queue => queue.workload)
    );
});

function workloadPercentage(value) {
    return `${(value / maximumWorkload.value) * 100}%`;
}
</script>

<template>
    <div class="min-w-0 space-y-6">

        <!-- Section heading -->

        <div class="flex items-center gap-3">
            <div
                class="flex size-11 items-center
                       justify-center rounded-xl
                       bg-indigo-500/10 text-indigo-400"
            >
                <Users class="size-5" />
            </div>

            <div>
                <h2 class="text-lg font-semibold text-white">
                    Consumer Monitor
                </h2>

                <p class="mt-1 text-sm text-slate-400">
                    Monitor consumers and queue workloads.
                </p>
            </div>
        </div>

        <!-- Consumer statistics -->

        <section
            class="grid grid-cols-2 gap-4
                   lg:grid-cols-3 2xl:grid-cols-6"
        >
            <div
                v-for="card in statistics"
                :key="card.title"
                class="min-w-0 rounded-xl border
                       border-slate-800 bg-surface-900 p-4"
            >
                <p class="text-xs text-slate-400">
                    {{ card.title }}
                </p>

                <div
                    v-if="loading"
                    class="mt-3 h-7 w-16 animate-pulse
                           rounded bg-slate-800"
                />

                <p
                    v-else
                    class="mt-3 text-2xl font-semibold
                           tabular-nums"
                    :class="card.color"
                >
                    {{ formatNumber(card.value) }}
                </p>
            </div>
        </section>

        <!-- Queue backlog warnings -->

        <section
            v-if="!loading && stalledQueues.length"
            class="rounded-xl border border-amber-500/20
                   bg-amber-500/5 p-4"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle
                    class="mt-0.5 size-5 shrink-0 text-amber-400"
                />

                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-medium text-amber-400">
                        Queues Without Consumers
                    </h3>

                    <p class="mt-1 text-xs text-slate-400">
                        These queues contain ready messages
                        but have no registered consumers.
                    </p>

                    <div class="mt-4 space-y-2">
                        <div
                            v-for="queue in stalledQueues"
                            :key="queue.name"
                            class="flex flex-wrap items-center
                                   justify-between gap-2 rounded-lg
                                   bg-slate-900/60 p-3"
                        >
                            <span class="break-all text-sm text-slate-300">
                                {{ queue.name }}
                            </span>

                            <span class="text-xs text-amber-400">
                                {{ formatNumber(queue.messages_ready) }}
                                pending messages
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Workload chart -->

        <section
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div class="flex items-center gap-2">
                <Activity class="size-5 text-indigo-400" />

                <h3 class="font-semibold text-white">
                    Queue Workload Distribution
                </h3>
            </div>

            <p class="mt-1 text-xs text-slate-500">
                Top eight queues by current message backlog.
            </p>

            <!-- Legend -->

            <div class="mt-5 flex flex-wrap items-center gap-4">
                <div class="flex items-center gap-2">
                    <span class="size-2.5 rounded-sm bg-amber-500" />

                    <span class="text-xs text-slate-400">
                        Ready
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <span class="size-2.5 rounded-sm bg-sky-500" />

                    <span class="text-xs text-slate-400">
                        Unacknowledged
                    </span>
                </div>
            </div>

            <div
                v-if="loading"
                class="py-10 text-center text-sm text-slate-500"
            >
                Loading queue workload...
            </div>

            <div
                v-else-if="workloadQueues.length"
                class="mt-6 space-y-5"
            >
                <div
                    v-for="queue in workloadQueues"
                    :key="queue.name"
                >
                    <div
                        class="mb-2 flex flex-wrap items-center
                               justify-between gap-2"
                    >
                        <span class="break-all text-sm text-slate-300">
                            {{ queue.name }}
                        </span>

                        <div
                            class="flex items-center gap-3
                                   text-xs text-slate-500"
                        >
                            <span>
                                {{ formatNumber(queue.consumers) }}
                                consumers
                            </span>

                            <span class="text-slate-300">
                                {{ formatNumber(queue.workload) }}
                                messages
                            </span>
                        </div>
                    </div>

                    <div
                        class="flex h-3 w-full overflow-hidden
                               rounded-full bg-slate-800"
                    >
                        <div
                            class="h-full bg-amber-500
                                   transition-all duration-500"
                            :style="{
                                width: workloadPercentage(
                                    queue.messages_ready
                                ),
                            }"
                        />

                        <div
                            class="h-full bg-sky-500
                                   transition-all duration-500"
                            :style="{
                                width: workloadPercentage(
                                    queue.messages_unacknowledged
                                ),
                            }"
                        />
                    </div>
                </div>
            </div>

            <!-- Empty workload -->

            <div
                v-else
                class="flex flex-col items-center
                       justify-center py-12"
            >
                <CheckCircle2
                    class="size-9 text-slate-600"
                />

                <p class="mt-3 text-sm text-slate-400">
                    No non-zero queue workload reported.
                </p>
            </div>
        </section>

        <!-- Queue consumer list -->

        <section
            class="min-w-0 space-y-4 rounded-xl
                   border border-slate-800
                   bg-surface-900 p-5"
        >
            <div>
                <div class="flex items-center gap-2">
                    <Layers class="size-5 text-indigo-400" />

                    <h3 class="font-semibold text-white">
                        Queue Consumer Details
                    </h3>
                </div>

                <p class="mt-1 text-xs text-slate-500">
                    Consumer availability and message status
                    for each queue.
                </p>
            </div>

            <!-- Search and filter -->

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
                        placeholder="Search queues..."
                        class="w-full min-w-0 bg-transparent
                               text-sm text-slate-200
                               outline-none"
                    />
                </div>

                <select
                    v-model="selectedFilter"
                    class="rounded-lg border border-slate-700
                           bg-slate-900 px-3 py-2.5
                           text-sm text-slate-300"
                >
                    <option value="all">All Queues</option>

                    <option value="active">
                        With Consumers
                    </option>

                    <option value="inactive">
                        Without Consumers
                    </option>

                    <option value="stalled">
                        Backlog Without Consumers
                    </option>

                    <option value="unacknowledged">
                        With Unacknowledged Messages
                    </option>
                </select>
            </div>

            <!-- Consumer table -->

            <div
                class="overflow-hidden rounded-lg
                       border border-slate-800"
            >
                <div class="overflow-x-auto">
                    <table
                        class="w-full min-w-max
                               text-left text-sm"
                    >
                        <thead class="bg-slate-800/40 text-xs text-slate-400">
                            <tr>
                                <th class="px-4 py-3 font-medium">
                                    Queue
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    Consumers
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    Ready
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    Unacknowledged
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    Total
                                </th>

                                <th class="px-4 py-3 font-medium">
                                    Status
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-800">
                            <tr
                                v-for="queue in filteredQueues"
                                :key="queue.name"
                                class="hover:bg-slate-800/30"
                            >
                                <td class="px-4 py-4 text-slate-200">
                                    {{ queue.name }}
                                </td>

                                <td class="px-4 py-4 text-indigo-400">
                                    <div class="flex items-center gap-2">
                                        <Users class="size-4" />

                                        {{ formatNumber(queue.consumers) }}
                                    </div>
                                </td>

                                <td class="px-4 py-4 text-amber-400">
                                    {{
                                        formatNumber(
                                            queue.messages_ready
                                        )
                                    }}
                                </td>

                                <td class="px-4 py-4 text-sky-400">
                                    {{
                                        formatNumber(
                                            queue.messages_unacknowledged
                                        )
                                    }}
                                </td>

                                <td class="px-4 py-4 text-slate-200">
                                    {{ formatNumber(queue.messages) }}
                                </td>

                                <td class="px-4 py-4">
                                    <span
                                        class="rounded-md px-2 py-1 text-xs"
                                        :class="getStatusClass(queue)"
                                    >
                                        {{ getQueueStatus(queue) }}
                                    </span>
                                </td>
                            </tr>

                            <tr v-if="!filteredQueues.length">
                                <td
                                    colspan="6"
                                    class="p-10 text-center
                                           text-sm text-slate-500"
                                >
                                    {{
                                        loading
                                            ? 'Loading consumers...'
                                            : 'No matching queues found.'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div
                class="flex items-center justify-between
                       text-xs text-slate-500"
            >
                <span>
                    Showing {{ filteredQueues.length }}
                    of {{ queues.length }} queues
                </span>
            </div>
        </section>

    </div>
</template>
