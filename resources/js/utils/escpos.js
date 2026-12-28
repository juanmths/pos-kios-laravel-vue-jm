import { formatRupiah } from './rupiah';

const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

const encoder = new TextEncoder();

function sanitizeAscii(input) {
    return String(input ?? '')
        .replace(/[^\x20-\x7E]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function getLineWidth(paperWidth) {
    return Number(paperWidth) === 80 ? 48 : 32;
}

function padPair(left, right, width) {
    const cleanLeft = sanitizeAscii(left);
    const cleanRight = sanitizeAscii(right);
    const maxLeft = Math.max(4, width - cleanRight.length - 1);
    const truncatedLeft = cleanLeft.length > maxLeft ? cleanLeft.slice(0, maxLeft) : cleanLeft;
    const spaces = Math.max(1, width - truncatedLeft.length - cleanRight.length);

    return `${truncatedLeft}${' '.repeat(spaces)}${cleanRight}`;
}

function wrapText(text, width) {
    const clean = sanitizeAscii(text);
    if (clean.length <= width) {
        return [clean];
    }

    const words = clean.split(' ');
    const lines = [];
    let current = '';

    for (const word of words) {
        if (!current) {
            current = word;
        } else if (current.length + 1 + word.length <= width) {
            current = `${current} ${word}`;
        } else {
            lines.push(current);
            current = word;
        }
    }

    if (current) {
        lines.push(current);
    }

    return lines;
}

function pushBytes(chunks, bytes) {
    chunks.push(...bytes);
}

function pushLine(chunks, text = '') {
    const encoded = encoder.encode(`${text}\n`);
    chunks.push(...encoded);
}

export function buildEscPosReceipt(receipt, { storeName = 'POS Kios', paperWidth = 58 } = {}) {
    const width = getLineWidth(paperWidth);
    const divider = '-'.repeat(width);
    const bytes = [];

    // Init printer
    pushBytes(bytes, [ESC, 0x40]);

    // Header center + double height/width
    pushBytes(bytes, [ESC, 0x61, 0x01]);
    pushBytes(bytes, [ESC, 0x45, 0x01]);
    pushBytes(bytes, [GS, 0x21, 0x11]);
    pushLine(bytes, sanitizeAscii(storeName));
    pushBytes(bytes, [GS, 0x21, 0x00]);
    pushBytes(bytes, [ESC, 0x45, 0x00]);
    pushLine(bytes, 'Struk Pembayaran');
    pushLine(bytes, divider);

    // Metadata left-aligned
    pushBytes(bytes, [ESC, 0x61, 0x00]);
    pushLine(bytes, padPair('No. Nota', receipt.invoice_number || '-', width));
    pushLine(bytes, padPair('Tanggal', `${receipt.transacted_at || '-'} WIT`, width));
    pushLine(bytes, padPair('Pelanggan', receipt.customer_name || 'Umum', width));
    if (receipt.offline) {
        pushLine(bytes, padPair('Status', 'Menunggu Sinkron', width));
    }
    pushLine(bytes, divider);

    // Items
    for (const item of receipt.items || []) {
        const nameLines = wrapText(item.product_name || '-', width);
        for (const line of nameLines) {
            pushLine(bytes, line);
        }

        const qtyLabel = `${Number(item.quantity)} ${item.unit_name} x ${formatRupiah(item.unit_price)}`;
        const subLabel = formatRupiah(item.subtotal);
        pushLine(bytes, padPair(qtyLabel, subLabel, width));
    }

    pushLine(bytes, divider);

    // Totals
    if (Number(receipt.discount_amount || 0) > 0 || Number(receipt.item_discount_total || 0) > 0) {
        pushLine(bytes, padPair('Subtotal', formatRupiah(receipt.subtotal || receipt.total_amount), width));
        const totalDiscount = Number(receipt.discount_amount || 0) + Number(receipt.item_discount_total || 0);
        pushLine(bytes, padPair('Diskon', `-${formatRupiah(totalDiscount)}`, width));
    }

    pushBytes(bytes, [ESC, 0x45, 0x01]);
    pushLine(bytes, padPair('TOTAL', formatRupiah(receipt.total_amount), width));
    pushBytes(bytes, [ESC, 0x45, 0x00]);

    pushLine(bytes, padPair('Metode', receipt.payment_method || '-', width));
    pushLine(bytes, padPair('Bayar', formatRupiah(receipt.paid_amount), width));

    if (Number(receipt.change_amount || 0) > 0) {
        pushLine(bytes, padPair('Kembalian', formatRupiah(receipt.change_amount), width));
    }

    if (Number(receipt.debt_amount || 0) > 0) {
        pushLine(bytes, padPair('Kasbon', formatRupiah(receipt.debt_amount), width));
    }

    pushLine(bytes, divider);

    // Footer centered
    pushBytes(bytes, [ESC, 0x61, 0x01]);
    pushLine(bytes, 'Terima kasih telah berbelanja');
    pushBytes(bytes, [LF, LF, LF]);

    // Partial cut (if supported by printer)
    pushBytes(bytes, [GS, 0x56, 0x42, 0x03]);

    return new Uint8Array(bytes);
}

export function buildEscPosTestPage({ storeName = 'POS Kios', paperWidth = 58 } = {}) {
    const width = getLineWidth(paperWidth);
    const divider = '='.repeat(width);
    const bytes = [];

    pushBytes(bytes, [ESC, 0x40]);
    pushBytes(bytes, [ESC, 0x61, 0x01]);
    pushBytes(bytes, [ESC, 0x45, 0x01]);
    pushLine(bytes, sanitizeAscii(storeName));
    pushBytes(bytes, [ESC, 0x45, 0x00]);
    pushLine(bytes, divider);
    pushBytes(bytes, [ESC, 0x61, 0x00]);
    pushLine(bytes, padPair('Uji Cetak', `${paperWidth}mm (${width} kol)`, width));
    pushLine(bytes, padPair('Status', 'Koneksi Berhasil', width));
    pushLine(bytes, padPair('Contoh Rupiah', formatRupiah(125000), width));
    pushLine(bytes, divider);
    pushBytes(bytes, [LF, LF, LF]);
    pushBytes(bytes, [GS, 0x56, 0x42, 0x03]);

    return new Uint8Array(bytes);
}
