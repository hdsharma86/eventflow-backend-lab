<script setup>
import { ref } from 'vue';

import {
    ShieldAlert,
    Play,
    LoaderCircle,
    AlertCircle,
    CheckCircle2,
    XCircle,
    Server,
    ArrowRight,
    Clock,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const emit = defineEmits(['changed']);

const loading = ref(false);
const error = ref(null);
const result = ref(null);

const verificationLabels = {
    same_message:
        'Same message recovered',

    first_delivery_not_redelivered:
        'Original delivery verified',

    first_delivery_unacknowledged:
        'First delivery remained unacknowledged',

    message_redelivered:
        'Message successfully redelivered',

    recovery_acknowledged:
        'Recovery acknowledgement sent',

    queue_empty:
        'Queue empty after recovery',
};

async function runExperiment() {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;
    result.value = null;

    try {
        result.value = await rabbitmqApi.runRecovery();

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute recovery experiment.';

    } finally {
        loading.value = false;

        emit('changed');
    }
}
</script>

<template>
    <section
        class="space-y-6 rounded-xl border
               border-slate-800 bg-surface-900 p-5"
    >
        <!-- Heading -->

        <div class="flex items-start gap-3">
            <div
                class="flex size-11 shrink-0 items-center
                       justify-center rounded-xl
                       bg-orange-500/10 text-orange-400"
            >
                <ShieldAlert class="size-5" />
            </div>

            <div>
                <h2 class="text-lg font-semibold text-white">
                    Consumer Failure & Recovery
                </h2>

                <p class="mt-1 text-sm text-slate-400">
                    Explore how RabbitMQ recovers unacknowledged
                    messages after a consumer disconnects.
                </p>
            </div>
        </div>

        <!-- Experiment workflow -->

        <div
            class="grid grid-cols-1 items-center gap-4
                   md:grid-cols-[1fr_auto_1fr_auto_1fr]"
        >
            <div
                class="rounded-xl border border-orange-500/20
                       bg-orange-500/5 p-4 text-center"
            >
                <Server
                    class="mx-auto mb-2 size-6 text-orange-400"
                />

                <p class="text-sm font-medium text-white">
                    RabbitMQ
                </p>

                <p class="mt-1 text-xs text-slate-400">
                    Message delivery
                </p>
            </div>

            <ArrowRight
                class="mx-auto size-5 rotate-90
                       text-slate-600 md:rotate-0"
            />

            <div
                class="rounded-xl border border-red-500/20
                       bg-red-500/5 p-4 text-center"
            >
                <XCircle
                    class="mx-auto mb-2 size-6 text-red-400"
                />

                <p class="text-sm font-medium text-white">
                    Worker A
                </p>

                <p class="mt-1 text-xs text-red-400">
                    Disconnect without ACK
                </p>
            </div>

            <ArrowRight
                class="mx-auto size-5 rotate-90
                       text-slate-600 md:rotate-0"
            />

            <div
                class="rounded-xl border border-green-500/20
                       bg-green-500/5 p-4 text-center"
            >
                <CheckCircle2
                    class="mx-auto mb-2 size-6 text-green-400"
                />

                <p class="text-sm font-medium text-white">
                    Worker B
                </p>

                <p class="mt-1 text-xs text-green-400">
                    Recover and acknowledge
                </p>
            </div>
        </div>

        <!-- Execute -->

        <button
            type="button"
            :disabled="loading"
            class="inline-flex items-center gap-2
                   rounded-lg bg-orange-600 px-4 py-2.5
                   text-sm font-medium text-white
                   transition hover:bg-orange-500
                   disabled:cursor-not-allowed
                   disabled:opacity-50"
            @click="runExperiment"
        >
            <LoaderCircle
                v-if="loading"
                class="size-4 animate-spin"
            />

            <Play
                v-else
                class="size-4"
            />

            {{
                loading
                    ? 'Executing experiment...'
                    : 'Run Recovery Experiment'
            }}
        </button>

        <!-- Error -->

        <div
            v-if="error"
            role="alert"
            class="flex items-start gap-3 rounded-lg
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

        <!-- Results -->

        <template v-if="result">

            <div
                class="flex flex-wrap items-center
                       justify-between gap-3
                       border-t border-slate-800 pt-5"
            >
                <h3 class="font-semibold text-white">
                    Experiment Results
                </h3>

                <div class="flex items-center gap-3">
                    <span
                        class="flex items-center gap-1
                               text-xs text-slate-400"
                    >
                        <Clock class="size-4" />

                        {{ result.duration_ms }} ms
                    </span>

                    <span
                        class="rounded-full border px-3 py-1
                               text-xs font-medium uppercase"
                        :class="result.verified
                            ? 'border-green-500/20 bg-green-500/10 text-green-400'
                            : 'border-red-500/20 bg-red-500/10 text-red-400'"
                    >
                        {{ result.status }}
                    </span>
                </div>
            </div>

            <!-- Worker comparison -->

            <div class="grid gap-4 md:grid-cols-2">
                <div
                    v-for="delivery in [
                        result.first_delivery,
                        result.second_delivery
                    ]"
                    :key="delivery.worker"
                    class="min-w-0 rounded-xl border
                           border-slate-800 bg-slate-950/30 p-4"
                >
                    <h4 class="font-medium text-white">
                        {{ delivery.worker }}
                    </h4>

                    <dl class="mt-4 space-y-3 text-sm">

                        <div>
                            <dt class="text-xs text-slate-500">
                                Message ID
                            </dt>

                            <dd
                                class="mt-1 break-all
                                       font-mono text-xs text-slate-300"
                            >
                                {{ delivery.message_id }}
                            </dd>
                        </div>

                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-400">
                                Redelivered
                            </dt>

                            <dd
                                :class="delivery.redelivered
                                    ? 'text-amber-400'
                                    : 'text-slate-400'"
                            >
                                {{ delivery.redelivered ? 'Yes' : 'No' }}
                            </dd>
                        </div>

                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-400">
                                Acknowledged
                            </dt>

                            <dd
                                :class="delivery.acknowledged
                                    ? 'text-green-400'
                                    : 'text-red-400'"
                            >
                                {{ delivery.acknowledged ? 'Yes' : 'No' }}
                            </dd>
                        </div>

                    </dl>
                </div>
            </div>

            <!-- Verification -->

            <div
                class="overflow-hidden rounded-xl
                       border border-slate-800"
            >
                <h4
                    class="border-b border-slate-800
                           px-4 py-3 text-sm
                           font-medium text-white"
                >
                    Recovery Verification
                </h4>

                <div
                    v-for="(passed, key) in result.verification"
                    :key="key"
                    class="flex items-center justify-between
                           gap-3 border-b border-slate-800
                           px-4 py-3 last:border-0"
                >
                    <span class="text-sm text-slate-300">
                        {{ verificationLabels[key] || key }}
                    </span>

                    <CheckCircle2
                        v-if="passed"
                        class="size-5 shrink-0 text-green-400"
                    />

                    <XCircle
                        v-else
                        class="size-5 shrink-0 text-red-400"
                    />
                </div>
            </div>

            <!-- Execution timeline -->

            <div>
                <h4 class="mb-4 font-medium text-white">
                    Execution Timeline
                </h4>

                <div class="space-y-4">
                    <div
                        v-for="(step, index) in result.steps"
                        :key="index"
                        class="flex gap-3"
                    >
                        <div class="flex shrink-0 flex-col items-center">
                            <div
                                class="size-3 rounded-full
                                       border-2 border-orange-400
                                       bg-orange-500/20"
                            />

                            <div
                                v-if="index < result.steps.length - 1"
                                class="mt-1 w-px flex-1 bg-slate-700"
                            />
                        </div>

                        <div class="min-w-0 flex-1 pb-2">
                            <div
                                class="flex flex-wrap items-center
                                       justify-between gap-2"
                            >
                                <p
                                    class="text-sm font-medium
                                           text-slate-200"
                                >
                                    {{ step.event.replaceAll('_', ' ') }}
                                </p>

                                <span class="text-xs text-slate-500">
                                    +{{ step.elapsed_ms }} ms
                                </span>
                            </div>

                            <p class="mt-1 text-xs text-slate-400">
                                {{ step.description }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

        </template>

        <!-- Educational note -->

        <div
            class="rounded-lg border border-indigo-500/20
                   bg-indigo-500/5 p-4"
        >
            <p class="text-sm font-medium text-indigo-400">
                Engineering Concept
            </p>

            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                RabbitMQ automatically requeues unacknowledged
                messages when a consumer connection closes.
                A different consumer can receive the same message.
                Applications should implement idempotency to
                prevent duplicate business operations.
            </p>
        </div>
    </section>
</template>
