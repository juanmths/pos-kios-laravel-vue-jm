# Design System: POS Kios

Arah visual aplikasi Kasir (POS) Kios bersifat utilitarian, padat, dan bebas dekorasi agar kasir dapat memindai harga, stok, dan transaksi secara cepat sepanjang jam operasional.

## 1. Larangan Visual

- Tidak ada warna gradasi (`bg-gradient-*`, `linear-gradient`, `radial-gradient`).
- Tidak ada efek glow, neon, atau animasi berulang tanpa pemicu.
- Tidak ada glassmorphism (`backdrop-blur-*`).
- Tidak ada bayangan tebal (`shadow-lg`, `shadow-xl`). Pemisahan permukaan memakai garis tepi tipis `1px #E2E8F0`.
- Tidak ada emoji pada teks antarmuka, tombol, sidebar, maupun judul halaman.
- Tidak ada kartu metrik besar dengan ruang kosong berlebih.

## 2. Palet Warna (Light Mode Utama)

| Peran | Hex | Token Tailwind |
| --- | --- | --- |
| Latar halaman | `#F8FAFC` | `bg-pos-bg` / `slate-50` |
| Latar kartu/panel | `#FFFFFF` | `bg-pos-surface` |
| Garis tepi | `#E2E8F0` | `border-pos-border` / `slate-200` |
| Teks utama | `#0F172A` | `text-pos-ink` / `slate-900` |
| Teks sekunder/label | `#64748B` | `text-pos-muted` / `slate-500` |
| Aksen utama | `#2563EB` | `bg-pos-primary` / `blue-600` |
| Hover aksen utama | `#1D4ED8` | `bg-pos-primary-hover` / `blue-700` |
| Status sukses (lunas/laba/berhasil) | `#059669` | `emerald-600` |
| Status bahaya (utang/hapus/stok habis) | `#DC2626` | `pos-danger` / `red-600` |
| Status peringatan (stok menipis/hold) | `#D97706` | `pos-warning` / `amber-600` |
| Status informasi (transfer/info) | `#2563EB` | `pos-info` / `blue-600` |

### Verifikasi Kontras WCAG AA

- `#0F172A` pada `#FFFFFF`: 17.85:1 (lulus AA & AAA).
- `#0F172A` pada `#F8FAFC`: 17.06:1 (lulus AA & AAA).
- `#64748B` pada `#FFFFFF`: 4.76:1 (lulus AA teks normal).
- `#64748B` pada `#F8FAFC`: 4.55:1 (lulus AA teks normal).
- `#FFFFFF` pada `#2563EB` (tombol primer): 5.17:1 (lulus AA teks normal).
- `#FFFFFF` pada `#1D4ED8` (hover primer): 6.70:1 (lulus AA teks normal).
- `#047857` pada `#ECFDF5` (badge sukses): 5.21:1 (lulus AA teks normal).
- `#B91C1C` pada `#FEF2F2` (badge bahaya): 5.91:1 (lulus AA teks normal).
- `#B45309` pada `#FFFBEB` (badge peringatan): 4.84:1 (lulus AA teks normal).
- `#1D4ED8` pada `#EFF6FF` (badge info): 6.16:1 (lulus AA teks normal).
- `#FFFFFF` pada `#DC2626` (tombol bahaya): 4.83:1 (lulus AA teks normal).

## 3. Tipografi & Angka

- Font utama: `Inter Variable` (dibundel lokal via `@fontsource-variable/inter`) dengan fallback sistem sans-serif.
- Ukuran teks operasional: `13px` sampai `14px` untuk isi tabel, menu, dan input agar padat dan efisien.
- Seluruh nominal harga, total belanja, stok, dan angka keuangan wajib memakai `tabular-nums` (`.pos-num`) agar kolom lurus vertikal.

## 4. Bentuk, Ikon, & Layout

- Sudut komponen: `rounded-lg` untuk tombol, input, kartu produk, panel, tabel, dan modal; `rounded-md` untuk badge status (bukan bentuk pil penuh).
- Ikon: hanya `lucide-vue-next` dengan `stroke-width="1.5"`.
- Shell utama: sidebar kiri tetap selebar `240px` berlatar `#FFFFFF` dengan garis pemisah kanan `1px #E2E8F0`. Di bawah breakpoint `lg`, sidebar berubah menjadi drawer dengan pemicu di topbar dan dukungan tombol `Escape`.

## 5. Catatan Keputusan (R-31)

- **Palet terang netral + aksen biru**: menjaga keterbacaan kasir di pencahayaan toko dan memisahkan aksi konfirmasi utama (`#2563EB`) dari status sukses/lunas (`#059669`) serta status utang/stok habis (`#DC2626`).
- **Tipografi Inter lokal + tabular-nums**: menjaga tampilan konsisten saat offline dan memastikan deret angka Rupiah sejajar saat dipindai cepat.
- **Permukaan datar 1px tanpa bayangan tebal**: meminimalkan beban visual di layar kasir padat dan menghindari kesan kartu mengambang.
- **Sidebar tetap 240px**: memberi ruang cukup untuk label menu Bahasa Indonesia tanpa terpotong sambil menyisakan lebar maksimal bagi tabel dan keranjang transaksi.
- **Lucide stroke-width 1.5**: ditetapkan eksplisit oleh pemilik proyek agar bobot ikon seragam dengan ketebalan garis tepi 1px dan teks 13px-14px.
- **Gerak minimal (ENERGY 1 / RHYTHM 1 / MOTION 1)**: hanya feedback tekan tombol dan transisi buka/tutup modal/drawer di bawah 200ms agar interaksi berulang ratusan kali sehari tetap instan.
