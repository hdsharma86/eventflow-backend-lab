
const BASE_URL = '/api/v1/redis';
const REQUEST_TIMEOUT = 10000;

export class RedisApiError extends Error {
    constructor(message, status = 0, errors = {}) {
        super(message);

        this.name = 'RedisApiError';
        this.status = status;
        this.errors = errors;
    }
}

async function request(
    endpoint,
    { method = 'GET', body, signal } = {}
) {
    const controller = new AbortController();

    const abortRequest = () => controller.abort();

    if (signal?.aborted) {
        controller.abort();
    } else {
        signal?.addEventListener(
            'abort',
            abortRequest,
            { once: true }
        );
    }

    const timeout = setTimeout(
        abortRequest,
        REQUEST_TIMEOUT
    );

    try {
        const response = await fetch(
            `${BASE_URL}${endpoint}`,
            {
                method,

                headers: {
                    Accept: 'application/json',
                    ...(body !== undefined
                        ? {
                            'Content-Type': 'application/json',
                        }
                        : {}),
                },

                ...(body !== undefined
                    ? { body: JSON.stringify(body) }
                    : {}),

                signal: controller.signal,
                cache: 'no-store',
            }
        );

        const payload = await response
            .json()
            .catch(() => null);

        if (!response.ok) {
            throw new RedisApiError(
                payload?.message
                    || `Request failed (${response.status}).`,
                response.status,
                payload?.errors || {}
            );
        }

        if (
            !payload
            || payload.success !== true
            || !Object.hasOwn(payload, 'data')
        ) {
            throw new RedisApiError(
                'Invalid API response.',
                response.status
            );
        }

        return payload.data;

    } catch (error) {
        if (signal?.aborted) {
            throw new DOMException(
                'Request cancelled.',
                'AbortError'
            );
        }

        if (error instanceof RedisApiError) {
            throw error;
        }

        if (controller.signal.aborted) {
            throw new RedisApiError(
                'The request timed out. Please try again.'
            );
        }

        throw new RedisApiError(
            'Unable to connect to the EventFlow API.'
        );

    } finally {
        clearTimeout(timeout);

        signal?.removeEventListener(
            'abort',
            abortRequest
        );
    }
}

const redisApi = {

    getStats(options = {}) {
        return request('/stats', options);
    },

    getKeys(
        { cursor = '0', count = 20 } = {},
        options = {}
    ) {
        const params = new URLSearchParams({
            cursor: String(cursor),
            count: String(count),
        });

        return request(
            `/keys?${params.toString()}`,
            options
        );
    },

    getKeyDetails(key, options = {}) {
        return request(
            `/keys/${encodeURIComponent(key)}`,
            options
        );
    },

    executeOperation(
        command,
        key,
        args = [],
        options = {}
    ) {
        return request('/operations', {
            ...options,
            method: 'POST',
            body: {
                command,
                key,
                arguments: args,
            },
        });
    },

    updateTtl(key, seconds, options = {}) {
        return request(
            `/keys/${encodeURIComponent(key)}/ttl`,
            {
                ...options,
                method: 'PATCH',
                body: { seconds },
            }
        );
    },

    deleteKey(key, options = {}) {
        return request(
            `/keys/${encodeURIComponent(key)}`,
            {
                ...options,
                method: 'DELETE',
            }
        );
    },
};

export default redisApi;
