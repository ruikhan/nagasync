/**
 * Client-side request load balancer & resilience layer for Axios:
 *  - Coalesces concurrent identical GET requests into one network call.
 *  - Supports optional multi-upstream round-robin routing (VITE_API_UPSTREAMS)
 *    with automatic health tracking and failover.
 *  - Retries transient 502/503/504/network failures on idempotent requests with jitter.
 */

const RETRY_STATUSES = new Set([502, 503, 504]);
const MAX_RETRIES = 2;
const COOLDOWN_MS = 15000;

export function parseUpstreams(raw = import.meta.env?.VITE_API_UPSTREAMS) {
    if (!raw || typeof raw !== 'string') return [];
    return raw
        .split(',')
        .map((u) => u.trim().replace(/\/+$/, ''))
        .filter(Boolean);
}

export class UpstreamPool {
    constructor(urls = []) {
        this.nodes = urls.map((url) => ({
            url,
            failures: 0,
            unhealthyUntil: 0,
        }));
        this.cursor = 0;
    }

    hasMultiple() {
        return this.nodes.length > 1;
    }

    next() {
        if (!this.nodes.length) return null;
        const now = Date.now();
        for (let i = 0; i < this.nodes.length; i++) {
            const idx = (this.cursor + i) % this.nodes.length;
            const node = this.nodes[idx];
            if (node.unhealthyUntil <= now) {
                this.cursor = (idx + 1) % this.nodes.length;
                return node;
            }
        }
        // All nodes are cooling down; fall back to round-robin
        const fallback = this.nodes[this.cursor % this.nodes.length];
        this.cursor = (this.cursor + 1) % this.nodes.length;
        return fallback;
    }

    markSuccess(url) {
        const node = this.nodes.find((n) => n.url === url);
        if (node) {
            node.failures = 0;
            node.unhealthyUntil = 0;
        }
    }

    markFailure(url) {
        const node = this.nodes.find((n) => n.url === url);
        if (!node) return;
        node.failures += 1;
        if (node.failures >= 2) {
            node.unhealthyUntil = Date.now() + COOLDOWN_MS;
        }
    }
}

export function configureAxiosLoadBalancer(axiosInstance, upstreams = parseUpstreams()) {
    if (!axiosInstance || axiosInstance.__nsLoadBalanced) return axiosInstance;
    axiosInstance.__nsLoadBalanced = true;

    const pool = new UpstreamPool(upstreams);
    const inFlightGets = new Map();

    // Request interceptor: route relative /api calls across configured upstream pool
    if (pool.nodes.length) {
        axiosInstance.interceptors.request.use((config) => {
            const url = config.url || '';
            if (url.startsWith('/api') && !config.baseURL) {
                const node = pool.next();
                if (node) {
                    config.baseURL = node.url;
                    config.__nsUpstream = node.url;
                }
            }
            return config;
        });
    }

    // Response interceptor: update node health and retry transient gateway errors for idempotent calls
    axiosInstance.interceptors.response.use(
        (response) => {
            if (response?.config?.__nsUpstream) {
                pool.markSuccess(response.config.__nsUpstream);
            }
            return response;
        },
        async (error) => {
            const config = error?.config;
            if (!config) return Promise.reject(error);

            if (config.__nsUpstream) {
                pool.markFailure(config.__nsUpstream);
            }

            const method = String(config.method || 'get').toLowerCase();
            const status = error?.response?.status;
            const transient = !error.response || RETRY_STATUSES.has(status);
            const retryCount = config.__nsRetryCount || 0;

            if ((method === 'get' || method === 'head') && transient && retryCount < MAX_RETRIES) {
                config.__nsRetryCount = retryCount + 1;
                if (pool.hasMultiple()) {
                    const nextNode = pool.next();
                    if (nextNode) {
                        config.baseURL = nextNode.url;
                        config.__nsUpstream = nextNode.url;
                    }
                }
                const backoff = 120 * (2 ** retryCount) + Math.floor(Math.random() * 60);
                await new Promise((r) => setTimeout(r, backoff));
                return axiosInstance.request(config);
            }

            return Promise.reject(error);
        },
    );

    // Coalesce identical concurrent GET requests to cut redundant server load
    const rawGet = axiosInstance.get.bind(axiosInstance);
    axiosInstance.get = (url, config = {}) => {
        if (config.skipCoalesce) {
            return rawGet(url, config);
        }
        const key = `${url}|${JSON.stringify(config.params || {})}`;
        if (inFlightGets.has(key)) {
            return inFlightGets.get(key);
        }
        const pending = rawGet(url, config).finally(() => {
            inFlightGets.delete(key);
        });
        inFlightGets.set(key, pending);
        return pending;
    };

    return axiosInstance;
}
