
import {
    createRouter,
    createWebHistory,
} from 'vue-router';

/*
|--------------------------------------------------------------------------
| Page components
|--------------------------------------------------------------------------
*/

const Dashboard = () => import('../pages/Dashboard.vue');
const Placeholder = () => import('../pages/Placeholder.vue');
const RedisLab = () => import('../pages/RedisLab.vue');

/*
|--------------------------------------------------------------------------
| Application routes
|--------------------------------------------------------------------------
*/

const routes = [
    {
        path: '/',
        name: 'dashboard',
        component: Dashboard,
        meta: {
            title: 'System Overview',
            description:
                'Monitor your event-driven infrastructure and service health.',
        },
    },

    // General modules
    {
        path: '/products',
        name: 'products',
        component: Placeholder,
        meta: {
            title: 'Products',
            description:
                'Manage product records and explore database caching strategies.',
            features: [
                'Product CRUD operations',
                'Product search and filtering',
                'MySQL database integration',
                'Redis cache-aside pattern',
                'Cache invalidation strategies',
                'Database versus cache performance',
            ],
        },
    },
    {
        path: '/orders',
        name: 'orders',
        component: Placeholder,
        meta: {
            title: 'Orders',
            description:
                'Create and manage orders through event-driven business workflows.',
            features: [
                'Order creation and management',
                'Order lifecycle tracking',
                'Inventory updates',
                'Order event publishing',
                'Asynchronous notification processing',
                'Event-driven business workflows',
            ],
        },
    },

    // Infrastructure modules
    {
        path: '/redis',
        name: 'redis',
        component: RedisLab,
        meta: {
            title: 'Redis Lab',
            description:
                'Explore Redis data structures, caching and real-time statistics.',
            features: [
                'Strings, hashes, lists, sets and sorted sets',
                'Interactive Redis playground',
                'Cache management and TTL',
                'Memory usage monitoring',
                'Cache hits and misses',
                'Cache invalidation',
                'Redis performance benchmarking',
            ],
        },
    },
    {
        path: '/rabbitmq',
        name: 'rabbitmq',
        component: Placeholder,
        meta: {
            title: 'RabbitMQ Lab',
            description:
                'Explore message queues and asynchronous background processing.',
            features: [
                'Message publishing and consumption',
                'Exchanges, queues and bindings',
                'Direct, topic and fanout exchanges',
                'Background job processing',
                'Message acknowledgements',
                'Retry and failure handling',
                'Dead-letter queues',
                'Queue monitoring',
            ],
        },
    },
    {
        path: '/kafka',
        name: 'kafka',
        component: Placeholder,
        meta: {
            title: 'Kafka Lab',
            description:
                'Explore distributed event streaming and event-driven architecture.',
            features: [
                'Kafka topics and partitions',
                'Event producers and consumers',
                'Consumer groups',
                'Offsets and offset management',
                'Event retention and replay',
                'Consumer lag monitoring',
                'Event ordering and partition keys',
                'Event-driven service communication',
            ],
        },
    },

    // Observability modules
    {
        path: '/performance',
        name: 'performance',
        component: Placeholder,
        meta: {
            title: 'Performance Lab',
            description:
                'Measure and compare infrastructure performance using practical benchmarks.',
            features: [
                'MySQL versus Redis benchmarks',
                'API response time measurement',
                'Cache hit and miss comparison',
                'Synchronous versus asynchronous processing',
                'Concurrent request testing',
                'Throughput and latency monitoring',
                'Performance visualization',
            ],
        },
    },
    {
        path: '/activity',
        name: 'activity',
        component: Placeholder,
        meta: {
            title: 'Activity Monitor',
            description:
                'Track application operations, infrastructure events and background jobs.',
            features: [
                'Application activity timeline',
                'Cache operation tracking',
                'Message publishing history',
                'Event consumption history',
                'Background job execution logs',
                'Error and failure monitoring',
                'Correlation IDs and event tracing',
            ],
        },
    },
    {
        path: '/architecture',
        name: 'architecture',
        component: Placeholder,
        meta: {
            title: 'Architecture',
            description:
                'Understand the components and communication patterns behind EventFlow.',
            features: [
                'Infrastructure architecture diagrams',
                'Docker networking and containers',
                'Database and caching architecture',
                'Message queue communication',
                'Event streaming architecture',
                'Transactional outbox pattern',
                'Idempotent event processing',
                'System reliability and scalability',
            ],
        },
    },

    // Unknown routes
    {
        path: '/:pathMatch(.*)*',
        redirect: '/',
    },
];

/*
|--------------------------------------------------------------------------
| Router instance
|--------------------------------------------------------------------------
*/

const router = createRouter({
    history: createWebHistory(),
    routes,

    scrollBehavior(to, from, savedPosition) {
        if (savedPosition) {
            return savedPosition;
        }

        return {
            top: 0,
            behavior: 'instant',
        };
    },
});

/*
|--------------------------------------------------------------------------
| Dynamic browser title
|--------------------------------------------------------------------------
*/

router.afterEach((to) => {
    const pageTitle = to.meta.title || 'Backend Engineering Lab';

    document.title = `${pageTitle} | EventFlow`;
});

export default router;
