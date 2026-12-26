<script setup>
import { ref, computed } from 'vue';

import {
    ListOrdered,
    Play,
    LoaderCircle,
    CheckCircle2,
    XCircle,
    AlertCircle,
    Clock,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

const emit = defineEmits(['changed']);

const result = ref(null);
const loading = ref(false);
const error = ref(null);

const verificationLabels = {
    fifo_order_preserved: 'FIFO order preserved',
    priority_order_verified: 'Priority order verified',
    all_messages_received: 'All messages received',
    fifo_queue_empty: 'FIFO queue empty',
    priority_queue_empty: 'Priority queue empty',
};

const priorityColors = {
    1: 'border-slate-700 bg-slate-800 text-slate-400',
    2: 'border-blue-500/20 bg-blue-500/10 text-blue-400',
    3: 'border-yellow-500/20 bg-yellow-500/10 text-yellow-400',
    4: 'border-orange-500/20 bg-orange-500/10 text-orange-400',
    5: 'border-red-500/20 bg-red-500/10 text-red-400',
};

const deliveryGroups = computed(() => {
    if (!result.value) {
        return [];
    }

    return [
        {
            title: 'Publishing Order',
            description: 'Original order of published messages.',
            messages: result.value.published,
        },
        {
            title: 'Normal FIFO Queue',
            description: 'Messages retrieved in publishing order.',
            messages: result.value.fifo_deliveries,
        },
        {
            title: 'Priority Queue',
            description: 'Higher-priority waiting messages retrieved first.',
            messages: result.value.priority_deliveries,
        },
    ];
});

async function runExperiment() {
    if (loading.value) {
        return;
    }

    loading.value = true;
    error.value = null;
    result.value = null;

    try {
        result.value = await rabbitmqApi.runPriority();

    } catch (exception) {
        error.value = exception.message
            || 'Unable to execute priority experiment.';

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
                <ListOrdered class="size-5" />
            </div>

            <div>
                <h2 class="text-lg font-semibold text-white">
                    Message Priority Lab
                </h2>

                <p class="mt-1 text-sm text-slate-400">
                    Compare standard FIFO delivery with
                    priority-based message processing.
                </p>
            </div>
        </div>

        <!-- Configuration -->

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">

            <div
                class="rounded-xl border border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Messages per Queue
                </p>

                <p class="mt-2 text-2xl font-semibold text-white">
                    {{ result?.configuration?.message_count ?? 5 }}
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Maximum Priority
                </p>

                <p class="mt-2 text-2xl font-semibold text-white">
                    {{ result?.configuration?.max_priority ?? 5 }}
                </p>
            </div>

            <div
                class="rounded-xl border border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Queue Type
                </p>

                <p
                    class="mt-2 text-2xl font-semibold
                           capitalize text-white"
                >
                    {{ result?.configuration?.queue_type ?? 'classic' }}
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
                    : 'Run Priority Experiment'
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

        <template v-if="result">

            <!-- Result heading -->

            <div
                class="flex flex-wrap items-center
                       justify-between gap-3
                       border-t border-slate-800 pt-5"
            >
                <h3 class="font-semibold text-white">
                    Delivery Order Comparison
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

            <!-- Delivery comparison -->

            <div
                v-for="group in deliveryGroups"
                :key="group.title"
                class="rounded-xl border border-slate-800 p-4"
            >
                <h4 class="text-sm font-medium text-white">
                    {{ group.title }}
                </h4>

                <p class="mt-1 text-xs text-slate-400">
                    {{ group.description }}
                </p>

                <div
                    class="mt-4 grid grid-cols-2
                           gap-3 sm:grid-cols-3 lg:grid-cols-5"
                >
                    <div
                        v-for="(message, index) in group.messages"
                        :key="message.id"
                        class="flex min-w-0 flex-col items-center
                               rounded-xl border p-3 text-center"
                        :class="priorityColors[message.priority]
                            || priorityColors[1]"
                    >
                        <span class="text-xs opacity-70">
                            Position {{ index + 1 }}
                        </span>

                        <span class="my-2 text-2xl font-bold">
                            {{ message.id }}
                        </span>

                        <span
                            class="rounded-full bg-black/20
                                   px-2.5 py-1 text-xs"
                        >
                            Priority {{ message.priority }}
                        </span>

                        <p
                            class="mt-3 break-words
                                   text-xs text-slate-300"
                        >
                            {{ message.task }}
                        </p>
                    </div>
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
                    Experiment Verification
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

        </template>

        <!-- Engineering concept -->

        <div
            class="rounded-lg border border-indigo-500/20
                   bg-indigo-500/5 p-4"
        >
            <p class="text-sm font-medium text-indigo-400">
                Engineering Concept
            </p>

            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                Standard FIFO queues retrieve messages in
                enqueueing order under controlled conditions.
                Priority-enabled queues prefer higher-priority
                waiting messages.
            </p>

            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                Priority does not interrupt an already executing
                task. Consumer prefetch, concurrent workers and
                redelivery can affect observed processing order.
            </p>
        </div>

    </section>
</template>
