
<script setup>
import {
    ref,
    computed,
    watch,
    nextTick,
    onUnmounted,
} from 'vue';

import {
    KeyRound,
    X,
    Copy,
    Check,
    RefreshCw,
    AlertCircle,
    LoaderCircle,
    Clock,
    Trash2,
    ShieldAlert,
} from 'lucide-vue-next';

import redisApi from '../../services/redisApi';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },

    redisKey: {
        type: String,
        default: '',
    },
});

const emit = defineEmits([
    'close',
    'updated',
    'deleted',
]);

const dialog = ref(null);
const details = ref(null);
const loading = ref(false);
const error = ref(null);
const copied = ref('');
const copyError = ref(null);

let activeController = null;
let copyTimer = null;
let mutationController = null;
let disposed = false;

const ttlValue = ref('3600');
const ttlUnit = ref('seconds');
const mutating = ref(false);
const mutationError = ref(null);
const mutationSuccess = ref(null);
const confirmDelete = ref(false);
const MAX_TTL_SECONDS = 2592000;
const ttlUnits = { seconds: 1, minutes: 60, hours: 3600, days: 86400 };
const ttlPresets = [
    { label: '1 min', seconds: 60 },
    { label: '5 min', seconds: 300 },
    { label: '1 hour', seconds: 3600 },
    { label: '24 hours', seconds: 86400 },
];
const ttlSeconds = computed(() => Number(ttlValue.value) * ttlUnits[ttlUnit.value]);
const validTtl = computed(() => String(ttlValue.value).trim() !== ''
    && Number.isInteger(Number(ttlValue.value))
    && Number.isSafeInteger(ttlSeconds.value)
    && ttlSeconds.value >= 1 && ttlSeconds.value <= MAX_TTL_SECONDS);
const mutationDisabled = computed(() => loading.value || mutating.value || !details.value);


const typeLabels = {
    string: 'String',
    hash: 'Hash',
    list: 'List',
    set: 'Set',
    zset: 'Sorted Set',
    stream: 'Stream',
};

const typeColors = {
    string: 'text-blue-400',
    hash: 'text-purple-400',
    list: 'text-green-400',
    set: 'text-amber-400',
    zset: 'text-cyan-400',
    stream: 'text-pink-400',
};

const typeLabel = computed(() => {
    const type = details.value?.type;

    return typeLabels[type] ?? type ?? '—';
});

const typeColor = computed(() => {
    return typeColors[details.value?.type]
        ?? 'text-slate-300';
});

const sizeLabel = computed(() => {
    const labels = {
        string: 'Value Size (Bytes)',
        hash: 'Total Fields',
        list: 'Total Items',
        set: 'Total Members',
        zset: 'Total Members',
    };

    return labels[details.value?.type]
        ?? 'Size';
});

const expirationLabel = computed(() => {
    const ttl = details.value?.ttl;

    if (ttl === -1) {
        return 'Persistent';
    }

    if (ttl === -2) {
        return 'Expired';
    }

    if (ttl === null || ttl === undefined) {
        return '—';
    }

    return `${ttl} seconds`;
});

const valueRows = computed(() => {
    const value = details.value?.value;

    return Array.isArray(value)
        ? value
        : [];
});

const latencyLabel = computed(() => {
    const latency = details.value?.latency_ms;

    return latency === null || latency === undefined
        ? '—'
        : `${Number(latency).toFixed(2)} ms`;
});

function formatBytes(bytes) {
    if (
        bytes === null
        || bytes === undefined
        || !Number.isFinite(Number(bytes))
        || Number(bytes) < 0
    ) {
        return '—';
    }

    bytes = Number(bytes);

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(2)} KB`;
    }

    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

async function fetchDetails() {
    if (!props.open || !props.redisKey) {
        return;
    }

    activeController?.abort();

    const controller = new AbortController();

    activeController = controller;

    loading.value = true;
    error.value = null;
    details.value = null;

    try {
        const response = await redisApi.getKeyDetails(
            props.redisKey,
            {
                signal: controller.signal,
            }
        );

        if (
            controller.signal.aborted
            || activeController !== controller
        ) {
            return;
        }

        details.value = response;

    } catch (exception) {
        if (
            exception.name === 'AbortError'
            || activeController !== controller
        ) {
            return;
        }

        error.value = exception.status === 404
            ? 'This key no longer exists or has expired.'
            : exception.message
                || 'Unable to retrieve key details.';

    } finally {
        if (activeController === controller) {
            activeController = null;
            loading.value = false;
        }
    }
}

async function copyText(value, target) {
    copyError.value = null;

    try {
        const text = typeof value === 'string'
            ? value
            : JSON.stringify(value, null, 2);

        await navigator.clipboard.writeText(
            text ?? ''
        );

        copied.value = target;

        clearTimeout(copyTimer);

        copyTimer = setTimeout(() => {
            copied.value = '';
        }, 1500);

    } catch {
        copyError.value =
            'Unable to copy. Please select and copy manually.';
    }
}

function selectTtlPreset(seconds) {
    ttlUnit.value = 'seconds';
    ttlValue.value = String(seconds);
    mutationError.value = null;
    mutationSuccess.value = null;
}

function requestDelete() {
    if (mutationDisabled.value) return;
    confirmDelete.value = true;
    mutationError.value = null;
    mutationSuccess.value = null;
}

function cancelDelete() {
    if (!mutating.value) confirmDelete.value = false;
}

async function mutate(action, seconds = null) {
    if (mutationDisabled.value || disposed || !props.open) return;
    if (action === 'DEL' && !confirmDelete.value) return;
    if (action === 'EXPIRE' && !validTtl.value) return;
    const key = props.redisKey;
    const controller = new AbortController();
    mutationController = controller;
    mutating.value = true;
    mutationError.value = null;
    mutationSuccess.value = null;
    const current = () => !disposed && !controller.signal.aborted
        && mutationController === controller && props.open && props.redisKey === key;
    try {
        const response = action === 'DEL'
            ? await redisApi.deleteKey(key, { signal: controller.signal })
            : await redisApi.updateTtl(key, seconds, { signal: controller.signal });
        if (!current()) return;
        const operation = { ...response, success: true,
            arguments: action === 'EXPIRE' ? [String(seconds)] : [] };
        if (action === 'DEL') {
            confirmDelete.value = false;
            emit('deleted', operation);
            emit('close');
        } else {
            mutationSuccess.value = action === 'PERSIST'
                ? 'The key is now persistent.' : 'Key expiration updated successfully.';
            emit('updated', operation);
            await fetchDetails();
        }
    } catch (exception) {
        if (!current() || exception.name === 'AbortError') return;
        mutationError.value = exception.message || 'Unable to complete Redis operation.';
    } finally {
        if (mutationController === controller) {
            mutationController = null;
            if (!disposed) mutating.value = false;
        }
    }
}

function updateExpiration(remove = false) {
    return mutate(remove ? 'PERSIST' : 'EXPIRE', remove ? null : ttlSeconds.value);
}

function deleteKey() {
    return mutate('DEL');
}

function closeDialog() {
    if (!mutating.value) emit('close');
}

function handleCancel(event) {
    event.preventDefault();

    closeDialog();
}

function handleBackdropClick(event) {
    if (event.target === dialog.value) {
        closeDialog();
    }
}

watch(
    [
        () => props.open,
        () => props.redisKey,
    ],

    async ([open, key]) => {
        mutationController?.abort();
        mutationController = null;
        mutating.value = false;
        mutationError.value = null;
        mutationSuccess.value = null;
        confirmDelete.value = false;
        ttlValue.value = '3600';
        ttlUnit.value = 'seconds';
        if (open && key) {
            copied.value = '';
            copyError.value = null;

            await nextTick();

            if (!props.open || !props.redisKey) {
                return;
            }

            if (
                dialog.value
                && !dialog.value.open
            ) {
                dialog.value.showModal();
            }

            fetchDetails();

        } else {
            activeController?.abort();

            activeController = null;

            loading.value = false;
            details.value = null;
            error.value = null;

            clearTimeout(copyTimer);

            if (dialog.value?.open) {
                dialog.value.close();
            }
        }
    },

    {
        immediate: true,
        flush: 'post',
    }
);

onUnmounted(() => {
    disposed = true;
    mutationController?.abort();
    activeController?.abort();

    clearTimeout(copyTimer);

    if (dialog.value?.open) {
        dialog.value.close();
    }
});
</script>

<template>
    <Teleport to="body">
        <dialog
            ref="dialog"
            aria-labelledby="redis-key-details-title"
            class="fixed inset-0 m-auto
                   max-h-[90dvh]
                   w-[calc(100%_-_2rem)]
                   max-w-2xl overflow-y-auto
                   rounded-xl border border-slate-700
                   bg-surface-900 p-0 text-slate-200
                   shadow-2xl
                   backdrop:bg-black/60
                   backdrop:backdrop-blur-sm"
            @cancel="handleCancel"
            @click="handleBackdropClick"
        >
            <div class="flex min-w-0 flex-col">

                <!-- Dialog header -->

                <header
                    class="flex items-center gap-3
                           border-b border-slate-800
                           p-5"
                >
                    <div
                        class="flex size-11 shrink-0
                               items-center justify-center
                               rounded-lg bg-indigo-500/10
                               text-indigo-400"
                    >
                        <KeyRound class="size-5" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <h2
                            id="redis-key-details-title"
                            class="font-semibold
                                   text-slate-100"
                        >
                            Redis Key Details
                        </h2>

                        <p
                            class="mt-1 text-xs
                                   text-slate-400"
                        >
                            Inspect key metadata and stored value.
                        </p>
                    </div>

                    <button
                        type="button"
                        aria-label="Close dialog"
                        autofocus
                        class="rounded-lg p-2
                               text-slate-400
                               hover:bg-slate-800
                               hover:text-white"
                        :disabled="mutating"
                            @click="closeDialog"
                    >
                        <X class="size-5" />
                    </button>
                </header>

                <!-- Dialog body -->

                <div class="space-y-5 p-5">

                    <!-- Key name -->

                    <div
                        class="rounded-lg border
                               border-slate-800
                               bg-slate-950/40 p-4"
                    >
                        <p class="text-xs text-slate-500">
                            Key Name
                        </p>

                        <div
                            class="mt-2 flex items-center
                                   gap-3"
                        >
                            <p
                                class="min-w-0 flex-1
                                       break-all font-mono
                                       text-sm text-slate-200"
                            >
                                {{ redisKey }}
                            </p>

                            <button
                                type="button"
                                aria-label="Copy key name"
                                class="shrink-0 rounded-lg
                                       p-2 text-slate-400
                                       hover:bg-slate-800"
                                @click="copyText(redisKey, 'key')"
                            >
                                <Check
                                    v-if="copied === 'key'"
                                    class="size-4 text-green-400"
                                />

                                <Copy
                                    v-else
                                    class="size-4"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Loading state -->

                    <div
                        v-if="loading"
                        class="flex min-h-52 flex-col
                               items-center justify-center"
                    >
                        <LoaderCircle
                            class="size-7 animate-spin
                                   text-indigo-400"
                        />

                        <p
                            class="mt-3 text-sm
                                   text-slate-400"
                        >
                            Retrieving key details...
                        </p>
                    </div>

                    <!-- Error state -->

                    <div
                        v-else-if="error"
                        role="alert"
                        class="rounded-lg border
                               border-red-500/20
                               bg-red-500/5 p-4"
                    >
                        <div
                            class="flex items-start
                                   gap-3"
                        >
                            <AlertCircle
                                class="size-5 shrink-0
                                       text-red-400"
                            />

                            <p
                                class="text-sm
                                       text-red-400"
                            >
                                {{ error }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="mt-3 text-xs
                                   text-indigo-400
                                   hover:text-indigo-300"
                            :disabled="mutating"
                            @click="fetchDetails"
                        >
                            Try again
                        </button>
                    </div>

                    <template v-else-if="details">

                        <!-- Key metadata -->

                        <div
                            class="grid grid-cols-1
                                   gap-3 sm:grid-cols-2"
                        >
                            <div
                                class="rounded-lg border
                                       border-slate-800
                                       bg-slate-950/30 p-4"
                            >
                                <p
                                    class="text-xs
                                           text-slate-500"
                                >
                                    Data Type
                                </p>

                                <p
                                    class="mt-2 font-semibold"
                                    :class="typeColor"
                                >
                                    {{ typeLabel }}
                                </p>
                            </div>

                            <div
                                class="rounded-lg border
                                       border-slate-800
                                       bg-slate-950/30 p-4"
                            >
                                <p
                                    class="text-xs
                                           text-slate-500"
                                >
                                    Memory Usage
                                </p>

                                <p
                                    class="mt-2 font-semibold
                                           text-slate-200"
                                >
                                    {{
                                        formatBytes(
                                            details.memory_bytes
                                        )
                                    }}
                                </p>
                            </div>

                            <div
                                class="rounded-lg border
                                       border-slate-800
                                       bg-slate-950/30 p-4"
                            >
                                <p
                                    class="text-xs
                                           text-slate-500"
                                >
                                    Expiration
                                </p>

                                <p
                                    class="mt-2 font-semibold"
                                    :class="details.ttl === -1
                                        ? 'text-green-400'
                                        : 'text-amber-400'"
                                >
                                    {{ expirationLabel }}
                                </p>
                            </div>

                            <div
                                class="rounded-lg border
                                       border-slate-800
                                       bg-slate-950/30 p-4"
                            >
                                <p
                                    class="text-xs
                                           text-slate-500"
                                >
                                    {{ sizeLabel }}
                                </p>

                                <p
                                    class="mt-2 font-semibold
                                           text-slate-200"
                                >
                                    {{ details.size ?? '—' }}
                                </p>
                            </div>
                        </div>

                        <!-- Stored value heading -->

                        <div
                            class="flex flex-wrap
                                   items-center
                                   justify-between gap-3"
                        >
                            <h3
                                class="text-sm font-semibold
                                       text-slate-200"
                            >
                                Stored Value
                            </h3>

                            <button
                                type="button"
                                :disabled="details.value === null"
                                class="flex items-center gap-2
                                       rounded-lg border
                                       border-slate-700
                                       px-3 py-2 text-xs
                                       text-slate-400
                                       hover:bg-slate-800
                                       disabled:opacity-40"
                                @click="copyText(
                                    details.value,
                                    'value'
                                )"
                            >
                                <Check
                                    v-if="copied === 'value'"
                                    class="size-3.5 text-green-400"
                                />

                                <Copy
                                    v-else
                                    class="size-3.5"
                                />

                                {{
                                    copied === 'value'
                                        ? 'Copied'
                                        : 'Copy value'
                                }}
                            </button>
                        </div>

                        <!-- Limited preview warning -->

                        <div
                            v-if="details.preview_limited"
                            class="flex items-start gap-2
                                   rounded-lg border
                                   border-amber-500/20
                                   bg-amber-500/5 p-3
                                   text-xs text-amber-400"
                        >
                            <AlertCircle
                                class="size-4 shrink-0"
                            />

                            Only a limited preview of this
                            value is displayed.
                        </div>

                        <!-- String value -->

                        <div
                            v-if="details.type === 'string'"
                            class="max-h-64 overflow-auto
                                   rounded-lg border
                                   border-slate-800
                                   bg-slate-950/50 p-4"
                        >
                            <pre
                                class="whitespace-pre-wrap
                                       break-all font-mono
                                       text-sm text-green-400"
                            >{{ details.value === ''
                                ? '(empty string)'
                                : details.value ?? '—' }}</pre>
                        </div>

                        <!-- Hash value -->

                        <div
                            v-else-if="details.type === 'hash'"
                            class="max-h-64 overflow-auto
                                   rounded-lg border
                                   border-slate-800"
                        >
                            <table
                                class="w-full text-left
                                       text-sm"
                            >
                                <thead
                                    class="sticky top-0
                                           bg-slate-950"
                                >
                                    <tr>
                                        <th
                                            class="px-4 py-3
                                                   text-xs
                                                   text-slate-400"
                                        >
                                            Field
                                        </th>

                                        <th
                                            class="px-4 py-3
                                                   text-xs
                                                   text-slate-400"
                                        >
                                            Value
                                        </th>
                                    </tr>
                                </thead>

                                <tbody
                                    class="divide-y
                                           divide-slate-800"
                                >
                                    <tr
                                        v-for="(row, index)
                                            in valueRows"
                                        :key="index"
                                    >
                                        <td
                                            class="break-all
                                                   px-4 py-3
                                                   font-mono
                                                   text-xs
                                                   text-purple-400"
                                        >
                                            {{ row.field }}
                                        </td>

                                        <td
                                            class="break-all
                                                   px-4 py-3
                                                   font-mono
                                                   text-xs
                                                   text-slate-300"
                                        >
                                            {{ row.value }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- List and Set values -->

                        <div
                            v-else-if="['list', 'set']
                                .includes(details.type)"
                            class="max-h-64 divide-y
                                   divide-slate-800
                                   overflow-auto rounded-lg
                                   border border-slate-800"
                        >
                            <div
                                v-for="(value, index)
                                    in valueRows"
                                :key="index"
                                class="flex items-start
                                       gap-4 px-4 py-3"
                            >
                                <span
                                    v-if="details.type === 'list'"
                                    class="w-8 shrink-0
                                           font-mono text-xs
                                           text-slate-500"
                                >
                                    {{ index }}
                                </span>

                                <span
                                    v-else
                                    class="mt-1.5 size-2
                                           shrink-0 rounded-full
                                           bg-amber-400"
                                />

                                <span
                                    class="min-w-0 break-all
                                           font-mono text-xs
                                           text-slate-300"
                                >
                                    {{ value }}
                                </span>
                            </div>
                        </div>

                        <!-- Sorted Set value -->

                        <div
                            v-else-if="details.type === 'zset'"
                            class="max-h-64 overflow-auto
                                   rounded-lg border
                                   border-slate-800"
                        >
                            <table
                                class="w-full text-left
                                       text-sm"
                            >
                                <thead
                                    class="sticky top-0
                                           bg-slate-950"
                                >
                                    <tr>
                                        <th
                                            class="px-4 py-3
                                                   text-xs
                                                   text-slate-400"
                                        >
                                            Member
                                        </th>

                                        <th
                                            class="px-4 py-3
                                                   text-right
                                                   text-xs
                                                   text-slate-400"
                                        >
                                            Score
                                        </th>
                                    </tr>
                                </thead>

                                <tbody
                                    class="divide-y
                                           divide-slate-800"
                                >
                                    <tr
                                        v-for="(row, index)
                                            in valueRows"
                                        :key="index"
                                    >
                                        <td
                                            class="break-all
                                                   px-4 py-3
                                                   font-mono
                                                   text-xs
                                                   text-slate-300"
                                        >
                                            {{ row.member }}
                                        </td>

                                        <td
                                            class="px-4 py-3
                                                   text-right
                                                   font-mono
                                                   text-xs
                                                   text-cyan-400"
                                        >
                                            {{ row.score }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Unsupported data type -->

                        <div
                            v-else
                            class="rounded-lg border
                                   border-slate-800
                                   p-5 text-center
                                   text-sm text-slate-400"
                        >
                            Value preview is not available
                            for this data type.
                        </div>

                        <p
                            v-if="Array.isArray(details.value)
                                && valueRows.length === 0"
                            class="text-center text-xs
                                   text-slate-500"
                        >
                            No items returned in this preview.
                        </p>

                        <!-- Expiration management -->
                        <div class="space-y-4 border-t border-slate-800 pt-5">
                            <h3 class="flex items-center gap-2 text-sm font-semibold text-slate-200">
                                <Clock class="size-4 text-indigo-400" /> Expiration Management
                            </h3>
                            <p class="text-xs text-slate-400">Set or update the lifetime of this Redis key.</p>
                            <fieldset :disabled="mutationDisabled" class="min-w-0 space-y-3 disabled:opacity-50">
                                <div class="flex flex-wrap gap-3">
                                    <input v-model="ttlValue" type="number" min="1" step="1"
                                        aria-label="Expiration duration"
                                        class="min-w-0 flex-1 rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2.5 text-sm text-slate-200 outline-none focus:border-indigo-500" />
                                    <select v-model="ttlUnit" aria-label="Expiration unit"
                                        class="rounded-lg border border-slate-700 bg-slate-950/40 px-3 py-2.5 text-sm text-slate-300">
                                        <option value="seconds">Seconds</option>
                                        <option value="minutes">Minutes</option>
                                        <option value="hours">Hours</option>
                                        <option value="days">Days</option>
                                    </select>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button v-for="preset in ttlPresets" :key="preset.seconds" type="button"
                                        class="rounded-md border border-slate-700 px-3 py-1.5 text-xs text-slate-400 hover:text-indigo-400"
                                        @click="selectTtlPreset(preset.seconds)">{{ preset.label }}</button>
                                </div>
                                <p v-if="validTtl" class="text-xs text-slate-500">Expiration will be set to {{ ttlSeconds.toLocaleString() }} seconds.</p>
                                <p v-else class="text-xs text-amber-400">Enter a valid duration between 1 second and 30 days.</p>
                                <div class="flex flex-wrap gap-3">
                                    <button type="button" :disabled="!validTtl" @click="updateExpiration(false)"
                                        class="rounded-lg bg-indigo-600 px-4 py-2.5 text-xs font-medium text-white hover:bg-indigo-500 disabled:opacity-40">Update TTL</button>
                                    <button type="button" :disabled="details.ttl === -1" @click="updateExpiration(true)"
                                        class="rounded-lg border border-slate-700 px-4 py-2.5 text-xs text-slate-300 hover:bg-slate-800 disabled:opacity-40">Remove Expiration</button>
                                </div>
                            </fieldset>
                        </div>

                        <!-- Key deletion -->
                        <div class="space-y-4 border-t border-slate-800 pt-5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-sm font-semibold text-red-400">Delete Key</h3>
                                    <p class="mt-1 text-xs text-slate-500">Permanently remove this key and its stored value.</p>
                                </div>
                                <button v-if="!confirmDelete" type="button" :disabled="mutationDisabled" @click="requestDelete"
                                    class="flex items-center gap-2 rounded-lg border border-red-500/30 bg-red-500/5 px-4 py-2.5 text-xs text-red-400 hover:bg-red-500/10 disabled:opacity-40">
                                    <Trash2 class="size-4" /> Delete
                                </button>
                            </div>
                            <div v-if="confirmDelete" class="space-y-4 rounded-lg border border-red-500/30 bg-red-500/5 p-4">
                                <div class="flex items-start gap-3">
                                    <ShieldAlert class="size-5 shrink-0 text-red-400" />
                                    <div class="min-w-0">
                                        <p class="text-sm font-medium text-red-400">Confirm Key Deletion</p>
                                        <p class="mt-2 text-xs text-slate-400">Permanently delete <span class="break-all font-mono text-slate-200">{{ redisKey }}</span>? This cannot be undone from the dashboard.</p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap justify-end gap-2">
                                    <button type="button" :disabled="mutating" @click="cancelDelete" class="rounded-lg border border-slate-700 px-3 py-2 text-xs text-slate-300 disabled:opacity-40">Cancel</button>
                                    <button type="button" :disabled="mutationDisabled" @click="deleteKey" class="rounded-lg bg-red-600 px-3 py-2 text-xs font-medium text-white hover:bg-red-500 disabled:opacity-40">Confirm Delete</button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div v-if="mutating" role="status" class="flex items-center gap-2 rounded-lg border border-indigo-500/20 bg-indigo-500/5 p-3 text-xs text-indigo-400">
                        <LoaderCircle class="size-4 animate-spin" /> Processing Redis operation...
                    </div>
                    <div v-if="mutationSuccess" role="status" class="flex items-center gap-2 rounded-lg border border-green-500/20 bg-green-500/5 p-3 text-xs text-green-400">
                        <Check class="size-4 shrink-0" /> {{ mutationSuccess }}
                    </div>
                    <div v-if="mutationError" role="alert" class="flex items-start gap-2 rounded-lg border border-red-500/20 bg-red-500/5 p-3 text-xs text-red-400">
                        <AlertCircle class="size-4 shrink-0" /> {{ mutationError }}
                    </div>

                    <p
                        v-if="copyError"
                        role="alert"
                        class="text-xs text-red-400"
                    >
                        {{ copyError }}
                    </p>
                </div>

                <!-- Dialog footer -->

                <footer
                    class="flex flex-wrap items-center
                           justify-between gap-3
                           border-t border-slate-800 p-5"
                >
                    <p class="text-xs text-slate-500">
                        Retrieval latency:
                        {{ latencyLabel }}
                    </p>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            :disabled="loading || mutating"
                            class="flex items-center gap-2
                                   rounded-lg border
                                   border-slate-700
                                   px-3 py-2 text-xs
                                   text-slate-300
                                   hover:bg-slate-800
                                   disabled:opacity-40"
                            @click="fetchDetails"
                        >
                            <RefreshCw
                                class="size-3.5"
                                :class="{
                                    'animate-spin': loading
                                }"
                            />

                            Refresh
                        </button>

                        <button
                            type="button"
                            class="rounded-lg bg-slate-800
                                   px-4 py-2 text-xs
                                   font-medium text-slate-200
                                   hover:bg-slate-700"
                            :disabled="mutating"
                            @click="closeDialog"
                        >
                            Close
                        </button>
                    </div>
                </footer>
            </div>
        </dialog>
    </Teleport>
</template>
