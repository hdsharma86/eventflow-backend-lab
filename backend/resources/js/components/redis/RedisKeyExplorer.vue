
<script setup>
import {
    ref,
    computed,
    onMounted,
    onUnmounted,
} from 'vue';

import {
    KeyRound,
    Search,
    RefreshCw,
    Eye,
    AlertCircle,
    Database,
    ChevronDown,
} from 'lucide-vue-next';

import redisApi from '../../services/redisApi';

const emit = defineEmits([
    'inspect',
]);

const SCAN_COUNT = 20;

const keys = ref([]);
const cursor = ref('0');
const completed = ref(false);

const loading = ref(true);
const loadingMore = ref(false);
const error = ref(null);

const search = ref('');
const selectedType = ref('all');

let activeController = null;
let disposed = false;

const types = [
    { value: 'all', label: 'All types' },
    { value: 'string', label: 'String' },
    { value: 'hash', label: 'Hash' },
    { value: 'list', label: 'List' },
    { value: 'set', label: 'Set' },
    { value: 'zset', label: 'Sorted Set' },
    { value: 'stream', label: 'Stream' },
];

const typeColors = {
    string:
        'bg-blue-500/10 text-blue-400 border-blue-500/20',

    hash:
        'bg-purple-500/10 text-purple-400 border-purple-500/20',

    list:
        'bg-green-500/10 text-green-400 border-green-500/20',

    set:
        'bg-amber-500/10 text-amber-400 border-amber-500/20',

    zset:
        'bg-cyan-500/10 text-cyan-400 border-cyan-500/20',

    stream:
        'bg-pink-500/10 text-pink-400 border-pink-500/20',
};

const filteredKeys = computed(() => {
    const keyword = search.value
        .trim()
        .toLowerCase();

    return keys.value.filter((item) => {
        const matchesSearch =
            !keyword
            || item.key.toLowerCase().includes(keyword);

        const matchesType =
            selectedType.value === 'all'
            || item.type === selectedType.value;

        return matchesSearch && matchesType;
    });
});

const busy = computed(() => {
    return loading.value || loadingMore.value;
});

function getTypeColor(type) {
    return typeColors[type]
        || 'bg-slate-800 text-slate-400 border-slate-700';
}

function getTypeLabel(type) {
    return types.find(
        (item) => item.value === type
    )?.label ?? type;
}

function formatTtl(ttl) {
    if (ttl === -1) {
        return 'Persistent';
    }

    if (ttl === -2) {
        return 'Expired';
    }

    if (ttl === null || ttl === undefined) {
        return '—';
    }

    if (ttl < 60) {
        return `${ttl}s`;
    }

    if (ttl < 3600) {
        const minutes = Math.floor(ttl / 60);
        const seconds = ttl % 60;

        return `${minutes}m ${seconds}s`;
    }

    if (ttl < 86400) {
        const hours = Math.floor(ttl / 3600);

        const minutes = Math.floor(
            (ttl % 3600) / 60
        );

        return `${hours}h ${minutes}m`;
    }

    const days = Math.floor(ttl / 86400);

    const hours = Math.floor(
        (ttl % 86400) / 3600
    );

    return `${days}d ${hours}h`;
}

async function fetchKeys(reset = false) {
    if (disposed || activeController) {
        return;
    }

    if (!reset && completed.value) {
        return;
    }

    error.value = null;

    if (reset) {
        loading.value = true;
    } else {
        loadingMore.value = true;
    }

    const controller = new AbortController();

    activeController = controller;

    try {
        const response = await redisApi.getKeys(
            {
                cursor: reset ? '0' : cursor.value,
                count: SCAN_COUNT,
            },
            {
                signal: controller.signal,
            }
        );

        if (disposed) {
            return;
        }

        // SCAN may return duplicate keys.
        // Use a Map to keep each logical key unique.

        const merged = new Map(
            (reset ? [] : keys.value).map(
                (item) => [item.key, item]
            )
        );

        for (const item of response.keys) {
            merged.set(item.key, item);
        }

        keys.value = Array.from(
            merged.values()
        );

        cursor.value = String(
            response.next_cursor
        );

        completed.value = response.completed;

    } catch (exception) {
        if (
            disposed
            || exception.name === 'AbortError'
        ) {
            return;
        }

        error.value = exception.message
            || 'Unable to retrieve Redis keys.';

    } finally {
        if (activeController === controller) {
            activeController = null;
        }

        if (!disposed) {
            loading.value = false;
            loadingMore.value = false;
        }
    }
}

function refreshKeys() {
    return fetchKeys(true);
}

function loadMore() {
    return fetchKeys(false);
}

function inspectKey(item) {
    emit('inspect', item.key);
}

function clearFilters() {
    search.value = '';
    selectedType.value = 'all';
}

// Allow the parent page to refresh the explorer
// after executing a Redis operation.

defineExpose({
    refreshKeys,
});

onMounted(() => {
    refreshKeys();
});

onUnmounted(() => {
    disposed = true;

    activeController?.abort();
});
</script>

<template>
    <section
        class="min-w-0 rounded-xl border
               border-slate-800 bg-surface-900 p-5"
    >
        <!-- Widget heading -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <div class="flex items-center gap-3">
                <div
                    class="flex size-10 shrink-0
                           items-center justify-center
                           rounded-lg bg-indigo-500/10
                           text-indigo-400"
                >
                    <KeyRound class="size-5" />
                </div>

                <div>
                    <h2 class="font-semibold text-slate-100">
                        Key Explorer
                    </h2>

                    <p class="mt-1 text-xs text-slate-400">
                        Browse and inspect Redis data structures.
                    </p>
                </div>
            </div>

            <button
                type="button"
                title="Refresh keys"
                aria-label="Refresh keys"
                :disabled="busy"
                class="rounded-lg border border-slate-700
                       p-2 text-slate-400 transition
                       hover:bg-slate-800 hover:text-white
                       disabled:opacity-40"
                @click="refreshKeys"
            >
                <RefreshCw
                    class="size-4"
                    :class="{ 'animate-spin': loading }"
                />
            </button>
        </div>

        <!-- Search and filters -->

        <div
            class="mt-5 flex flex-col gap-3
                   sm:flex-row"
        >
            <div class="relative min-w-0 flex-1">
                <Search
                    class="pointer-events-none absolute
                           left-3 top-1/2 size-4
                           -translate-y-1/2 text-slate-500"
                />

                <input
                    v-model="search"
                    type="search"
                    aria-label="Search loaded keys"
                    placeholder="Search loaded keys..."
                    class="w-full rounded-lg border
                           border-slate-700 bg-slate-950/40
                           py-2.5 pl-9 pr-3 text-sm
                           text-slate-200 outline-none
                           placeholder:text-slate-500
                           focus:border-indigo-500"
                />
            </div>

            <div class="relative">
                <select
                    v-model="selectedType"
                    aria-label="Filter by Redis data type"
                    class="w-full appearance-none
                           rounded-lg border border-slate-700
                           bg-slate-950/40 py-2.5
                           pl-3 pr-9 text-sm text-slate-300
                           outline-none focus:border-indigo-500
                           sm:w-36"
                >
                    <option
                        v-for="type in types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </option>
                </select>

                <ChevronDown
                    class="pointer-events-none absolute
                           right-3 top-1/2 size-4
                           -translate-y-1/2 text-slate-500"
                />
            </div>
        </div>

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="mt-4 flex items-start gap-2
                   rounded-lg border border-red-500/20
                   bg-red-500/5 p-3"
        >
            <AlertCircle
                class="size-4 shrink-0 text-red-400"
            />

            <p class="text-xs text-red-400">
                {{ error }}
            </p>
        </div>

        <!-- Loading state -->

        <div
            v-if="loading"
            class="mt-5 space-y-3"
        >
            <div
                v-for="index in 5"
                :key="index"
                class="h-11 animate-pulse rounded-lg
                       bg-slate-800/60"
            />
        </div>

        <!-- Key table -->

        <div
            v-else-if="filteredKeys.length"
            class="mt-5 overflow-x-auto rounded-lg
                   border border-slate-800"
        >
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-950/40">
                    <tr>
                        <th
                            class="px-4 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Key Name
                        </th>

                        <th
                            class="px-4 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            Type
                        </th>

                        <th
                            class="px-4 py-3 text-xs
                                   font-medium text-slate-400"
                        >
                            TTL
                        </th>

                        <th
                            class="px-4 py-3 text-right
                                   text-xs font-medium
                                   text-slate-400"
                        >
                            Action
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-800">
                    <tr
                        v-for="item in filteredKeys"
                        :key="item.key"
                        class="transition
                               hover:bg-slate-800/30"
                    >
                        <td class="px-4 py-3">
                            <div
                                class="flex items-center
                                       gap-2"
                            >
                                <KeyRound
                                    class="size-3.5 shrink-0
                                           text-slate-500"
                                />

                                <span
                                    class="max-w-40 truncate
                                           font-mono text-xs
                                           text-slate-200"
                                    :title="item.key"
                                >
                                    {{ item.key }}
                                </span>
                            </div>
                        </td>

                        <td class="px-4 py-3">
                            <span
                                class="inline-flex
                                       whitespace-nowrap
                                       rounded-md border
                                       px-2 py-1 text-xs"
                                :class="getTypeColor(item.type)"
                            >
                                {{ getTypeLabel(item.type) }}
                            </span>
                        </td>

                        <td
                            class="whitespace-nowrap
                                   px-4 py-3 text-xs"
                            :class="item.ttl >= 0
                                ? 'text-amber-400'
                                : 'text-slate-400'"
                        >
                            {{ formatTtl(item.ttl) }}
                        </td>

                        <td class="px-4 py-3 text-right">
                            <button
                                type="button"
                                :title="`Inspect ${item.key}`"
                                :aria-label="`Inspect ${item.key}`"
                                class="inline-flex rounded-lg
                                       p-2 text-indigo-400
                                       transition
                                       hover:bg-indigo-500/10"
                                @click="inspectKey(item)"
                            >
                                <Eye class="size-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Empty state -->

        <div
            v-else
            class="mt-5 flex min-h-52 flex-col
                   items-center justify-center
                   rounded-lg border border-dashed
                   border-slate-700/70 p-5 text-center"
        >
            <Database
                class="size-8 text-slate-600"
            />

            <p class="mt-3 text-sm text-slate-300">
                {{
                    error
                        ? 'Unable to load keys'
                        : keys.length
                            ? 'No matching keys'
                            : completed
                                ? 'No Redis Lab keys found'
                                : 'No keys in this scan batch'
                }}
            </p>

            <p class="mt-1 text-xs text-slate-500">
                {{
                    error
                        ? 'Refresh to try again.'
                        : keys.length
                            ? 'Try changing your search or filters.'
                            : completed
                                ? 'Create a key using the playground.'
                                : 'Load more to continue scanning.'
                }}
            </p>

            <button
                v-if="search || selectedType !== 'all'"
                type="button"
                class="mt-3 text-xs text-indigo-400
                       hover:text-indigo-300"
                @click="clearFilters"
            >
                Clear filters
            </button>
        </div>

        <!-- Pagination footer -->

        <div
            class="mt-4 flex flex-wrap items-center
                   justify-between gap-3"
        >
            <div class="text-xs text-slate-500">
                <p>
                    Showing {{ filteredKeys.length }}
                    of {{ keys.length }} loaded keys
                </p>

                <p class="mt-1">
                    {{
                        completed
                            ? 'Scan completed'
                            : 'Cursor-based scanning'
                    }}
                </p>
            </div>

            <button
                v-if="!completed && !loading"
                type="button"
                :disabled="busy"
                class="flex items-center gap-2
                       rounded-lg border
                       border-indigo-500/20
                       bg-indigo-500/10 px-3 py-2
                       text-xs font-medium text-indigo-400
                       transition hover:bg-indigo-500/20
                       disabled:opacity-50"
                @click="loadMore"
            >
                <RefreshCw
                    v-if="loadingMore"
                    class="size-3.5 animate-spin"
                />

                {{
                    loadingMore
                        ? 'Loading...'
                        : 'Load more'
                }}
            </button>
        </div>
    </section>
</template>
