
<script setup>
import {
    ref,
    computed,
    inject,
    watch,
    onMounted,
    onUnmounted,
} from 'vue';

import {
    Database,
    RefreshCw,
    AlertCircle,
    Activity,
    KeyRound,
    Terminal,
    Clock,
    MemoryStick,
    Users,
} from 'lucide-vue-next';

import RedisStats from '../components/redis/RedisStats.vue';
import RedisMemoryChart from '../components/redis/RedisMemoryChart.vue';
import RedisKeyExplorer from '../components/redis/RedisKeyExplorer.vue';
import RedisKeyDetails from '../components/redis/RedisKeyDetails.vue';
import RedisPlayground from '../components/redis/RedisPlayground.vue';
import RedisOperationHistory from '../components/redis/RedisOperationHistory.vue';

import redisApi from '../services/redisApi';

const selectedKey = ref('');
const keyDetailsOpen = ref(false);

const keyExplorer = ref(null);

const operationHistory = ref([]);

const MAX_OPERATION_HISTORY = 100;

let operationSequence = 0;

function handleKeyUpdated(operation) {
    handleOperationExecuted(operation);
}

function handleKeyDeleted(operation) {
    handleOperationExecuted(operation);
}

function handleOperationExecuted(operation) {
    recordOperation(operation);

    if (operation.success) {
        keyExplorer.value?.refreshKeys();

        fetchStats();
    }
}

function handleInspectKey(key) {
    selectedKey.value = key;
    keyDetailsOpen.value = true;
}

function closeKeyDetails() {
    keyDetailsOpen.value = false;
    selectedKey.value = '';
}

function recordOperation(operation) {
    operationHistory.value = [
        {
            ...operation,
            id: ++operationSequence,
        },
        ...operationHistory.value,
    ].slice(0, MAX_OPERATION_HISTORY);
}

function clearOperationHistory() {
    operationHistory.value = [];
}

const REFRESH_INTERVAL = 5000;

const pageRefresh = inject('pageRefresh', null);

const stats = ref(null);
const loading = ref(true);
const refreshing = ref(false);
const error = ref(null);
const lastChecked = ref(null);
const autoRefresh = ref(true);

let refreshTimer = null;
let activeController = null;
let disposed = false;

const connected = computed(() => {
    return stats.value !== null && !error.value;
});

const lastCheckedLabel = computed(() => {
    if (!lastChecked.value) {
        return 'Not checked yet';
    }

    return lastChecked.value.toLocaleTimeString();
});


async function fetchStats() {
    if (refreshing.value || disposed) {
        return;
    }

    refreshing.value = true;

    pageRefresh?.setRefreshing(true);

    const controller = new AbortController();

    activeController = controller;

    try {
        const response = await redisApi.getStats({
            signal: controller.signal,
        });

        if (disposed) {
            return;
        }

        stats.value = response;
        lastChecked.value = new Date();
        error.value = null;

    } catch (exception) {
        if (
            disposed
            || exception.name === 'AbortError'
        ) {
            return;
        }

        error.value = exception.message
            || 'Unable to retrieve Redis statistics.';

    } finally {
        if (activeController === controller) {
            activeController = null;
        }

        if (!disposed) {
            loading.value = false;
            refreshing.value = false;

            pageRefresh?.setRefreshing(false);
        }
    }
}

function startAutoRefresh() {
    stopAutoRefresh();

    if (!autoRefresh.value || disposed) {
        return;
    }

    refreshTimer = setInterval(
        fetchStats,
        REFRESH_INTERVAL
    );
}

function stopAutoRefresh() {
    if (refreshTimer !== null) {
        clearInterval(refreshTimer);

        refreshTimer = null;
    }
}

watch(autoRefresh, (enabled) => {
    if (enabled) {
        startAutoRefresh();
    } else {
        stopAutoRefresh();
    }
});

if (pageRefresh) {
    watch(
        pageRefresh.refreshKey,
        () => fetchStats()
    );
}

onMounted(() => {
    fetchStats();
    startAutoRefresh();
});

onUnmounted(() => {
    disposed = true;

    stopAutoRefresh();

    activeController?.abort();
});
</script>

<template>
    <div class="space-y-6">

        <!-- Page heading -->

        <div
            class="flex flex-col gap-4
                   sm:flex-row sm:items-center
                   sm:justify-between"
        >
            <div class="flex items-center gap-4">
                <div
                    class="flex size-12 items-center
                           justify-center rounded-xl
                           bg-red-500/10 text-red-400"
                >
                    <Database class="size-6" />
                </div>

                <div>
                    <h1
                        class="text-2xl font-semibold
                               text-white"
                    >
                        Redis Lab
                    </h1>

                    <p class="mt-1 text-sm text-slate-400">
                        Explore, monitor and interact with Redis.
                    </p>
                </div>
            </div>

            <div
                class="flex items-center gap-2
                       self-start sm:self-auto"
            >
                <span
                    class="rounded-full border px-3
                           py-1 text-xs font-medium"
                    :class="connected
                        ? 'border-green-500/20 bg-green-500/10 text-green-400'
                        : loading
                            ? 'border-slate-700 text-slate-400'
                            : 'border-red-500/20 bg-red-500/10 text-red-400'"
                >
                    {{
                        connected
                            ? 'Connected'
                            : loading
                                ? 'Checking...'
                                : 'Unavailable'
                    }}
                </span>
            </div>
        </div>

        <!-- Monitoring toolbar -->

        <div
            class="flex flex-wrap items-center
                   justify-between gap-3 rounded-xl
                   border border-slate-800 bg-surface-900
                   px-4 py-3"
        >
            <div
                class="flex flex-wrap items-center
                       gap-3 text-xs text-slate-400"
            >
                <span>
                    Database:
                    <strong class="text-slate-200">
                        {{ stats?.database?.index ?? '—' }}
                    </strong>
                </span>

                <span class="text-slate-700">|</span>

                <span>
                    Last checked: {{ lastCheckedLabel }}
                </span>
            </div>

            <div class="flex items-center gap-4">

                <label
                    class="flex cursor-pointer
                           items-center gap-2
                           text-xs text-slate-400"
                >
                    <input
                        v-model="autoRefresh"
                        type="checkbox"
                        class="size-4 accent-indigo-500"
                    />

                    Auto-refresh (5s)
                </label>

                <button
                    type="button"
                    :disabled="refreshing"
                    class="flex items-center gap-2
                           rounded-lg border
                           border-slate-700 px-3 py-2
                           text-xs text-slate-300
                           transition hover:bg-slate-800
                           disabled:opacity-50"
                    @click="fetchStats"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{
                            'animate-spin': refreshing
                        }"
                    />

                    Refresh
                </button>

            </div>
        </div>

        <!-- Error state -->

        <div
            v-if="error"
            role="alert"
            class="flex items-start gap-3
                   rounded-xl border border-red-500/20
                   bg-red-500/5 p-4"
        >
            <AlertCircle
                class="mt-0.5 size-5
                       shrink-0 text-red-400"
            />

            <div>
                <p class="text-sm font-medium text-red-400">
                    Redis connection check failed
                </p>

                <p class="mt-1 text-sm text-slate-400">
                    {{ error }}
                </p>

                <p
                    v-if="stats"
                    class="mt-2 text-xs text-amber-400"
                >
                    Showing previously retrieved statistics.
                    Data may be outdated.
                </p>
            </div>
        </div>

        <!-- Statistics cards -->

        <RedisStats
            :stats="stats"
            :loading="loading"
        />

        <!-- Future Redis widgets -->
        <RedisMemoryChart
            :stats="stats"
            :loading="loading"
            :auto-refresh="autoRefresh"
            :connected="connected"
        />

        <RedisKeyExplorer
            ref="keyExplorer"
            @inspect="handleInspectKey"
        />

        <RedisKeyDetails
            :open="keyDetailsOpen"
            :redis-key="selectedKey"
            @close="closeKeyDetails"
            @updated="handleKeyUpdated"
            @deleted="handleKeyDeleted"
        />

        <RedisPlayground
            @executed="handleOperationExecuted"
        />

        <RedisOperationHistory
            :operations="operationHistory"
            @clear="clearOperationHistory"
        />
    </div>
</template>
