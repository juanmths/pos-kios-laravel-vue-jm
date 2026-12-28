import Dexie from 'dexie';

export const posDb = new Dexie('pos_kios_db');

posDb.version(1).stores({
    products: 'id, category_id, sku, barcode, name',
    categories: 'id, name',
    customers: 'id, code, name',
    pending_transactions: '++id, client_uuid, status, created_at',
});

function clonePlain(value) {
    return JSON.parse(JSON.stringify(value));
}

export async function cacheCatalog({ categories = [], products = [], customers = [] }) {
    await posDb.transaction('rw', posDb.categories, posDb.products, posDb.customers, async () => {
        await posDb.categories.clear();
        await posDb.products.clear();
        await posDb.customers.clear();

        if (categories.length) {
            await posDb.categories.bulkPut(clonePlain(categories));
        }
        if (products.length) {
            await posDb.products.bulkPut(clonePlain(products));
        }
        if (customers.length) {
            await posDb.customers.bulkPut(clonePlain(customers));
        }
    });
}

export async function getCachedCatalog() {
    const [categories, products, customers] = await Promise.all([
        posDb.categories.orderBy('name').toArray(),
        posDb.products.orderBy('name').toArray(),
        posDb.customers.orderBy('name').toArray(),
    ]);

    return { categories, products, customers };
}

export async function upsertCachedProduct(product) {
    if (!product || product.id === undefined || product.id === null) {
        return;
    }

    await posDb.products.put(clonePlain(product));
}

export async function queueOfflineTransaction(payload, receiptSnapshot) {
    const record = {
        client_uuid: payload.client_uuid,
        payload: clonePlain(payload),
        receipt: clonePlain(receiptSnapshot),
        status: 'pending',
        error: '',
        created_at: new Date().toISOString(),
    };

    const id = await posDb.pending_transactions.add(record);
    return { ...record, id };
}

export async function getPendingTransactions() {
    return posDb.pending_transactions.orderBy('id').toArray();
}

export async function removePendingTransactionByUuid(clientUuid) {
    await posDb.pending_transactions.where('client_uuid').equals(clientUuid).delete();
}

export async function removePendingTransactionById(id) {
    await posDb.pending_transactions.delete(id);
}

export async function markPendingTransactionFailed(clientUuid, errorMessage) {
    await posDb.pending_transactions
        .where('client_uuid')
        .equals(clientUuid)
        .modify({
            status: 'failed',
            error: String(errorMessage || 'Gagal menyinkronkan transaksi.'),
        });
}

export async function applyOfflineStockDeduction(deductions = []) {
    await posDb.transaction('rw', posDb.products, async () => {
        for (const item of deductions) {
            const existing = await posDb.products.get(item.product_id);
            if (!existing) {
                continue;
            }

            const nextStock = Math.max(
                0,
                Math.round((Number(existing.stock || 0) - Number(item.base_quantity || 0)) * 1000) / 1000,
            );

            await posDb.products.update(item.product_id, { stock: nextStock });
        }
    });
}
