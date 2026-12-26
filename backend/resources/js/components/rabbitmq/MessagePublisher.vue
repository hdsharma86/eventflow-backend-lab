<script setup>
import { ref, computed, watch } from 'vue';

import {
    Send,
    Package,
    GitBranch,
    CheckCircle2,
    AlertCircle,
    Clock,
    Plus,
    Trash2,
    Settings,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const props = defineProps({
    exchanges: {
        type: Array,
        default: () => [],
    },
    queues: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits([
    'changed',
    'published',
]);

/*
|--------------------------------------------------------------------------
| Publisher state
|--------------------------------------------------------------------------
*/

const destination = ref('exchange');
const publishing = ref(false);
const advancedOpen = ref(false);

const error = ref(null);
const result = ref(null);

const defaultPayload = JSON.stringify({
    event: 'order.created',
    order_id: 1001,
    customer_id: 501,
    amount: 1499,
    currency: 'INR',
}, null, 4);

const form = ref({
    exchange: '',
    queue: '',
    routing_key: '',
    payload: defaultPayload,
    persistent: true,
    priority: 0,
    ttl: '',
    message_id: '',
    correlation_id: '',
});

const headers = ref([]);

/*
|--------------------------------------------------------------------------
| Available destinations
|--------------------------------------------------------------------------
*/

const labExchanges = computed(() => {
    return props.exchanges.filter(exchange =>
        exchange.name?.startsWith('eventflow.lab.')
        && !exchange.internal
    );
});

const labQueues = computed(() => {
    return props.queues.filter(queue =>
        queue.name?.startsWith('eventflow.lab.')
    );
});

const selectedExchange = computed(() => {
    return labExchanges.value.find(
        exchange => exchange.name === form.value.exchange
    );
});

const exchangeType = computed(() => {
    return selectedExchange.value?.type ?? null;
});

const requiresRoutingKey = computed(() => {
    return ['direct', 'topic'].includes(exchangeType.value);
});

watch(() => form.value.exchange, () => {
    form.value.routing_key = '';
});

/*
|--------------------------------------------------------------------------
| Header management
|--------------------------------------------------------------------------
*/

function addHeader() {
    if (headers.value.length >= 10) {
        return;
    }

    headers.value.push({
        key: '',
        value: '',
    });
}

function removeHeader(index) {
    headers.value.splice(index, 1);
}

function buildHeaders() {
    const entries = new Map();

    for (const header of headers.value) {
        const key = header.key.trim();

        if (
            !key
            || !/^[a-zA-Z0-9._-]+$/.test(key)
            || key.toLowerCase().startsWith('x-')
        ) {
            throw new Error('Invalid custom header name.');
        }

        if (entries.has(key)) {
            throw new Error(`Duplicate header: ${key}`);
        }

        if (header.value.length > 1024) {
            throw new Error('Header value is too long.');
        }

        entries.set(key, header.value);
    }

    return Object.fromEntries(entries);
}

/*
|--------------------------------------------------------------------------
| Payload validation
|--------------------------------------------------------------------------
*/

function parsePayload() {
    let payload;

    try {
        payload = JSON.parse(form.value.payload);
    } catch {
        throw new Error('Message payload contains invalid JSON.');
    }

    if (
        payload === null
        || typeof payload !== 'object'
        || Object.keys(payload).length === 0
    ) {
        throw new Error(
            'Payload must be a non-empty JSON object or array.'
        );
    }

    return payload;
}

function buildOptions() {
    const priority = Number(form.value.priority);

    const ttl = form.value.ttl === ''
        ? null
        : Number(form.value.ttl);

    if (
        !Number.isInteger(priority)
        || priority < 0
        || priority > 5
    ) {
        throw new Error('Priority must be between 0 and 5.');
    }

    if (
        ttl !== null
        && (
            !Number.isInteger(ttl)
            || ttl < 0
            || ttl > 86400000
        )
    ) {
        throw new Error('Invalid message TTL.');
    }

    const options = {
        persistent: form.value.persistent,
        priority,
        ttl,
    };

    if (headers.value.length) {
        options.headers = buildHeaders();
    }

    if (form.value.message_id.trim()) {
        options.message_id =
            form.value.message_id.trim();
    }

    if (form.value.correlation_id.trim()) {
        options.correlation_id =
            form.value.correlation_id.trim();
    }

    return options;
}

/*
|--------------------------------------------------------------------------
| Publish message
|--------------------------------------------------------------------------
*/

async function publishMessage() {
    if (publishing.value) {
        return;
    }

    error.value = null;
    result.value = null;

    let payload;
    let options;

    try {
        payload = parsePayload();
        options = buildOptions();

        if (
            destination.value === 'queue'
            && !labQueues.value.some(
                queue => queue.name === form.value.queue
            )
        ) {
            throw new Error('Select a valid lab queue.');
        }

        if (
            destination.value === 'exchange'
            && !selectedExchange.value
        ) {
            throw new Error('Select a valid lab exchange.');
        }

        if (
            destination.value === 'exchange'
            && requiresRoutingKey.value
            && !form.value.routing_key.trim()
        ) {
            throw new Error('Enter a routing key.');
        }

    } catch (exception) {
        error.value = exception.message;

        return;
    }

    publishing.value = true;

    const attemptedAt = new Date().toISOString();

    const request = {
        exchange: destination.value === 'queue'
            ? ''
            : form.value.exchange,

        routing_key: destination.value === 'queue'
            ? form.value.queue
            : requiresRoutingKey.value
                ? form.value.routing_key.trim()
                : '',

        payload,
        options,
    };

    try {
        result.value = await rabbitmqApi.publishMessage(request);

        emit('published', {
            ...result.value,
            attempted_at: attemptedAt,
        });

        emit('changed');

    } catch (exception) {
        error.value = exception.message
            || 'Unable to publish message.';

        emit('published', {
            status: 'unknown',
            exchange: request.exchange,
            routing_key: request.routing_key,
            message_id: options.message_id ?? null,
            correlation_id: options.correlation_id ?? null,
            confirmed: null,
            latency_ms: null,
            error: error.value,
            attempted_at: attemptedAt,
        });

    } finally {
        publishing.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Result formatting
|--------------------------------------------------------------------------
*/

const statusLabel = computed(() => {
    switch (result.value?.status) {
        case 'routed':
            return 'Message Routed';

        case 'unroutable':
            return 'Message Unroutable';

        case 'rejected':
            return 'Message Rejected';

        case 'unknown':
            return 'Delivery Status Unknown';

        default:
            return 'Publication Result';
    }
});

function resetForm() {
    if (publishing.value) {
        return;
    }

    form.value = {
        exchange: '',
        queue: '',
        routing_key: '',
        payload: defaultPayload,
        persistent: true,
        priority: 0,
        ttl: '',
        message_id: '',
        correlation_id: '',
    };

    headers.value = [];
    result.value = null;
    error.value = null;
}
</script>

<template>
    <div class="min-w-0 space-y-6">

        <!-- Section heading -->

        <div class="flex items-center gap-3">
            <div
                class="flex size-11 items-center
                       justify-center rounded-xl
                       bg-orange-500/10 text-orange-400"
            >
                <Send class="size-5" />
            </div>

            <div>
                <h2 class="text-lg font-semibold text-white">
                    Message Publisher
                </h2>

                <p class="mt-1 text-sm text-slate-400">
                    Publish and observe RabbitMQ messages.
                </p>
            </div>
        </div>

        <div
            class="grid grid-cols-1 items-start
                   gap-5 xl:grid-cols-2"
        >

            <!-- Publisher form -->

            <form
                class="min-w-0 space-y-5 rounded-xl
                       border border-slate-800
                       bg-surface-900 p-5"
                @submit.prevent="publishMessage"
            >
                <fieldset
                    :disabled="publishing"
                    class="min-w-0 space-y-5"
                >

                    <h3 class="font-semibold text-white">
                        Message Configuration
                    </h3>

                    <!-- Destination type -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Publish To
                        </label>

                        <div class="mt-2 grid grid-cols-2 gap-3">
                            <button
                                type="button"
                                class="flex items-center justify-center
                                       gap-2 rounded-lg border
                                       px-4 py-3 text-sm"
                                :class="{
                                    'border-orange-500 bg-orange-500/10 text-orange-400':
                                        destination === 'exchange',
                                    'border-slate-700 text-slate-400':
                                        destination !== 'exchange',
                                }"
                                @click="destination = 'exchange'"
                            >
                                <GitBranch class="size-4" />
                                Exchange
                            </button>

                            <button
                                type="button"
                                class="flex items-center justify-center
                                       gap-2 rounded-lg border
                                       px-4 py-3 text-sm"
                                :class="{
                                    'border-orange-500 bg-orange-500/10 text-orange-400':
                                        destination === 'queue',
                                    'border-slate-700 text-slate-400':
                                        destination !== 'queue',
                                }"
                                @click="destination = 'queue'"
                            >
                                <Package class="size-4" />
                                Queue
                            </button>
                        </div>
                    </div>

                    <!-- Exchange selector -->

                    <div v-if="destination === 'exchange'">
                        <label class="text-xs text-slate-400">
                            Exchange
                        </label>

                        <select
                            v-model="form.exchange"
                            required
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        >
                            <option value="">
                                Select exchange
                            </option>

                            <option
                                v-for="exchange in labExchanges"
                                :key="exchange.name"
                                :value="exchange.name"
                            >
                                {{ exchange.name }}
                                ({{ exchange.type }})
                            </option>
                        </select>

                        <p
                            v-if="!labExchanges.length"
                            class="mt-2 text-xs text-amber-400"
                        >
                            Create an interactive lab exchange first.
                        </p>

                        <p
                            v-if="exchangeType"
                            class="mt-2 text-xs text-orange-400"
                        >
                            Exchange type: {{ exchangeType }}
                        </p>
                    </div>

                    <!-- Queue selector -->

                    <div v-else>
                        <label class="text-xs text-slate-400">
                            Queue
                        </label>

                        <select
                            v-model="form.queue"
                            required
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        >
                            <option value="">
                                Select queue
                            </option>

                            <option
                                v-for="queue in labQueues"
                                :key="queue.name"
                                :value="queue.name"
                            >
                                {{ queue.name }}
                            </option>
                        </select>

                        <p class="mt-2 text-xs text-slate-500">
                            Uses the RabbitMQ default exchange
                            with the queue name as routing key.
                        </p>

                        <p
                            v-if="!labQueues.length"
                            class="mt-2 text-xs text-amber-400"
                        >
                            Create an interactive lab queue first.
                        </p>
                    </div>

                    <!-- Routing key -->

                    <div
                        v-if="destination === 'exchange'
                              && requiresRoutingKey"
                    >
                        <label class="text-xs text-slate-400">
                            Routing Key
                        </label>

                        <input
                            v-model="form.routing_key"
                            type="text"
                            maxlength="255"
                            placeholder="order.created"
                            required
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        />

                        <p class="mt-2 text-xs text-slate-500">
                            Direct exchanges use exact matches.
                            Topic exchanges use binding patterns.
                        </p>
                    </div>

                    <!-- Exchange information -->

                    <div
                        v-if="destination === 'exchange'
                              && ['fanout', 'headers'].includes(exchangeType)"
                        class="rounded-lg border border-orange-500/20
                               bg-orange-500/5 p-3
                               text-xs text-orange-400"
                    >
                        {{
                            exchangeType === 'fanout'
                                ? 'Fanout exchanges ignore routing keys.'
                                : 'Headers exchanges match message headers against binding arguments.'
                        }}
                    </div>

                    <!-- JSON payload -->

                    <div>
                        <label class="text-xs text-slate-400">
                            Message Payload (JSON)
                        </label>

                        <textarea
                            v-model="form.payload"
                            rows="10"
                            spellcheck="false"
                            required
                            class="mt-2 w-full resize-y rounded-lg
                                   border border-slate-700
                                   bg-slate-950 p-4 font-mono
                                   text-sm text-green-400
                                   outline-none
                                   focus:border-indigo-500"
                        />
                    </div>

                    <!-- Persistent message -->

                    <label
                        class="flex cursor-pointer items-center
                               gap-2 text-sm text-slate-300"
                    >
                        <input
                            v-model="form.persistent"
                            type="checkbox"
                            class="size-4 accent-indigo-500"
                        />

                        Persistent message
                    </label>

                    <!-- Advanced options -->

                    <button
                        type="button"
                        class="flex w-full items-center
                               justify-between rounded-lg
                               border border-slate-700
                               px-4 py-3 text-sm text-slate-300
                               hover:bg-slate-800"
                        @click="advancedOpen = !advancedOpen"
                    >
                        <span class="flex items-center gap-2">
                            <Settings class="size-4" />
                            Advanced Options
                        </span>

                        {{ advancedOpen ? 'Hide' : 'Show' }}
                    </button>

                    <div
                        v-if="advancedOpen"
                        class="space-y-4 rounded-lg
                               border border-slate-800 p-4"
                    >
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="text-xs text-slate-400">
                                    Priority
                                </label>

                                <select
                                    v-model.number="form.priority"
                                    class="mt-2 w-full rounded-lg
                                           border border-slate-700
                                           bg-slate-900 p-2.5
                                           text-sm text-slate-200"
                                >
                                    <option
                                        v-for="priority in 6"
                                        :key="priority"
                                        :value="priority - 1"
                                    >
                                        {{ priority - 1 }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="text-xs text-slate-400">
                                    TTL (milliseconds)
                                </label>

                                <input
                                    v-model.number="form.ttl"
                                    type="number"
                                    min="0"
                                    max="86400000"
                                    placeholder="No expiration"
                                    class="mt-2 w-full rounded-lg
                                           border border-slate-700
                                           bg-slate-900 p-2.5
                                           text-sm text-slate-200"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="text-xs text-slate-400">
                                Message ID
                            </label>

                            <input
                                v-model="form.message_id"
                                maxlength="255"
                                placeholder="Automatically generated"
                                class="mt-2 w-full rounded-lg
                                       border border-slate-700
                                       bg-slate-900 p-2.5
                                       text-sm text-slate-200"
                            />
                        </div>

                        <div>
                            <label class="text-xs text-slate-400">
                                Correlation ID
                            </label>

                            <input
                                v-model="form.correlation_id"
                                maxlength="255"
                                placeholder="order-workflow-1001"
                                class="mt-2 w-full rounded-lg
                                       border border-slate-700
                                       bg-slate-900 p-2.5
                                       text-sm text-slate-200"
                            />
                        </div>
                    </div>

                    <!-- Custom headers -->

                    <div
                        v-if="advancedOpen
                              || (
                                  destination === 'exchange'
                                  && exchangeType === 'headers'
                              )"
                        class="space-y-3"
                    >
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-medium text-white">
                                Message Headers
                            </h4>

                            <button
                                type="button"
                                :disabled="headers.length >= 10"
                                class="flex items-center gap-1
                                       text-xs text-indigo-400
                                       disabled:opacity-40"
                                @click="addHeader"
                            >
                                <Plus class="size-4" />
                                Add Header
                            </button>
                        </div>

                        <div
                            v-for="(header, index) in headers"
                            :key="index"
                            class="flex min-w-0 items-center gap-2"
                        >
                            <input
                                v-model="header.key"
                                placeholder="Header name"
                                class="w-1/2 min-w-0 rounded-lg
                                       border border-slate-700
                                       bg-slate-900 p-2
                                       text-sm text-slate-200"
                            />

                            <input
                                v-model="header.value"
                                placeholder="Value"
                                class="w-1/2 min-w-0 rounded-lg
                                       border border-slate-700
                                       bg-slate-900 p-2
                                       text-sm text-slate-200"
                            />

                            <button
                                type="button"
                                class="shrink-0 text-red-400"
                                aria-label="Remove header"
                                @click="removeHeader(index)"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Error -->

                    <div
                        v-if="error"
                        role="alert"
                        class="rounded-lg border border-red-500/20
                               bg-red-500/5 p-3"
                    >
                        <p class="flex items-center gap-2
                                  text-sm text-red-400">
                            <AlertCircle class="size-4 shrink-0" />
                            {{ error }}
                        </p>
                    </div>

                    <!-- Actions -->

                    <div class="flex items-center justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-lg border
                                   border-slate-700 px-4 py-2.5
                                   text-sm text-slate-400"
                            @click="resetForm"
                        >
                            Reset
                        </button>

                        <button
                            type="submit"
                            :disabled="publishing"
                            class="flex items-center gap-2
                                   rounded-lg bg-indigo-600
                                   px-5 py-2.5 text-sm
                                   font-medium text-white
                                   hover:bg-indigo-500
                                   disabled:opacity-50"
                        >
                            <Send class="size-4" />

                            {{
                                publishing
                                    ? 'Publishing...'
                                    : 'Publish Message'
                            }}
                        </button>
                    </div>

                </fieldset>
            </form>

            <!-- Publishing result -->

            <section
                class="min-w-0 rounded-xl border
                       border-slate-800 bg-surface-900 p-5"
            >
                <h3 class="font-semibold text-white">
                    Publication Result
                </h3>

                <p class="mt-1 text-xs text-slate-500">
                    Actual response from the RabbitMQ publisher.
                </p>

                <!-- Empty state -->

                <div
                    v-if="!result"
                    class="flex flex-col items-center
                           justify-center py-16"
                >
                    <Package class="size-10 text-slate-700" />

                    <p class="mt-4 text-sm text-slate-400">
                        No message published yet
                    </p>

                    <p class="mt-1 text-xs text-slate-500">
                        Publish a message to observe the result.
                    </p>
                </div>

                <template v-else>

                    <!-- Publication status -->

                    <div
                        class="mt-5 flex items-center gap-3
                               rounded-lg border p-4"
                        :class="{
                            'border-green-500/20 bg-green-500/5 text-green-400':
                                result.status === 'routed',

                            'border-amber-500/20 bg-amber-500/5 text-amber-400':
                                ['unroutable', 'unknown'].includes(result.status),

                            'border-red-500/20 bg-red-500/5 text-red-400':
                                result.status === 'rejected',
                        }"
                    >
                        <CheckCircle2
                            v-if="result.status === 'routed'"
                            class="size-6 shrink-0"
                        />

                        <AlertCircle
                            v-else
                            class="size-6 shrink-0"
                        />

                        <span class="font-medium">
                            {{ statusLabel }}
                        </span>
                    </div>

                    <!-- Metrics -->

                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <div class="rounded-lg bg-slate-800/40 p-4">
                            <p class="text-xs text-slate-400">
                                Publishing Latency
                            </p>

                            <p class="mt-2 flex items-center
                                      gap-2 text-xl text-white">
                                <Clock class="size-4 text-indigo-400" />

                                {{ result.latency_ms ?? '—' }} ms
                            </p>
                        </div>

                        <div class="rounded-lg bg-slate-800/40 p-4">
                            <p class="text-xs text-slate-400">
                                Message Size
                            </p>

                            <p class="mt-2 text-xl text-white">
                                {{ result.size_bytes ?? '—' }} B
                            </p>
                        </div>
                    </div>

                    <!-- Confirmation details -->

                    <div class="mt-5 space-y-3">
                        <div
                            v-for="item in [
                                {
                                    label: 'Broker Confirmation',
                                    value: result.confirmed ? 'ACK' : 'No ACK',
                                },
                                {
                                    label: 'Mandatory Publishing',
                                    value: result.mandatory ? 'Enabled' : 'Disabled',
                                },
                                {
                                    label: 'Message Returned',
                                    value: result.returned ? 'Yes' : 'No',
                                },
                                {
                                    label: 'Broker Rejected',
                                    value: result.rejected ? 'Yes' : 'No',
                                },
                                {
                                    label: 'Timed Out',
                                    value: result.timed_out ? 'Yes' : 'No',
                                },
                                {
                                    label: 'Persistent',
                                    value: result.persistent ? 'Yes' : 'No',
                                },
                                {
                                    label: 'Priority',
                                    value: result.priority ?? '—',
                                },
                                {
                                    label: 'Exchange',
                                    value: result.exchange || 'Default Exchange',
                                },
                                {
                                    label: 'Routing Key',
                                    value: result.routing_key || '(empty)',
                                },
                                {
                                    label: 'Message ID',
                                    value: result.message_id ?? '—',
                                },
                                {
                                    label: 'Correlation ID',
                                    value: result.correlation_id ?? '—',
                                },
                                {
                                    label: 'Published At',
                                    value: result.published_at ?? '—',
                                },
                            ]"
                            :key="item.label"
                            class="flex items-start justify-between
                                   gap-4 border-b border-slate-800
                                   pb-3 text-sm"
                        >
                            <span class="shrink-0 text-slate-400">
                                {{ item.label }}
                            </span>

                            <span class="min-w-0 break-all
                                         text-right text-slate-200">
                                {{ item.value }}
                            </span>
                        </div>
                    </div>

                    <!-- Return details -->

                    <div
                        v-if="result.return_details"
                        class="mt-5 rounded-lg
                               border border-amber-500/20
                               bg-amber-500/5 p-4"
                    >
                        <h4 class="text-sm font-medium text-amber-400">
                            Broker Return Details
                        </h4>

                        <pre
                            class="mt-3 overflow-auto
                                   text-xs text-slate-300"
                        >{{ JSON.stringify(result.return_details, null, 2) }}</pre>
                    </div>

                    <p
                        v-if="result.status === 'unknown'"
                        class="mt-4 text-xs text-amber-400"
                    >
                        Verify the message destination before
                        retrying to avoid duplicate messages.
                    </p>

                    <!-- Raw response -->

                    <details class="mt-5">
                        <summary
                            class="cursor-pointer text-sm
                                   font-medium text-slate-400"
                        >
                            Raw Publisher Response
                        </summary>

                        <pre
                            class="mt-3 max-h-80 overflow-auto
                                   rounded-lg bg-slate-950
                                   p-4 text-xs text-green-400"
                        >{{ JSON.stringify(result, null, 2) }}</pre>
                    </details>

                </template>

                <div
                    class="mt-5 rounded-lg border
                           border-indigo-500/20 bg-indigo-500/5
                           p-3 text-xs leading-relaxed
                           text-indigo-400"
                >
                    Publisher confirmation indicates broker-level
                    acceptance. It does not confirm successful
                    processing by a consumer.
                </div>
            </section>
        </div>
    </div>
</template>
