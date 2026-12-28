import {
    getPendingTransactions,
    markPendingTransactionFailed,
    removePendingTransactionByUuid,
} from '../db/posDb';

let isSyncing = false;

export async function syncPendingTransactions({ includeFailed = false } = {}) {
    if (isSyncing) {
        return { skipped: true, syncedCount: 0, failedCount: 0, synced: [], failed: [] };
    }

    if (typeof navigator !== 'undefined' && !navigator.onLine) {
        return { skipped: true, syncedCount: 0, failedCount: 0, synced: [], failed: [] };
    }

    const allQueued = await getPendingTransactions();
    const candidates = includeFailed
        ? allQueued
        : allQueued.filter((item) => item.status === 'pending');

    if (!candidates.length) {
        return { skipped: false, syncedCount: 0, failedCount: 0, synced: [], failed: [] };
    }

    isSyncing = true;

    try {
        const response = await window.axios.post('/api/sync-transactions', {
            transactions: candidates.map((item) => item.payload),
        });

        const synced = response.data?.synced || [];
        const failed = response.data?.failed || [];

        for (const item of synced) {
            await removePendingTransactionByUuid(item.client_uuid);
        }

        for (const item of failed) {
            await markPendingTransactionFailed(item.client_uuid, item.error);
        }

        return {
            skipped: false,
            syncedCount: synced.length,
            failedCount: failed.length,
            synced,
            failed,
        };
    } finally {
        isSyncing = false;
    }
}
