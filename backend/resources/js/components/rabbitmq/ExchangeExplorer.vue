<script setup>
import {
    ref,
    computed,
    onUnmounted,
} from 'vue';

import {
    GitBranch,
    Search,
    Plus,
    Eye,
    X,
    ArrowRight,
    AlertCircle,
    RefreshCw,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    exchanges: {
        type: Array,
        default: () => [],
    },

    loading: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['changed']);

/*
|--------------------------------------------------------------------------
| Explorer state
|--------------------------------------------------------------------------
*/

const search = ref('');
const selectedType = ref('all');
const selectedResource = ref('all');

const selectedExchange = ref(null);
const exchangeDetails = ref(null);

const detailsLoading = ref(false);
const detailsError = ref(null);

let detailsController = null;

/*
|--------------------------------------------------------------------------
| Create exchange state
|--------------------------------------------------------------------------
*/

const createFormOpen = ref(false);

const creating = ref(false);

const createError = ref(null);
const createSuccess = ref(null);

const form = ref({
    name: '',
    type: 'direct',
    durable: true,
});

/*
|--------------------------------------------------------------------------
| Exchange types
|--------------------------------------------------------------------------
*/

const exchangeTypes = [
    'direct',
    'fanout',
    'topic',
    'headers',
];

const typeColors = {
    direct: 'bg-indigo-500/10 text-indigo-400',
    fanout: 'bg-orange-500/10 text-orange-400',
    topic: 'bg-green-500/10 text-green-400',
    headers: 'bg-violet-500/10 text-violet-400',
};

const typeDescriptions = {
    direct: 'Routes messages using an exact routing key match.',

    fanout: 'Broadcasts messages to every bound queue.',

    topic: 'Routes messages using wildcard-based binding patterns.',

    headers: 'Routes messages according to application header attributes.',
};

/*
|--------------------------------------------------------------------------
| Filter exchanges
|--------------------------------------------------------------------------
*/

const filteredExchanges = computed(() => {
    const keyword = search.value.trim().toLowerCase();

    return props.exchanges.filter(exchange => {
        const matchesSearch = !keyword
            || exchange.display_name.toLowerCase()
                .includes(keyword);

        const matchesType = selectedType.value === 'all'
            || exchange.type === selectedType.value;

        let matchesResource = true;

        if (selectedResource.value === 'builtin') {
            matchesResource = exchange.is_builtin;
        }

        if (selectedResource.value === 'native') {
            matchesResource = !exchange.is_builtin
                && !exchange.is_lab_resource;
        }

        if (selectedResource.value === 'lab') {
            matchesResource = exchange.is_lab_resource;
        }

        return matchesSearch
            && matchesType
            && matchesResource;
    });
});

/*
|--------------------------------------------------------------------------
| Exchange inspection
|--------------------------------------------------------------------------
*/

async function inspectExchange(exchange) {
    detailsController?.abort();

    const controller = new AbortController();

    detailsController = controller;

    selectedExchange.value = exchange;

    exchangeDetails.value = null;
    detailsError.value = null;
    detailsLoading.value = true;

    try {
        const response = await rabbitmqApi.getExchangeDetails(
            exchange.name,
            controller.signal
        );

        if (detailsController === controller) {
            exchangeDetails.value = response;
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
    detailsController?.abort();
    detailsController = null;

    selectedExchange.value = null;
    exchangeDetails.value = null;

    detailsLoading.value = false;
    detailsError.value = null;
}

/*
|--------------------------------------------------------------------------
| Create exchange
|--------------------------------------------------------------------------
*/

function openCreateForm() {
    createError.value = null;
    createSuccess.value = null;

    createFormOpen.value = true;
}

function closeCreateForm() {
    if (creating.value) {
        return;
    }

    createFormOpen.value = false;
    createError.value = null;
}

async function createExchange() {
    if (creating.value) {
        return;
    }

    const name = form.value.name.trim();

    if (!name) {
        createError.value = 'Enter an exchange name.';

        return;
    }

    creating.value = true;

    createError.value = null;
    createSuccess.value = null;

    try {
        const result = await rabbitmqApi.createExchange({
            name: `eventflow.lab.${name}`,
            type: form.value.type,
            durable: form.value.durable,
        });

        createSuccess.value =
            `Exchange ${result.name} declared successfully.`;

        form.value = {
            name: '',
            type: 'direct',
            durable: true,
        };

        createFormOpen.value = false;

        emit('changed');

    } catch (exception) {
        createError.value = exception.message
            || 'Unable to create exchange.';

    } finally {
        creating.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function resourceLabel(exchange) {
    if (exchange.is_builtin) {
        return 'Built-in';
    }

    if (exchange.is_lab_resource) {
        return 'Interactive lab';
    }

    return 'Existing custom';
}

function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-IN', {
        maximumFractionDigits: 2,
    }).format(value);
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
                    <GitBranch class="size-5 text-orange-400" />

                    <h2 class="text-lg font-semibold text-white">
                        Exchange Explorer
                    </h2>
                </div>

                <p class="mt-1 text-sm text-slate-400">
                    Explore exchanges, routing behaviour
                    and queue bindings.
                </p>
            </div>

            <button
                type="button"
                class="flex items-center justify-center
                       gap-2 rounded-lg bg-indigo-600
                       px-4 py-2.5 text-sm font-medium
                       text-white transition
                       hover:bg-indigo-500"
                @click="openCreateForm"
            >
                <Plus class="size-4" />

                Create Exchange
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

        <!-- Create exchange form -->

        <section
            v-if="createFormOpen"
            class="rounded-xl border border-slate-700
                   bg-surface-900 p-5"
        >
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-white">
                    Create Lab Exchange
                </h3>

                <button
                    type="button"
                    aria-label="Close create exchange form"
                    :disabled="creating"
                    class="text-slate-400 hover:text-white"
                    @click="closeCreateForm"
                >
                    <X class="size-5" />
                </button>
            </div>

            <form
                class="mt-5 space-y-5"
                @submit.prevent="createExchange"
            >
                <div
                    class="grid grid-cols-1 gap-4
                           lg:grid-cols-2"
                >
                    <!-- Exchange name -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Exchange Name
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
                                placeholder="demo.topic"
                                required
                                class="min-w-0 flex-1
                                       bg-transparent px-3 py-2.5
                                       text-sm text-white
                                       outline-none"
                            />
                        </div>
                    </div>

                    <!-- Exchange type -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Exchange Type
                        </label>

                        <select
                            v-model="form.type"
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200
                                   outline-none"
                        >
                            <option
                                v-for="type in exchangeTypes"
                                :key="type"
                                :value="type"
                            >
                                {{ type }}
                            </option>
                        </select>
                    </div>
                </div>

                <div
                    class="rounded-lg border
                           border-orange-500/10
                           bg-orange-500/5 p-3
                           text-xs text-orange-300"
                >
                    {{ typeDescriptions[form.type] }}
                </div>

                <label
                    class="flex cursor-pointer
                           items-center gap-2
                           text-sm text-slate-300"
                >
                    <input
                        v-model="form.durable"
                        type="checkbox"
                        class="size-4 accent-indigo-500"
                    />

                    Durable exchange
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
                                : 'Create Exchange'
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
                class="flex min-w-0 flex-1
                       items-center gap-2 rounded-lg
                       border border-slate-700 px-3 py-2.5"
            >
                <Search class="size-4 shrink-0 text-slate-500" />

                <input
                    v-model="search"
                    type="text"
                    placeholder="Search exchanges..."
                    class="min-w-0 w-full bg-transparent
                           text-sm text-slate-200
                           outline-none
                           placeholder:text-slate-500"
                />
            </div>

            <select
                v-model="selectedType"
                class="rounded-lg border
                       border-slate-700 bg-slate-900
                       px-3 py-2.5 text-sm text-slate-300"
            >
                <option value="all">
                    All Types
                </option>

                <option
                    v-for="type in exchangeTypes"
                    :key="type"
                    :value="type"
                >
                    {{ type }}
                </option>
            </select>

            <select
                v-model="selectedResource"
                class="rounded-lg border
                       border-slate-700 bg-slate-900
                       px-3 py-2.5 text-sm text-slate-300"
            >
                <option value="all">All Resources</option>
                <option value="builtin">Built-in</option>
                <option value="native">Existing Custom</option>
                <option value="lab">Interactive Lab</option>
            </select>

            <span class="text-xs text-slate-500">
                {{ filteredExchanges.length }}
                / {{ exchanges.length }} exchanges
            </span>
        </section>

        <!-- Exchange table -->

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
                                Exchange
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Type
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Resource
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Durable
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Publish In
                            </th>

                            <th class="px-5 py-4 font-medium">
                                Publish Out
                            </th>

                            <th class="px-5 py-4 text-right font-medium">
                                Actions
                            </th>
                        </tr>
                    </thead>

                    <tbody v-if="loading">
                        <tr>
                            <td
                                colspan="7"
                                class="p-10 text-center
                                       text-slate-500"
                            >
                                Loading exchanges...
                            </td>
                        </tr>
                    </tbody>

                    <tbody
                        v-else
                        class="divide-y divide-slate-800"
                    >
                        <tr
                            v-for="exchange in filteredExchanges"
                            :key="exchange.name"
                            class="transition
                                   hover:bg-slate-800/30"
                        >
                            <td class="px-5 py-4">
                                <div
                                    class="flex items-center gap-3"
                                >
                                    <GitBranch
                                        class="size-4 shrink-0
                                               text-orange-400"
                                    />

                                    <span
                                        class="font-medium
                                               text-slate-200"
                                    >
                                        {{ exchange.display_name }}
                                    </span>
                                </div>
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="rounded-md
                                           px-2.5 py-1
                                           text-xs font-medium"
                                    :class="typeColors[exchange.type]
                                        ?? 'bg-slate-800 text-slate-400'"
                                >
                                    {{ exchange.type }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-xs text-slate-400">
                                {{ resourceLabel(exchange) }}
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="text-xs"
                                    :class="{
                                        'text-green-400': exchange.durable,
                                        'text-slate-500': !exchange.durable,
                                    }"
                                >
                                    {{ exchange.durable ? 'Yes' : 'No' }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-slate-300">
                                {{
                                    formatNumber(
                                        exchange.message_stats?.publish_in
                                    )
                                }}
                            </td>

                            <td class="px-5 py-4 text-slate-300">
                                {{
                                    formatNumber(
                                        exchange.message_stats?.publish_out
                                    )
                                }}
                            </td>

                            <td class="px-5 py-4 text-right">
                                <button
                                    type="button"
                                    class="inline-flex items-center
                                           gap-2 rounded-lg
                                           border border-slate-700
                                           px-3 py-2 text-xs
                                           text-slate-300
                                           hover:bg-slate-800"
                                    @click="inspectExchange(exchange)"
                                >
                                    <Eye class="size-3.5" />

                                    Inspect
                                </button>
                            </td>
                        </tr>

                        <tr v-if="!filteredExchanges.length">
                            <td
                                colspan="7"
                                class="p-10 text-center
                                       text-sm text-slate-500"
                            >
                                No matching exchanges found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Exchange details panel -->

        <section
            v-if="selectedExchange"
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div
                class="flex flex-wrap items-center
                       justify-between gap-3"
            >
                <div>
                    <h3 class="font-semibold text-white">
                        {{ selectedExchange.display_name }}
                    </h3>

                    <p class="mt-1 text-xs text-slate-500">
                        Exchange Properties and Bindings
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        :disabled="detailsLoading"
                        aria-label="Refresh exchange details"
                        class="text-slate-400 hover:text-white"
                        @click="inspectExchange(selectedExchange)"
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
                        aria-label="Close exchange details"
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
                Loading exchange details...
            </p>

            <p
                v-else-if="detailsError"
                role="alert"
                class="mt-4 text-sm text-red-400"
            >
                {{ detailsError }}
            </p>

            <template v-else-if="exchangeDetails">

                <!-- Exchange properties -->

                <div
                    class="mt-5 grid grid-cols-2
                           gap-4 lg:grid-cols-4"
                >
                    <div
                        v-for="property in [
                            {
                                label: 'Type',
                                value: exchangeDetails.type,
                            },
                            {
                                label: 'Virtual Host',
                                value: exchangeDetails.vhost,
                            },
                            {
                                label: 'Durable',
                                value: exchangeDetails.durable ? 'Yes' : 'No',
                            },
                            {
                                label: 'Bindings',
                                value: exchangeDetails.bindings.length,
                            },
                        ]"
                        :key="property.label"
                        class="rounded-lg bg-slate-800/40 p-4"
                    >
                        <p class="text-xs text-slate-500">
                            {{ property.label }}
                        </p>

                        <p class="mt-2 font-medium text-slate-200">
                            {{ property.value }}
                        </p>
                    </div>
                </div>

                <!-- Routing explanation -->

                <div
                    v-if="typeDescriptions[exchangeDetails.type]"
                    class="mt-5 rounded-lg border
                           border-orange-500/10
                           bg-orange-500/5 p-3
                           text-xs text-orange-300"
                >
                    {{ typeDescriptions[exchangeDetails.type] }}
                </div>

                <!-- Outgoing bindings -->

                <h4
                    class="mb-3 mt-6 text-sm
                           font-semibold text-slate-300"
                >
                    Outgoing Bindings
                </h4>

                <div class="space-y-3">
                    <div
                        v-for="(binding, index) in exchangeDetails.bindings"
                        :key="index"
                        class="rounded-lg border
                               border-slate-800 p-4"
                    >
                        <div
                            class="flex flex-wrap
                                   items-center gap-3"
                        >
                            <span
                                class="rounded bg-orange-500/10
                                       px-2 py-1 text-xs
                                       text-orange-400"
                            >
                                {{ binding.routing_key || '(empty)' }}
                            </span>

                            <ArrowRight
                                class="size-4 text-slate-600"
                            />

                            <span
                                class="break-all text-sm
                                       font-medium text-slate-300"
                            >
                                {{ binding.destination }}
                            </span>

                            <span
                                class="text-xs text-slate-500"
                            >
                                {{ binding.destination_type }}
                            </span>
                        </div>

                        <pre
                            v-if="Object.keys(binding.arguments ?? {}).length"
                            class="mt-3 overflow-x-auto
                                   rounded bg-slate-950
                                   p-3 text-xs text-slate-400"
                        >{{ JSON.stringify(binding.arguments, null, 2) }}</pre>
                    </div>

                    <div
                        v-if="!exchangeDetails.bindings.length"
                        class="rounded-lg border border-dashed
                               border-slate-700 p-6
                               text-center text-sm
                               text-slate-500"
                    >
                        No outgoing bindings configured.
                    </div>
                </div>

            </template>
        </section>

    </div>
</template>
