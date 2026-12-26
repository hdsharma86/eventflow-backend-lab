const BASE_URL = "/api/v1/rabbitmq";

/*
|--------------------------------------------------------------------------
| API Request Helper
|--------------------------------------------------------------------------
*/

async function request(
    endpoint,
    { method = "GET", payload, signal, acceptPublicationResult = false } = {},
) {
    const headers = {
        Accept: "application/json",
    };

    if (payload !== undefined) {
        headers["Content-Type"] = "application/json";
    }

    const response = await fetch(`${BASE_URL}${endpoint}`, {
        method,
        headers,
        signal,

        ...(payload !== undefined ? { body: JSON.stringify(payload) } : {}),
    });

    const result = await response.json().catch(() => null);

    /*
    |--------------------------------------------------------------------------
    | Preserve expected publication failures
    |--------------------------------------------------------------------------
    |
    | An unroutable message is a valid experimental result.
    | Our UI should display it rather than hiding it.
    |
    */

    const publicationStatuses = ["routed", "unroutable", "rejected", "unknown"];

    if (
        acceptPublicationResult &&
        publicationStatuses.includes(result?.data?.status)
    ) {
        return result.data;
    }

    /*
    |--------------------------------------------------------------------------
    | Handle API errors
    |--------------------------------------------------------------------------
    */

    if (!response.ok || result?.success !== true) {
        const error = new Error(
            result?.message || "RabbitMQ API request failed.",
        );

        error.status = response.status;
        error.errors = result?.errors ?? {};
        error.data = result?.data ?? null;

        throw error;
    }

    return result.data;
}

/*
|--------------------------------------------------------------------------
| RabbitMQ API Service
|--------------------------------------------------------------------------
*/

export const rabbitmqApi = {
    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */

    getDashboard(signal) {
        return request("/dashboard", { signal });
    },

    /*
    |--------------------------------------------------------------------------
    | Exchange Operations
    |--------------------------------------------------------------------------
    */

    getExchanges(signal) {
        return request("/exchanges", { signal });
    },

    getExchangeTypes() {
        return request("/exchanges/types");
    },

    getExchangeDetails(name, signal) {
        const query = new URLSearchParams({
            name: name ?? "",
        });

        return request(`/exchanges/details?${query}`, {
            signal,
        });
    },

    createExchange(payload) {
        return request("/exchanges", {
            method: "POST",
            payload,
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Queue Operations
    |--------------------------------------------------------------------------
    */

    getQueues(signal) {
        return request("/queues", { signal });
    },

    getQueueDetails(name, signal) {
        return request(`/queues/${encodeURIComponent(name)}`, { signal });
    },

    createQueue(payload) {
        return request("/queues", {
            method: "POST",
            payload,
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Binding Operations
    |--------------------------------------------------------------------------
    */

    createBinding(payload) {
        return request("/bindings", {
            method: "POST",
            payload,
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Message Operations
    |--------------------------------------------------------------------------
    */

    inspectMessages(queue, limit = 10) {
        return request(`/queues/${encodeURIComponent(queue)}/inspect`, {
            method: "POST",
            payload: { limit },
        });
    },

    publishMessage(payload) {
        return request("/publish", {
            method: "POST",
            payload,
            acceptPublicationResult: true,
        });
    },

    publishToQueue(queue, payload, options = {}) {
        return this.publishMessage({
            exchange: "",
            routing_key: queue,
            payload,
            options,
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Consumer monitoring
    |--------------------------------------------------------------------------
    */

    getConsumers(signal) {
        return request("/consumers", {
            signal,
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Reliability experiments
    |--------------------------------------------------------------------------
    */

    runAcknowledgement(action) {
        return request("/reliability/acknowledgement", {
            method: "POST",

            body: JSON.stringify({
                action,
            }),
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Dead-letter experiment
    |--------------------------------------------------------------------------
    */

    runDeadLetter(reason) {
        return request("/reliability/dead-letter", {
            method: "POST",

            body: JSON.stringify({
                reason,
            }),
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Retry experiment
    |--------------------------------------------------------------------------
    */

    runRetry(successOnAttempt) {
        return request('/reliability/retry', {
            method: 'POST',

            body: JSON.stringify({
                success_on_attempt: successOnAttempt,
            }),
        });
    },

    /*
    |--------------------------------------------------------------------------
    | Idempotency experiment
    |--------------------------------------------------------------------------
    */

    runIdempotency(enabled, copies = 3) {
        return request('/reliability/idempotency', {
            method: 'POST',

            body: JSON.stringify({
                enabled,
                copies,
            }),
        });
    },

    runRecovery() {
        return request('/reliability/recovery', {
            method: 'POST',
            body: JSON.stringify({}),
        });
    },

    runPriority() {
        return request('/reliability/priority', {
            method: 'POST',
            body: JSON.stringify({}),
        });
    },

    getTopology(options = {}) {
        return request('/topology', {
            method: 'GET',
            ...options,
        });
    },
};

export default rabbitmqApi;
