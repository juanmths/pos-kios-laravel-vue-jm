import { buildEscPosReceipt, buildEscPosTestPage } from './escpos';

const PAPER_WIDTH_KEY = 'pos_kios_paper_width';
const CHUNK_SIZE = 100;
const CHUNK_DELAY_MS = 25;

const PRINTER_SERVICE_UUIDS = [
    '000018f0-0000-1000-8000-00805f9b34fb',
    '49535343-fe7d-4ae5-8fa9-9fafd205e455',
    'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
    '0000ff00-0000-1000-8000-00805f9b34fb',
    '0000ae30-0000-1000-8000-00805f9b34fb',
];

let connectedDevice = null;
let writableCharacteristic = null;

export function isBluetoothSupported() {
    return typeof navigator !== 'undefined' && typeof navigator.bluetooth !== 'undefined';
}

export function getPreferredPaperWidth() {
    try {
        const saved = localStorage.getItem(PAPER_WIDTH_KEY);
        return saved === '80' ? 80 : 58;
    } catch {
        return 58;
    }
}

export function setPreferredPaperWidth(width) {
    const normalized = Number(width) === 80 ? 80 : 58;
    try {
        localStorage.setItem(PAPER_WIDTH_KEY, String(normalized));
    } catch {
        // Ignore storage error.
    }
    return normalized;
}

export function getPrinterState() {
    return {
        connected: Boolean(connectedDevice?.gatt?.connected && writableCharacteristic),
        deviceName: connectedDevice?.name || '',
        paperWidth: getPreferredPaperWidth(),
    };
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

async function resolveWritableCharacteristic(server) {
    for (const serviceUuid of PRINTER_SERVICE_UUIDS) {
        try {
            const service = await server.getPrimaryService(serviceUuid);
            const characteristics = await service.getCharacteristics();
            const candidate = characteristics.find(
                (item) => item.properties.write || item.properties.writeWithoutResponse,
            );

            if (candidate) {
                return candidate;
            }
        } catch {
            // Try next known BLE thermal printer service UUID.
        }
    }

    const services = await server.getPrimaryServices();
    for (const service of services) {
        const characteristics = await service.getCharacteristics();
        const candidate = characteristics.find(
            (item) => item.properties.write || item.properties.writeWithoutResponse,
        );

        if (candidate) {
            return candidate;
        }
    }

    throw new Error('Karakteristik tulis Bluetooth tidak ditemukan pada printer ini.');
}

export async function connectPrinter() {
    if (!isBluetoothSupported()) {
        throw new Error('Browser ini tidak mendukung Web Bluetooth. Gunakan Chrome pada perangkat Android.');
    }

    const device = await navigator.bluetooth.requestDevice({
        acceptAllDevices: true,
        optionalServices: PRINTER_SERVICE_UUIDS,
    });

    const server = await device.gatt.connect();
    const characteristic = await resolveWritableCharacteristic(server);

    connectedDevice = device;
    writableCharacteristic = characteristic;

    device.addEventListener('gattserverdisconnected', () => {
        writableCharacteristic = null;
    });

    return getPrinterState();
}

export function disconnectPrinter() {
    try {
        if (connectedDevice?.gatt?.connected) {
            connectedDevice.gatt.disconnect();
        }
    } catch {
        // Ignore disconnect error.
    }

    connectedDevice = null;
    writableCharacteristic = null;

    return getPrinterState();
}

async function writeBytes(data) {
    if (!connectedDevice?.gatt?.connected || !writableCharacteristic) {
        await connectPrinter();
    }

    for (let offset = 0; offset < data.length; offset += CHUNK_SIZE) {
        const chunk = data.slice(offset, offset + CHUNK_SIZE);

        if (writableCharacteristic.properties.writeWithoutResponse && typeof writableCharacteristic.writeValueWithoutResponse === 'function') {
            await writableCharacteristic.writeValueWithoutResponse(chunk);
        } else {
            await writableCharacteristic.writeValue(chunk);
        }

        if (offset + CHUNK_SIZE < data.length) {
            await sleep(CHUNK_DELAY_MS);
        }
    }
}

export async function printReceipt(receipt, { storeName = 'POS Kios', paperWidth } = {}) {
    const width = paperWidth ?? getPreferredPaperWidth();
    const payload = buildEscPosReceipt(receipt, { storeName, paperWidth: width });
    await writeBytes(payload);
}

export async function printTestPage({ storeName = 'POS Kios', paperWidth } = {}) {
    const width = paperWidth ?? getPreferredPaperWidth();
    const payload = buildEscPosTestPage({ storeName, paperWidth: width });
    await writeBytes(payload);
}
