<script setup>
import { ref, computed } from 'vue';

import {
    ShieldCheck,
    CheckCircle2,
    XCircle,
    Repeat,
    Play,
    Clock,
    Activity,
    AlertCircle,
    LoaderCircle,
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
        id: 'ack',
        title: 'ACK',
        description: 'Acknowledge a successfully processed message.',
        expectation: 'The message is no longer available in the queue.',
        icon: CheckCircle2,
        color: 'text-green-400',
        background: 'bg-green-500/10',
    },
    {
        id: 'nack_requeue',
        title: 'NACK + Requeue',
        description: 'Reject a delivery and return it for redelivery.',
        expectation: 'The same message becomes available again.',
        icon: Repeat,
        color: 'text-amber-400',
        background: 'bg-amber-500/10',
    },
    {
        id: 'nack_discard',
        title: 'NACK Without Requeue',
        description: 'Reject a delivery without returning it to the queue.',
        expectation: 'The message is discarded or dead-lettered.',
        icon: XCircle,
        color: 'text-red-400',
        background: 'bg-red-500/10',
    },
];

/*
|--------------------------------------------------------------------------
| Experiment state
|--------------------------------------------------------------------------
*/

const selectedAction = ref('ack');

const executing = ref(false);
const error = ref(null);
const result = ref(null);

const selectedExperiment = computed(() => {
    return experiments.find(
        experiment => experiment.id === selectedAction.value
    );
});

const resultExperiment = computed(() => {
    return experiments.find(
        experiment => experiment.id === result.value?.action
    );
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
        result.value = await rabbitmqApi.runAcknowledgement(
            selectedAction.value
        );

        emit('changed');

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute acknowledgement experiment.';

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

    return 'Not applicable';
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
                    Acknowledgement Lab
                </h3>

                <p class="mt-1 text-xs text-slate-400">
                    Explore how RabbitMQ handles
                    successful and failed deliveries.
                </p>
            </div>
        </div>

        <!-- Experiment selection -->

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <button
                v-for="experiment in experiments"
                :key="experiment.id"
                type="button"
                :disabled="executing"
                :aria-pressed="selectedAction === experiment.id"
                class="min-w-0 rounded-xl border p-4
                       text-left transition
                       disabled:cursor-not-allowed
                       disabled:opacity-50"
                :class="{
                    'border-indigo-500 bg-indigo-500/5':
                        selectedAction === experiment.id,

                    'border-slate-800 hover:border-slate-600':
                        selectedAction !== experiment.id,
                }"
                @click="selectedAction = experiment.id"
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

        <!-- Expected behaviour -->

        <div
            class="rounded-lg border border-indigo-500/20
                   bg-indigo-500/5 p-4"
        >
            <p class="text-xs font-medium text-indigo-400">
                Expected Behaviour
            </p>

            <p class="mt-2 text-sm text-slate-300">
                {{ selectedExperiment.expectation }}
            </p>
        </div>

        <!-- Experiment action -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-4"
        >
            <p class="text-xs text-slate-500">
                Each experiment uses an isolated temporary queue.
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

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="flex items-center gap-3
                   rounded-lg border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <AlertCircle class="size-5 shrink-0 text-red-400" />

            <p class="text-sm text-red-400">
                {{ error }}
            </p>
        </div>

        <!-- Processing state -->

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
                Executing RabbitMQ experiment...
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Waiting for the broker verification result.
            </p>
        </div>

        <!-- Empty state -->

        <div
            v-else-if="!result && !error"
            class="flex flex-col items-center
                   justify-center rounded-xl
                   border border-dashed
                   border-slate-800 py-12"
        >
            <Activity class="size-9 text-slate-700" />

            <p class="mt-4 text-sm text-slate-400">
                No experiment executed yet.
            </p>

            <p class="mt-1 text-xs text-slate-500">
                Select an acknowledgement method and run the experiment.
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
                    <div>
                        <h4 class="font-semibold text-white">
                            Experiment Result
                        </h4>

                        <p class="mt-1 text-xs text-slate-400">
                            {{ resultExperiment?.title }}
                        </p>
                    </div>

                    <span
                        class="flex items-center gap-2 rounded-full
                               border px-3 py-1.5 text-xs font-medium"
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

                <!-- Verification cards -->

                <div
                    class="grid grid-cols-2 gap-3
                           lg:grid-cols-4"
                >
                    <div
                        v-for="item in [
                            {
                                label: 'Message Available',
                                value: formatBoolean(
                                    result.verification?.message_available
                                ),
                            },
                            {
                                label: 'Redelivered',
                                value: formatBoolean(
                                    result.verification?.redelivered
                                ),
                            },
                            {
                                label: 'Same Message Observed',
                                value: formatBoolean(
                                    result.verification?.same_message
                                ),
                            },
                            {
                                label: 'Total Duration',
                                value: formatMilliseconds(
                                    result.duration_ms
                                ),
                            },
                        ]"
                        :key="item.label"
                        class="rounded-lg bg-slate-800/40 p-4"
                    >
                        <p class="text-xs text-slate-400">
                            {{ item.label }}
                        </p>

                        <p class="mt-2 text-lg font-semibold text-white">
                            {{ item.value }}
                        </p>
                    </div>
                </div>

                <!-- Experiment metadata -->

                <div
                    class="space-y-3 rounded-lg
                           border border-slate-800 p-4"
                >
                    <div>
                        <p class="text-xs text-slate-500">
                            Experiment ID
                        </p>

                        <p class="mt-1 break-all text-sm text-slate-300">
                            {{ result.experiment_id }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-slate-500">
                            Temporary Queue
                        </p>

                        <p class="mt-1 break-all text-sm text-orange-400">
                            {{ result.queue }}
                        </p>
                    </div>
                </div>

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
                            <!-- Timeline connector -->

                            <div
                                v-if="index < result.steps.length - 1"
                                class="absolute bottom-0 left-4
                                       top-8 w-px bg-slate-700"
                            />

                            <!-- Step number -->

                            <div
                                class="relative z-10 flex size-8
                                       shrink-0 items-center
                                       justify-center rounded-full
                                       border border-indigo-500/20
                                       bg-indigo-500/10
                                       text-xs text-indigo-400"
                            >
                                {{ index + 1 }}
                            </div>

                            <!-- Step information -->

                            <div class="min-w-0 flex-1 pt-1">
                                <div
                                    class="flex flex-wrap items-center
                                           justify-between gap-2"
                                >
                                    <p class="break-all text-sm font-medium text-white">
                                        {{ step.event }}
                                    </p>

                                    <span
                                        class="flex items-center gap-1
                                               text-xs text-sky-400"
                                    >
                                        <Clock class="size-3" />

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

                <details
                    class="border-t border-slate-800 pt-4"
                >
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
