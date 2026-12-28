const rupiahFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
});

export function formatRupiah(value) {
    const numeric = Number(value ?? 0);

    if (!Number.isFinite(numeric)) {
        return rupiahFormatter.format(0);
    }

    return rupiahFormatter.format(Math.round(numeric));
}
