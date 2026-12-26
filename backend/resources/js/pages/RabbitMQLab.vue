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
    Network,
    RefreshCw,
    AlertCircle,
    Layers,
    GitBranch,
    Send,
    ShieldCheck,
    Workflow,
    LayoutDashboard,
    Server,
    Users
} from 'lucide-vue-next';

import rabbitmqApi from '../services/rabbitmqApi';
import RabbitMQStats from '../components/rabbitmq/RabbitMQStats.vue';
import RabbitMQOverview from '../components/rabbitmq/RabbitMQOverview.vue';
import ExchangeExplorer from '../components/rabbitmq/ExchangeExplorer.vue';
import QueueExplorer from '../components/rabbitmq/QueueExplorer.vue';
import MessagePublisher from '../components/rabbitmq/MessagePublisher.vue';
import PublicationHistory from '../components/rabbitmq/PublicationHistory.vue';
import ConsumerMonitor from '../components/rabbitmq/ConsumerMonitor.vue';
import ConsumerDetails from '../components/rabbitmq/ConsumerDetails.vue';
import AcknowledgementLab from '../components/rabbitmq/AcknowledgementLab.vue';
import DeadLetterLab from '../components/rabbitmq/DeadLetterLab.vue';
import RetryLab from '../components/rabbitmq/RetryLab.vue';
import IdempotencyLab from '../components/rabbitmq/IdempotencyLab.vue';
import ConsumerRecoveryLab from '../components/rabbitmq/ConsumerRecoveryLab.vue';
import MessagePriorityLab from '../components/rabbitmq/MessagePriorityLab.vue';
import RabbitMQArchitecture from '../components/rabbitmq/RabbitMQArchitecture.vue';

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

const REFRESH_INTERVAL = 5000;

const pageRefresh = inject('pageRefresh', null);

/*
|--------------------------------------------------------------------------
| Page state
|--------------------------------------------------------------------------
*/

const dashboard = ref(null);

const loading = ref(true);
const refreshing = ref(false);
const error = ref(null);

const lastChecked = ref(null);
const autoRefresh = ref(true);
const activeTab = ref('overview');

let refreshTimer = null;
let activeController = null;
let disposed = false;

/*
|--------------------------------------------------------------------------
| Navigation tabs
|--------------------------------------------------------------------------
*/

const tabs = [
    {
        id: 'overview',
        label: 'Overview',
        icon: LayoutDashboard,
        enabled: true,
    },
    {
        id: 'exchanges',
        label: 'Exchanges',
        icon: GitBranch,
        enabled: true,
    },
    {
        id: 'queues',
        label: 'Queues',
        icon: Layers,
        enabled: true,
    },
    {
        id: 'publisher',
        label: 'Message Publisher',
        icon: Send,
        enabled: true,
    },
    {
        id: 'consumers',
        label: 'Consumers',
        icon: Users,
        enabled: true,
    },
    {
        id: 'reliability',
        label: 'Reliability',
        icon: ShieldCheck,
        enabled: true,
    },
    {
        id: 'architecture',
        label: 'Architecture',
        icon: Workflow,
        enabled: true,
    },
];

/*
|--------------------------------------------------------------------------
| Computed properties
|--------------------------------------------------------------------------
*/
const stats = computed(
    () => dashboard.value?.statistics ?? {}
);

const connection = computed(
    () => dashboard.value?.connection ?? {}
);

const metadata = computed(
    () => dashboard.value?.metadata ?? {}
);

const connected = computed(() => {
    return connection.value.connected === true
        && !error.value;
});

const lastCheckedLabel = computed(() => {
    if (!lastChecked.value) {
        return 'Not checked yet';
    }

    return lastChecked.value.toLocaleTimeString();
});


/*
|--------------------------------------------------------------------------
| Publication history
|--------------------------------------------------------------------------
*/

const publicationHistory = ref([]);

const MAX_PUBLICATION_HISTORY = 100;

let publicationSequence = 0;

function recordPublication(publication) {
    publicationHistory.value = [
        {
            ...publication,
            id: ++publicationSequence,
        },
        ...publicationHistory.value,
    ].slice(0, MAX_PUBLICATION_HISTORY);
}

function clearPublicationHistory() {
    publicationHistory.value = [];
}

/*
|--------------------------------------------------------------------------
| Formatting helpers
|--------------------------------------------------------------------------
*/

function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('en-IN').format(value);
}

/*
|--------------------------------------------------------------------------
| Fetch dashboard
|--------------------------------------------------------------------------
*/

async function fetchDashboard() {
    if (refreshing.value || disposed) {
        return;
    }

    refreshing.value = true;

    pageRefresh?.setRefreshing(true);

    const controller = new AbortController();

    activeController = controller;

    try {
        const response = await rabbitmqApi.getDashboard(
            controller.signal
        );

        if (disposed) {
            return;
        }

        dashboard.value = response;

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
            || 'Unable to retrieve RabbitMQ statistics.';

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

/*
|--------------------------------------------------------------------------
| Auto-refresh
|--------------------------------------------------------------------------
*/

function startAutoRefresh() {
    stopAutoRefresh();

    if (!autoRefresh.value || disposed) {
        return;
    }

    refreshTimer = setInterval(
        fetchDashboard,
        REFRESH_INTERVAL
    );
}

function stopAutoRefresh() {
    if (refreshTimer !== null) {
        clearInterval(refreshTimer);

        refreshTimer = null;
    }
}

/*
|--------------------------------------------------------------------------
| Watchers
|--------------------------------------------------------------------------
*/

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
        () => fetchDashboard()
    );
}

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/

onMounted(() => {
    fetchDashboard();
    startAutoRefresh();
});

onUnmounted(() => {
    disposed = true;

    stopAutoRefresh();

    activeController?.abort();

    if (refreshing.value) {
        pageRefresh?.setRefreshing(false);
    }
});
</script>

<template>
    <div class="min-w-0 space-y-6">

        <!-- Page heading -->

        <div
            class="flex flex-col gap-4
                   sm:flex-row sm:items-center
                   sm:justify-between"
        >
            <div class="flex items-center gap-4">
                <div
                    class="flex size-12 shrink-0 items-center
                           justify-center rounded-xl
                           bg-orange-500/10 text-orange-400"
                >
                    <Network class="size-6" />
                </div>

                <div>
                    <h1
                        class="text-2xl font-semibold
                               text-white"
                    >
                        RabbitMQ Lab
                    </h1>

                    <p class="mt-1 text-sm text-slate-400">
                        Explore message routing, queues,
                        consumers and messaging reliability.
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
                    :class="{
                        'border-green-500/20 bg-green-500/10 text-green-400':
                            connected,

                        'border-slate-700 text-slate-400':
                            loading && !connected,

                        'border-red-500/20 bg-red-500/10 text-red-400':
                            !connected && !loading,
                    }"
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
                    Virtual host:

                    <strong class="text-slate-200">
                        {{ connection.vhost ?? '—' }}
                    </strong>
                </span>

                <span class="text-slate-700">|</span>

                <span>
                    Version:

                    <strong class="text-slate-200">
                        {{ connection.rabbitmq_version ?? '—' }}
                    </strong>
                </span>

                <span class="text-slate-700">|</span>

                <span>
                    Last checked: {{ lastCheckedLabel }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-4">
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
                    @click="fetchDashboard"
                >
                    <RefreshCw
                        class="size-4"
                        :class="{
                            'animate-spin': refreshing,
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
                    RabbitMQ connection check failed
                </p>

                <p class="mt-1 text-sm text-slate-400">
                    {{ error }}
                </p>

                <p
                    v-if="dashboard"
                    class="mt-2 text-xs text-amber-400"
                >
                    Showing previously retrieved statistics.
                    Data may be outdated.
                </p>
            </div>
        </div>

        <!-- Navigation tabs -->

        <section
            class="min-w-0 overflow-x-auto rounded-xl
                   border border-slate-800 bg-surface-900
                   p-2"
        >
            <nav
                aria-label="RabbitMQ Lab sections"
                class="flex min-w-max items-center gap-1"
            >
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    :disabled="!tab.enabled"
                    :title="tab.enabled
                        ? tab.label
                        : 'Available in an upcoming implementation step'"
                    :aria-current="activeTab === tab.id
                        ? 'page'
                        : undefined"
                    class="flex items-center gap-2
                           rounded-lg px-4 py-2.5
                           text-sm font-medium transition
                           disabled:cursor-not-allowed
                           disabled:opacity-40"
                    :class="{
                        'bg-orange-500/10 text-orange-400':
                            activeTab === tab.id,

                        'text-slate-400 hover:bg-slate-800 hover:text-slate-200':
                            activeTab !== tab.id,
                    }"
                    @click="activeTab = tab.id"
                >
                    <component
                        :is="tab.icon"
                        class="size-4 shrink-0"
                    />

                    {{ tab.label }}
                </button>
            </nav>
        </section>

        <!-- Overview -->
        <template v-if="activeTab === 'overview'">

            <RabbitMQStats
                :stats="stats"
                :rates="dashboard?.message_rates"
                :loading="loading"
            />

            <RabbitMQOverview
                :dashboard="dashboard"
                :loading="loading"
            />

            <div
                class="flex flex-wrap items-center
                    justify-between gap-2
                    text-xs text-slate-500"
            >
                <span>
                    Last checked: {{ lastCheckedLabel }}
                </span>

                <span>
                    Dashboard latency:
                    {{ formatNumber(metadata.latency_ms) }} ms
                </span>
            </div>

        </template>
        <!-- Exchange Explorer -->
        <ExchangeExplorer
            v-if="activeTab === 'exchanges'"
            :exchanges="dashboard?.exchanges ?? []"
            :loading="loading"
            @changed="fetchDashboard"
        />

        <!-- Queue Explorer -->
        <QueueExplorer
            v-if="activeTab === 'queues'"
            :queues="dashboard?.queues ?? []"
            :exchanges="dashboard?.exchanges ?? []"
            :loading="loading"
            @changed="fetchDashboard"
        />

        <template v-if="activeTab === 'publisher'">

            <MessagePublisher
                :exchanges="dashboard?.exchanges ?? []"
                :queues="dashboard?.queues ?? []"
                @changed="fetchDashboard"
                @published="recordPublication"
            />

            <PublicationHistory
                :publications="publicationHistory"
                @clear="clearPublicationHistory"
            />

        </template>

        <template v-if="activeTab === 'consumers'">

            <ConsumerMonitor
                :queues="dashboard?.queues ?? []"
                :loading="loading"
            />

            <ConsumerDetails
                :refresh-key="lastChecked"
            />

        </template>

        <template v-if="activeTab === 'reliability'">

            <AcknowledgementLab
                @changed="fetchDashboard"
            />
            <DeadLetterLab
                @changed="fetchDashboard"
            />
            <RetryLab
                @changed="fetchDashboard"
            />
            <IdempotencyLab
                @changed="fetchDashboard"
            />
            <ConsumerRecoveryLab
                @changed="fetchDashboard"
            />
            <MessagePriorityLab
                @changed="fetchDashboard"
            />
        </template>

        <template v-if="activeTab === 'architecture'">
            <RabbitMQArchitecture />
        </template>
    </div>
</template>
