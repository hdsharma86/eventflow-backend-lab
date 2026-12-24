
<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onUnmounted,
} from 'vue';

import Chart from 'chart.js/auto';

import {
    Activity,
    Trash2,
} from 'lucide-vue-next';

const props = defineProps({
    stats: {
        type: Object,
        default: null,
    },

    loading: {
        type: Boolean,
        default: false,
    },

    autoRefresh: {
        type: Boolean,
        default: true,
    },

    connected: {
        type: Boolean,
        default: false,
    },
});

const MAX_SAMPLES = 60;
const HISTORY_DURATION = 5 * 60 * 1000;

const canvas = ref(null);
const samples = ref([]);

let chart = null;

const currentMemory = computed(() => {
    return props.stats?.memory?.used_human ?? '—';
});

const peakMemory = computed(() => {
    return props.stats?.memory?.peak_human ?? '—';
});

const monitoringStatus = computed(() => {
    if (props.loading) {
        return 'Connecting';
    }

    if (!props.connected) {
        return 'Unavailable';
    }

    return props.autoRefresh ? 'Live' : 'Paused';
});

function formatBytes(bytes) {
    if (!Number.isFinite(bytes)) {
        return '—';
    }

    if (bytes === 0) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB', 'TB'];

    const index = Math.min(
        Math.floor(Math.log(bytes) / Math.log(1024)),
        units.length - 1
    );

    const value = bytes / Math.pow(1024, index);

    return `${value.toFixed(2)} ${units[index]}`;
}

function createChart() {
    if (!canvas.value) {
        return;
    }

    chart = new Chart(canvas.value, {
        type: 'line',

        data: {
            labels: [],

            datasets: [
                {
                    label: 'Used Memory',
                    data: [],

                    borderColor: '#818cf8',

                    backgroundColor: (context) => {
                        const {
                            ctx,
                            chartArea,
                        } = context.chart;

                        if (!chartArea) {
                            return 'rgba(99, 102, 241, 0.12)';
                        }

                        const gradient =
                            ctx.createLinearGradient(
                                0,
                                chartArea.top,
                                0,
                                chartArea.bottom
                            );

                        gradient.addColorStop(
                            0,
                            'rgba(99, 102, 241, 0.30)'
                        );

                        gradient.addColorStop(
                            1,
                            'rgba(99, 102, 241, 0.01)'
                        );

                        return gradient;
                    },

                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: '#818cf8',
                },
            ],
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,

            interaction: {
                mode: 'index',
                intersect: false,
            },

            plugins: {
                legend: {
                    display: false,
                },

                tooltip: {
                    backgroundColor: '#1e293b',
                    titleColor: '#f8fafc',
                    bodyColor: '#cbd5e1',
                    borderColor: '#334155',
                    borderWidth: 1,
                    padding: 12,

                    callbacks: {
                        label(context) {
                            return `Memory: ${
                                formatBytes(context.parsed.y)
                            }`;
                        },
                    },
                },
            },

            scales: {
                x: {
                    grid: {
                        display: false,
                    },

                    border: {
                        display: false,
                    },

                    ticks: {
                        color: '#64748b',
                        maxTicksLimit: 8,
                        maxRotation: 0,
                    },
                },

                y: {
                    beginAtZero: true,

                    border: {
                        display: false,
                    },

                    grid: {
                        color: 'rgba(51, 65, 85, 0.5)',
                    },

                    ticks: {
                        color: '#94a3b8',

                        callback(value) {
                            return formatBytes(
                                Number(value)
                            );
                        },
                    },
                },
            },
        },
    });
}

function updateChart() {
    if (!chart) {
        return;
    }

    chart.data.labels = samples.value.map(
        (sample) => new Date(
            sample.timestamp
        ).toLocaleTimeString()
    );

    chart.data.datasets[0].data =
        samples.value.map(
            (sample) => sample.bytes
        );

    chart.update('none');
}

function addSample(stats) {
    const bytes = stats?.memory?.used_bytes;

    if (
        bytes === null
        || bytes === undefined
        || !Number.isFinite(Number(bytes))
        || Number(bytes) < 0
    ) {
        return;
    }

    const parsedTimestamp = Date.parse(
        stats.checked_at
    );

    const timestamp = Number.isFinite(parsedTimestamp)
        ? parsedTimestamp
        : Date.now();

    const previousSample =
        samples.value[samples.value.length - 1];

    if (
        previousSample
        && timestamp <= previousSample.timestamp
    ) {
        return;
    }

    samples.value.push({
        timestamp,
        bytes: Number(bytes),
    });

    const cutoff = timestamp - HISTORY_DURATION;

    samples.value = samples.value
        .filter(
            (sample) => sample.timestamp >= cutoff
        )
        .slice(-MAX_SAMPLES);

    updateChart();
}

function clearHistory() {
    samples.value = [];

    updateChart();
}

watch(
    () => props.stats,
    (stats) => {
        if (stats) {
            addSample(stats);
        }
    }
);

onMounted(() => {
    createChart();

    if (props.stats) {
        addSample(props.stats);
    }
});

onUnmounted(() => {
    if (chart) {
        chart.destroy();

        chart = null;
    }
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
                    <Activity class="size-5" />
                </div>

                <div>
                    <h2 class="font-semibold text-slate-100">
                        Memory Usage Monitor
                    </h2>

                    <p class="mt-1 text-xs text-slate-400">
                        Redis server memory consumption
                        over time.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <span
                    class="flex items-center gap-2
                           text-xs font-medium"
                    :class="{
                        'text-green-400':
                            monitoringStatus === 'Live',

                        'text-amber-400':
                            monitoringStatus === 'Paused',

                        'text-red-400':
                            monitoringStatus === 'Unavailable',

                        'text-slate-400':
                            monitoringStatus === 'Connecting',
                    }"
                >
                    <span
                        class="size-2 rounded-full
                               bg-current"
                        :class="{
                            'animate-pulse':
                                monitoringStatus === 'Live'
                        }"
                    />

                    {{ monitoringStatus }}
                </span>

                <button
                    type="button"
                    title="Clear chart history"
                    aria-label="Clear chart history"
                    :disabled="samples.length === 0"
                    class="rounded-lg border
                           border-slate-700 p-2
                           text-slate-400 transition
                           hover:bg-slate-800
                           hover:text-white
                           disabled:opacity-40"
                    @click="clearHistory"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>
        </div>

        <!-- Memory summary -->

        <div
            class="mt-6 grid grid-cols-1 gap-4
                   sm:grid-cols-3"
        >
            <div
                class="rounded-lg border
                       border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Current Memory
                </p>

                <p
                    class="mt-2 text-xl font-semibold
                           text-indigo-400"
                >
                    {{ currentMemory }}
                </p>
            </div>

            <div
                class="rounded-lg border
                       border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Server Peak
                </p>

                <p
                    class="mt-2 text-xl font-semibold
                           text-slate-100"
                >
                    {{ peakMemory }}
                </p>
            </div>

            <div
                class="rounded-lg border
                       border-slate-800
                       bg-slate-950/30 p-4"
            >
                <p class="text-xs text-slate-400">
                    Collected Samples
                </p>

                <p
                    class="mt-2 text-xl font-semibold
                           text-slate-100"
                >
                    {{ samples.length }}

                    <span
                        class="text-sm font-normal
                               text-slate-500"
                    >
                        / {{ MAX_SAMPLES }}
                    </span>
                </p>
            </div>
        </div>

        <!-- Chart container -->

        <div class="relative mt-6 h-64 sm:h-72">
            <canvas ref="canvas" />

            <div
                v-if="samples.length < 2"
                class="pointer-events-none absolute
                       inset-0 flex items-center
                       justify-center"
            >
                <div
                    class="rounded-lg bg-slate-900/90
                           px-4 py-3 text-center"
                >
                    <p class="text-sm text-slate-300">
                        {{
                            loading
                                ? 'Loading memory statistics...'
                                : 'Waiting for more samples...'
                        }}
                    </p>

                    <p class="mt-1 text-xs text-slate-500">
                        At least two samples are required.
                    </p>
                </div>
            </div>
        </div>

        <!-- Chart footer -->

        <div
            class="mt-4 flex flex-wrap items-center
                   justify-between gap-2
                   border-t border-slate-800 pt-4
                   text-xs text-slate-500"
        >
            <div class="flex items-center gap-2">
                <span
                    class="h-0.5 w-5 rounded
                           bg-indigo-400"
                />

                Used Memory
            </div>

            <span>Sampling interval: 5 seconds</span>

            <span>Up to 5 minutes of history</span>
        </div>
    </section>
</template>
