<?php

namespace Database\Seeders;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DebtService;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Services\TransactionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $stockService = app(StockService::class);
        $shiftService = app(ShiftService::class);
        $transactionService = app(TransactionService::class);
        $debtService = app(DebtService::class);

        $owner = User::updateOrCreate(
            ['email' => 'owner@poskios.test'],
            [
                'name' => 'Pemilik Kios',
                'username' => 'owner',
                'password' => Hash::make('password'),
                'role' => UserRole::Owner,
                'phone' => '081248001001',
                'is_active' => true,
            ]
        );

        $kasir = User::updateOrCreate(
            ['email' => 'kasir@poskios.test'],
            [
                'name' => 'Kasir Utama',
                'username' => 'kasir',
                'password' => Hash::make('password'),
                'role' => UserRole::Kasir,
                'phone' => '081248001002',
                'is_active' => true,
            ]
        );

        $catMie = Category::create([
            'name' => 'Mie & Makanan Instan',
            'slug' => 'mie-makanan-instan',
            'description' => 'Mie instan dan bahan makanan cepat saji',
        ]);

        $catKopi = Category::create([
            'name' => 'Minuman & Kopi',
            'slug' => 'minuman-kopi',
            'description' => 'Kopi sachet, teh, dan minuman kemasan',
        ]);

        $catMinyak = Category::create([
            'name' => 'Minyak & Bahan Masak',
            'slug' => 'minyak-bahan-masak',
            'description' => 'Minyak goreng dan bumbu dapur',
        ]);

        $catPokok = Category::create([
            'name' => 'Sembako Pokok',
            'slug' => 'sembako-pokok',
            'description' => 'Beras, gula pasir, tepung, dan kebutuhan pokok harian',
        ]);

        $supplierPapua = Supplier::create([
            'code' => 'SUP-001',
            'name' => 'PT Distribusi Sembako Papua',
            'contact_person' => 'Budi Santoso',
            'phone' => '081344112201',
            'address' => 'Jl. Raya Abepura No. 45, Jayapura',
        ]);

        $supplierGrosir = Supplier::create([
            'code' => 'SUP-002',
            'name' => 'Agen Grosir Jayapura Jaya',
            'contact_person' => 'Siti Aminah',
            'phone' => '081344112202',
            'address' => 'Kompleks Ruko Entrop Blok C-7, Jayapura',
        ]);

        $indomie = Product::create([
            'category_id' => $catMie->id,
            'supplier_id' => $supplierPapua->id,
            'sku' => 'PRD-IND-001',
            'barcode' => '089686010015',
            'name' => 'Indomie Goreng',
            'base_unit' => 'pcs',
            'stock' => 0,
            'min_stock' => 40,
            'cost_price' => 2800,
            'retail_price' => 3500,
            'wholesale_price' => 3250,
            'wholesale_min_qty' => 10,
        ]);
        $indomie->units()->createMany([
            [
                'unit_name' => 'pcs',
                'conversion_factor' => 1,
                'cost_price' => 2800,
                'retail_price' => 3500,
                'wholesale_price' => 3250,
                'wholesale_min_qty' => 10,
                'is_base' => true,
                'is_default' => true,
            ],
            [
                'unit_name' => 'dus',
                'conversion_factor' => 40,
                'barcode' => '089686010404',
                'cost_price' => 110000,
                'retail_price' => 128000,
                'wholesale_price' => 124000,
                'wholesale_min_qty' => 3,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);
        $stockService->restock($indomie, 5, 'dus', 110000, $owner, null, StockMovementType::Purchase, 'Stok awal Indomie Goreng');

        $kopi = Product::create([
            'category_id' => $catKopi->id,
            'supplier_id' => $supplierGrosir->id,
            'sku' => 'PRD-KOP-001',
            'barcode' => '8991002101128',
            'name' => 'Kopi Sachet',
            'base_unit' => 'sachet',
            'stock' => 0,
            'min_stock' => 30,
            'cost_price' => 1300,
            'retail_price' => 2000,
            'wholesale_price' => 1700,
            'wholesale_min_qty' => 10,
        ]);
        $kopi->units()->createMany([
            [
                'unit_name' => 'sachet',
                'conversion_factor' => 1,
                'cost_price' => 1300,
                'retail_price' => 2000,
                'wholesale_price' => 1700,
                'wholesale_min_qty' => 10,
                'is_base' => true,
                'is_default' => true,
            ],
            [
                'unit_name' => 'renceng',
                'conversion_factor' => 10,
                'cost_price' => 12500,
                'retail_price' => 16000,
                'wholesale_price' => 15000,
                'wholesale_min_qty' => 5,
                'is_base' => false,
                'is_default' => false,
            ],
            [
                'unit_name' => 'dus',
                'conversion_factor' => 120,
                'cost_price' => 148000,
                'retail_price' => 176000,
                'wholesale_price' => 170000,
                'wholesale_min_qty' => 2,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);
        $stockService->restock($kopi, 20, 'renceng', 12500, $owner, null, StockMovementType::Purchase, 'Stok awal Kopi Sachet');

        $minyak = Product::create([
            'category_id' => $catMinyak->id,
            'supplier_id' => $supplierPapua->id,
            'sku' => 'PRD-MYK-001',
            'barcode' => '8992753101010',
            'name' => 'Minyak Goreng 1L',
            'base_unit' => 'pouch',
            'stock' => 0,
            'min_stock' => 12,
            'cost_price' => 16000,
            'retail_price' => 19000,
            'wholesale_price' => 18000,
            'wholesale_min_qty' => 6,
        ]);
        $minyak->units()->createMany([
            [
                'unit_name' => 'pouch',
                'conversion_factor' => 1,
                'cost_price' => 16000,
                'retail_price' => 19000,
                'wholesale_price' => 18000,
                'wholesale_min_qty' => 6,
                'is_base' => true,
                'is_default' => true,
            ],
            [
                'unit_name' => 'dus',
                'conversion_factor' => 12,
                'cost_price' => 190000,
                'retail_price' => 216000,
                'wholesale_price' => 210000,
                'wholesale_min_qty' => 3,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);
        $stockService->restock($minyak, 4, 'dus', 190000, $owner, null, StockMovementType::Purchase, 'Stok awal Minyak Goreng 1L');

        $gula = Product::create([
            'category_id' => $catPokok->id,
            'supplier_id' => $supplierGrosir->id,
            'sku' => 'PRD-GUL-001',
            'name' => 'Gula Pasir',
            'base_unit' => 'kg',
            'stock' => 0,
            'min_stock' => 20,
            'cost_price' => 16500,
            'retail_price' => 19500,
            'wholesale_price' => 18500,
            'wholesale_min_qty' => 5,
        ]);
        $gula->units()->createMany([
            [
                'unit_name' => 'kg',
                'conversion_factor' => 1,
                'cost_price' => 16500,
                'retail_price' => 19500,
                'wholesale_price' => 18500,
                'wholesale_min_qty' => 5,
                'is_base' => true,
                'is_default' => true,
            ],
            [
                'unit_name' => 'karung',
                'conversion_factor' => 50,
                'cost_price' => 810000,
                'retail_price' => 910000,
                'wholesale_price' => 890000,
                'wholesale_min_qty' => 2,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);
        $stockService->restock($gula, 2, 'karung', 810000, $owner, null, StockMovementType::Purchase, 'Stok awal Gula Pasir');

        $beras = Product::create([
            'category_id' => $catPokok->id,
            'supplier_id' => $supplierPapua->id,
            'sku' => 'PRD-BRS-001',
            'name' => 'Beras',
            'base_unit' => 'kg',
            'stock' => 0,
            'min_stock' => 25,
            'cost_price' => 13500,
            'retail_price' => 16000,
            'wholesale_price' => 15000,
            'wholesale_min_qty' => 10,
        ]);
        $beras->units()->createMany([
            [
                'unit_name' => 'kg',
                'conversion_factor' => 1,
                'cost_price' => 13500,
                'retail_price' => 16000,
                'wholesale_price' => 15000,
                'wholesale_min_qty' => 10,
                'is_base' => true,
                'is_default' => true,
            ],
            [
                'unit_name' => 'sak 5kg',
                'conversion_factor' => 5,
                'cost_price' => 66000,
                'retail_price' => 76000,
                'wholesale_price' => 73000,
                'wholesale_min_qty' => 4,
                'is_base' => false,
                'is_default' => false,
            ],
            [
                'unit_name' => 'karung',
                'conversion_factor' => 50,
                'cost_price' => 650000,
                'retail_price' => 735000,
                'wholesale_price' => 715000,
                'wholesale_min_qty' => 2,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);
        $stockService->restock($beras, 3, 'karung', 650000, $owner, null, StockMovementType::Purchase, 'Stok awal Beras');

        $pelanggan1 = Customer::create([
            'code' => 'PLG-001',
            'name' => 'Mama Rina',
            'phone' => '081248551001',
            'address' => 'Perumnas III Waena, Jayapura',
            'credit_limit' => 1000000,
        ]);

        Customer::create([
            'code' => 'PLG-002',
            'name' => 'Pak Yohanes',
            'phone' => '081248551002',
            'address' => 'Jl. Sentani Depan Pasar Lama',
            'credit_limit' => 500000,
        ]);

        $shift = $shiftService->openShift($kasir, 500000, 'Shift pagi kios sembako');

        $shiftService->recordCashMovement(
            shift: $shift,
            user: $kasir,
            type: CashMovementType::Out,
            amount: 25000,
            description: 'Beli kantong plastik kresek',
            category: 'operasional',
        );

        $transactionService->createSale([
            'shift_id' => $shift->id,
            'payment_method' => PaymentMethod::Tunai,
            'discount_amount' => 4000,
            'paid_amount' => 200000,
            'notes' => 'Pembelian tunai contoh (dus & renceng)',
            'items' => [
                [
                    'product_id' => $indomie->id,
                    'unit' => 'dus',
                    'quantity' => 1,
                    'discount_amount' => 0,
                ],
                [
                    'product_id' => $kopi->id,
                    'unit' => 'renceng',
                    'quantity' => 2,
                    'discount_amount' => 2000,
                ],
            ],
        ], $kasir);

        $kasbonTx = $transactionService->createSale([
            'shift_id' => $shift->id,
            'customer_id' => $pelanggan1->id,
            'payment_method' => PaymentMethod::Kasbon,
            'paid_amount' => 20000,
            'notes' => 'Belanja bulanan kasbon Mama Rina',
            'items' => [
                [
                    'product_id' => $beras->id,
                    'unit' => 'sak 5kg',
                    'quantity' => 1,
                ],
                [
                    'product_id' => $minyak->id,
                    'unit' => 'pouch',
                    'quantity' => 2,
                ],
                [
                    'product_id' => $gula->id,
                    'unit' => 'kg',
                    'quantity' => 2,
                ],
            ],
        ], $kasir);

        $debtService->recordPayment(
            customer: $pelanggan1,
            user: $kasir,
            amount: 50000,
            method: PaymentMethod::Tunai,
            shift: $shift,
            transaction: $kasbonTx,
            notes: 'Cicilan pertama kasbon Mama Rina',
        );
    }
}
