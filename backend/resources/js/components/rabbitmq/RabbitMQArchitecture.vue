<script setup>
import {
    ref,
    computed,
    onMounted,
    onUnmounted,
} from 'vue';

import {
    Network,
    RefreshCw,
    Boxes,
    ArrowDown,
    Server,
    Users,
    AlertCircle,
    GitBranch,
    Layers,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const topology = ref(null);
const selectedExchange = ref(null);

const loading = ref(true);
const error = ref(null);

let controller = null;
let disposed = false;

const exchangeTypes = [
    {
        name: 'Direct',
        description: 'Exact routing-key matching.',
        example: 'order.created',
    },
    {
        name: 'Fanout',
        description: 'Broadcast to all bound destinations.',
        example: 'Routing key ignored',
    },
    {
        name: 'Topic',
        description: 'Pattern-based routing.',
        example: 'order.*',
    },
    {
        name: 'Headers',
        description: 'Routing using message headers.',
        example: 'region = India',
    },
];

const exchanges = computed(() => {
    return topology.value?.exchanges ?? [];
});

const exchange = computed(() => {
    return exchanges.value.find(
        item => item.name === selectedExchange.value
    );
});

const destinations = computed(() => {
    if (selectedExchange.value === null) {
        return [];
    }

    return (topology.value?.bindings ?? [])
        .filter(binding =>
            binding.source === selectedExchange.value
        )
        .map(binding => ({
            ...binding,

            queue: binding.destination_type === 'queue'
                ? topology.value.queues.find(
                    queue => queue.name === binding.destination
                )
                : null,
        }));
});

function displayExchangeName(name) {
    return name === ''
        ? '(Default Exchange)'
        : name;
}

async function fetchTopology() {
    if (controller || disposed) {
        return;
    }

    loading.value = true;
    error.value = null;

    controller = new AbortController();

    try {
        const response = await rabbitmqApi.getTopology({
            signal: controller.signal,
        });

        if (disposed) {
            return;
        }

        topology.value = response;

        if (!exchanges.value.some(
            item => item.name === selectedExchange.value
        )) {
            selectedExchange.value = exchanges.value.find(
                item => item.name.startsWith('eventflow.')
            )?.name
                ?? exchanges.value[0]?.name
                ?? null;
        }

    } catch (exception) {
        if (!disposed && exception.name !== 'AbortError') {
            error.value = exception.message
                || 'Unable to retrieve topology.';
        }

    } finally {
        controller = null;

        if (!disposed) {
            loading.value = false;
        }
    }
}

onMounted(fetchTopology);

onUnmounted(() => {
    disposed = true;

    controller?.abort();
});
</script>

<template>
    <section class="space-y-6">

        <!-- Heading -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-4"
        >
            <div class="flex items-center gap-3">

                <div
                    class="flex size-11 items-center
                           justify-center rounded-xl
                           bg-orange-500/10 text-orange-400"
                >
                    <Network class="size-6" />
                </div>

                <div>
                    <h2 class="text-lg font-semibold text-white">
                        Architecture & Topology
                    </h2>

                    <p class="mt-1 text-sm text-slate-400">
                        Explore the live RabbitMQ routing topology.
                    </p>
                </div>

            </div>

            <button
                type="button"
                :disabled="loading"
                class="flex items-center gap-2 rounded-lg
                       border border-slate-700 px-3 py-2
                       text-sm text-slate-300
                       hover:bg-slate-800 disabled:opacity-50"
                @click="fetchTopology"
            >
                <RefreshCw
                    class="size-4"
                    :class="{ 'animate-spin': loading }"
                />

                Refresh
            </button>
        </div>

        <!-- Error -->

        <div
            v-if="error"
            role="alert"
            class="flex items-start gap-3 rounded-xl
                   border border-red-500/20
                   bg-red-500/5 p-4 text-red-400"
        >
            <AlertCircle class="size-5 shrink-0" />

            <div class="text-sm">
                {{ error }}

                <p v-if="topology" class="mt-1 text-xs">
                    Displaying the last retrieved topology.
                </p>
            </div>
        </div>

        <template v-if="topology">

            <!-- Statistics -->

            <div
                class="grid grid-cols-2 gap-4
                       xl:grid-cols-4"
            >
                <div
                    v-for="(value, name) in topology.summary"
                    :key="name"
                    class="rounded-xl border border-slate-800
                           bg-surface-900 p-4"
                >
                    <p class="text-sm capitalize text-slate-400">
                        {{ name }}
                    </p>

                    <p class="mt-2 text-2xl font-semibold text-white">
                        {{ value }}
                    </p>
                </div>
            </div>

            <!-- Topology explorer -->

            <div
                class="space-y-6 rounded-xl
                       border border-slate-800
                       bg-surface-900 p-5"
            >
                <div>
                    <label
                        for="topology-exchange"
                        class="mb-2 block text-sm
                               font-medium text-slate-300"
                    >
                        Select Exchange
                    </label>

                    <select
                        id="topology-exchange"
                        v-model="selectedExchange"
                        class="w-full rounded-lg border
                               border-slate-700 bg-slate-950
                               px-3 py-2.5 text-sm text-white"
                    >
                        <option
                            v-for="item in exchanges"
                            :key="item.name"
                            :value="item.name"
                        >
                            {{ displayExchangeName(item.name) }}
                            — {{ item.type }}
                        </option>
                    </select>
                </div>

                <!-- Selected exchange -->

                <div
                    v-if="exchange"
                    class="mx-auto max-w-md rounded-xl
                           border border-orange-500/30
                           bg-orange-500/5 p-5 text-center"
                >
                    <GitBranch
                        class="mx-auto mb-3 size-8 text-orange-400"
                    />

                    <p class="text-xs uppercase text-orange-400">
                        Exchange
                    </p>

                    <h3
                        class="mt-2 break-all
                               font-semibold text-white"
                    >
                        {{ displayExchangeName(exchange.name) }}
                    </h3>

                    <span
                        class="mt-3 inline-block rounded-full
                               bg-orange-500/10 px-3 py-1
                               text-xs capitalize text-orange-400"
                    >
                        {{ exchange.type }}
                    </span>
                </div>

                <!-- Bound destinations -->

                <div
                    v-if="destinations.length"
                    class="grid grid-cols-1 gap-4
                           md:grid-cols-2 xl:grid-cols-3"
                >
                    <div
                        v-for="(destination, index) in destinations"
                        :key="index"
                        class="min-w-0 space-y-3"
                    >
                        <ArrowDown
                            class="mx-auto size-5 text-slate-500"
                        />

                        <!-- Binding -->

                        <div
                            class="rounded-lg border
                                   border-dashed border-slate-700
                                   p-3 text-center"
                        >
                            <p class="text-xs text-slate-500">
                                Binding
                            </p>

                            <p
                                class="mt-1 break-all font-mono
                                       text-xs text-indigo-400"
                            >
                                {{
                                    destination.routing_key
                                        || '(empty routing key)'
                                }}
                            </p>

                            <pre
                                v-if="Object.keys(destination.arguments).length"
                                class="mt-2 overflow-auto
                                       text-left text-xs text-slate-400"
                            >{{ JSON.stringify(destination.arguments, null, 2) }}</pre>
                        </div>

                        <!-- Destination -->

                        <div
                            class="rounded-xl border
                                   border-blue-500/20
                                   bg-blue-500/5 p-4"
                        >
                            <div class="flex items-center gap-2">
                                <Server
                                    class="size-5 shrink-0 text-blue-400"
                                />

                                <span
                                    class="text-xs capitalize
                                           text-blue-400"
                                >
                                    {{ destination.destination_type }}
                                </span>
                            </div>

                            <p
                                class="mt-3 break-all text-sm
                                       font-medium text-white"
                            >
                                {{ destination.destination }}
                            </p>

                            <div
                                v-if="destination.queue"
                                class="mt-4 grid grid-cols-2 gap-2"
                            >
                                <div
                                    class="rounded-lg
                                           bg-slate-900/50 p-3"
                                >
                                    <p class="text-xs text-slate-400">
                                        Ready
                                    </p>

                                    <p class="mt-1 font-semibold text-white">
                                        {{ destination.queue.messages_ready ?? '—' }}
                                    </p>
                                </div>

                                <div
                                    class="rounded-lg
                                           bg-slate-900/50 p-3"
                                >
                                    <p class="text-xs text-slate-400">
                                        Unacked
                                    </p>

                                    <p class="mt-1 font-semibold text-white">
                                        {{ destination.queue.messages_unacknowledged ?? '—' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Consumers -->

                        <template v-if="destination.queue">

                            <ArrowDown
                                class="mx-auto size-5 text-slate-500"
                            />

                            <div
                                class="rounded-lg border p-3"
                                :class="destination.queue.consumers > 0
                                    ? 'border-green-500/20 bg-green-500/5'
                                    : 'border-slate-800 bg-slate-950/30'"
                            >
                                <div
                                    class="flex items-center
                                           justify-center gap-2"
                                >
                                    <Users
                                        class="size-4"
                                        :class="destination.queue.consumers > 0
                                            ? 'text-green-400'
                                            : 'text-slate-500'"
                                    />

                                    <span class="text-sm text-slate-300">
                                        {{ destination.queue.consumers ?? '—' }}
                                        Consumers
                                    </span>
                                </div>
                            </div>

                        </template>

                    </div>
                </div>

                <p
                    v-else
                    class="rounded-lg border border-dashed
                           border-slate-700 p-6 text-center
                           text-sm text-slate-400"
                >
                    No bindings found for this exchange.
                </p>

                <div
                    class="flex flex-wrap justify-between
                           gap-2 border-t border-slate-800
                           pt-4 text-xs text-slate-500"
                >
                    <span>
                        Virtual host: {{ topology.vhost }}
                    </span>

                    <span>
                        Retrieval: {{ topology.latency_ms }} ms
                    </span>
                </div>

            </div>

        </template>

        <p
            v-else-if="loading"
            class="py-10 text-center text-sm text-slate-400"
        >
            Loading RabbitMQ topology...
        </p>

        <!-- Educational reference -->

        <div
            class="rounded-xl border border-slate-800
                   bg-surface-900 p-5"
        >
            <div class="mb-4 flex items-center gap-2">
                <Layers class="size-5 text-orange-400" />

                <h3 class="font-semibold text-white">
                    Exchange Routing Strategies
                </h3>
            </div>

            <div
                class="grid grid-cols-1 gap-4
                       sm:grid-cols-2 xl:grid-cols-4"
            >
                <div
                    v-for="item in exchangeTypes"
                    :key="item.name"
                    class="rounded-lg border
                           border-slate-800 p-4"
                >
                    <Boxes class="mb-3 size-5 text-orange-400" />

                    <h4 class="font-medium text-white">
                        {{ item.name }}
                    </h4>

                    <p class="mt-2 text-sm text-slate-400">
                        {{ item.description }}
                    </p>

                    <p
                        class="mt-3 break-words rounded
                               bg-slate-950 p-2 font-mono
                               text-xs text-indigo-400"
                    >
                        {{ item.example }}
                    </p>
                </div>
            </div>
        </div>

    </section>
</template>
