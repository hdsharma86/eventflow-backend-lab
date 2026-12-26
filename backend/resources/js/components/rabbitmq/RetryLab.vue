<script setup>
import { ref, computed } from 'vue';

import {
    Repeat,
    Clock,
    Play,
    LoaderCircle,
    CheckCircle2,
    XCircle,
    AlertCircle,
    Activity,
    Archive,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const emit = defineEmits(['changed']);

/*
|--------------------------------------------------------------------------
| Experiment scenarios
|--------------------------------------------------------------------------
*/

const scenarios = [
    {
        id: 1,
        title: 'Immediate Success',
        description: 'Successful processing without retry.',
        icon: CheckCircle2,
        color: 'text-green-400',
    },
    {
        id: 2,
        title: 'One Retry',
        description: 'Success on the second processing attempt.',
        icon: Repeat,
        color: 'text-indigo-400',
    },
    {
        id: 3,
        title: 'Two Retries',
        description: 'Success on the third processing attempt.',
        icon: Clock,
        color: 'text-amber-400',
    },
    {
        id: 0,
        title: 'Permanent Failure',
        description: 'Exhaust all attempts and route to failure queue.',
        icon: XCircle,
        color: 'text-red-400',
    },
];

/*
|--------------------------------------------------------------------------
| Experiment state
|--------------------------------------------------------------------------
*/

const selectedScenario = ref(3);

const executing = ref(false);
const error = ref(null);
const result = ref(null);

const selectedConfiguration = computed(() => {
    return scenarios.find(
        scenario => scenario.id === selectedScenario.value
    );
});

const statistics = computed(() => {
    return result.value?.statistics ?? null;
});

/*
|--------------------------------------------------------------------------
| Execute experiment
|--------------------------------------------------------------------------
*/

async function runExperiment() {
    if (executing.value) {
        return;
    }

    executing.value = true;
    error.value = null;
    result.value = null;

    try {
        result.value = await rabbitmqApi.runRetry(
            selectedScenario.value
        );

        emit('changed');

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute retry experiment.';

    } finally {
        executing.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function formatMilliseconds(value) {
    return Number.isFinite(value)
        ? `${value.toFixed(2)} ms`
        : '—';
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

function statusLabel(status) {
    switch (status) {
        case 'processed':
            return 'Processed';

        case 'retrying':
            return 'Retry Scheduled';

        case 'exhausted':
            return 'Retries Exhausted';

        default:
            return 'Unknown';
    }
}

function statusClass(status) {
    switch (status) {
        case 'processed':
            return 'bg-green-500/10 text-green-400';

        case 'retrying':
            return 'bg-amber-500/10 text-amber-400';

        case 'exhausted':
            return 'bg-red-500/10 text-red-400';

        default:
            return 'bg-slate-800 text-slate-400';
    }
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
                <Repeat class="size-6" />
            </div>

            <div>
                <h3 class="font-semibold text-white">
                    Delayed Retry Lab
                </h3>

                <p class="mt-1 text-xs text-slate-400">
                    Explore bounded retry workflows
                    using RabbitMQ TTL and dead-letter routing.
                </p>
            </div>
        </div>

        <!-- Scenario selection -->

        <div
            class="grid grid-cols-1 gap-3
                   sm:grid-cols-2 xl:grid-cols-4"
        >
            <button
                v-for="scenario in scenarios"
                :key="scenario.id"
                type="button"
                :disabled="executing"
                :aria-pressed="selectedScenario === scenario.id"
                class="min-w-0 rounded-xl border p-4
                       text-left transition
                       disabled:opacity-50"
                :class="{
                    'border-indigo-500 bg-indigo-500/5':
                        selectedScenario === scenario.id,

                    'border-slate-800 hover:border-slate-600':
                        selectedScenario !== scenario.id,
                }"
                @click="selectedScenario = scenario.id"
            >
                <component
                    :is="scenario.icon"
                    class="size-6"
                    :class="scenario.color"
                />

                <p class="mt-4 text-sm font-semibold text-white">
                    {{ scenario.title }}
                </p>

                <p class="mt-2 text-xs leading-relaxed text-slate-400">
                    {{ scenario.description }}
                </p>
            </button>
        </div>

        <!-- Experiment configuration -->

        <div
            class="grid grid-cols-1 gap-3
                   rounded-lg border border-slate-800
                   bg-slate-800/20 p-4 sm:grid-cols-3"
        >
            <div>
                <p class="text-xs text-slate-500">
                    Selected Scenario
                </p>

                <p class="mt-1 text-sm text-indigo-400">
                    {{ selectedConfiguration.title }}
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    Maximum Attempts
                </p>

                <p class="mt-1 text-sm text-slate-200">
                    3
                </p>
            </div>

            <div>
                <p class="text-xs text-slate-500">
                    Retry Delay
                </p>

                <p class="mt-1 text-sm text-amber-400">
                    1,000 ms
                </p>
            </div>
        </div>

        <!-- Run action -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <p class="text-xs text-slate-500">
                Maximum two retries after the initial attempt.
            </p>

            <button
                type="button"
                :disabled="executing"
                class="flex items-center gap-2 rounded-lg
                       bg-indigo-600 px-5 py-2.5
                       text-sm font-medium text-white
                       hover:bg-indigo-500
                       disabled:opacity-50"
                @click="runExperiment"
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
                        : 'Run Retry Experiment'
                }}
            </button>
        </div>

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="flex items-center gap-3 rounded-lg
                   border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <AlertCircle class="size-5 shrink-0 text-red-400" />

            <p class="text-sm text-red-400">
                {{ error }}
            </p>
        </div>

        <!-- Execution state -->

        <div
            v-if="executing"
            role="status"
            class="flex flex-col items-center
                   justify-center rounded-xl
                   border border-slate-800 py-12"
        >
            <LoaderCircle
                class="size-8 animate-spin text-indigo-400"
            />

            <p class="mt-4 text-sm text-slate-300">
                Executing retry workflow...
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Waiting for completed processing attempts.
            </p>
        </div>

        <!-- Empty result -->

        <div
            v-else-if="!result && !error"
            class="rounded-xl border border-dashed
                   border-slate-800 py-12 text-center"
        >
            <Repeat class="mx-auto size-9 text-slate-700" />

            <p class="mt-3 text-sm text-slate-500">
                No retry experiment executed yet.
            </p>
        </div>

        <!-- Experiment result -->

        <template v-if="result">

            <div
                class="space-y-5 rounded-xl
                       border border-slate-800 p-5"
            >
                <div
                    class="flex flex-wrap items-center
                           justify-between gap-3"
                >
                    <h4 class="font-semibold text-white">
                        Retry Experiment Result
                    </h4>

                    <span
                        class="rounded-full border
                               px-3 py-1.5 text-xs"
                        :class="{
                            'border-green-500/20 bg-green-500/10 text-green-400':
                                result.verified,

                            'border-red-500/20 bg-red-500/10 text-red-400':
                                !result.verified,
                        }"
                    >
                        {{ result.verified ? 'Passed' : 'Failed' }}
                    </span>
                </div>

                <!-- Result statistics -->

                <div
                    class="grid grid-cols-2 gap-3
                           lg:grid-cols-3"
                >
                    <div
                        v-for="item in [
                            {
                                label: 'Total Attempts',
                                value: statistics?.actual_attempts,
                                color: 'text-white',
                            },
                            {
                                label: 'Total Retries',
                                value: statistics?.retries,
                                color: 'text-amber-400',
                            },
                            {
                                label: 'Duration',
                                value: formatMilliseconds(result.duration_ms),
                                color: 'text-sky-400',
                            },
                            {
                                label: 'Limit Reached',
                                value: formatBoolean(
                                    statistics?.retry_limit_reached
                                ),
                                color: 'text-slate-200',
                            },
                            {
                                label: 'Failure Queue Verified',
                                value: formatBoolean(
                                    statistics?.failure_queue_verified
                                ),
                                color: 'text-slate-200',
                            },
                            {
                                label: 'Retry Cycles Verified',
                                value: formatBoolean(
                                    statistics?.all_retry_hops_verified
                                ),
                                color: statistics?.all_retry_hops_verified
                                    ? 'text-green-400'
                                    : 'text-red-400',
                            },
                        ]"
                        :key="item.label"
                        class="min-w-0 rounded-lg
                               bg-slate-800/40 p-4"
                    >
                        <p class="text-xs text-slate-400">
                            {{ item.label }}
                        </p>

                        <p
                            class="mt-2 break-all
                                   text-lg font-semibold"
                            :class="item.color"
                        >
                            {{ item.value ?? '—' }}
                        </p>
                    </div>
                </div>

                <!-- Processing attempts -->

                <div>
                    <h4 class="font-medium text-white">
                        Processing Attempts
                    </h4>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="attempt in result.attempts"
                            :key="attempt.attempt"
                            class="rounded-lg border
                                   border-slate-800 p-4"
                        >
                            <div
                                class="flex flex-wrap items-center
                                       justify-between gap-3"
                            >
                                <div class="flex items-center gap-3">
                                    <span
                                        class="flex size-8 items-center
                                               justify-center rounded-full
                                               bg-indigo-500/10
                                               text-sm text-indigo-400"
                                    >
                                        {{ attempt.attempt }}
                                    </span>

                                    <span class="text-sm font-medium text-white">
                                        Processing Attempt
                                        {{ attempt.attempt }}
                                    </span>
                                </div>

                                <span
                                    class="rounded-md px-2.5 py-1
                                           text-xs"
                                    :class="statusClass(attempt.status)"
                                >
                                    {{ statusLabel(attempt.status) }}
                                </span>
                            </div>

                            <div
                                class="mt-4 grid grid-cols-2 gap-3"
                            >
                                <div class="rounded-lg bg-slate-800/30 p-3">
                                    <p class="text-xs text-slate-500">
                                        Previous Rejections
                                    </p>

                                    <p class="mt-1 text-lg text-red-400">
                                        {{ attempt.rejected_count }}
                                    </p>
                                </div>

                                <div class="rounded-lg bg-slate-800/30 p-3">
                                    <p class="text-xs text-slate-500">
                                        Previous TTL Expirations
                                    </p>

                                    <p class="mt-1 text-lg text-amber-400">
                                        {{ attempt.expired_count }}
                                    </p>
                                </div>
                            </div>

                            <p class="mt-3 break-all text-xs text-slate-500">
                                Message ID: {{ attempt.message_id }}
                            </p>

                            <!-- Retry delay -->

                            <div
                                v-if="attempt.status === 'retrying'"
                                class="mt-4 flex items-center gap-2
                                       rounded-lg bg-amber-500/5
                                       p-3 text-xs text-amber-400"
                            >
                                <Clock class="size-4 shrink-0" />

                                Retry scheduled with
                                {{ result.configuration.retry_delay_ms }}
                                ms TTL.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Final outcome -->

                <div
                    class="flex items-start gap-3 rounded-lg
                           border p-4"
                    :class="{
                        'border-green-500/20 bg-green-500/5':
                            result.outcome === 'processed',

                        'border-red-500/20 bg-red-500/5':
                            result.outcome === 'exhausted',
                    }"
                >
                    <CheckCircle2
                        v-if="result.outcome === 'processed'"
                        class="size-6 shrink-0 text-green-400"
                    />

                    <Archive
                        v-else
                        class="size-6 shrink-0 text-red-400"
                    />

                    <div>
                        <p
                            class="text-sm font-medium"
                            :class="result.outcome === 'processed'
                                ? 'text-green-400'
                                : 'text-red-400'"
                        >
                            {{
                                result.outcome === 'processed'
                                    ? 'Message Successfully Processed'
                                    : 'Retry Limit Exhausted'
                            }}
                        </p>

                        <p class="mt-1 text-xs text-slate-400">
                            {{
                                result.outcome === 'processed'
                                    ? 'Simulated processing completed and the message was acknowledged.'
                                    : statistics?.failure_queue_verified
                                        ? 'Message delivery to the final failure queue was verified.'
                                        : 'Final failure queue delivery could not be verified.'
                            }}
                        </p>
                    </div>
                </div>

                <!-- Temporary broker resources -->

                <details
                    class="rounded-lg border border-slate-800 p-4"
                >
                    <summary class="cursor-pointer text-sm text-slate-300">
                        Experiment Topology
                    </summary>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(value, key) in result.topology"
                            :key="key"
                        >
                            <p class="text-xs capitalize text-slate-500">
                                {{ key.replaceAll('_', ' ') }}
                            </p>

                            <p class="mt-1 break-all text-sm text-orange-400">
                                {{ value }}
                            </p>
                        </div>
                    </div>
                </details>

                <!-- Execution timeline -->

                <div>
                    <div class="flex items-center gap-2">
                        <Activity class="size-4 text-indigo-400" />

                        <h4 class="text-sm font-semibold text-white">
                            Execution Timeline
                        </h4>
                    </div>

                    <div class="mt-5">
                        <div
                            v-for="(step, index) in result.steps ?? []"
                            :key="index"
                            class="relative flex gap-4 pb-6 last:pb-0"
                        >
                            <div
                                v-if="index < result.steps.length - 1"
                                class="absolute bottom-0 left-4
                                       top-8 w-px bg-slate-700"
                            />

                            <div
                                class="relative z-10 flex size-8
                                       shrink-0 items-center
                                       justify-center rounded-full
                                       bg-indigo-500/10
                                       text-xs text-indigo-400"
                            >
                                {{ index + 1 }}
                            </div>

                            <div class="min-w-0 flex-1 pt-1">
                                <div
                                    class="flex flex-wrap items-center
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

                <details class="border-t border-slate-800 pt-4">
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
            </div>

        </template>
    </section>
</template>
