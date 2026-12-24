
<script setup>
import {
    ref,
    computed,
    watch,
    onUnmounted,
} from 'vue';

import {
    Terminal,
    Play,
    RotateCcw,
    LoaderCircle,
    AlertCircle,
    CheckCircle2,
    Info,
    Copy,
    Check,
} from 'lucide-vue-next';

import redisApi from '../../services/redisApi';

const emit = defineEmits([
    'executed',
]);

const commandGroups = {
    string: {
        label: 'String',

        commands: [
            {
                name: 'SET',
                syntax: 'SET key value',
                description:
                    'Store a string value. Replaces an existing value and removes its TTL.',
                arguments: [
                    {
                        label: 'Value',
                        placeholder: 'Wireless Mouse',
                    },
                ],
            },
            {
                name: 'GET',
                syntax: 'GET key',
                description:
                    'Retrieve the string value stored against a key.',
                arguments: [],
            },
            {
                name: 'INCR',
                syntax: 'INCR key',
                description:
                    'Increment an integer value by one.',
                arguments: [],
            },
            {
                name: 'DECR',
                syntax: 'DECR key',
                description:
                    'Decrement an integer value by one.',
                arguments: [],
            },
        ],
    },

    hash: {
        label: 'Hash',

        commands: [
            {
                name: 'HSET',
                syntax: 'HSET key field value',
                description:
                    'Create or update a field inside a Redis hash.',
                arguments: [
                    {
                        label: 'Field',
                        placeholder: 'name',
                    },
                    {
                        label: 'Value',
                        placeholder: 'John',
                    },
                ],
            },
            {
                name: 'HGET',
                syntax: 'HGET key field',
                description:
                    'Retrieve a specific field from a Redis hash.',
                arguments: [
                    {
                        label: 'Field',
                        placeholder: 'name',
                    },
                ],
            },
        ],
    },

    list: {
        label: 'List',

        commands: [
            {
                name: 'LPUSH',
                syntax: 'LPUSH key value',
                description:
                    'Insert a value at the beginning of a list.',
                arguments: [
                    {
                        label: 'Value',
                        placeholder: 'ORD-001',
                    },
                ],
            },
            {
                name: 'RPUSH',
                syntax: 'RPUSH key value',
                description:
                    'Append a value to the end of a list.',
                arguments: [
                    {
                        label: 'Value',
                        placeholder: 'ORD-002',
                    },
                ],
            },
        ],
    },

    set: {
        label: 'Set',

        commands: [
            {
                name: 'SADD',
                syntax: 'SADD key member',
                description:
                    'Add a unique member to an unordered set.',
                arguments: [
                    {
                        label: 'Member',
                        placeholder: 'Electronics',
                    },
                ],
            },
            {
                name: 'SREM',
                syntax: 'SREM key member',
                description:
                    'Remove a member from a set.',
                arguments: [
                    {
                        label: 'Member',
                        placeholder: 'Electronics',
                    },
                ],
            },
        ],
    },

    zset: {
        label: 'Sorted Set',

        commands: [
            {
                name: 'ZADD',
                syntax: 'ZADD key score member',
                description:
                    'Add or update a member with a numeric score.',
                arguments: [
                    {
                        label: 'Score',
                        placeholder: '150',
                        numeric: true,
                    },
                    {
                        label: 'Member',
                        placeholder: 'John',
                    },
                ],
            },
            {
                name: 'ZREM',
                syntax: 'ZREM key member',
                description:
                    'Remove a member from a sorted set.',
                arguments: [
                    {
                        label: 'Member',
                        placeholder: 'John',
                    },
                ],
            },
        ],
    },
};

const selectedGroup = ref('string');
const selectedCommand = ref('SET');

const redisKey = ref('');
const argumentsList = ref(['']);

const executing = ref(false);
const result = ref(null);
const error = ref(null);
const validationErrors = ref({});

const copied = ref(false);
const copyError = ref(null);

let activeController = null;
let copyTimer = null;
let disposed = false;

const availableCommands = computed(() => {
    return commandGroups[
        selectedGroup.value
    ].commands;
});

const commandDefinition = computed(() => {
    return availableCommands.value.find(
        (command) =>
            command.name === selectedCommand.value
    ) ?? availableCommands.value[0];
});

const commandPreview = computed(() => {
    const parts = [
        selectedCommand.value,
        redisKey.value || '<key>',
    ];

    commandDefinition.value.arguments.forEach(
        (argument, index) => {
            const value =
                argumentsList.value[index] ?? '';

            parts.push(
                JSON.stringify(value)
            );
        }
    );

    return parts.join(' ');
});

const formattedResult = computed(() => {
    if (!result.value) {
        return '';
    }

    return JSON.stringify(
        result.value.result,
        null,
        2
    ) ?? 'null';
});

const canExecute = computed(() => {
    return !executing.value
        && redisKey.value.length > 0;
});

function resetArguments() {
    argumentsList.value =
        commandDefinition.value.arguments.map(
            () => ''
        );

    validationErrors.value = {};
    error.value = null;
}

watch(selectedGroup, () => {
    selectedCommand.value =
        availableCommands.value[0].name;

    resetArguments();
});

watch(selectedCommand, resetArguments);

function validateForm() {
    const errors = {};

    const keyPattern =
        /^[a-zA-Z0-9:_-]{1,150}$/;

    if (!keyPattern.test(redisKey.value)) {
        errors.key = [
            'Use 1–150 letters, numbers, colons, underscores or hyphens.',
        ];
    }

    const encoder = new TextEncoder();

    commandDefinition.value.arguments.forEach(
        (argument, index) => {
            const value =
                argumentsList.value[index] ?? '';

            if (
                encoder.encode(value).length > 4096
            ) {
                errors[`arguments.${index}`] = [
                    'Argument must not exceed 4096 bytes.',
                ];
            }

            if (
                argument.numeric
                && (
                    value.trim() === ''
                    || !/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/.test(value)
                    || !Number.isFinite(Number(value))
                )
            ) {
                errors[`arguments.${index}`] = [
                    'Enter a valid finite numeric score.',
                ];
            }
        }
    );

    validationErrors.value = errors;

    return Object.keys(errors).length === 0;
}

function fieldError(field) {
    const messages =
        validationErrors.value[field];

    return Array.isArray(messages)
        ? messages[0]
        : messages ?? '';
}

async function executeCommand() {
    if (executing.value || disposed) {
        return;
    }

    error.value = null;
    result.value = null;
    copied.value = false;
    copyError.value = null;

    if (!validateForm()) {
        return;
    }

    const command = selectedCommand.value;
    const key = redisKey.value;

    const args = [
        ...argumentsList.value,
    ];

    const controller = new AbortController();

    activeController = controller;

    executing.value = true;

    try {
        const response =
            await redisApi.executeOperation(
                command,
                key,
                args,
                {
                    signal: controller.signal,
                }
            );

        if (disposed) {
            return;
        }

        result.value = response;

        emit('executed', {
            ...response,
            success: true,
        });

    } catch (exception) {
        if (
            disposed
            || exception.name === 'AbortError'
        ) {
            return;
        }

        error.value = exception.message
            || 'Unable to execute Redis command.';

        validationErrors.value =
            exception.errors ?? {};

        emit('executed', {
            command,
            key,
            arguments: args,
            success: false,
            error: error.value,
            status: exception.status ?? null,
            latency_ms: null,
            executed_at: new Date().toISOString(),
        });

    } finally {
        if (activeController === controller) {
            activeController = null;
        }

        if (!disposed) {
            executing.value = false;
        }
    }
}

function resetForm() {
    if (executing.value) {
        return;
    }

    selectedGroup.value = 'string';
    selectedCommand.value = 'SET';

    redisKey.value = '';
    argumentsList.value = [''];

    result.value = null;
    error.value = null;
    validationErrors.value = {};

    copied.value = false;
    copyError.value = null;
}

async function copyResult() {
    copyError.value = null;

    try {
        await navigator.clipboard.writeText(
            formattedResult.value
        );

        if (disposed) {
            return;
        }

        copied.value = true;

        clearTimeout(copyTimer);

        copyTimer = setTimeout(() => {
            copied.value = false;
        }, 1500);

    } catch {
        copyError.value =
            'Unable to copy the result.';
    }
}

onUnmounted(() => {
    disposed = true;

    activeController?.abort();

    clearTimeout(copyTimer);
});
</script>

<template>
    <section
        class="min-w-0 rounded-xl border
               border-slate-800 bg-surface-900 p-5"
    >
        <!-- Widget heading -->

        <div class="flex items-center gap-3">
            <div
                class="flex size-10 shrink-0
                       items-center justify-center
                       rounded-lg bg-indigo-500/10
                       text-indigo-400"
            >
                <Terminal class="size-5" />
            </div>

            <div>
                <h2 class="font-semibold text-slate-100">
                    Operations Playground
                </h2>

                <p class="mt-1 text-xs text-slate-400">
                    Execute commands against the
                    Redis Lab database.
                </p>
            </div>
        </div>

        <!-- Command form -->

        <form
            class="mt-5 space-y-4"
            @submit.prevent="executeCommand"
        >
            <fieldset
                :disabled="executing"
                class="min-w-0 space-y-4
                       disabled:opacity-60"
            >
                <!-- Data structure and command -->

                <div
                    class="grid grid-cols-1
                           gap-4 sm:grid-cols-2"
                >
                    <div>
                        <label
                            for="redis-command-group"
                            class="mb-2 block text-xs
                                   font-medium text-slate-400"
                        >
                            Data Structure
                        </label>

                        <select
                            id="redis-command-group"
                            v-model="selectedGroup"
                            class="w-full rounded-lg border
                                   border-slate-700
                                   bg-slate-950/40 px-3 py-2.5
                                   text-sm text-slate-200
                                   outline-none
                                   focus:border-indigo-500"
                        >
                            <option
                                v-for="(group, key)
                                    in commandGroups"
                                :key="key"
                                :value="key"
                            >
                                {{ group.label }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label
                            for="redis-command"
                            class="mb-2 block text-xs
                                   font-medium text-slate-400"
                        >
                            Command
                        </label>

                        <select
                            id="redis-command"
                            v-model="selectedCommand"
                            class="w-full rounded-lg border
                                   border-slate-700
                                   bg-slate-950/40 px-3 py-2.5
                                   font-mono text-sm
                                   text-indigo-400
                                   outline-none
                                   focus:border-indigo-500"
                        >
                            <option
                                v-for="command
                                    in availableCommands"
                                :key="command.name"
                                :value="command.name"
                            >
                                {{ command.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Command documentation -->

                <div
                    class="flex items-start gap-3
                           rounded-lg border
                           border-indigo-500/20
                           bg-indigo-500/5 p-4"
                >
                    <Info
                        class="size-4 shrink-0
                               text-indigo-400"
                    />

                    <div>
                        <p
                            class="font-mono text-xs
                                   font-medium
                                   text-indigo-300"
                        >
                            {{ commandDefinition.syntax }}
                        </p>

                        <p
                            class="mt-2 text-xs
                                   leading-relaxed
                                   text-slate-400"
                        >
                            {{
                                commandDefinition.description
                            }}
                        </p>
                    </div>
                </div>

                <!-- Redis key -->

                <div>
                    <label
                        for="redis-operation-key"
                        class="mb-2 block text-xs
                               font-medium text-slate-400"
                    >
                        Redis Key
                    </label>

                    <input
                        id="redis-operation-key"
                        v-model="redisKey"
                        type="text"
                        maxlength="150"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="product:103"
                        class="w-full rounded-lg border
                               bg-slate-950/40 px-3 py-2.5
                               font-mono text-sm
                               text-slate-200 outline-none
                               placeholder:text-slate-600
                               focus:border-indigo-500"
                        :class="fieldError('key')
                            ? 'border-red-500'
                            : 'border-slate-700'"
                    />

                    <p
                        v-if="fieldError('key')"
                        class="mt-1 text-xs text-red-400"
                    >
                        {{ fieldError('key') }}
                    </p>
                </div>

                <!-- Dynamic command arguments -->

                <div
                    v-for="(argument, index)
                        in commandDefinition.arguments"
                    :key="`${selectedCommand}-${index}`"
                >
                    <label
                        :for="`redis-argument-${index}`"
                        class="mb-2 block text-xs
                               font-medium text-slate-400"
                    >
                        {{ argument.label }}
                    </label>

                    <input
                        v-if="argument.numeric"
                        :id="`redis-argument-${index}`"
                        v-model="argumentsList[index]"
                        type="text"
                        inputmode="decimal"
                        :placeholder="argument.placeholder"
                        class="w-full rounded-lg border
                               bg-slate-950/40 px-3 py-2.5
                               font-mono text-sm
                               text-slate-200 outline-none
                               focus:border-indigo-500"
                        :class="fieldError(
                            `arguments.${index}`
                        )
                            ? 'border-red-500'
                            : 'border-slate-700'"
                    />

                    <textarea
                        v-else
                        :id="`redis-argument-${index}`"
                        v-model="argumentsList[index]"
                        rows="2"
                        :placeholder="argument.placeholder"
                        class="w-full resize-y rounded-lg
                               border bg-slate-950/40
                               px-3 py-2.5 font-mono
                               text-sm text-slate-200
                               outline-none
                               placeholder:text-slate-600
                               focus:border-indigo-500"
                        :class="fieldError(
                            `arguments.${index}`
                        )
                            ? 'border-red-500'
                            : 'border-slate-700'"
                    />

                    <p
                        v-if="fieldError(
                            `arguments.${index}`
                        )"
                        class="mt-1 text-xs text-red-400"
                    >
                        {{
                            fieldError(
                                `arguments.${index}`
                            )
                        }}
                    </p>
                </div>

                <!-- Command preview -->

                <div
                    class="rounded-lg border
                           border-slate-800
                           bg-slate-950/50 p-4"
                >
                    <p class="text-xs text-slate-500">
                        Command Preview
                    </p>

                    <pre
                        class="mt-2 whitespace-pre-wrap
                               break-all font-mono
                               text-xs leading-relaxed
                               text-green-400"
                    >{{ commandPreview }}</pre>
                </div>
            </fieldset>

            <!-- Form actions -->

            <div
                class="flex flex-wrap items-center
                       justify-end gap-3"
            >
                <button
                    type="button"
                    :disabled="executing"
                    class="flex items-center gap-2
                           rounded-lg border
                           border-slate-700 px-4 py-2.5
                           text-xs font-medium
                           text-slate-400
                           hover:bg-slate-800
                           disabled:opacity-40"
                    @click="resetForm"
                >
                    <RotateCcw class="size-3.5" />

                    Reset
                </button>

                <button
                    type="submit"
                    :disabled="!canExecute"
                    class="flex items-center gap-2
                           rounded-lg bg-indigo-600
                           px-4 py-2.5 text-xs
                           font-medium text-white
                           transition
                           hover:bg-indigo-500
                           disabled:opacity-40"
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
                            ? 'Executing...'
                            : 'Execute Command'
                    }}
                </button>
            </div>
        </form>

        <!-- Execution error -->

        <div
            v-if="error"
            role="alert"
            class="mt-5 rounded-lg border
                   border-red-500/20
                   bg-red-500/5 p-4"
        >
            <div class="flex items-center gap-2">
                <AlertCircle
                    class="size-4 text-red-400"
                />

                <p
                    class="text-sm font-medium
                           text-red-400"
                >
                    Execution Failed
                </p>
            </div>

            <p
                class="mt-2 text-xs leading-relaxed
                       text-slate-400"
            >
                {{ error }}
            </p>
        </div>

        <!-- Execution result -->

        <div
            v-if="result"
            class="mt-5 space-y-4
                   border-t border-slate-800 pt-5"
        >
            <div
                class="flex flex-wrap items-center
                       justify-between gap-3"
            >
                <h3
                    class="text-sm font-semibold
                           text-slate-200"
                >
                    Execution Result
                </h3>

                <span
                    class="flex items-center gap-1.5
                           text-xs text-green-400"
                >
                    <CheckCircle2 class="size-4" />

                    Successful
                </span>
            </div>

            <div
                class="rounded-lg border
                       border-slate-800
                       bg-slate-950/50 p-4"
            >
                <div
                    class="flex items-center
                           justify-between gap-3"
                >
                    <span
                        class="font-mono text-xs
                               text-indigo-400"
                    >
                        {{ result.command }}
                    </span>

                    <button
                        type="button"
                        aria-label="Copy result"
                        class="rounded p-1.5
                               text-slate-500
                               hover:bg-slate-800
                               hover:text-white"
                        @click="copyResult"
                    >
                        <Check
                            v-if="copied"
                            class="size-4 text-green-400"
                        />

                        <Copy
                            v-else
                            class="size-4"
                        />
                    </button>
                </div>

                <pre
                    class="mt-3 max-h-52 overflow-auto
                           whitespace-pre-wrap
                           break-all font-mono
                           text-sm text-green-400"
                >{{ formattedResult }}</pre>
            </div>

            <p
                v-if="copyError"
                role="alert"
                class="text-xs text-red-400"
            >
                {{ copyError }}
            </p>

            <div
                class="grid grid-cols-1
                       gap-3 sm:grid-cols-2"
            >
                <div
                    class="rounded-lg border
                           border-slate-800 p-3"
                >
                    <p class="text-xs text-slate-500">
                        Execution Latency
                    </p>

                    <p
                        class="mt-1 text-sm
                               font-semibold text-cyan-400"
                    >
                        {{
                            result.latency_ms == null
                                ? '—'
                                : `${Number(
                                    result.latency_ms
                                ).toFixed(2)} ms`
                        }}
                    </p>
                </div>

                <div
                    class="rounded-lg border
                           border-slate-800 p-3"
                >
                    <p class="text-xs text-slate-500">
                        Executed At
                    </p>

                    <p
                        class="mt-1 text-sm
                               text-slate-300"
                    >
                        {{
                            new Date(
                                result.executed_at
                            ).toLocaleTimeString()
                        }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
