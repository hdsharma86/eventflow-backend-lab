<script setup>
import {
    ref,
    computed,
    watch,
    nextTick,
} from 'vue';

import {
    X,
    Plus,
    Trash2,
    ArrowRight,
    GitBranch,
    AlertCircle,
} from 'lucide-vue-next';

import rabbitmqApi from '../../services/rabbitmqApi';

/*
|--------------------------------------------------------------------------
| Component props
|--------------------------------------------------------------------------
*/

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },

    queue: {
        type: String,
        default: '',
    },

    exchanges: {
        type: Array,
        default: () => [],
    },
});

const emit = defineEmits([
    'close',
    'created',
]);

/*
|--------------------------------------------------------------------------
| Form state
|--------------------------------------------------------------------------
*/

const saving = ref(false);
const error = ref(null);

const exchangeSelect = ref(null);

const selectedExchange = ref('');
const routingKey = ref('');
const matchMode = ref('all');

let conditionSequence = 0;

function makeCondition() {
    return {
        id: ++conditionSequence,
        key: '',
        value: '',
    };
}

const conditions = ref([
    makeCondition(),
]);

/*
|--------------------------------------------------------------------------
| Available exchanges
|--------------------------------------------------------------------------
*/

const availableExchanges = computed(() =>
    props.exchanges.filter(
        exchange => exchange.is_lab_resource
    )
);

const exchangeDetails = computed(() =>
    availableExchanges.value.find(
        exchange => exchange.name === selectedExchange.value
    )
);

const exchangeType = computed(
    () => exchangeDetails.value?.type ?? ''
);

const descriptions = {
    direct: 'Only messages with an exact matching routing key reach this queue.',

    fanout: 'Every message published to this exchange reaches this queue.',

    topic: 'Messages are routed according to wildcard binding patterns. Use * for exactly one word and # for zero or more words.',

    headers: 'Messages are routed according to application header conditions.',
};

/*
|--------------------------------------------------------------------------
| Header conditions
|--------------------------------------------------------------------------
*/

function addCondition() {
    if (conditions.value.length < 10) {
        conditions.value.push(makeCondition());
    }
}

function removeCondition(index) {
    if (conditions.value.length > 1) {
        conditions.value.splice(index, 1);
    }
}

/*
|--------------------------------------------------------------------------
| Reset form
|--------------------------------------------------------------------------
*/

function resetForm() {
    error.value = null;

    selectedExchange.value = '';
    routingKey.value = '';
    matchMode.value = 'all';

    conditions.value = [
        makeCondition(),
    ];
}

watch(
    () => props.open,
    async (open) => {
        if (open) {
            resetForm();

            await nextTick();

            exchangeSelect.value?.focus();
        }
    }
);

watch(selectedExchange, () => {
    routingKey.value = '';
    error.value = null;
});

/*
|--------------------------------------------------------------------------
| Close modal
|--------------------------------------------------------------------------
*/

function closeModal() {
    if (!saving.value) {
        emit('close');
    }
}

/*
|--------------------------------------------------------------------------
| Build header configuration
|--------------------------------------------------------------------------
*/

function buildHeaders() {
    const entries = [];

    const keys = new Set();

    for (const condition of conditions.value) {
        const key = condition.key.trim();

        if (
            !/^[a-zA-Z_][a-zA-Z0-9._-]*$/.test(key)
            || key.startsWith('x-')
        ) {
            throw new Error(
                'Enter a valid application header name.'
            );
        }

        if (keys.has(key)) {
            throw new Error(
                `Duplicate header condition: ${key}`
            );
        }

        keys.add(key);

        entries.push([
            key,
            condition.value,
        ]);
    }

    return {
        'x-match': matchMode.value,
        ...Object.fromEntries(entries),
    };
}

/*
|--------------------------------------------------------------------------
| Create binding
|--------------------------------------------------------------------------
*/

async function createBinding() {
    if (saving.value) {
        return;
    }

    error.value = null;

    if (!exchangeDetails.value) {
        error.value = 'Select a valid exchange.';

        return;
    }

    if (!props.queue.startsWith('eventflow.lab.')) {
        error.value = 'Only interactive lab queues can be bound.';

        return;
    }

    saving.value = true;

    try {
        const headers = exchangeType.value === 'headers'
            ? buildHeaders()
            : {};

        const result = await rabbitmqApi.createBinding({
            queue: props.queue,

            exchange: selectedExchange.value,

            routing_key: ['fanout', 'headers'].includes(
                exchangeType.value
            )
                ? ''
                : routingKey.value,

            headers,
        });

        emit('created', result);

    } catch (exception) {
        error.value = exception.message
            || 'Unable to create exchange binding.';

    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Teleport to="body">

        <div
            v-if="open"
            class="fixed inset-0 z-50 flex
                   items-center justify-center
                   bg-black/70 p-4 backdrop-blur-sm"
            @click.self="closeModal"
            @keydown.esc.prevent="closeModal"
        >
            <section
                role="dialog"
                aria-modal="true"
                aria-labelledby="binding-modal-title"
                class="max-h-[90vh] w-full max-w-2xl
                       overflow-y-auto rounded-xl
                       border border-slate-700
                       bg-slate-900 shadow-2xl"
            >
                <!-- Modal heading -->

                <div
                    class="flex items-center
                           justify-between gap-4 border-b
                           border-slate-800 p-5"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-10 items-center
                                   justify-center rounded-lg
                                   bg-orange-500/10
                                   text-orange-400"
                        >
                            <GitBranch class="size-5" />
                        </div>

                        <div>
                            <h2
                                id="binding-modal-title"
                                class="font-semibold text-white"
                            >
                                Create Queue Binding
                            </h2>

                            <p class="mt-1 text-xs text-slate-500">
                                Connect an exchange to a queue.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        aria-label="Close binding form"
                        :disabled="saving"
                        class="text-slate-400
                               hover:text-white"
                        @click="closeModal"
                    >
                        <X class="size-5" />
                    </button>
                </div>

                <form @submit.prevent="createBinding">

                    <div class="space-y-5 p-5">

                        <!-- Destination queue -->

                        <div>
                            <p class="text-xs text-slate-400">
                                Destination Queue
                            </p>

                            <div
                                class="mt-2 break-all
                                       rounded-lg border
                                       border-slate-800
                                       bg-slate-800/40 p-3
                                       text-sm text-indigo-400"
                            >
                                {{ queue }}
                            </div>
                        </div>

                        <!-- Source exchange -->

                        <div>
                            <label
                                for="binding-exchange"
                                class="text-xs text-slate-400"
                            >
                                Source Exchange
                            </label>

                            <select
                                id="binding-exchange"
                                ref="exchangeSelect"
                                v-model="selectedExchange"
                                required
                                class="mt-2 w-full rounded-lg
                                       border border-slate-700
                                       bg-slate-950 px-3 py-3
                                       text-sm text-slate-300"
                            >
                                <option value="">
                                    Select an exchange
                                </option>

                                <option
                                    v-for="exchange in availableExchanges"
                                    :key="exchange.name"
                                    :value="exchange.name"
                                >
                                    {{ exchange.name }}
                                    ({{ exchange.type }})
                                </option>
                            </select>

                            <p
                                v-if="!availableExchanges.length"
                                class="mt-2 text-xs text-amber-400"
                            >
                                Create an interactive lab exchange
                                before adding bindings.
                            </p>
                        </div>

                        <!-- Routing explanation -->

                        <div
                            v-if="exchangeType"
                            class="rounded-lg border
                                   border-orange-500/10
                                   bg-orange-500/5 p-4
                                   text-xs leading-relaxed
                                   text-orange-300"
                        >
                            <p
                                class="mb-1 font-medium capitalize"
                            >
                                {{ exchangeType }} Exchange
                            </p>

                            {{ descriptions[exchangeType] }}
                        </div>

                        <!-- Direct and topic routing key -->

                        <div
                            v-if="['direct', 'topic'].includes(exchangeType)"
                        >
                            <label
                                for="binding-routing-key"
                                class="text-xs text-slate-400"
                            >
                                {{
                                    exchangeType === 'topic'
                                        ? 'Binding Pattern'
                                        : 'Routing Key'
                                }}
                            </label>

                            <input
                                id="binding-routing-key"
                                v-model="routingKey"
                                type="text"
                                maxlength="255"
                                :placeholder="exchangeType === 'topic'
                                    ? 'order.*'
                                    : 'order.created'"
                                class="mt-2 w-full rounded-lg
                                       border border-slate-700
                                       bg-slate-950 px-3 py-3
                                       text-sm text-slate-200"
                            />
                        </div>

                        <!-- Fanout configuration -->

                        <div
                            v-if="exchangeType === 'fanout'"
                            class="rounded-lg bg-slate-800/40
                                   p-4 text-sm text-slate-400"
                        >
                            No routing key is required for
                            a fanout exchange.
                        </div>

                        <!-- Headers configuration -->

                        <section
                            v-if="exchangeType === 'headers'"
                            class="space-y-4"
                        >
                            <div>
                                <label
                                    for="binding-match-mode"
                                    class="text-xs text-slate-400"
                                >
                                    Matching Mode
                                </label>

                                <select
                                    id="binding-match-mode"
                                    v-model="matchMode"
                                    class="mt-2 w-full rounded-lg
                                           border border-slate-700
                                           bg-slate-950 px-3 py-3
                                           text-sm text-slate-300"
                                >
                                    <option value="all">
                                        All conditions — AND
                                    </option>

                                    <option value="any">
                                        Any condition — OR
                                    </option>
                                </select>
                            </div>

                            <div
                                class="flex items-center
                                       justify-between"
                            >
                                <h4 class="text-sm font-medium text-slate-300">
                                    Header Conditions
                                </h4>

                                <button
                                    type="button"
                                    :disabled="conditions.length >= 10"
                                    class="flex items-center gap-1
                                           text-xs text-indigo-400
                                           hover:text-indigo-300
                                           disabled:opacity-50"
                                    @click="addCondition"
                                >
                                    <Plus class="size-4" />

                                    Add Condition
                                </button>
                            </div>

                            <div
                                v-for="(condition, index) in conditions"
                                :key="condition.id"
                                class="flex items-center gap-2"
                            >
                                <input
                                    v-model="condition.key"
                                    type="text"
                                    placeholder="department"
                                    :aria-label="`Header name ${index + 1}`"
                                    class="min-w-0 flex-1
                                           rounded-lg border
                                           border-slate-700
                                           bg-slate-950 p-2.5
                                           text-sm text-slate-300"
                                />

                                <span class="text-slate-500">=</span>

                                <input
                                    v-model="condition.value"
                                    type="text"
                                    placeholder="finance"
                                    :aria-label="`Header value ${index + 1}`"
                                    class="min-w-0 flex-1
                                           rounded-lg border
                                           border-slate-700
                                           bg-slate-950 p-2.5
                                           text-sm text-slate-300"
                                />

                                <button
                                    type="button"
                                    :disabled="conditions.length === 1"
                                    :aria-label="`Remove condition ${index + 1}`"
                                    class="shrink-0 p-2
                                           text-slate-500
                                           hover:text-red-400
                                           disabled:opacity-30"
                                    @click="removeCondition(index)"
                                >
                                    <Trash2 class="size-4" />
                                </button>
                            </div>

                            <p class="text-xs text-slate-500">
                                Header values in this form are
                                matched as strings.
                            </p>
                        </section>

                        <!-- Binding preview -->

                        <div
                            v-if="selectedExchange"
                            class="rounded-lg border
                                   border-slate-800
                                   bg-slate-950/50 p-4"
                        >
                            <p
                                class="mb-3 text-xs
                                       font-medium text-slate-500"
                            >
                                Binding Preview
                            </p>

                            <div class="space-y-3 text-center">
                                <div
                                    class="break-all rounded-lg
                                           bg-orange-500/10 p-3
                                           text-sm text-orange-400"
                                >
                                    {{ selectedExchange }}
                                </div>

                                <div
                                    class="flex flex-col items-center
                                           gap-2 text-xs text-slate-400"
                                >
                                    <span v-if="exchangeType === 'headers'">
                                        Header matching: {{ matchMode }}
                                    </span>

                                    <span v-else-if="exchangeType === 'fanout'">
                                        Broadcast
                                    </span>

                                    <span v-else>
                                        {{ routingKey || '(empty routing key)' }}
                                    </span>

                                    <ArrowRight
                                        class="size-4 rotate-90
                                               text-slate-500"
                                    />
                                </div>

                                <div
                                    class="break-all rounded-lg
                                           bg-indigo-500/10 p-3
                                           text-sm text-indigo-400"
                                >
                                    {{ queue }}
                                </div>
                            </div>
                        </div>

                        <!-- Error state -->

                        <div
                            v-if="error"
                            role="alert"
                            class="flex items-center gap-2
                                   rounded-lg bg-red-500/5
                                   p-3 text-sm text-red-400"
                        >
                            <AlertCircle class="size-4 shrink-0" />

                            {{ error }}
                        </div>

                    </div>

                    <!-- Modal footer -->

                    <div
                        class="flex justify-end gap-3
                               border-t border-slate-800 p-5"
                    >
                        <button
                            type="button"
                            :disabled="saving"
                            class="rounded-lg border
                                   border-slate-700 px-4 py-2.5
                                   text-sm text-slate-300
                                   hover:bg-slate-800"
                            @click="closeModal"
                        >
                            Cancel
                        </button>

                        <button
                            type="submit"
                            :disabled="saving || !selectedExchange"
                            class="rounded-lg bg-indigo-600
                                   px-4 py-2.5 text-sm
                                   font-medium text-white
                                   hover:bg-indigo-500
                                   disabled:opacity-50"
                        >
                            {{
                                saving
                                    ? 'Creating Binding...'
                                    : 'Create Binding'
                            }}
                        </button>
                    </div>

                </form>
            </section>
        </div>
    </Teleport>
</template>
