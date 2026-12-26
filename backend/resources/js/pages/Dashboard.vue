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
    CodeXml,
    Container,
    Terminal,
    Database,
    Layers,
    Workflow,
    ListOrdered,
    Server,
    Monitor,
    Activity,
    Clock,
    AlertCircle,
    RefreshCw,
    ArrowDown,
} from 'lucide-vue-next';

import StatCard from '../components/dashboard/StatCard.vue';

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

const HEALTH_ENDPOINT = '/api/v1/system/health';
const REFRESH_INTERVAL = 30000;

const serviceDefinitions = [
    {
        key: 'docker',
        title: 'Docker',
        icon: Container,
        color: 'blue',
        description: 'Container environment detection',
    },
    {
        key: 'laravel',
        title: 'Laravel',
        icon: CodeXml,
        color: 'indigo',
        description: 'Application runtime',
    },
    {
        key: 'node',
        title: 'Node.js / Vite',
        icon: Terminal,
        color: 'green',
        description: 'Frontend development server',
    },
    {
        key: 'mysql',
        title: 'MySQL',
        icon: Database,
        color: 'blue',
        description: 'Relational database',
    },
    {
        key: 'redis',
        title: 'Redis',
        icon: Layers,
        color: 'red',
        description: 'In-memory data store',
    },
    {
        key: 'rabbitmq',
        title: 'RabbitMQ',
        icon: ListOrdered,
        color: 'amber',
        description: 'Message broker',
    },
    {
        key: 'kafka',
        title: 'Apache Kafka',
        icon: Workflow,
        color: 'purple',
        description: 'Event streaming platform',
    },
];

/*
|--------------------------------------------------------------------------
| State
|--------------------------------------------------------------------------
*/

const loading = ref(true);
const refreshing = ref(false);
const error = ref(null);
const health = ref(null);
const lastChecked = ref(null);

let refreshTimer = null;
let requestController = null;

const pageRefresh = inject('pageRefresh', null);

/*
|--------------------------------------------------------------------------
| Service status configuration
|--------------------------------------------------------------------------
*/

const statusMap = {
    online: {
        value: 'Online',
        label: 'Operational',
        variant: 'success',
    },
    connected: {
        value: 'Connected',
        label: 'Operational',
        variant: 'success',
    },
    degraded: {
        value: 'Degraded',
        label: 'Needs attention',
        variant: 'warning',
    },
    offline: {
        value: 'Offline',
        label: 'Unavailable',
        variant: 'danger',
    },
    disconnected: {
        value: 'Disconnected',
        label: 'Connection failed',
        variant: 'danger',
    },
    not_configured: {
        value: 'Pending',
        label: 'Not configured',
        variant: 'warning',
    },
    unknown: {
        value: 'Unknown',
        label: 'Not verified',
        variant: 'neutral',
    },
};

/*
|--------------------------------------------------------------------------
| Computed properties
|--------------------------------------------------------------------------
*/

const services = computed(() => {
    return serviceDefinitions.map((definition) => {
        const service = health.value?.services?.[definition.key];

        const status = service?.status
            || 'unknown';

        const config = statusMap[status]
            || statusMap.unknown;

        return {
            ...definition,
            status,
            value: config.value,
            statusLabel: definition.key === 'docker' && status === 'online'
                ? 'Container detected'
                : config.label,
            variant: config.variant,
            latency: service?.latency_ms ?? null,
        };
    });
});

const activeServices = computed(() => {
    return services.value.filter((service) =>
        ['online', 'connected'].includes(service.status)
    ).length;
});

const infrastructureStatus = computed(() => {
    if (!health.value) {
        return {
            value: '—',
            status: 'neutral',
            label: 'Not verified',
        };
    }

    const hasFailure = services.value.some((service) =>
        ['offline', 'disconnected', 'degraded']
            .includes(service.status)
    );

    const hasUnknown = services.value.some((service) =>
        service.status === 'unknown'
    );

    return {
        value: `${activeServices.value} / ${services.value.length}`,
        status: hasFailure || hasUnknown
            ? 'warning'
            : 'success',
        label: hasFailure || hasUnknown
            ? 'Needs attention'
            : 'Configured services healthy',
    };
});

const runtimeInformation = computed(() => {
    const runtime = health.value?.runtime || {};

    return [
        {
            label: 'PHP Version',
            value: runtime.php_version || '—',
        },
        {
            label: 'Laravel Version',
            value: runtime.laravel_version || '—',
        },
        {
            label: 'Environment',
            value: runtime.environment || '—',
        },
        {
            label: 'Timezone',
            value: runtime.timezone || '—',
        },
    ];
});

const lastCheckedLabel = computed(() => {
    if (!lastChecked.value) {
        return 'Not checked yet';
    }

    return lastChecked.value.toLocaleTimeString();
});

/*
|--------------------------------------------------------------------------
| Helper methods
|--------------------------------------------------------------------------
*/

const formatLatency = (latency) => {
    if (latency === null || latency === undefined) {
        return '—';
    }

    const value = Number(latency);

    return Number.isFinite(value)
        ? `${value.toFixed(2)} ms`
        : '—';
};

const getStatusClass = (variant) => {
    const classes = {
        success: 'text-emerald-400',
        warning: 'text-amber-400',
        danger: 'text-red-400',
        neutral: 'text-slate-400',
    };

    return classes[variant] || classes.neutral;
};

/*
|--------------------------------------------------------------------------
| Health API
|--------------------------------------------------------------------------
*/

const fetchHealth = async () => {
    // Prevent overlapping requests.
    if (refreshing.value) {
        return;
    }

    refreshing.value = true;
    pageRefresh?.setRefreshing(true);

    error.value = null;

    requestController = new AbortController();

    const timeout = setTimeout(() => {
        requestController?.abort();
    }, 10000);

    try {
        const response = await fetch(HEALTH_ENDPOINT, {
            headers: {
                Accept: 'application/json',
            },
            cache: 'no-store',
            signal: requestController.signal,
        });

        if (!response.ok) {
            throw new Error(
                `Health API returned HTTP ${response.status}`
            );
        }

        const data = await response.json();

        if (!data.services || !data.runtime) {
            throw new Error('Invalid health API response.');
        }

        health.value = data;
        lastChecked.value = new Date();

    } catch (exception) {
        error.value = exception.name === 'AbortError'
            ? 'Health request timed out or was cancelled.'
            : exception.message
                || 'Unable to retrieve system health.';
    } finally {
        clearTimeout(timeout);

        loading.value = false;
        refreshing.value = false;
        requestController = null;

        pageRefresh?.setRefreshing(false);
    }
};

/*
|--------------------------------------------------------------------------
| Global refresh integration
|--------------------------------------------------------------------------
*/

if (pageRefresh) {
    watch(pageRefresh.refreshKey, fetchHealth);
}

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/

onMounted(() => {
    fetchHealth();

    refreshTimer = setInterval(() => {
        fetchHealth();
    }, REFRESH_INTERVAL);
});

onUnmounted(() => {
    clearInterval(refreshTimer);
    requestController?.abort();
});
</script>

<template>
    <div class="space-y-6">

        <!-- Monitoring toolbar -->
        <div
            class="flex flex-wrap items-center
                   justify-between gap-3"
        >
            <div class="flex items-center gap-2">
                <Activity
                    :size="17"
                    class="text-brand-400"
                />

                <span class="text-sm font-medium text-slate-300">
                    Infrastructure monitoring
                </span>
            </div>

            <div
                class="flex flex-wrap items-center
                       gap-4 text-xs text-slate-400"
            >
                <span class="flex items-center gap-1.5">
                    <Clock :size="14" />
                    Last checked: {{ lastCheckedLabel }}
                </span>

                <span>Auto-refresh: 30s</span>

                <button
                    type="button"
                    :disabled="refreshing"
                    aria-label="Refresh infrastructure health"
                    class="rounded-lg border border-surface-700
                           p-2 hover:bg-surface-800
                           disabled:opacity-50"
                    @click="fetchHealth"
                >
                    <RefreshCw
                        :size="15"
                        :class="{ 'animate-spin': refreshing }"
                    />
                </button>
            </div>
        </div>

        <!-- API error -->
        <div
            v-if="error"
            role="alert"
            class="flex items-start gap-3 rounded-xl
                   border border-amber-500/30
                   bg-amber-500/5 p-4"
        >
            <AlertCircle
                :size="20"
                class="mt-0.5 shrink-0 text-amber-400"
            />

            <div>
                <p class="text-sm font-semibold text-amber-400">
                    System health unavailable
                </p>

                <p class="mt-1 text-xs text-slate-400">
                    {{ error }}
                </p>

                <p
                    v-if="health"
                    class="mt-1 text-xs text-amber-300"
                >
                    Showing last successfully retrieved data.
                </p>
            </div>
        </div>

        <!-- Service health cards -->
        <section
            class="grid grid-cols-1 gap-4
                   sm:grid-cols-2 lg:grid-cols-3
                   2xl:grid-cols-4"
        >
            <StatCard
                v-for="service in services"
                class="min-w-0 h-full"
                :key="service.key"
                :title="service.title"
                :value="service.value"
                :icon="service.icon"
                :color="service.color"
                :status="service.variant"
                :status-label="service.statusLabel"
                :loading="loading"
                :description="
                    service.latency !== null
                        ? `Latency: ${formatLatency(service.latency)}`
                        : service.description
                "
            />

            <StatCard
                class="min-w-0 h-full"
                title="Infrastructure"
                :value="infrastructureStatus.value"
                description="Operational services"
                :icon="Server"
                color="cyan"
                :status="infrastructureStatus.status"
                :status-label="infrastructureStatus.label"
                :loading="loading"
            />
        </section>

        <!-- Topology and runtime information -->
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">

            <!-- Infrastructure topology -->
            <section
                class="rounded-xl border border-surface-700
                       bg-surface-800/50 p-5 xl:col-span-2"
            >
                <h2 class="font-semibold text-white">
                    Infrastructure Topology
                </h2>

                <p class="mt-1 text-xs text-slate-400">
                    EventFlow application architecture
                </p>

                <div class="mt-8 flex flex-col items-center">

                    <!-- Frontend -->
                    <div
                        class="flex w-48 items-center justify-center
                               gap-2 rounded-xl border
                               border-brand-500/30
                               bg-brand-500/10 p-4
                               text-sm text-brand-400"
                    >
                        <Monitor :size="19" />
                        Vue.js / Vite
                    </div>

                    <ArrowDown
                        :size="24"
                        class="my-3 text-slate-500"
                    />

                    <!-- Backend -->
                    <div
                        class="flex w-48 items-center justify-center
                               gap-2 rounded-xl border
                               border-brand-500/30
                               bg-brand-500/10 p-4
                               text-sm text-brand-400"
                    >
                        <CodeXml :size="19" />
                        Laravel REST API
                    </div>

                    <ArrowDown
                        :size="24"
                        class="my-3 text-slate-500"
                    />

                    <!-- Infrastructure services -->
                    <div
                        class="grid w-full grid-cols-2
                               gap-3 lg:grid-cols-4"
                    >
                        <div
                            v-for="service in services.filter(
                                item => !['laravel', 'docker', 'node'].includes(item.key)
                            )"
                            :key="service.key"
                            class="flex flex-col items-center
                                   gap-2 rounded-xl border
                                   border-surface-700
                                   bg-surface-900 p-4"
                        >
                            <component
                                :is="service.icon"
                                :size="24"
                                :class="getStatusClass(service.variant)"
                            />

                            <span class="text-center text-sm text-slate-200">
                                {{ service.title }}
                            </span>

                            <span
                                class="text-xs"
                                :class="getStatusClass(service.variant)"
                            >
                                {{ service.value }}
                            </span>
                        </div>
                    </div>

                    <p class="mt-6 text-center text-xs text-slate-500">
                        Containerized local development environment. Docker status indicates environment detection, not Engine health.
                    </p>
                </div>
            </section>

            <!-- Runtime information -->
            <section
                class="rounded-xl border border-surface-700
                       bg-surface-800/50 p-5"
            >
                <h2 class="font-semibold text-white">
                    Runtime Information
                </h2>

                <p class="mt-1 text-xs text-slate-400">
                    Application environment details
                </p>

                <dl class="mt-5 divide-y divide-surface-700">
                    <div
                        v-for="item in runtimeInformation"
                        :key="item.label"
                        class="flex items-center
                               justify-between gap-4 py-4"
                    >
                        <dt class="text-sm text-slate-400">
                            {{ item.label }}
                        </dt>

                        <dd class="text-right text-sm font-medium text-slate-200">
                            {{ item.value }}
                        </dd>
                    </div>
                </dl>
            </section>

        </div>

        <!-- Service connectivity table -->
        <section
            class="rounded-xl border border-surface-700
                   bg-surface-800/50 p-5"
        >
            <h2 class="font-semibold text-white">
                Service Connectivity
            </h2>

            <p class="mt-1 text-xs text-slate-400">
                Latest connectivity checks and response times. Vite is required only for frontend development.
            </p>

            <div class="mt-5 overflow-x-auto">
                <table class="w-full text-left text-sm">

                    <thead class="border-b border-surface-700">
                        <tr class="text-xs uppercase text-slate-500">
                            <th scope="col" class="px-3 py-3 font-medium">
                                Service
                            </th>

                            <th scope="col" class="px-3 py-3 font-medium">
                                Description
                            </th>

                            <th scope="col" class="px-3 py-3 font-medium">
                                Status
                            </th>

                            <th scope="col" class="px-3 py-3 text-right font-medium">
                                Latency
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-surface-700">
                        <tr
                            v-for="service in services"
                            :key="service.key"
                            class="hover:bg-surface-900/50"
                        >
                            <td class="whitespace-nowrap px-3 py-4">
                                <div class="flex items-center gap-3">
                                    <component
                                        :is="service.icon"
                                        :size="18"
                                        class="text-slate-400"
                                    />

                                    <span class="font-medium text-slate-200">
                                        {{ service.title }}
                                    </span>
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-3 py-4 text-slate-400">
                                {{ service.description }}
                            </td>

                            <td class="whitespace-nowrap px-3 py-4">
                                <span
                                    class="text-xs font-medium"
                                    :class="getStatusClass(service.variant)"
                                >
                                    {{ service.statusLabel }}
                                </span>
                            </td>

                            <td class="whitespace-nowrap px-3 py-4 text-right tabular-nums text-slate-300">
                                {{ formatLatency(service.latency) }}
                            </td>
                        </tr>
                    </tbody>

                </table>
            </div>
        </section>

    </div>
</template>
