<script setup>
import { ref, computed } from 'vue';

import {
    Archive,
    XCircle,
    Clock,
    Play,
    LoaderCircle,
    CheckCircle2,
    AlertCircle,
    Activity,
    ArrowRight,
    GitBranch,
    Layers,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const emit = defineEmits(['changed']);

/*
|--------------------------------------------------------------------------
| Experiment configuration
|--------------------------------------------------------------------------
*/

const experiments = [
    {
        id: 'rejected',
        title: 'Rejected Message',
        description:
            'Reject a delivery without requeue and observe dead-letter routing.',
        icon: XCircle,
        color: 'text-red-400',
        background: 'bg-red-500/10',
    },
    {
        id: 'expired',
        title: 'Expired Message',
        description:
            'Publish a message with a one-second TTL and observe its expiration.',
        icon: Clock,
        color: 'text-amber-400',
        background: 'bg-amber-500/10',
    },
];

/*
|--------------------------------------------------------------------------
| Experiment state
|--------------------------------------------------------------------------
*/

const selectedReason = ref('rejected');

const executing = ref(false);
const error = ref(null);
const result = ref(null);

const deadLetterHistory = computed(() => {
    const history = result.value?.message?.headers?.['x-death'];

    return Array.isArray(history)
        ? history
        : [];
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
        result.value = await rabbitmqApi.runDeadLetter(
            selectedReason.value
        );

        emit('changed');

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute dead-letter experiment.';

    } finally {
        executing.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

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
                       bg-orange-500/10 text-orange-400"
            >
                <Archive class="size-6" />
            </div>

            <div>
                <h3 class="font-semibold text-white">
                    Dead-Letter & TTL Lab
                </h3>

                <p class="mt-1 text-xs text-slate-400">
                    Observe rejected and expired messages
                    routed to a dead-letter queue.
                </p>
            </div>
        </div>

        <!-- Experiment selection -->

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <button
                v-for="experiment in experiments"
                :key="experiment.id"
                type="button"
                :disabled="executing"
                :aria-pressed="selectedReason === experiment.id"
                class="min-w-0 rounded-xl border p-4
                       text-left transition
                       disabled:opacity-50"
                :class="{
                    'border-indigo-500 bg-indigo-500/5':
                        selectedReason === experiment.id,

                    'border-slate-800 hover:border-slate-600':
                        selectedReason !== experiment.id,
                }"
                @click="selectedReason = experiment.id"
            >
                <div
                    class="flex size-10 items-center
                           justify-center rounded-lg"
                    :class="[
                        experiment.background,
                        experiment.color,
                    ]"
                >
                    <component
                        :is="experiment.icon"
                        class="size-5"
                    />
                </div>

                <p class="mt-4 text-sm font-semibold text-white">
                    {{ experiment.title }}
                </p>

                <p class="mt-2 text-xs leading-relaxed text-slate-400">
                    {{ experiment.description }}
                </p>
            </button>
        </div>

        <!-- Expected routing topology -->

        <div
            class="rounded-xl border border-slate-800 p-4"
        >
            <h4 class="mb-4 text-xs font-medium text-slate-400">
                Experiment Topology
            </h4>

            <div
                class="flex flex-col items-center
                       gap-3 lg:flex-row"
            >
                <div
                    class="w-full min-w-0 flex-1 rounded-lg
                           border border-indigo-500/20
                           bg-indigo-500/5 p-4 text-center"
                >
                    <Layers
                        class="mx-auto size-5 text-indigo-400"
                    />

                    <p class="mt-2 text-sm text-white">
                        Source Queue
                    </p>
                </div>

                <ArrowRight
                    class="size-5 shrink-0 rotate-90
                           text-slate-600 lg:rotate-0"
                />

                <div
                    class="w-full min-w-0 flex-1 rounded-lg
                           border border-orange-500/20
                           bg-orange-500/5 p-4 text-center"
                >
                    <GitBranch
                        class="mx-auto size-5 text-orange-400"
                    />

                    <p class="mt-2 text-sm text-white">
                        Dead-Letter Exchange
                    </p>
                </div>

                <ArrowRight
                    class="size-5 shrink-0 rotate-90
                           text-slate-600 lg:rotate-0"
                />

                <div
                    class="w-full min-w-0 flex-1 rounded-lg
                           border border-red-500/20
                           bg-red-500/5 p-4 text-center"
                >
                    <Archive
                        class="mx-auto size-5 text-red-400"
                    />

                    <p class="mt-2 text-sm text-white">
                        Dead-Letter Queue
                    </p>
                </div>
            </div>
        </div>

        <!-- Run experiment -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <p class="text-xs text-slate-500">
                Uses isolated temporary queues and exchange.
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
                        : 'Run Experiment'
                }}
            </button>
        </div>

        <!-- Error -->

        <div
            v-if="error"
            role="alert"
            class="flex items-center gap-3 rounded-lg
                   border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <AlertCircle
                class="size-5 shrink-0 text-red-400"
            />

            <p class="text-sm text-red-400">
                {{ error }}
            </p>
        </div>

        <!-- Loading state -->

        <div
            v-if="executing"
            role="status"
            class="flex flex-col items-center
                   justify-center rounded-xl
                   border border-slate-800 py-10"
        >
            <LoaderCircle
                class="size-8 animate-spin text-indigo-400"
            />

            <p class="mt-3 text-sm text-slate-400">
                Waiting for the dead-letter verification result...
            </p>
        </div>

        <!-- Empty state -->

        <div
            v-else-if="!result && !error"
            class="rounded-xl border border-dashed
                   border-slate-800 py-10 text-center"
        >
            <Archive class="mx-auto size-8 text-slate-700" />

            <p class="mt-3 text-sm text-slate-500">
                No dead-letter experiment executed yet.
            </p>
        </div>

        <!-- Experiment results -->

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
                        Experiment Result
                    </h4>

                    <span
                        class="flex items-center gap-2 rounded-full
                               border px-3 py-1.5 text-xs"
                        :class="{
                            'border-green-500/20 bg-green-500/10 text-green-400':
                                result.verified,

                            'border-red-500/20 bg-red-500/10 text-red-400':
                                !result.verified,
                        }"
                    >
                        <CheckCircle2
                            v-if="result.verified"
                            class="size-4"
                        />

                        <XCircle
                            v-else
                            class="size-4"
                        />

                        {{ result.verified ? 'Passed' : 'Failed' }}
                    </span>
                </div>

                <!-- Result metrics -->

                <div
                    class="grid grid-cols-2 gap-3
                           lg:grid-cols-3"
                >
                    <div
                        v-for="item in [
                            {
                                label: 'Message Received',
                                value: formatBoolean(
                                    result.verification?.message_received
                                ),
                            },
                            {
                                label: 'Same Message',
                                value: formatBoolean(
                                    result.verification?.same_message
                                ),
                            },
                            {
                                label: 'Expected Reason',
                                value: result.verification?.expected_reason,
                            },
                            {
                                label: 'Observed Reason',
                                value: result.verification?.observed_reason,
                            },
                            {
                                label: 'Dead-Letter Count',
                                value: result.verification?.dead_letter_count,
                            },
                            {
                                label: 'Duration',
                                value: formatMilliseconds(
                                    result.duration_ms
                                ),
                            },
                        ]"
                        :key="item.label"
                        class="min-w-0 rounded-lg
                               bg-slate-800/40 p-4"
                    >
                        <p class="text-xs text-slate-400">
                            {{ item.label }}
                        </p>

                        <p class="mt-2 break-all text-lg
                                  font-semibold text-white">
                            {{ item.value ?? '—' }}
                        </p>
                    </div>
                </div>

                <!-- Actual topology -->

                <div
                    class="space-y-3 rounded-lg
                           border border-slate-800 p-4"
                >
                    <h5 class="text-sm font-semibold text-white">
                        Temporary Broker Resources
                    </h5>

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

                <!-- Dead-letter history -->

                <div
                    class="rounded-lg border
                           border-orange-500/20
                           bg-orange-500/5 p-4"
                >
                    <h5 class="text-sm font-semibold text-orange-400">
                        Broker x-death History
                    </h5>

                    <p class="mt-1 text-xs text-slate-400">
                        Dead-letter metadata recorded by RabbitMQ.
                    </p>

                    <div
                        v-for="(death, index) in deadLetterHistory"
                        :key="index"
                        class="mt-4 space-y-3
                               rounded-lg border
                               border-slate-800
                               bg-slate-900/50 p-4"
                    >
                        <div
                            v-for="item in [
                                {
                                    label: 'Reason',
                                    value: death.reason,
                                },
                                {
                                    label: 'Count',
                                    value: death.count,
                                },
                                {
                                    label: 'Original Queue',
                                    value: death.queue,
                                },
                                {
                                    label: 'Original Exchange',
                                    value: death.exchange === ''
                                        ? 'Default Exchange'
                                        : death.exchange,
                                },
                                {
                                    label: 'Original Expiration',
                                    value: death['original-expiration'],
                                },
                            ]"
                            :key="item.label"
                            class="flex flex-wrap
                                   justify-between gap-2"
                        >
                            <span class="text-xs text-slate-400">
                                {{ item.label }}
                            </span>

                            <span class="break-all text-xs text-slate-200">
                                {{ item.value ?? '—' }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="!deadLetterHistory.length"
                        class="mt-4 text-xs text-slate-500"
                    >
                        No x-death history was received.
                    </p>
                </div>

                <!-- Message payload and headers -->

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="min-w-0">
                        <h5 class="mb-3 text-sm text-slate-300">
                            Message Payload
                        </h5>

                        <pre
                            class="max-h-80 overflow-auto
                                   rounded-lg bg-slate-950
                                   p-4 text-xs text-green-400"
                        >{{ JSON.stringify(result.message?.payload, null, 2) }}</pre>
                    </div>

                    <div class="min-w-0">
                        <h5 class="mb-3 text-sm text-slate-300">
                            Message Headers
                        </h5>

                        <pre
                            class="max-h-80 overflow-auto
                                   rounded-lg bg-slate-950
                                   p-4 text-xs text-sky-400"
                        >{{ JSON.stringify(result.message?.headers, null, 2) }}</pre>
                    </div>
                </div>

                <!-- Execution timeline -->

                <div>
                    <div class="flex items-center gap-2">
                        <Activity class="size-4 text-indigo-400" />

                        <h5 class="text-sm font-semibold text-white">
                            Execution Timeline
                        </h5>
                    </div>

                    <div class="mt-5">
                        <div
                            v-for="(step, index) in result.steps ?? []"
                            :key="index"
                            class="relative flex gap-4
                                   pb-6 last:pb-0"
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
                                    <p class="break-all text-sm text-white">
                                        {{ step.event }}
                                    </p>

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
