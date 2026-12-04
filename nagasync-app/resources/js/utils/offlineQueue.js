const STORAGE_KEY = 'nagasync_drrmo_offline_queue_v1';

export function getOfflineQueue() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function enqueueOfflineReport(payload) {
    const queue = getOfflineQueue();
    const item = {
        local_id: `off_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
        queued_at: new Date().toISOString(),
        ...payload,
        synced_from_offline: true,
        reported_at: payload.reported_at || new Date().toISOString(),
    };
    queue.push(item);
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(queue));
    return item;
}

export function removeOfflineReport(localId) {
    const next = getOfflineQueue().filter((item) => item.local_id !== localId);
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    return next;
}

export async function syncOfflineQueue(endpointUrl) {
    const queue = getOfflineQueue();
    if (!queue.length) {
        return { synced: 0, failed: 0, remaining: [] };
    }

    let synced = 0;
    let failed = 0;
    const remaining = [];

    for (const item of queue) {
        try {
            const { local_id, queued_at, ...body } = item;
            await window.axios.post(endpointUrl, body, {
                headers: { Accept: 'application/json' },
            });
            synced += 1;
        } catch {
            failed += 1;
            remaining.push(item);
        }
    }

    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(remaining));
    return { synced, failed, remaining };
}
