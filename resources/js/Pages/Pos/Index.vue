<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    ChevronUp,
    Clock,
    LogOut,
    MessageCircle,
    PackagePlus,
    Pause,
    Printer,
    RefreshCw,
    ScanBarcode,
    Search,
    ShoppingCart,
    Store,
    Trash2,
    Wifi,
    WifiOff,
    X,
} from 'lucide-vue-next';
import { BaseBadge, BaseButton, BaseInput, BaseModal } from '../../Components/UI';
import BarcodeScannerModal from '../../Components/POS/BarcodeScannerModal.vue';
import QuickAddProductModal from '../../Components/POS/QuickAddProductModal.vue';
import ShiftModal from '../../Components/POS/ShiftModal.vue';
import CartPanel from '../../Components/POS/CartPanel.vue';
import PaymentModal from '../../Components/POS/PaymentModal.vue';
import PrinterModal from '../../Components/POS/PrinterModal.vue';
import OfflineQueueModal from '../../Components/POS/OfflineQueueModal.vue';
import {
    applyOfflineStockDeduction,
    cacheCatalog,
    getCachedCatalog,
    getPendingTransactions,
    queueOfflineTransaction,
    removePendingTransactionById,
    upsertCachedProduct,
} from '../../db/posDb';
import { syncPendingTransactions } from '../../utils/posSync';
import {
    getPreferredPaperWidth,
    getPrinterState,
    printReceipt,
    setPreferredPaperWidth,
} from '../../utils/thermalPrinter';
import { buildWhatsAppUrl } from '../../utils/whatsappReceipt';
import { formatRupiah } from '../../utils/rupiah';

const HELD_STORAGE_KEY = 'pos_kios_held_carts';

const props = defineProps({
    categories: {
        type: Array,
        default: () => [],
    },
    products: {
        type: Array,
        default: () => [],
    },
    customers: {
        type: Array,
        default: () => [],
    },
    activeShift: {
        type: Object,
        default: null,
    },
    lastTransaction: {
        type: Object,
        default: null,
    },
    canAccessDashboard: {
        type: Boolean,
        default: false,
    },
    canAddProduct: {
        type: Boolean,
        default: false,
    },
});

const searchInputRef = ref(null);
const searchQuery = ref('');
const selectedCategoryId = ref('all');
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);

const cart = ref([]);
const orderDiscount = ref(0);
const heldCarts = ref([]);

const shiftModalOpen = ref(false);
const scannerModalOpen = ref(false);
const paymentModalOpen = ref(false);
const heldModalOpen = ref(false);
const receiptModalOpen = ref(false);
const mobileCartOpen = ref(false);
const printerModalOpen = ref(false);
const offlineQueueModalOpen = ref(false);
const quickAddModalOpen = ref(false);
const quickAddInitialBarcode = ref('');
const quickAddAutoScan = ref(false);
const quickAddDefaultCart = ref(false);
const unregisteredBarcode = ref('');

const localCategories = ref([...props.categories]);
const localProducts = ref([...props.products]);
const localCustomers = ref([...props.customers]);

const pendingQueue = ref([]);
const isSyncing = ref(false);
const printerState = ref(getPrinterState());
const paperWidth = ref(getPreferredPaperWidth());
const isPrinting = ref(false);
const printError = ref('');
const whatsappPhone = ref('');

const checkoutProcessing = ref(false);
const checkoutError = ref('');
const toastMessage = ref('');
const toastType = ref('info');
const receiptData = ref(null);

let toastTimer = null;
let drawerTouchStartY = 0;

function showToast(message, type = 'info') {
    toastMessage.value = message;
    toastType.value = type;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toastMessage.value = '';
    }, 3200);
}

function focusSearchInput() {
    nextTick(() => {
        if (
            !shiftModalOpen.value
            && !scannerModalOpen.value
            && !paymentModalOpen.value
            && !heldModalOpen.value
            && !receiptModalOpen.value
            && !quickAddModalOpen.value
        ) {
            searchInputRef.value?.focus?.();
        }
    });
}

async function refreshPendingQueue() {
    try {
        pendingQueue.value = await getPendingTransactions();
    } catch {
        pendingQueue.value = [];
    }
}

async function runAutoSync({ includeFailed = false, notifyEmpty = false } = {}) {
    if (!isOnline.value || isSyncing.value) {
        return;
    }

    isSyncing.value = true;
    try {
        const result = await syncPendingTransactions({ includeFailed });
        await refreshPendingQueue();

        if (result.syncedCount > 0) {
            const suffix = result.failedCount > 0 ? ` (${result.failedCount} gagal)` : '';
            showToast(`${result.syncedCount} transaksi offline berhasil disinkronkan${suffix}.`, 'success');
            router.reload({
                only: ['products', 'customers', 'activeShift'],
                preserveScroll: true,
                onSuccess: (page) => {
                    localProducts.value = [...(page.props.products || [])];
                    localCustomers.value = [...(page.props.customers || [])];
                    cacheCatalog({
                        categories: localCategories.value,
                        products: localProducts.value,
                        customers: localCustomers.value,
                    }).catch(() => {});
                },
            });
        } else if (result.failedCount > 0) {
            showToast(`${result.failedCount} transaksi gagal disinkronkan. Periksa antrean.`, 'error');
        } else if (notifyEmpty) {
            showToast('Tidak ada transaksi tertunda.', 'info');
        }
    } catch {
        if (notifyEmpty) {
            showToast('Gagal menghubungi server untuk sinkronisasi.', 'error');
        }
    } finally {
        isSyncing.value = false;
    }
}

async function removeQueuedTransaction(id) {
    await removePendingTransactionById(id);
    await refreshPendingQueue();
}

function handleOnline() {
    isOnline.value = true;
    showToast('Koneksi kembali online. Memeriksa antrean transaksi...', 'info');
    runAutoSync();
}

function handleOffline() {
    isOnline.value = false;
    showToast('Mode offline aktif. Transaksi akan disimpan di perangkat.', 'error');
}

function handleEscape(event) {
    if (event.key === 'Escape' && mobileCartOpen.value) {
        mobileCartOpen.value = false;
    }
}

function loadHeldCarts() {
    try {
        const raw = localStorage.getItem(HELD_STORAGE_KEY);
        heldCarts.value = raw ? JSON.parse(raw) : [];
    } catch {
        heldCarts.value = [];
    }
}

function saveHeldCarts() {
    try {
        localStorage.setItem(HELD_STORAGE_KEY, JSON.stringify(heldCarts.value));
    } catch {
        // Ignore storage quota errors.
    }
}

onMounted(async () => {
    loadHeldCarts();
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    window.addEventListener('keydown', handleEscape);

    if (isOnline.value && props.products.length > 0) {
        localCategories.value = [...props.categories];
        localProducts.value = [...props.products];
        localCustomers.value = [...props.customers];
        cacheCatalog({
            categories: localCategories.value,
            products: localProducts.value,
            customers: localCustomers.value,
        }).catch(() => {});
    } else {
        try {
            const cached = await getCachedCatalog();
            if (cached.products.length > 0) {
                localCategories.value = cached.categories;
                localProducts.value = cached.products;
                localCustomers.value = cached.customers;
            }
        } catch {
            // Keep server props as fallback.
        }
    }

    await refreshPendingQueue();
    if (isOnline.value && pendingQueue.value.some((item) => item.status === 'pending')) {
        runAutoSync();
    }

    focusSearchInput();
});

onBeforeUnmount(() => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    window.removeEventListener('keydown', handleEscape);
    clearTimeout(toastTimer);
});

const productById = computed(() => {
    const map = new Map();
    for (const product of localProducts.value) {
        map.set(product.id, product);
    }
    return map;
});

function getAvailableUnits(product) {
    if (product.units && product.units.length > 0) {
        return product.units;
    }

    return [
        {
            id: null,
            unit_name: product.base_unit,
            conversion_factor: 1,
            barcode: product.barcode,
            cost_price: product.cost_price,
            retail_price: product.retail_price,
            wholesale_price: product.wholesale_price,
            wholesale_min_qty: product.wholesale_min_qty,
            is_base: true,
        },
    ];
}

function computeLinePricing(product, unitName, quantity) {
    const units = getAvailableUnits(product);
    const unit = units.find((u) => u.unit_name === unitName) ?? units[0];
    const qty = Number(quantity || 0);
    const factor = Number(unit?.conversion_factor || 1);
    const isWholesale = unit?.wholesale_price !== null
        && unit?.wholesale_price !== undefined
        && unit?.wholesale_min_qty !== null
        && unit?.wholesale_min_qty !== undefined
        && qty >= Number(unit.wholesale_min_qty);
    const unitPrice = isWholesale ? Number(unit.wholesale_price) : Number(unit.retail_price);

    return {
        unit_name: unit.unit_name,
        conversion_factor: factor,
        unit_price: unitPrice,
        is_wholesale: isWholesale,
        base_quantity: Math.round(qty * factor * 1000) / 1000,
        subtotal: Math.round(qty * unitPrice * 100) / 100,
        available_units: units,
    };
}

function totalReservedBaseQty(productId, excludeIndex = -1) {
    let total = 0;

    cart.value.forEach((item, index) => {
        if (index !== excludeIndex && item.product_id === productId) {
            total += Number(item.base_quantity || 0);
        }
    });

    return total;
}

const enrichedCart = computed(() =>
    cart.value.map((item) => {
        const product = productById.value.get(item.product_id);
        if (!product) {
            return item;
        }

        const pricing = computeLinePricing(product, item.unit_name, item.quantity);
        return {
            ...item,
            product_name: product.name,
            base_unit: product.base_unit,
            ...pricing,
        };
    }),
);

const cartItemCount = computed(() =>
    enrichedCart.value.reduce((sum, item) => sum + Number(item.quantity || 0), 0),
);

const cartSubtotal = computed(() =>
    enrichedCart.value.reduce((sum, item) => sum + Number(item.subtotal || 0), 0),
);

const cartTotal = computed(() => {
    const discount = Math.max(0, Number(orderDiscount.value || 0));
    return Math.max(0, Math.round((cartSubtotal.value - discount) * 100) / 100);
});

const qtyInCartByProduct = computed(() => {
    const counts = new Map();
    for (const item of enrichedCart.value) {
        counts.set(item.product_id, (counts.get(item.product_id) || 0) + Number(item.quantity || 0));
    }
    return counts;
});

const filteredProducts = computed(() => {
    const keyword = searchQuery.value.trim().toLowerCase();

    return localProducts.value.filter((product) => {
        const matchesCategory = selectedCategoryId.value === 'all'
            || String(product.category_id) === String(selectedCategoryId.value);

        if (!matchesCategory) {
            return false;
        }

        if (!keyword) {
            return true;
        }

        const inUnits = (product.units || []).some((unit) =>
            String(unit.barcode || '').toLowerCase().includes(keyword),
        );

        return (
            product.name.toLowerCase().includes(keyword)
            || product.sku.toLowerCase().includes(keyword)
            || String(product.barcode || '').toLowerCase().includes(keyword)
            || inUnits
        );
    });
});

function addProductToCart(product, preferredUnitName = null) {
    const availableUnits = getAvailableUnits(product);
    const defaultUnit = preferredUnitName
        ? availableUnits.find((u) => u.unit_name === preferredUnitName)
        : (availableUnits.find((u) => u.is_base) ?? availableUnits[0]);

    const unitName = defaultUnit ? defaultUnit.unit_name : product.base_unit;
    const existingIndex = cart.value.findIndex(
        (item) => item.product_id === product.id && item.unit_name === unitName,
    );

    const nextQty = existingIndex >= 0 ? Number(cart.value[existingIndex].quantity) + 1 : 1;
    const pricing = computeLinePricing(product, unitName, nextQty);
    const alreadyReserved = totalReservedBaseQty(product.id, existingIndex);

    if (alreadyReserved + pricing.base_quantity > Number(product.stock)) {
        showToast(`Stok ${product.name} tidak mencukupi (sisa ${Number(product.stock)} ${product.base_unit}).`, 'error');
        return;
    }

    if (existingIndex >= 0) {
        cart.value[existingIndex] = {
            ...cart.value[existingIndex],
            quantity: nextQty,
            base_quantity: pricing.base_quantity,
            unit_price: pricing.unit_price,
            is_wholesale: pricing.is_wholesale,
            subtotal: pricing.subtotal,
        };
    } else {
        cart.value.push({
            product_id: product.id,
            product_name: product.name,
            base_unit: product.base_unit,
            unit_name: unitName,
            quantity: 1,
            conversion_factor: pricing.conversion_factor,
            unit_price: pricing.unit_price,
            is_wholesale: pricing.is_wholesale,
            base_quantity: pricing.base_quantity,
            subtotal: pricing.subtotal,
            available_units: pricing.available_units,
        });
    }

    showToast(`${product.name} (${unitName}) ditambahkan.`, 'success');
}

function updateItemQty(index, newQty) {
    if (newQty <= 0) {
        removeItem(index);
        return;
    }

    const item = cart.value[index];
    const product = productById.value.get(item.product_id);
    if (!product) {
        return;
    }

    const pricing = computeLinePricing(product, item.unit_name, newQty);
    const alreadyReserved = totalReservedBaseQty(product.id, index);

    if (alreadyReserved + pricing.base_quantity > Number(product.stock)) {
        showToast(`Stok ${product.name} hanya tersisa ${Number(product.stock)} ${product.base_unit}.`, 'error');
        return;
    }

    cart.value[index] = {
        ...item,
        quantity: newQty,
        ...pricing,
    };
}

function updateItemUnit(index, newUnitName) {
    const item = cart.value[index];
    const product = productById.value.get(item.product_id);
    if (!product) {
        return;
    }

    const pricing = computeLinePricing(product, newUnitName, item.quantity);
    const alreadyReserved = totalReservedBaseQty(product.id, index);

    if (alreadyReserved + pricing.base_quantity > Number(product.stock)) {
        showToast(`Stok ${product.name} tidak cukup untuk ${item.quantity} ${newUnitName}.`, 'error');
        return;
    }

    cart.value[index] = {
        ...item,
        ...pricing,
    };
}

function removeItem(index) {
    cart.value.splice(index, 1);
}

function clearCart() {
    cart.value = [];
    orderDiscount.value = 0;
    mobileCartOpen.value = false;
    focusSearchInput();
}

function holdCurrentCart() {
    if (!cart.value.length) {
        return;
    }

    const timestamp = new Date().toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });

    heldCarts.value.unshift({
        id: Date.now(),
        saved_at: timestamp,
        total: cartTotal.value,
        item_count: cartItemCount.value,
        discount_amount: Number(orderDiscount.value || 0),
        items: enrichedCart.value.map((item) => ({ ...item })),
    });
    saveHeldCarts();
    clearCart();
    showToast('Transaksi ditahan sebagai draft.', 'info');
}

function resumeHeldCart(draftId) {
    const draft = heldCarts.value.find((item) => item.id === draftId);
    if (!draft) {
        return;
    }

    cart.value = draft.items.map((item) => ({ ...item }));
    orderDiscount.value = draft.discount_amount || 0;
    heldCarts.value = heldCarts.value.filter((item) => item.id !== draftId);
    saveHeldCarts();
    heldModalOpen.value = false;
    showToast('Draft transaksi dilanjutkan.', 'success');
}

function deleteHeldCart(draftId) {
    heldCarts.value = heldCarts.value.filter((item) => item.id !== draftId);
    saveHeldCarts();
}

function handleBarcodeMatch(code) {
    const normalized = String(code || '').trim().toLowerCase();
    if (!normalized) {
        return false;
    }

    for (const product of localProducts.value) {
        if (
            String(product.barcode || '').toLowerCase() === normalized
            || product.sku.toLowerCase() === normalized
        ) {
            addProductToCart(product);
            return true;
        }

        const matchedUnit = (product.units || []).find(
            (unit) => String(unit.barcode || '').toLowerCase() === normalized,
        );

        if (matchedUnit) {
            addProductToCart(product, matchedUnit.unit_name);
            return true;
        }
    }

    return false;
}

function openQuickAddModal({ barcode = '', autoScan = false, defaultCart = false } = {}) {
    if (!props.canAddProduct) {
        return;
    }

    quickAddInitialBarcode.value = String(barcode || '').trim();
    quickAddAutoScan.value = autoScan;
    quickAddDefaultCart.value = defaultCart;
    quickAddModalOpen.value = true;
}

function onQuickProductCreated({ product, addToCart }) {
    if (!product) {
        return;
    }

    const nextProducts = localProducts.value.filter((item) => item.id !== product.id);
    nextProducts.push(product);
    nextProducts.sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'id'));
    localProducts.value = nextProducts;

    upsertCachedProduct(product).catch(() => {});

    unregisteredBarcode.value = '';
    searchQuery.value = '';

    if (addToCart && Number(product.stock) > 0) {
        addProductToCart(product);
        showToast(`Produk "${product.name}" disimpan dan masuk keranjang.`, 'success');
    } else {
        showToast(`Produk "${product.name}" berhasil disimpan.`, 'success');
    }

    focusSearchInput();
}

function onUseExistingQuickProduct(product) {
    if (!product) {
        return;
    }

    const existing = localProducts.value.find((item) => item.id === product.id);
    const target = existing || product;

    if (!existing) {
        const nextProducts = [...localProducts.value, product];
        nextProducts.sort((a, b) => String(a.name || '').localeCompare(String(b.name || ''), 'id'));
        localProducts.value = nextProducts;
        upsertCachedProduct(product).catch(() => {});
    }

    unregisteredBarcode.value = '';
    searchQuery.value = '';
    addProductToCart(target);
    focusSearchInput();
}

function onSearchEnter() {
    const matched = handleBarcodeMatch(searchQuery.value);
    if (matched) {
        unregisteredBarcode.value = '';
        searchQuery.value = '';
        focusSearchInput();
    } else if (searchQuery.value.trim() !== '') {
        const trimmed = searchQuery.value.trim();
        if (props.canAddProduct) {
            unregisteredBarcode.value = trimmed;
            showToast(`Barcode atau SKU "${trimmed}" belum terdaftar.`, 'info');
        } else {
            showToast(`Barcode atau SKU "${trimmed}" tidak ditemukan.`, 'error');
        }
    }
}

function onCameraDecoded(code) {
    const trimmed = String(code || '').trim();
    const matched = handleBarcodeMatch(trimmed);
    if (matched) {
        unregisteredBarcode.value = '';
    } else if (props.canAddProduct) {
        searchQuery.value = trimmed;
        unregisteredBarcode.value = trimmed;
        showToast(`Barcode "${trimmed}" belum terdaftar.`, 'info');
    } else {
        searchQuery.value = trimmed;
        showToast(`Barcode "${trimmed}" tidak ditemukan.`, 'error');
    }
    focusSearchInput();
}

function generateClientUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `off-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function formatNowWit() {
    try {
        return new Date().toLocaleString('id-ID', {
            timeZone: 'Asia/Jayapura',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return new Date().toLocaleString('id-ID');
    }
}

function paymentMethodLabel(method) {
    const labels = {
        tunai: 'Tunai',
        qris: 'QRIS',
        transfer: 'Transfer Bank',
        kasbon: 'Kasbon (Utang)',
    };
    return labels[method] || method;
}

async function saveTransactionOffline(paymentPayload) {
    const clientUuid = generateClientUuid();
    const customer = paymentPayload.customer_id
        ? localCustomers.value.find((c) => c.id === paymentPayload.customer_id)
        : null;
    const total = cartTotal.value;
    const paid = Number(paymentPayload.paid_amount || 0);
    const isKasbon = paymentPayload.payment_method === 'kasbon';
    const changeAmount = Math.max(0, Math.round((paid - total) * 100) / 100);
    const debtAmount = isKasbon ? Math.max(0, Math.round((total - paid) * 100) / 100) : 0;

    const apiPayload = {
        client_uuid: clientUuid,
        payment_method: paymentPayload.payment_method,
        customer_id: paymentPayload.customer_id,
        discount_amount: Math.max(0, Number(orderDiscount.value || 0)),
        paid_amount: paid,
        notes: paymentPayload.notes,
        transacted_at: new Date().toISOString(),
        items: enrichedCart.value.map((item) => ({
            product_id: item.product_id,
            unit: item.unit_name,
            quantity: Number(item.quantity),
            discount_amount: 0,
        })),
    };

    const receiptSnapshot = {
        invoice_number: `OFF-${clientUuid.slice(0, 8).toUpperCase()}`,
        transacted_at: formatNowWit(),
        payment_method: paymentMethodLabel(paymentPayload.payment_method),
        customer_name: customer?.name || 'Umum',
        customer_phone: customer?.phone && customer.phone !== '-' ? customer.phone : '',
        subtotal: cartSubtotal.value,
        item_discount_total: 0,
        discount_amount: Math.max(0, Number(orderDiscount.value || 0)),
        total_amount: total,
        paid_amount: paid,
        change_amount: changeAmount,
        debt_amount: debtAmount,
        offline: true,
        items: enrichedCart.value.map((item) => ({
            product_name: item.product_name,
            unit_name: item.unit_name,
            quantity: Number(item.quantity),
            unit_price: Number(item.unit_price),
            is_wholesale: Boolean(item.is_wholesale),
            subtotal: Number(item.subtotal),
        })),
    };

    await queueOfflineTransaction(apiPayload, receiptSnapshot);

    const deductions = enrichedCart.value.map((item) => ({
        product_id: item.product_id,
        base_quantity: Number(item.base_quantity),
    }));

    await applyOfflineStockDeduction(deductions);
    localProducts.value = localProducts.value.map((product) => {
        const hit = deductions.find((d) => d.product_id === product.id);
        if (!hit) {
            return product;
        }
        return {
            ...product,
            stock: Math.max(0, Math.round((Number(product.stock) - hit.base_quantity) * 1000) / 1000),
        };
    });

    await refreshPendingQueue();
    paymentModalOpen.value = false;
    cart.value = [];
    orderDiscount.value = 0;
    receiptData.value = receiptSnapshot;
    whatsappPhone.value = receiptSnapshot.customer_phone;
    printError.value = '';
    receiptModalOpen.value = true;
    showToast('Transaksi disimpan offline. Akan disinkronkan saat koneksi kembali.', 'info');
}

function openPaymentFlow() {
    if (!cart.value.length) {
        return;
    }

    if (isOnline.value && !props.activeShift) {
        shiftModalOpen.value = true;
        showToast('Buka shift kasir terlebih dahulu sebelum menerima pembayaran.', 'error');
        return;
    }

    checkoutError.value = '';
    mobileCartOpen.value = false;
    paymentModalOpen.value = true;
}

async function submitCheckout(paymentPayload) {
    if (!isOnline.value) {
        await saveTransactionOffline(paymentPayload);
        return;
    }

    checkoutProcessing.value = true;
    checkoutError.value = '';

    const matchedCustomer = paymentPayload.customer_id
        ? localCustomers.value.find((c) => c.id === paymentPayload.customer_id)
        : null;

    router.post(
        '/pos/checkout',
        {
            payment_method: paymentPayload.payment_method,
            customer_id: paymentPayload.customer_id,
            discount_amount: Math.max(0, Number(orderDiscount.value || 0)),
            paid_amount: paymentPayload.paid_amount,
            notes: paymentPayload.notes,
            items: enrichedCart.value.map((item) => ({
                product_id: item.product_id,
                unit: item.unit_name,
                quantity: Number(item.quantity),
                discount_amount: 0,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: (page) => {
                paymentModalOpen.value = false;
                cart.value = [];
                orderDiscount.value = 0;
                localProducts.value = [...(page.props.products || localProducts.value)];
                localCustomers.value = [...(page.props.customers || localCustomers.value)];
                cacheCatalog({
                    categories: localCategories.value,
                    products: localProducts.value,
                    customers: localCustomers.value,
                }).catch(() => {});
                receiptData.value = page.props.lastTransaction ?? null;
                whatsappPhone.value = matchedCustomer?.phone && matchedCustomer.phone !== '-' ? matchedCustomer.phone : '';
                printError.value = '';
                if (receiptData.value) {
                    receiptModalOpen.value = true;
                }
            },
            onError: (errors) => {
                checkoutError.value = errors.checkout || errors.customer_id || errors.paid_amount || 'Gagal memproses transaksi.';
            },
            onCancel: async () => {
                if (!navigator.onLine) {
                    isOnline.value = false;
                    await saveTransactionOffline(paymentPayload);
                }
            },
            onFinish: () => {
                checkoutProcessing.value = false;
            },
        },
    );
}

function selectReceiptPaperWidth(width) {
    paperWidth.value = setPreferredPaperWidth(width);
}

async function handlePrintBluetooth() {
    if (!receiptData.value) {
        return;
    }

    isPrinting.value = true;
    printError.value = '';

    try {
        await printReceipt(receiptData.value, {
            storeName: 'POS Kios',
            paperWidth: paperWidth.value,
        });
        printerState.value = getPrinterState();
        showToast('Struk berhasil dikirim ke printer Bluetooth.', 'success');
    } catch (error) {
        printError.value = error?.message || 'Gagal mencetak struk ke printer Bluetooth.';
    } finally {
        isPrinting.value = false;
    }
}

function handleSendWhatsApp() {
    if (!receiptData.value) {
        return;
    }

    const url = buildWhatsAppUrl(receiptData.value, {
        storeName: 'POS Kios',
        phone: whatsappPhone.value,
    });
    window.open(url, '_blank', 'noopener,noreferrer');
}

function finishReceipt() {
    receiptModalOpen.value = false;
    receiptData.value = null;
    printError.value = '';
    whatsappPhone.value = '';
    focusSearchInput();
}

function onDrawerTouchStart(event) {
    drawerTouchStartY = event.touches?.[0]?.clientY ?? 0;
}

function onDrawerTouchEnd(event) {
    const endY = event.changedTouches?.[0]?.clientY ?? 0;
    if (endY - drawerTouchStartY > 70) {
        mobileCartOpen.value = false;
    }
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <Head title="Kasir (POS)" />

    <div class="flex h-[100dvh] flex-col overflow-hidden bg-[#F8FAFC] text-[#0F172A]">
        <!-- Header Minimalis -->
        <header class="z-20 shrink-0 border-b border-[#E2E8F0] bg-white">
            <!-- Baris 1: Identitas, Shift, Koneksi, Draft, Logout -->
            <div class="flex h-12 items-center justify-between gap-2 border-b border-slate-100 px-3 sm:px-4">
                <div class="flex min-w-0 items-center gap-2">
                    <Link
                        v-if="canAccessDashboard"
                        href="/dashboard"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50"
                        aria-label="Kembali ke dashboard owner"
                        title="Dashboard Owner"
                    >
                        <ArrowLeft class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </Link>

                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                        <Store class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </span>
                    <span class="hidden truncate text-[14px] font-semibold text-[#0F172A] sm:inline">
                        POS Kios
                    </span>
                </div>

                <div class="flex items-center gap-1.5 sm:gap-2">
                    <!-- Indikator Online / Offline -->
                    <BaseBadge :variant="isOnline ? 'success' : 'danger'" dot>
                        <Wifi v-if="isOnline" class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                        <WifiOff v-else class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                        <span class="hidden sm:inline">{{ isOnline ? 'Online' : 'Offline' }}</span>
                    </BaseBadge>

                    <!-- Status Shift -->
                    <button
                        type="button"
                        :class="[
                            'inline-flex h-9 items-center gap-1.5 rounded-lg border px-2.5 text-[12px] font-medium whitespace-nowrap',
                            activeShift
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
                                : 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100',
                        ]"
                        @click="shiftModalOpen = true"
                    >
                        <Clock class="h-3.5 w-3.5 shrink-0" :stroke-width="1.5" aria-hidden="true" />
                        <span>{{ activeShift ? 'Shift Aktif' : 'Buka Shift' }}</span>
                    </button>

                    <!-- Antrean Sync Offline -->
                    <button
                        v-if="pendingQueue.length > 0 || isSyncing"
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 text-[12px] font-medium text-amber-800 hover:bg-amber-100"
                        aria-label="Antrean sinkronisasi offline"
                        @click="offlineQueueModalOpen = true"
                    >
                        <RefreshCw
                            :class="['h-3.5 w-3.5 shrink-0', isSyncing ? 'animate-spin' : '']"
                            :stroke-width="1.5"
                            aria-hidden="true"
                        />
                        <span class="pos-num">{{ pendingQueue.length }}</span>
                    </button>

                    <!-- Pengaturan Printer Bluetooth -->
                    <button
                        type="button"
                        :class="[
                            'relative inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border bg-white',
                            printerState.connected
                                ? 'border-emerald-200 text-[#059669] hover:bg-emerald-50'
                                : 'border-[#E2E8F0] text-[#64748B] hover:bg-slate-50 hover:text-[#0F172A]',
                        ]"
                        aria-label="Pengaturan printer thermal Bluetooth"
                        title="Printer Bluetooth"
                        @click="printerModalOpen = true"
                    >
                        <Printer class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>

                    <!-- Transaksi Ditahan -->
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#E2E8F0] bg-white px-2.5 text-[12px] font-medium text-[#0F172A] hover:bg-slate-50"
                        aria-label="Lihat transaksi ditahan"
                        @click="heldModalOpen = true"
                    >
                        <Pause class="h-3.5 w-3.5 shrink-0 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                        <span class="pos-num">{{ heldCarts.length }}</span>
                    </button>

                    <!-- Keluar -->
                    <button
                        type="button"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#64748B] hover:bg-slate-50 hover:text-[#DC2626]"
                        aria-label="Keluar dari akun"
                        title="Keluar"
                        @click="logout"
                    >
                        <LogOut class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>
            </div>

            <!-- Baris 2: Pencarian Cepat + Barcode + Kamera -->
            <div class="flex items-center gap-2 px-3 py-2 sm:px-4">
                <div class="relative flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[#64748B]"
                        :stroke-width="1.5"
                        aria-hidden="true"
                    />
                    <input
                        ref="searchInputRef"
                        v-model="searchQuery"
                        type="search"
                        autocomplete="off"
                        placeholder="Cari nama produk atau scan barcode..."
                        aria-label="Cari produk atau scan barcode"
                        class="h-12 w-full rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] pr-10 pl-9 text-[14px] text-[#0F172A] placeholder:text-[#64748B] focus:border-[#2563EB] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        @keydown.enter.prevent="onSearchEnter"
                    >
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="absolute top-1/2 right-2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-md text-[#64748B] hover:bg-slate-200"
                        aria-label="Hapus pencarian"
                        @click="searchQuery = ''; focusSearchInput()"
                    >
                        <X class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>

                <BaseButton
                    variant="outline"
                    class="min-h-[48px] shrink-0 px-3 sm:px-4"
                    aria-label="Scan barcode dengan kamera HP"
                    @click="scannerModalOpen = true"
                >
                    <ScanBarcode class="h-5 w-5 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">Scan Barcode</span>
                </BaseButton>

                <BaseButton
                    v-if="canAddProduct"
                    variant="primary"
                    class="min-h-[48px] shrink-0 px-3 sm:px-4"
                    aria-label="Tambah produk baru"
                    title="Tambah Produk Baru"
                    @click="openQuickAddModal({ autoScan: false, defaultCart: false })"
                >
                    <PackagePlus class="h-5 w-5" :stroke-width="1.5" aria-hidden="true" />
                    <span class="hidden sm:inline">Tambah Produk</span>
                </BaseButton>
            </div>

            <!-- Baris Pemberitahuan Barcode Belum Terdaftar -->
            <div
                v-if="canAddProduct && unregisteredBarcode"
                role="status"
                class="flex flex-wrap items-center justify-between gap-2 border-t border-blue-200 bg-blue-50 px-3 py-2 text-[12px] text-blue-900 sm:px-4"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <AlertCircle class="h-4 w-4 shrink-0 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                    <span class="truncate">
                        Barcode <span class="pos-num font-semibold">{{ unregisteredBarcode }}</span> belum terdaftar.
                    </span>
                </div>
                <div class="flex shrink-0 items-center gap-1.5">
                    <BaseButton
                        variant="primary"
                        size="sm"
                        @click="openQuickAddModal({ barcode: unregisteredBarcode, defaultCart: true })"
                    >
                        Tambah Produk Ini
                    </BaseButton>
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-blue-700 hover:bg-blue-100"
                        aria-label="Tutup pemberitahuan barcode"
                        @click="unregisteredBarcode = ''"
                    >
                        <X class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </header>

        <!-- Toast Singkat -->
        <div
            v-if="toastMessage"
            role="status"
            :class="[
                'fixed top-28 right-4 left-4 z-40 mx-auto flex max-w-md items-center gap-2 rounded-lg border px-3.5 py-2.5 text-[13px] font-medium lg:right-auto lg:left-4',
                toastType === 'error'
                    ? 'border-red-200 bg-red-50 text-red-800'
                    : toastType === 'success'
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                        : 'border-[#E2E8F0] bg-white text-[#0F172A]',
            ]"
        >
            <AlertCircle v-if="toastType === 'error'" class="h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
            <CheckCircle2 v-else class="h-4 w-4 shrink-0 text-[#059669]" :stroke-width="1.5" aria-hidden="true" />
            <span class="truncate">{{ toastMessage }}</span>
        </div>

        <!-- Konten Utama: Grid Produk + Panel Keranjang -->
        <div class="flex min-h-0 flex-1 overflow-hidden">
            <!-- Area Produk -->
            <section class="flex min-w-0 flex-1 flex-col overflow-hidden">
                <!-- Tab Kategori Horizontal Scrollable -->
                <div
                    class="flex shrink-0 gap-2 overflow-x-auto border-b border-[#E2E8F0] bg-white px-3 py-2 sm:px-4"
                    role="tablist"
                    aria-label="Filter kategori produk"
                >
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="selectedCategoryId === 'all'"
                        :class="[
                            'min-h-[44px] shrink-0 rounded-lg border px-3.5 text-[13px] font-medium whitespace-nowrap transition-colors duration-150',
                            selectedCategoryId === 'all'
                                ? 'border-[#2563EB] bg-[#2563EB] text-white'
                                : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                        ]"
                        @click="selectedCategoryId = 'all'"
                    >
                        Semua
                    </button>

                    <button
                        v-for="category in localCategories"
                        :key="category.id"
                        type="button"
                        role="tab"
                        :aria-selected="String(selectedCategoryId) === String(category.id)"
                        :class="[
                            'min-h-[44px] shrink-0 rounded-lg border px-3.5 text-[13px] font-medium whitespace-nowrap transition-colors duration-150',
                            String(selectedCategoryId) === String(category.id)
                                ? 'border-[#2563EB] bg-[#2563EB] text-white'
                                : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                        ]"
                        @click="selectedCategoryId = String(category.id)"
                    >
                        {{ category.name }}
                    </button>
                </div>

                <!-- Grid Produk Sentuh Besar -->
                <div class="min-h-0 flex-1 overflow-y-auto px-3 pt-3 pb-24 sm:px-4 lg:pb-4">
                    <div
                        v-if="!filteredProducts.length"
                        class="flex h-48 flex-col items-center justify-center rounded-lg border border-dashed border-[#E2E8F0] bg-white px-4 text-center"
                    >
                        <p class="text-[14px] font-medium text-[#0F172A]">Produk tidak ditemukan</p>
                        <p class="mt-1 text-[12px] text-[#64748B]">Coba ubah kategori atau kata kunci pencarian.</p>
                    </div>

                    <div
                        v-else
                        class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-4"
                    >
                        <button
                            v-for="product in filteredProducts"
                            :key="product.id"
                            type="button"
                            :disabled="Number(product.stock) <= 0"
                            :class="[
                                'relative flex min-h-[112px] flex-col justify-between rounded-lg border p-3 text-left transition-[background-color,border-color,transform] duration-100 active:scale-[0.98]',
                                Number(product.stock) <= 0
                                    ? 'cursor-not-allowed border-[#E2E8F0] bg-slate-100 opacity-60'
                                    : qtyInCartByProduct.get(product.id)
                                        ? 'border-[#2563EB] bg-blue-50/40'
                                        : 'border-[#E2E8F0] bg-white hover:border-slate-300',
                            ]"
                            @click="addProductToCart(product)"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <p class="line-clamp-2 text-[14px] font-semibold leading-snug text-[#0F172A]">
                                        {{ product.name }}
                                    </p>
                                    <BaseBadge
                                        v-if="qtyInCartByProduct.get(product.id)"
                                        variant="info"
                                        numeric
                                    >
                                        {{ qtyInCartByProduct.get(product.id) }}
                                    </BaseBadge>
                                </div>
                                <p class="mt-1 text-[11px] text-[#64748B]">
                                    {{ product.sku }}
                                    <span v-if="product.units?.length > 1">
                                        · {{ product.units.length }} satuan
                                    </span>
                                </p>
                            </div>

                            <div class="mt-3 flex items-end justify-between gap-2 border-t border-slate-100 pt-2">
                                <div>
                                    <p class="pos-num text-[15px] font-bold leading-tight text-[#0F172A]">
                                        {{ formatRupiah(product.retail_price) }}
                                    </p>
                                    <p
                                        v-if="product.wholesale_price !== null"
                                        class="pos-num text-[11px] text-blue-700"
                                    >
                                        Grosir {{ formatRupiah(product.wholesale_price) }}
                                    </p>
                                </div>

                                <span
                                    :class="[
                                        'pos-num shrink-0 text-[11px] font-semibold',
                                        Number(product.stock) <= 0
                                            ? 'text-[#DC2626]'
                                            : Number(product.stock) <= Number(product.min_stock)
                                                ? 'text-[#D97706]'
                                                : 'text-[#64748B]',
                                    ]"
                                >
                                    {{ Number(product.stock) }} {{ product.base_unit }}
                                </span>
                            </div>
                        </button>
                    </div>
                </div>
            </section>

            <!-- Panel Keranjang Desktop & Tablet Lebar (~360px) -->
            <aside
                aria-label="Keranjang belanja"
                class="hidden w-[360px] shrink-0 flex-col border-l border-[#E2E8F0] bg-white lg:flex xl:w-[380px]"
            >
                <div class="flex h-12 shrink-0 items-center justify-between border-b border-[#E2E8F0] px-3">
                    <div class="flex items-center gap-2">
                        <ShoppingCart class="h-4 w-4 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                        <h2 class="text-[14px] font-semibold text-[#0F172A]">Keranjang</h2>
                    </div>
                    <span class="pos-num text-[12px] font-medium text-[#64748B]">
                        {{ cartItemCount }} item
                    </span>
                </div>

                <CartPanel
                    v-model:discount-amount="orderDiscount"
                    :items="enrichedCart"
                    :subtotal="cartSubtotal"
                    :total="cartTotal"
                    :shift-open="Boolean(activeShift)"
                    @update-qty="updateItemQty"
                    @update-unit="updateItemUnit"
                    @remove-item="removeItem"
                    @hold="holdCurrentCart"
                    @clear="clearCart"
                    @pay="openPaymentFlow"
                />
            </aside>
        </div>

        <!-- Sticky Bottom Bar (HP Android < lg) -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 flex items-center justify-between gap-3 border-t border-[#E2E8F0] bg-white px-3 py-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] lg:hidden"
        >
            <button
                type="button"
                class="flex min-h-[48px] min-w-0 flex-1 items-center gap-2.5 rounded-lg px-1 text-left"
                @click="mobileCartOpen = true"
            >
                <span class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                    <ShoppingCart class="h-5 w-5" :stroke-width="1.5" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="pos-num flex items-center gap-1 text-[11px] text-[#64748B]">
                        <span>{{ cartItemCount }} item</span>
                        <ChevronUp class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </p>
                    <p class="pos-num truncate text-[17px] font-bold leading-tight text-[#0F172A]">
                        {{ formatRupiah(cartTotal) }}
                    </p>
                </div>
            </button>

            <BaseButton
                variant="primary"
                class="min-h-[48px] shrink-0 px-5 text-[14px] font-semibold"
                :disabled="!cart.length"
                @click="openPaymentFlow"
            >
                Bayar
            </BaseButton>
        </div>

        <!-- Mobile Bottom Drawer Keranjang -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition-opacity duration-150"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition-opacity duration-120"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="mobileCartOpen" class="fixed inset-0 z-50 lg:hidden">
                    <div
                        class="fixed inset-0 bg-slate-900/40"
                        aria-hidden="true"
                        @click="mobileCartOpen = false"
                    />

                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-label="Keranjang belanja"
                        class="fixed inset-x-0 bottom-0 z-10 flex h-[85dvh] flex-col overflow-hidden rounded-t-xl border-t border-[#E2E8F0] bg-white"
                    >
                        <div
                            class="flex shrink-0 flex-col items-center border-b border-[#E2E8F0] px-4 pt-2 pb-2.5"
                            @touchstart.passive="onDrawerTouchStart"
                            @touchend.passive="onDrawerTouchEnd"
                        >
                            <span class="mb-2 h-1 w-10 rounded-full bg-slate-300" aria-hidden="true" />
                            <div class="flex w-full items-center justify-between">
                                <h2 class="text-[15px] font-semibold text-[#0F172A]">
                                    Keranjang ({{ cartItemCount }} item)
                                </h2>
                                <button
                                    type="button"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-[#64748B] hover:bg-slate-100"
                                    aria-label="Tutup keranjang"
                                    @click="mobileCartOpen = false"
                                >
                                    <X class="h-5 w-5" :stroke-width="1.5" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <CartPanel
                            v-model:discount-amount="orderDiscount"
                            :items="enrichedCart"
                            :subtotal="cartSubtotal"
                            :total="cartTotal"
                            :shift-open="Boolean(activeShift)"
                            @update-qty="updateItemQty"
                            @update-unit="updateItemUnit"
                            @remove-item="removeItem"
                            @hold="holdCurrentCart"
                            @clear="clearCart"
                            @pay="openPaymentFlow"
                        />
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- Modal Daftar Transaksi Ditahan (Hold/Draft) -->
        <BaseModal
            v-model:open="heldModalOpen"
            title="Transaksi Ditahan (Draft)"
            description="Lanjutkan transaksi yang disimpan sementara atau hapus draft."
            size="md"
        >
            <div
                v-if="!heldCarts.length"
                class="rounded-lg border border-dashed border-[#E2E8F0] bg-[#F8FAFC] px-4 py-8 text-center text-[13px] text-[#64748B]"
            >
                Tidak ada transaksi yang sedang ditahan.
            </div>

            <ul v-else class="space-y-2.5">
                <li
                    v-for="draft in heldCarts"
                    :key="draft.id"
                    class="flex items-center justify-between gap-3 rounded-lg border border-[#E2E8F0] bg-white px-3.5 py-3"
                >
                    <div class="min-w-0">
                        <p class="pos-num text-[14px] font-semibold text-[#0F172A]">
                            {{ formatRupiah(draft.total) }}
                        </p>
                        <p class="pos-num text-[12px] text-[#64748B]">
                            {{ draft.item_count }} item · Ditahan pukul {{ draft.saved_at }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <BaseButton variant="primary" size="sm" @click="resumeHeldCart(draft.id)">
                            Lanjutkan
                        </BaseButton>
                        <button
                            type="button"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] text-[#DC2626] hover:bg-red-50"
                            aria-label="Hapus draft"
                            @click="deleteHeldCart(draft.id)"
                        >
                            <Trash2 class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                        </button>
                    </div>
                </li>
            </ul>

            <template #footer>
                <BaseButton variant="outline" @click="heldModalOpen = false">Tutup</BaseButton>
            </template>
        </BaseModal>

        <!-- Modal Struk Ringkas -->
        <BaseModal
            v-model:open="receiptModalOpen"
            :title="receiptData?.offline ? 'Transaksi Tersimpan Offline' : 'Transaksi Berhasil'"
            size="sm"
            :closeable="false"
        >
            <div v-if="receiptData" class="space-y-3 text-[13px]">
                <div
                    :class="[
                        'rounded-lg border px-3.5 py-3 text-center',
                        receiptData.offline
                            ? 'border-amber-200 bg-amber-50'
                            : 'border-emerald-200 bg-emerald-50',
                    ]"
                >
                    <p
                        :class="[
                            'pos-num text-[12px] font-medium',
                            receiptData.offline ? 'text-amber-700' : 'text-emerald-700',
                        ]"
                    >
                        {{ receiptData.invoice_number }}
                    </p>
                    <p
                        :class="[
                            'pos-num mt-0.5 text-[24px] font-bold',
                            receiptData.offline ? 'text-amber-800' : 'text-emerald-800',
                        ]"
                    >
                        {{ formatRupiah(receiptData.total_amount) }}
                    </p>
                    <p
                        :class="[
                            'mt-0.5 text-[12px]',
                            receiptData.offline ? 'text-amber-700' : 'text-emerald-700',
                        ]"
                    >
                        {{ receiptData.payment_method }} · {{ receiptData.customer_name }}
                    </p>
                </div>

                <div class="space-y-1.5 border-t border-b border-[#E2E8F0] py-2.5">
                    <div class="flex justify-between">
                        <span class="text-[#64748B]">Bayar</span>
                        <span class="pos-num font-medium">{{ formatRupiah(receiptData.paid_amount) }}</span>
                    </div>
                    <div v-if="receiptData.change_amount > 0" class="flex justify-between">
                        <span class="text-[#64748B]">Kembalian</span>
                        <span class="pos-num font-semibold text-emerald-700">{{ formatRupiah(receiptData.change_amount) }}</span>
                    </div>
                    <div v-if="receiptData.debt_amount > 0" class="flex justify-between">
                        <span class="text-[#64748B]">Masuk Kasbon</span>
                        <span class="pos-num font-semibold text-[#DC2626]">{{ formatRupiah(receiptData.debt_amount) }}</span>
                    </div>
                </div>

                <!-- Pilihan Ukuran Kertas & Cetak Bluetooth -->
                <div class="space-y-2">
                    <div class="grid grid-cols-2 gap-1.5">
                        <button
                            type="button"
                            :class="[
                                'min-h-[36px] rounded-lg border text-[12px] font-medium',
                                paperWidth === 58
                                    ? 'border-[#2563EB] bg-blue-50 text-blue-800'
                                    : 'border-[#E2E8F0] bg-white text-[#64748B]',
                            ]"
                            @click="selectReceiptPaperWidth(58)"
                        >
                            Kertas 58mm
                        </button>
                        <button
                            type="button"
                            :class="[
                                'min-h-[36px] rounded-lg border text-[12px] font-medium',
                                paperWidth === 80
                                    ? 'border-[#2563EB] bg-blue-50 text-blue-800'
                                    : 'border-[#E2E8F0] bg-white text-[#64748B]',
                            ]"
                            @click="selectReceiptPaperWidth(80)"
                        >
                            Kertas 80mm
                        </button>
                    </div>

                    <BaseButton
                        variant="outline"
                        block
                        class="min-h-[48px]"
                        :loading="isPrinting"
                        @click="handlePrintBluetooth"
                    >
                        <Printer class="h-4 w-4 text-[#0F172A]" :stroke-width="1.5" aria-hidden="true" />
                        <span>Cetak Struk Bluetooth</span>
                    </BaseButton>

                    <p
                        v-if="printError"
                        role="alert"
                        class="rounded-md border border-red-200 bg-red-50 px-2.5 py-1.5 text-[12px] text-red-700"
                    >
                        {{ printError }}
                    </p>
                </div>

                <!-- Kirim Struk WhatsApp -->
                <div class="space-y-2 border-t border-[#E2E8F0] pt-3">
                    <BaseInput
                        v-model="whatsappPhone"
                        label="No. WhatsApp (Opsional)"
                        type="tel"
                        placeholder="0812xxxxxxxx"
                    />
                    <BaseButton
                        variant="outline"
                        block
                        class="min-h-[48px]"
                        @click="handleSendWhatsApp"
                    >
                        <MessageCircle class="h-4 w-4 text-[#059669]" :stroke-width="1.5" aria-hidden="true" />
                        <span>Kirim Struk ke WhatsApp</span>
                    </BaseButton>
                </div>
            </div>

            <template #footer>
                <BaseButton variant="primary" block class="min-h-[48px]" @click="finishReceipt">
                    Transaksi Baru
                </BaseButton>
            </template>
        </BaseModal>

        <!-- Modals Pendukung -->
        <BarcodeScannerModal v-model:open="scannerModalOpen" @decoded="onCameraDecoded" />
        <QuickAddProductModal
            v-if="canAddProduct"
            v-model:open="quickAddModalOpen"
            :categories="localCategories"
            :initial-barcode="quickAddInitialBarcode"
            :is-online="isOnline"
            :show-add-to-cart-option="true"
            :default-add-to-cart="quickAddDefaultCart"
            :auto-open-scanner="quickAddAutoScan"
            @created="onQuickProductCreated"
            @use-existing="onUseExistingQuickProduct"
        />
        <ShiftModal v-model:open="shiftModalOpen" :active-shift="activeShift" />
        <PrinterModal v-model:open="printerModalOpen" @status-change="(s) => { printerState = s; paperWidth = s.paperWidth; }" />
        <OfflineQueueModal
            v-model:open="offlineQueueModalOpen"
            :items="pendingQueue"
            :syncing="isSyncing"
            :is-online="isOnline"
            @sync="runAutoSync({ includeFailed: true, notifyEmpty: true })"
            @remove="removeQueuedTransaction"
        />
        <PaymentModal
            v-model:open="paymentModalOpen"
            :total="cartTotal"
            :customers="localCustomers"
            :processing="checkoutProcessing"
            :error-message="checkoutError"
            @submit="submitCheckout"
        />
    </div>
</template>
