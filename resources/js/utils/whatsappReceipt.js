import { formatRupiah } from './rupiah';

export function normalizeIndonesianPhone(phone) {
    const digits = String(phone ?? '').replace(/\D/g, '');
    if (!digits) {
        return '';
    }

    if (digits.startsWith('0')) {
        return `62${digits.slice(1)}`;
    }

    if (digits.startsWith('8')) {
        return `62${digits}`;
    }

    return digits;
}

export function formatWhatsAppReceiptText(receipt, storeName = 'POS Kios') {
    const lines = [
        `*${storeName}*`,
        'Struk Pembayaran',
        '--------------------------------',
        `No. Nota: ${receipt.invoice_number || '-'}`,
        `Tanggal: ${receipt.transacted_at || '-'} WIT`,
        `Pelanggan: ${receipt.customer_name || 'Umum'}`,
        '--------------------------------',
    ];

    for (const item of receipt.items || []) {
        lines.push(`${item.product_name}`);
        lines.push(`${Number(item.quantity)} ${item.unit_name} x ${formatRupiah(item.unit_price)} = ${formatRupiah(item.subtotal)}`);
    }

    lines.push('--------------------------------');

    const totalDiscount = Number(receipt.discount_amount || 0) + Number(receipt.item_discount_total || 0);
    if (totalDiscount > 0) {
        lines.push(`Subtotal: ${formatRupiah(receipt.subtotal || receipt.total_amount)}`);
        lines.push(`Diskon: -${formatRupiah(totalDiscount)}`);
    }

    lines.push(`*Total: ${formatRupiah(receipt.total_amount)}*`);
    lines.push(`Metode: ${receipt.payment_method || '-'}`);
    lines.push(`Bayar: ${formatRupiah(receipt.paid_amount)}`);

    if (Number(receipt.change_amount || 0) > 0) {
        lines.push(`Kembalian: ${formatRupiah(receipt.change_amount)}`);
    }

    if (Number(receipt.debt_amount || 0) > 0) {
        lines.push(`Masuk Kasbon: ${formatRupiah(receipt.debt_amount)}`);
    }

    lines.push('--------------------------------');
    lines.push('Terima kasih telah berbelanja.');

    return lines.join('\n');
}

export function buildWhatsAppUrl(receipt, { storeName = 'POS Kios', phone = '' } = {}) {
    const text = formatWhatsAppReceiptText(receipt, storeName);
    const normalizedPhone = normalizeIndonesianPhone(phone);
    const encoded = encodeURIComponent(text);

    return normalizedPhone
        ? `https://wa.me/${normalizedPhone}?text=${encoded}`
        : `https://wa.me/?text=${encoded}`;
}
