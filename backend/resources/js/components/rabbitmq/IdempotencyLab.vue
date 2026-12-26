<script setup>
import { ref, computed } from 'vue';

import {
    ShieldCheck,
    ShieldOff,
    Database,
    Package,
    Play,
    LoaderCircle,
    CheckCircle2,
    XCircle,
    AlertCircle,
    Activity,
    ArrowRight,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const emit = defineEmits(['changed']);

/*
|--------------------------------------------------------------------------
| Experiment state
|--------------------------------------------------------------------------
*/

const enabled = ref(true);
const copies = ref(3);

const executing = ref(false);
const error = ref(null);
const result = ref(null);

const protectedResult = ref(null);
const unprotectedResult = ref(null);

/*
|--------------------------------------------------------------------------
| Experiment statistics
|--------------------------------------------------------------------------
*/

const statistics = computed(() => {
    return result.value?.statistics ?? null;
});

const comparableResults = computed(() => {
    if (
        protectedResult.value === null
        || unprotectedResult.value === null
    ) {
        return false;
    }

    return protectedResult.value.configuration.message_copies
        === unprotectedResult.value.configuration.message_copies;
});

const comparison = computed(() => [
    {
        title: 'Without Idempotency',
        data: unprotectedResult.value,
        color: 'text-red-400',
        icon: ShieldOff,
    },
    {
        title: 'With Idempotency',
        data: protectedResult.value,
        color: 'text-green-400',
        icon: ShieldCheck,
    },
]);

const cards = computed(() => [
    {
        label: 'Messages Received',
        value: statistics.value?.messages_received,
        color: 'text-white',
    },
    {
        label: 'Processed',
        value: statistics.value?.processed,
        color: 'text-green-400',
    },
    {
        label: 'Duplicates Skipped',
        value: statistics.value?.duplicates_skipped,
        color: 'text-indigo-400',
    },
    {
        label: 'Total Deducted',
        value: statistics.value?.total_deducted,
        color: 'text-amber-400',
    },
    {
        label: 'Excess Deduction',
        value: statistics.value?.excess_deduction,
        color: 'text-red-400',
    },
    {
        label: 'Duration',
        value: Number.isFinite(result.value?.duration_ms)
            ? `${result.value.duration_ms.toFixed(2)} ms`
            : '—',
        color: 'text-sky-400',
    },
]);

/*
|--------------------------------------------------------------------------
| Execute experiment
|--------------------------------------------------------------------------
*/

async function runExperiment() {
    if (executing.value) {
        return;
    }

    const messageCopies = Number(copies.value);

    if (
        !Number.isInteger(messageCopies)
        || messageCopies < 2
        || messageCopies > 10
    ) {
        error.value =
            'Message copies must be between 2 and 10.';

        return;
    }

    executing.value = true;
    error.value = null;
    result.value = null;

    try {
        result.value = await rabbitmqApi.runIdempotency(
            enabled.value,
            messageCopies
        );

        if (result.value.configuration.idempotency_enabled) {
            protectedResult.value = result.value;
        } else {
            unprotectedResult.value = result.value;
        }

        emit('changed');

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute idempotency experiment.';

    } finally {
        executing.value = false;
    }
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

function formatMilliseconds(value) {
    return Number.isFinite(value)
        ? `${value.toFixed(2)} ms`
        : '—';
}
</script>

<template>
    <section
        class="min-w-0 space-y-6 rounded-xl
               border border-slate-800
               bg-surface-900 p-5"
    >

        <!-- Section heading -->

        <div class="flex items-center gap-3">
            <div
                class="flex size-11 items-center
                       justify-center rounded-xl
                       bg-indigo-500/10 text-indigo-400"
            >
                <ShieldCheck class="size-6" />
            </div>

            <div>
                <h3 class="font-semibold text-white">
                    Idempotency Lab
                </h3>

                <p class="mt-1 text-xs text-slate-400">
                    Prevent duplicate business operations
                    using RabbitMQ and Redis.
                </p>
            </div>
        </div>

        <!-- Technology workflow -->

        <div
            class="flex flex-col items-center gap-3
                   rounded-xl border border-slate-800
                   p-4 sm:flex-row"
        >
            <div
                class="w-full flex-1 rounded-lg
                       bg-orange-500/10 p-4 text-center"
            >
                <Package class="mx-auto size-6 text-orange-400" />

                <p class="mt-2 text-sm text-orange-400">
                    RabbitMQ
                </p>

                <p class="mt-1 text-xs text-slate-400">
                    Duplicate events
                </p>
            </div>

            <ArrowRight
                class="size-5 shrink-0 rotate-90
                       text-slate-600 sm:rotate-0"
            />

            <div
                class="w-full flex-1 rounded-lg
                       bg-indigo-500/10 p-4 text-center"
            >
                <ShieldCheck
                    class="mx-auto size-6 text-indigo-400"
                />

                <p class="mt-2 text-sm text-indigo-400">
                    Laravel Consumer
                </p>

                <p class="mt-1 text-xs text-slate-400">
                    Event processing
                </p>
            </div>

            <ArrowRight
                class="size-5 shrink-0 rotate-90
                       text-slate-600 sm:rotate-0"
            />

            <div
                class="w-full flex-1 rounded-lg
                       bg-red-500/10 p-4 text-center"
            >
                <Database class="mx-auto size-6 text-red-400" />

                <p class="mt-2 text-sm text-red-400">
                    Redis
                </p>

                <p class="mt-1 text-xs text-slate-400">
                    Atomic inventory update
                </p>
            </div>
        </div>

        <!-- Experiment configuration -->

        <form
            class="space-y-5 rounded-xl
                   border border-slate-800 p-4"
            @submit.prevent="runExperiment"
        >
            <fieldset
                :disabled="executing"
                class="space-y-5"
            >
                <div
                    class="flex flex-wrap items-center
                           justify-between gap-4"
                >
                    <div>
                        <p class="text-sm font-medium text-white">
                            Idempotency Protection
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            Detect previously processed business events.
                        </p>
                    </div>

                    <label
                        class="flex cursor-pointer
                               items-center gap-2
                               text-sm text-slate-300"
                    >
                        <input
                            v-model="enabled"
                            type="checkbox"
                            class="size-5 accent-indigo-500"
                        />

                        <span
                            :class="enabled
                                ? 'text-green-400'
                                : 'text-red-400'"
                        >
                            {{ enabled ? 'Enabled' : 'Disabled' }}
                        </span>
                    </label>
                </div>

                <div
                    class="grid grid-cols-1 gap-4
                           sm:grid-cols-3"
                >
                    <div>
                        <label class="text-xs text-slate-400">
                            Copies of Same Message
                        </label>

                        <select
                            v-model.number="copies"
                            class="mt-2 w-full rounded-lg
                                   border border-slate-700
                                   bg-slate-900 px-3 py-2.5
                                   text-sm text-slate-200"
                        >
                            <option
                                v-for="number in 9"
                                :key="number"
                                :value="number + 1"
                            >
                                {{ number + 1 }} messages
                            </option>
                        </select>
                    </div>

                    <div>
                        <p class="text-xs text-slate-400">
                            Initial Inventory
                        </p>

                        <p class="mt-2 rounded-lg
                                  bg-slate-800/40 p-2.5
                                  text-sm text-white">
                            100 units
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-400">
                            Quantity Per Event
                        </p>

                        <p class="mt-2 rounded-lg
                                  bg-slate-800/40 p-2.5
                                  text-sm text-white">
                            2 units
                        </p>
                    </div>
                </div>

                <div
                    v-if="!enabled"
                    class="flex items-start gap-3
                           rounded-lg bg-amber-500/5 p-3"
                >
                    <AlertCircle
                        class="size-5 shrink-0 text-amber-400"
                    />

                    <p class="text-xs text-amber-400">
                        Idempotency is disabled.
                        Duplicate messages can trigger
                        repeated inventory deductions.
                    </p>
                </div>
            </fieldset>

            <div class="flex justify-end">
                <button
                    type="submit"
                    :disabled="executing"
                    class="flex items-center gap-2
                           rounded-lg bg-indigo-600
                           px-5 py-2.5 text-sm
                           font-medium text-white
                           hover:bg-indigo-500
                           disabled:opacity-50"
                >
                    <LoaderCircle
                        v-if="executing"
                        class="size-4 animate-spin"
                    />

                    <Play
                        v-else
                        class="size-4"
                    />

                    {{
                        executing
                            ? 'Running Experiment...'
                            : 'Run Idempotency Experiment'
                    }}
                </button>
            </div>
        </form>

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="rounded-lg border border-red-500/20
                   bg-red-500/5 p-4 text-sm text-red-400"
        >
            {{ error }}
        </div>

        <!-- Execution state -->

        <div
            v-if="executing"
            role="status"
            class="flex flex-col items-center
                   justify-center py-10"
        >
            <LoaderCircle
                class="size-8 animate-spin text-indigo-400"
            />

            <p class="mt-3 text-sm text-slate-400">
                Publishing and processing duplicate events...
            </p>
        </div>

        <!-- Real experiment comparison -->

        <div
            v-if="protectedResult || unprotectedResult"
            class="space-y-3"
        >
            <h4 class="font-semibold text-white">
                Experiment Comparison
            </h4>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div
                    v-for="item in comparison"
                    :key="item.title"
                    class="rounded-xl border
                           border-slate-800 p-5"
                >
                    <div class="flex items-center gap-2">
                        <component
                            :is="item.icon"
                            class="size-5"
                            :class="item.color"
                        />

                        <p class="text-sm font-medium text-white">
                            {{ item.title }}
                        </p>
                    </div>

                    <template v-if="item.data">
                        <p class="mt-3 text-xs text-slate-500">
                            {{ item.data.configuration.message_copies }}
                            message copies
                        </p>

                        <p
                            class="mt-3 text-3xl font-semibold"
                            :class="item.data.statistics.inventory_correct
                                ? 'text-green-400'
                                : 'text-red-400'"
                        >
                            {{ item.data.statistics.final_stock }}
                        </p>

                        <p class="mt-1 text-xs text-slate-400">
                            Final Inventory
                        </p>

                        <div class="mt-4 space-y-2 text-sm">
                            <div class="flex justify-between gap-3">
                                <span class="text-slate-400">
                                    Processed
                                </span>

                                <span class="text-white">
                                    {{ item.data.statistics.processed }}
                                </span>
                            </div>

                            <div class="flex justify-between gap-3">
                                <span class="text-slate-400">
                                    Duplicates Skipped
                                </span>

                                <span class="text-indigo-400">
                                    {{ item.data.statistics.duplicates_skipped }}
                                </span>
                            </div>

                            <div class="flex justify-between gap-3">
                                <span class="text-slate-400">
                                    Excess Deduction
                                </span>

                                <span class="text-red-400">
                                    {{ item.data.statistics.excess_deduction }}
                                </span>
                            </div>
                        </div>
                    </template>

                    <div
                        v-else
                        class="py-10 text-center
                               text-xs text-slate-500"
                    >
                        Run this configuration to compare results.
                    </div>
                </div>
            </div>

            <p
                v-if="protectedResult
                      && unprotectedResult
                      && !comparableResults"
                class="text-xs text-amber-400"
            >
                These experiments used different message counts.
                Run both with the same count for a fair comparison.
            </p>
        </div>

        <!-- Current experiment result -->

        <template v-if="result">

            <div
                class="flex items-center gap-3 rounded-lg
                       border p-4"
                :class="{
                    'border-green-500/20 bg-green-500/5':
                        result.verified,

                    'border-red-500/20 bg-red-500/5':
                        !result.verified,
                }"
            >
                <CheckCircle2
                    v-if="result.verified"
                    class="size-6 shrink-0 text-green-400"
                />

                <XCircle
                    v-else
                    class="size-6 shrink-0 text-red-400"
                />

                <div>
                    <p class="text-sm font-medium text-white">
                        {{
                            result.verified
                                ? 'Experiment Passed'
                                : 'Experiment Failed'
                        }}
                    </p>

                    <p class="mt-1 text-xs text-slate-400">
                        {{
                            statistics.inventory_correct
                                ? 'Correct inventory maintained.'
                                : 'Inventory differs from the expected business state.'
                        }}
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
                    class="rounded-lg border
                           border-slate-800 p-4"
                >
                    <p class="text-xs text-slate-400">
                        {{ card.label }}
                    </p>

                    <p
                        class="mt-2 text-xl font-semibold"
                        :class="card.color"
                    >
                        {{ card.value ?? '—' }}
                    </p>
                </div>
            </div>

            <!-- Inventory changes -->

            <div
                class="rounded-xl border
                       border-slate-800 p-4"
            >
                <h4 class="mb-4 font-medium text-white">
                    Inventory Changes
                </h4>

                <div class="grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-lg bg-slate-800/30 p-3">
                        <p class="text-xs text-slate-400">
                            Initial
                        </p>

                        <p class="mt-2 text-2xl text-white">
                            {{ statistics.initial_stock }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-slate-800/30 p-3">
                        <p class="text-xs text-slate-400">
                            Correct Business Stock
                        </p>

                        <p class="mt-2 text-2xl text-indigo-400">
                            {{ statistics.correct_business_stock }}
                        </p>
                    </div>

                    <div class="rounded-lg bg-slate-800/30 p-3">
                        <p class="text-xs text-slate-400">
                            Actual Final Stock
                        </p>

                        <p
                            class="mt-2 text-2xl"
                            :class="statistics.inventory_correct
                                ? 'text-green-400'
                                : 'text-red-400'"
                        >
                            {{ statistics.final_stock }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Message delivery table -->

            <div class="space-y-3">
                <h4 class="font-semibold text-white">
                    Individual Message Deliveries
                </h4>

                <div
                    class="overflow-x-auto rounded-lg
                           border border-slate-800"
                >
                    <table class="w-full min-w-max text-left text-sm">
                        <thead class="bg-slate-800/40 text-xs text-slate-400">
                            <tr>
                                <th class="px-4 py-3">Delivery</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Before</th>
                                <th class="px-4 py-3">After</th>
                                <th class="px-4 py-3">Deducted</th>
                                <th class="px-4 py-3">ACK Sent</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-800">
                            <tr
                                v-for="delivery in result.deliveries"
                                :key="delivery.delivery"
                                class="hover:bg-slate-800/30"
                            >
                                <td class="px-4 py-3 text-slate-300">
                                    #{{ delivery.delivery }}
                                </td>

                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-md
                                               px-2 py-1 text-xs"
                                        :class="{
                                            'bg-green-500/10 text-green-400':
                                                delivery.status === 'processed',

                                            'bg-amber-500/10 text-amber-400':
                                                delivery.status === 'duplicate_skipped',
                                        }"
                                    >
                                        {{
                                            delivery.status === 'processed'
                                                ? 'Processed'
                                                : 'Duplicate Skipped'
                                        }}
                                    </span>
                                </td>

                                <td class="px-4 py-3 text-slate-300">
                                    {{ delivery.stock_before }}
                                </td>

                                <td class="px-4 py-3 text-slate-300">
                                    {{ delivery.stock_after }}
                                </td>

                                <td class="px-4 py-3 text-amber-400">
                                    {{ delivery.stock_deducted }}
                                </td>

                                <td class="px-4 py-3 text-green-400">
                                    {{ formatBoolean(delivery.ack_sent) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Redis inspection information -->

            <div
                class="space-y-4 rounded-xl border
                       border-red-500/20 bg-red-500/5 p-4"
            >
                <div class="flex items-center gap-2">
                    <Database class="size-5 text-red-400" />

                    <h4 class="font-medium text-white">
                        Redis State
                    </h4>
                </div>

                <div
                    v-for="item in [
                        {
                            label: 'Redis Connection',
                            value: result.redis_connection,
                        },
                        {
                            label: 'Redis Key',
                            value: result.redis_key,
                        },
                        {
                            label: 'Event ID',
                            value: result.event_id,
                        },
                        {
                            label: 'Processed Marker Exists',
                            value: formatBoolean(
                                statistics.processed_marker_exists
                            ),
                        },
                        {
                            label: 'TTL at Completion',
                            value: `${result.redis_ttl_seconds} seconds`,
                        },
                    ]"
                    :key="item.label"
                >
                    <p class="text-xs text-slate-500">
                        {{ item.label }}
                    </p>

                    <p class="mt-1 break-all text-sm text-slate-300">
                        {{ item.value }}
                    </p>
                </div>

                <p class="text-xs text-red-400">
                    Inspect this Redis key in the Redis Lab
                    before its TTL expires.
                </p>
            </div>

            <!-- Execution timeline -->

            <div>
                <div class="flex items-center gap-2">
                    <Activity class="size-4 text-indigo-400" />

                    <h4 class="text-sm font-semibold text-white">
                        Execution Timeline
                    </h4>
                </div>

                <div class="mt-4 space-y-4">
                    <div
                        v-for="(step, index) in result.steps ?? []"
                        :key="index"
                        class="flex gap-3 border-b
                               border-slate-800 pb-4"
                    >
                        <span
                            class="flex size-8 shrink-0
                                   items-center justify-center
                                   rounded-full bg-indigo-500/10
                                   text-xs text-indigo-400"
                        >
                            {{ index + 1 }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div
                                class="flex flex-wrap
                                       justify-between gap-2"
                            >
                                <span class="break-all text-sm text-white">
                                    {{ step.event }}
                                </span>

                                <span class="text-xs text-sky-400">
                                    {{
                                        formatMilliseconds(
                                            step.elapsed_ms
                                        )
                                    }}
                                </span>
                            </div>

                            <p class="mt-1 text-xs text-slate-400">
                                {{ step.description }}
                            </p>

                            <details
                                v-if="Object.keys(step.data ?? {}).length"
                                class="mt-2"
                            >
                                <summary
                                    class="cursor-pointer
                                           text-xs text-slate-500"
                                >
                                    Step Details
                                </summary>

                                <pre
                                    class="mt-2 overflow-auto
                                           rounded-lg bg-slate-950
                                           p-3 text-xs text-green-400"
                                >{{ JSON.stringify(step.data, null, 2) }}</pre>
                            </details>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Raw response -->

            <details>
                <summary
                    class="cursor-pointer text-sm text-slate-400"
                >
                    Raw Experiment Response
                </summary>

                <pre
                    class="mt-3 max-h-96 overflow-auto
                           rounded-lg bg-slate-950
                           p-4 text-xs text-green-400"
                >{{ JSON.stringify(result, null, 2) }}</pre>
            </details>

        </template>
    </section>
</template>
