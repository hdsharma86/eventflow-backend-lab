<script setup>
import {
    ref,
    computed,
    onUnmounted,
} from 'vue';

import {
    Layers,
    Search,
    Plus,
    Eye,
    X,
    ArrowRight,
    AlertCircle,
    Package,
    RefreshCw,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';
import BindingCreateModal from './BindingCreateModal.vue';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    queues: {
        type: Array,
        default: () => [],
    },

    loading: {
        type: Boolean,
        default: false,
    },
    exchanges: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits(['changed']);

const bindingModalOpen = ref(false);
/*
|--------------------------------------------------------------------------
| Explorer state
|--------------------------------------------------------------------------
*/

const search = ref('');
const selectedFilter = ref('all');

const selectedQueue = ref(null);
const queueDetails = ref(null);

const detailsLoading = ref(false);
const detailsError = ref(null);

let detailsController = null;

/*
|--------------------------------------------------------------------------
| Message inspection state
|--------------------------------------------------------------------------
*/

const messages = ref([]);

const inspectionLimit = ref(10);
const inspecting = ref(false);
const inspectionError = ref(null);
const inspectionCompleted = ref(false);

/*
|--------------------------------------------------------------------------
| Create queue state
|--------------------------------------------------------------------------
*/

const createFormOpen = ref(false);
const creating = ref(false);

const createError = ref(null);
const createSuccess = ref(null);

const form = ref({
    name: '',
    durable: true,
    message_ttl: '',
    max_priority: '',
});

/*
|--------------------------------------------------------------------------
| Filter queues
|--------------------------------------------------------------------------
*/

const filteredQueues = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return props.queues.filter(queue => {
        const matchesSearch = !keyword
            || queue.name.toLowerCase().includes(keyword);

        let matchesFilter = true;

        switch (selectedFilter.value) {
            case 'ready':
                matchesFilter = queue.messages_ready > 0;
                break;

            case 'unacked':
                matchesFilter =
                    queue.messages_unacknowledged > 0;
                break;

            case 'no_consumers':
                matchesFilter = queue.consumers === 0;
                break;

            case 'lab':
                matchesFilter = queue.is_lab_resource;
                break;
        }

        return matchesSearch && matchesFilter;
    });
});

/*
|--------------------------------------------------------------------------
| Determine inspection availability
|--------------------------------------------------------------------------
*/

const canInspectMessages = computed(() => {
    if (!queueDetails.value) {
        return false;
    }

    return queueDetails.value.name.startsWith('eventflow.')
        && queueDetails.value.consumers === 0
        && queueDetails.value.messages_unacknowledged === 0
        && !inspecting.value;
});

const canCreateBinding = computed(() => {
    return Boolean(
        selectedQueue.value?.name?.startsWith('eventflow.lab.')
    );
});

/*
|--------------------------------------------------------------------------
| Inspect queue details
|--------------------------------------------------------------------------
*/

async function inspectQueue(queue) {
    if (inspecting.value) {
        return;
    }

    detailsController?.abort();

    const controller = new AbortController();

    detailsController = controller;

    selectedQueue.value = queue;
    queueDetails.value = null;

    detailsLoading.value = true;
    detailsError.value = null;

    messages.value = [];
    inspectionError.value = null;
    inspectionCompleted.value = false;

    try {
        const response = await rabbitmqApi.getQueueDetails(
            queue.name,
            controller.signal
        );

        if (detailsController === controller) {
            queueDetails.value = response;
        }

    } catch (exception) {
        if (
            exception.name !== 'AbortError'
            && detailsController === controller
        ) {
            detailsError.value = exception.message;
        }

    } finally {
        if (detailsController === controller) {
            detailsLoading.value = false;
        }
    }
}

function closeDetails() {
    if (inspecting.value) {
        return;
    }

    detailsController?.abort();

    detailsController = null;
    selectedQueue.value = null;
    queueDetails.value = null;

    detailsLoading.value = false;
    detailsError.value = null;

    messages.value = [];
    inspectionError.value = null;
    inspectionCompleted.value = false;
}

function handleBindingCreated(result) {
    bindingModalOpen.value = false;

    emit('changed');

    if (selectedQueue.value) {
        inspectQueue(selectedQueue.value);
    }
}

/*
|--------------------------------------------------------------------------
| Inspect messages
|--------------------------------------------------------------------------
*/

async function inspectMessages() {
    if (!canInspectMessages.value) {
        return;
    }

    inspecting.value = true;
    inspectionError.value = null;
    inspectionCompleted.value = false;

    const queueName = selectedQueue.value.name;

    try {
        const result = await rabbitmqApi.inspectMessages(
            queueName,
            Number(inspectionLimit.value)
        );

        messages.value = result.messages ?? [];

        inspectionCompleted.value = true;

        emit('changed');

    } catch (exception) {
        messages.value = [];

        inspectionError.value = exception.message
            || 'Unable to inspect queue messages.';

    } finally {
        inspecting.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Create queue
|--------------------------------------------------------------------------
*/

function openCreateForm() {
    createError.value = null;
    createSuccess.value = null;
    createFormOpen.value = true;
}

function closeCreateForm() {
    if (!creating.value) {
        createFormOpen.value = false;
        createError.value = null;
    }
}

async function createQueue() {
    if (creating.value) {
        return;
    }

    const name = form.value.name.trim();

    if (!name) {
        createError.value = 'Enter a queue name.';

        return;
    }

    creating.value = true;
    createError.value = null;
    createSuccess.value = null;

    try {
        const result = await rabbitmqApi.createQueue({
            name: `eventflow.lab.${name}`,

            durable: form.value.durable,

            message_ttl: form.value.message_ttl === ''
                ? null
                : Number(form.value.message_ttl),

            max_priority: form.value.max_priority === ''
                ? null
                : Number(form.value.max_priority),
        });

        createSuccess.value =
            `Queue ${result.name} declared successfully.`;

        form.value = {
            name: '',
            durable: true,
            message_ttl: '',
            max_priority: '',
        };

        createFormOpen.value = false;

        emit('changed');

    } catch (exception) {
        createError.value = exception.message
            || 'Unable to create queue.';

    } finally {
        creating.value = false;
    }
}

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

function formatBody(message) {
    if (
        message.body_encoding !== 'utf-8'
        || message.preview_limited
    ) {
        return message.body;
    }

    try {
        return JSON.stringify(
            JSON.parse(message.body),
            null,
            2
        );

    } catch {
        return message.body;
    }
}

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/

onUnmounted(() => {
    detailsController?.abort();
});
</script>

<template>
    <div class="min-w-0 space-y-5">

        <!-- Section heading -->

        <div
            class="flex flex-col gap-4
                   sm:flex-row sm:items-center
                   sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2">
                    <Layers class="size-5 text-indigo-400" />

                    <h2 class="text-lg font-semibold text-white">
                        Queue Explorer
                    </h2>
                </div>

                <p class="mt-1 text-sm text-slate-400">
                    Monitor queues, messages, consumers
                    and queue configurations.
                </p>
            </div>

            <button
                type="button"
                class="flex items-center justify-center
                       gap-2 rounded-lg bg-indigo-600
                       px-4 py-2.5 text-sm font-medium
                       text-white hover:bg-indigo-500"
                @click="openCreateForm"
            >
                <Plus class="size-4" />

                Create Queue
            </button>
        </div>

        <!-- Success feedback -->

        <div
            v-if="createSuccess"
            role="status"
            class="flex items-center justify-between
                   gap-3 rounded-lg border
                   border-green-500/20 bg-green-500/5
                   p-3 text-sm text-green-400"
        >
            {{ createSuccess }}

            <button
                type="button"
                aria-label="Dismiss success message"
                @click="createSuccess = null"
            >
                <X class="size-4" />
            </button>
        </div>

        <!-- Create queue form -->

        <section
            v-if="createFormOpen"
            class="rounded-xl border border-slate-700
                   bg-surface-900 p-5"
        >
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-white">
                    Create Lab Queue
                </h3>

                <button
                    type="button"
                    aria-label="Close create queue form"
                    :disabled="creating"
                    class="text-slate-400 hover:text-white"
                    @click="closeCreateForm"
                >
                    <X class="size-5" />
                </button>
            </div>

            <form
                class="mt-5 space-y-5"
                @submit.prevent="createQueue"
            >
                <div>
                    <label class="text-xs text-slate-400">
                        Queue Name
                    </label>

                    <div
                        class="mt-2 flex min-w-0
                               overflow-hidden rounded-lg
                               border border-slate-700"
                    >
                        <span
                            class="shrink-0 border-r
                                   border-slate-700
                                   bg-slate-800 px-3 py-2.5
                                   text-sm text-slate-400"
                        >
                            eventflow.lab.
                        </span>

                        <input
                            v-model="form.name"
                            type="text"
                            maxlength="241"
                            placeholder="demo.notifications"
                            required
                            class="min-w-0 flex-1
                                   bg-transparent px-3 py-2.5
                                   text-sm text-white outline-none"
                        />
                    </div>
                </div>

                <div
                    class="grid grid-cols-1
                           gap-4 md:grid-cols-2"
                >
                    <!-- Message TTL -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Message TTL (milliseconds)
                        </label>

                        <input
                            v-model.number="form.message_ttl"
                            type="number"
                            min="0"
                            max="86400000"
                            placeholder="No expiration"
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        />

                        <p class="mt-2 text-xs text-slate-500">
                            Leave empty to disable queue-level TTL.
                        </p>
                    </div>

                    <!-- Maximum priority -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Maximum Priority
                        </label>

                        <select
                            v-model="form.max_priority"
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        >
                            <option value="">
                                Priority disabled
                            </option>

                            <option
                                v-for="number in 5"
                                :key="number"
                                :value="number"
                            >
                                {{ number }}
                            </option>
                        </select>
                    </div>
                </div>

                <label
                    class="flex cursor-pointer items-center
                           gap-2 text-sm text-slate-300"
                >
                    <input
                        v-model="form.durable"
                        type="checkbox"
                        class="size-4 accent-indigo-500"
                    />

                    Durable queue
                </label>

                <p
                    v-if="createError"
                    role="alert"
                    class="flex items-center gap-2
                           text-sm text-red-400"
                >
                    <AlertCircle class="size-4 shrink-0" />

                    {{ createError }}
                </p>

                <div class="flex justify-end gap-3">
                    <button
                        type="button"
                        :disabled="creating"
                        class="rounded-lg border
                               border-slate-700 px-4 py-2
                               text-sm text-slate-300
                               hover:bg-slate-800"
                        @click="closeCreateForm"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        :disabled="creating"
                        class="rounded-lg bg-indigo-600
                               px-4 py-2 text-sm font-medium
                               text-white hover:bg-indigo-500
                               disabled:opacity-50"
                    >
                        {{
                            creating
                                ? 'Creating...'
                                : 'Create Queue'
                        }}
                    </button>
                </div>
            </form>
        </section>

        <!-- Search and filters -->

        <section
            class="flex flex-wrap items-center gap-3
                   rounded-xl border border-slate-800
                   bg-surface-900 p-4"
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
                    placeholder="Search queues..."
                    class="w-full min-w-0 bg-transparent
                           text-sm text-slate-200
                           outline-none
                           placeholder:text-slate-500"
                />
            </div>

            <select
                v-model="selectedFilter"
                class="rounded-lg border border-slate-700
                       bg-slate-900 px-3 py-2.5
                       text-sm text-slate-300"
            >
                <option value="all">All Queues</option>
                <option value="ready">With Ready Messages</option>
                <option value="unacked">With Unacked Messages</option>
                <option value="no_consumers">Without Consumers</option>
                <option value="lab">Interactive Lab Queues</option>
            </select>

            <span class="text-xs text-slate-500">
                {{ filteredQueues.length }} / {{ queues.length }} queues
            </span>
        </section>

        <!-- Queue table -->

        <section
            class="min-w-0 overflow-hidden
                   rounded-xl border border-slate-800
                   bg-surface-900"
        >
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
                            <th class="px-5 py-4 font-medium">
                                Queue
                            </th>

                            <th class="px-5 py-4 font-medium">
                                State
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Ready
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Unacked
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Total
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Consumers
                            </th>

                            <th class="px-5 py-4 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>

                    <tbody v-if="loading">
                        <tr>
                            <td colspan="7" class="p-10 text-center text-slate-500">
                                Loading queues...
                            </td>
                        </tr>
                    </tbody>

                    <tbody
                        v-else
                        class="divide-y divide-slate-800"
                    >
                        <tr
                            v-for="queue in filteredQueues"
                            :key="queue.name"
                            class="transition
                                   hover:bg-slate-800/30"
                        >
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <Layers
                                        class="size-4 shrink-0
                                               text-indigo-400"
                                    />

                                    <div>
                                        <p class="font-medium text-slate-200">
                                            {{ queue.name }}
                                        </p>

                                        <p class="mt-1 text-xs text-slate-500">
                                            {{ queue.type }}
                                            · {{ queue.durable ? 'Durable' : 'Transient' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="rounded-md px-2 py-1 text-xs"
                                    :class="{
                                        'bg-green-500/10 text-green-400':
                                            queue.state === 'running',

                                        'bg-slate-800 text-slate-400':
                                            queue.state !== 'running',
                                    }"
                                >
                                    {{ queue.state }}
                                </span>
                            </td>

                            <td class="px-5 py-4 tabular-nums text-amber-400">
                                {{ formatNumber(queue.messages_ready) }}
                            </td>

                            <td class="px-5 py-4 tabular-nums text-sky-400">
                                {{ formatNumber(queue.messages_unacknowledged) }}
                            </td>

                            <td class="px-5 py-4 tabular-nums text-slate-200">
                                {{ formatNumber(queue.messages) }}
                            </td>

                            <td class="px-5 py-4 tabular-nums text-green-400">
                                {{ formatNumber(queue.consumers) }}
                            </td>

                            <td class="px-5 py-4 text-right">
                                <button
                                    type="button"
                                    :disabled="inspecting"
                                    class="inline-flex items-center
                                           gap-2 rounded-lg
                                           border border-slate-700
                                           px-3 py-2 text-xs
                                           text-slate-300
                                           hover:bg-slate-800
                                           disabled:opacity-50"
                                    @click="inspectQueue(queue)"
                                >
                                    <Eye class="size-3.5" />

                                    Inspect
                                </button>
                            </td>
                        </tr>

                        <tr v-if="!filteredQueues.length">
                            <td colspan="7" class="p-10 text-center text-slate-500">
                                No matching queues found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Queue details -->

        <section
            v-if="selectedQueue"
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div
                class="flex flex-wrap items-center
                       justify-between gap-3"
            >
                <div>
                    <h3 class="break-all font-semibold text-white">
                        {{ selectedQueue.name }}
                    </h3>

                    <p class="mt-1 text-xs text-slate-500">
                        Queue Details
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        aria-label="Refresh queue details"
                        :disabled="inspecting || detailsLoading"
                        class="text-slate-400 hover:text-white"
                        @click="inspectQueue(selectedQueue)"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{
                                'animate-spin': detailsLoading,
                            }"
                        />
                    </button>

                    <button
                        type="button"
                        aria-label="Close queue details"
                        :disabled="inspecting"
                        class="text-slate-400 hover:text-white"
                        @click="closeDetails"
                    >
                        <X class="size-5" />
                    </button>
                </div>
            </div>

            <p
                v-if="detailsLoading"
                class="py-8 text-center text-sm text-slate-500"
            >
                Loading queue details...
            </p>

            <p
                v-else-if="detailsError"
                role="alert"
                class="mt-5 text-sm text-red-400"
            >
                {{ detailsError }}
            </p>

            <template v-else-if="queueDetails">

                <!-- Queue metrics -->

                <div
                    class="mt-5 grid grid-cols-2
                           gap-3 lg:grid-cols-4"
                >
                    <div
                        v-for="item in [
                            {
                                label: 'Ready',
                                value: queueDetails.messages_ready,
                            },
                            {
                                label: 'Unacknowledged',
                                value: queueDetails.messages_unacknowledged,
                            },
                            {
                                label: 'Total Messages',
                                value: queueDetails.messages,
                            },
                            {
                                label: 'Consumers',
                                value: queueDetails.consumers,
                            },
                        ]"
                        :key="item.label"
                        class="rounded-lg bg-slate-800/40 p-4"
                    >
                        <p class="text-xs text-slate-400">
                            {{ item.label }}
                        </p>

                        <p class="mt-2 text-xl font-semibold text-white">
                            {{ formatNumber(item.value) }}
                        </p>
                    </div>
                </div>

                <!-- Queue configuration -->

                <div
                    class="mt-5 grid grid-cols-1 gap-4
                           sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div>
                        <p class="text-xs text-slate-500">
                            Durable
                        </p>

                        <p class="mt-1 text-sm text-slate-200">
                            {{ queueDetails.durable ? 'Yes' : 'No' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">
                            Message TTL
                        </p>

                        <p class="mt-1 text-sm text-slate-200">
                            {{
                                queueDetails.message_ttl !== null
                                    ? `${queueDetails.message_ttl} ms`
                                    : 'Not configured'
                            }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">
                            Maximum Priority
                        </p>

                        <p class="mt-1 text-sm text-slate-200">
                            {{ queueDetails.max_priority ?? 'Not configured' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">
                            Dead-Letter Exchange
                        </p>

                        <p class="mt-1 break-all text-sm text-slate-200">
                            {{
                                queueDetails.dead_letter_exchange === ''
                                    ? 'Default Exchange'
                                    : queueDetails.dead_letter_exchange
                                        ?? 'Not configured'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Queue bindings -->

                <div class="mt-6 border-t border-slate-800 pt-5">
                    <div class="flex items-center justify-between gap-3">

                        <h4 class="text-sm font-semibold text-white">
                            Exchange Bindings
                        </h4>

                        <button
                            v-if="canCreateBinding"
                            type="button"
                            class="flex items-center gap-2
                                rounded-lg border border-indigo-500/30
                                bg-indigo-500/10 px-3 py-2
                                text-xs font-medium text-indigo-400
                                transition hover:bg-indigo-500/20"
                            @click="bindingModalOpen = true"
                        >
                            <Plus class="size-4" />

                            Create Binding
                        </button>

                    </div>

                    <div class="mt-3 space-y-2">
                        <div
                            v-for="(binding, index) in queueDetails.bindings"
                            :key="index"
                            class="flex flex-wrap items-center
                                   gap-3 rounded-lg
                                   border border-slate-800 p-3"
                        >
                            <span class="text-sm text-orange-400">
                                {{ binding.source || 'Default Exchange' }}
                            </span>

                            <ArrowRight
                                class="size-4 text-slate-600"
                            />

                            <span
                                class="rounded bg-slate-800
                                       px-2 py-1 text-xs
                                       text-slate-300"
                            >
                                {{ binding.routing_key || '(empty)' }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Message inspection -->

                <div class="mt-6 border-t border-slate-800 pt-5">
                    <div
                        class="flex flex-wrap items-center
                               justify-between gap-3"
                    >
                        <div>
                            <h4 class="font-semibold text-white">
                                Message Inspection
                            </h4>

                            <p class="mt-1 text-xs text-slate-500">
                                Fetch and requeue messages
                                for inspection.
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            <input
                                v-model.number="inspectionLimit"
                                type="number"
                                min="1"
                                max="100"
                                aria-label="Message inspection limit"
                                class="w-20 rounded-lg border
                                       border-slate-700
                                       bg-slate-900 px-3 py-2
                                       text-sm text-slate-200"
                            />

                            <button
                                type="button"
                                :disabled="!canInspectMessages"
                                class="flex items-center gap-2
                                       rounded-lg bg-indigo-600
                                       px-4 py-2 text-sm
                                       text-white
                                       hover:bg-indigo-500
                                       disabled:opacity-40"
                                @click="inspectMessages"
                            >
                                <Package class="size-4" />

                                {{
                                    inspecting
                                        ? 'Inspecting...'
                                        : 'Inspect Messages'
                                }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="!canInspectMessages && !inspecting"
                        class="mt-4 rounded-lg
                               bg-amber-500/5
                               p-3 text-xs text-amber-400"
                    >
                        Message inspection requires an EventFlow
                        queue without active consumers or
                        unacknowledged messages.
                        Refresh queue details after stopping workers.
                    </div>

                    <p
                        v-else
                        class="mt-3 text-xs text-slate-500"
                    >
                        Inspected messages are requeued. Their
                        delivery order and redelivery metadata
                        may change.
                    </p>

                    <p
                        v-if="inspectionError"
                        role="alert"
                        class="mt-4 text-sm text-red-400"
                    >
                        {{ inspectionError }}
                    </p>

                    <p
                        v-if="inspectionCompleted"
                        class="mt-4 text-xs text-green-400"
                    >
                        {{ messages.length }}
                        messages inspected and requeued.
                    </p>

                    <!-- Inspected message list -->

                    <div class="mt-4 space-y-3">
                        <article
                            v-for="(message, index) in messages"
                            :key="index"
                            class="rounded-lg border
                                   border-slate-800 p-4"
                        >
                            <div
                                class="flex items-center
                                       justify-between gap-3"
                            >
                                <p class="text-sm font-medium text-white">
                                    Message #{{ index + 1 }}
                                </p>

                                <span class="text-xs text-slate-500">
                                    {{ message.body_size }} bytes
                                </span>
                            </div>

                            <div
                                class="mt-3 space-y-1
                                       break-all text-xs
                                       text-slate-400"
                            >
                                <p>
                                    Message ID:
                                    {{ message.message_id ?? '—' }}
                                </p>

                                <p>
                                    Correlation ID:
                                    {{ message.correlation_id ?? '—' }}
                                </p>

                                <p>
                                    Priority:
                                    {{ message.priority }}
                                </p>

                                <p>
                                    Routing key:
                                    {{ message.routing_key }}
                                </p>
                            </div>

                            <p
                                class="mb-2 mt-4
                                       text-xs font-medium
                                       text-slate-400"
                            >
                                Message Body
                                ({{ message.body_encoding }})
                            </p>

                            <pre
                                class="max-h-64 overflow-auto
                                       rounded-lg bg-slate-950
                                       p-3 text-xs text-green-400"
                            >{{ formatBody(message) }}</pre>

                            <p
                                v-if="message.preview_limited"
                                class="mt-2 text-xs text-amber-400"
                            >
                                Message body preview truncated.
                            </p>

                            <template
                                v-if="Object.keys(message.headers ?? {}).length"
                            >
                                <p
                                    class="mb-2 mt-4
                                           text-xs font-medium
                                           text-slate-400"
                                >
                                    Application Headers
                                </p>

                                <pre
                                    class="max-h-64 overflow-auto
                                           rounded-lg bg-slate-950
                                           p-3 text-xs text-slate-300"
                                >{{ JSON.stringify(message.headers, null, 2) }}</pre>
                            </template>
                        </article>
                    </div>

                    <p
                        v-if="inspectionCompleted && !messages.length"
                        class="p-5 text-center text-sm text-slate-500"
                    >
                        No ready messages found in this queue.
                    </p>
                </div>

            </template>
        </section>

    </div>

    <BindingCreateModal
        :open="bindingModalOpen"
        :queue="selectedQueue?.name ?? ''"
        :exchanges="exchanges"
        @close="bindingModalOpen = false"
        @created="handleBindingCreated"
    />
</template>
