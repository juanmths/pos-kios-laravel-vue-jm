<?php

namespace Tests\Feature;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\ShiftStatus;
use App\Enums\StockMovementType;
use App\Enums\TransactionStatus;
use App\Enums\UserRole;
use App\Exceptions\InsufficientStockException;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DebtService;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Services\TransactionService;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_timezone_and_rupiah_formatter_are_configured(): void
    {
        $this->assertSame('Asia/Jayapura', config('app.timezone'));
        $this->assertSame('Rp 15.000', Rupiah::format(15000));
        $this->assertSame('-Rp 5.500', Rupiah::format(-5500));
        $this->assertSame('125.000', Rupiah::format(125000, false));
        $this->assertSame(15000.0, Rupiah::parse('Rp 15.000'));
    }

    public function test_user_role_helpers(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'is_active' => true]);
        $kasir = User::factory()->create(['role' => UserRole::Kasir, 'is_active' => true]);

        $this->assertTrue($owner->isOwner());
        $this->assertFalse($owner->isKasir());
        $this->assertTrue($owner->hasRole(UserRole::Owner));
        $this->assertTrue($kasir->isKasir());
        $this->assertTrue($kasir->hasRole('kasir'));
        $this->assertFalse($kasir->hasRole('owner'));
    }

    public function test_unit_conversion_and_automatic_wholesale_pricing(): void
    {
        $product = $this->createProductWithUnits();

        $this->assertSame(80.0, $product->convertToBaseQuantity(2, 'dus'));
        $this->assertSame(2.0, $product->convertFromBaseQuantity(80, 'dus'));
        $this->assertSame(10.0, $product->convertToBaseQuantity(10, 'pcs'));

        $retailPricing = $product->resolvePricing(5, 'pcs');
        $this->assertFalse($retailPricing['is_wholesale']);
        $this->assertSame(3500.0, $retailPricing['unit_price']);

        $wholesalePricing = $product->resolvePricing(10, 'pcs');
        $this->assertTrue($wholesalePricing['is_wholesale']);
        $this->assertSame(3250.0, $wholesalePricing['unit_price']);
        $this->assertSame(1.0, $wholesalePricing['conversion_factor']);

        $dusWholesale = $product->resolvePricing(3, 'dus');
        $this->assertTrue($dusWholesale['is_wholesale']);
        $this->assertSame(124000.0, $dusWholesale['unit_price']);
        $this->assertSame(40.0, $dusWholesale['conversion_factor']);
    }

    public function test_deduct_stock_converts_unit_and_rejects_insufficient_stock(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $product = $this->createProductWithUnits(initialStock: 100);

        $movement = $product->deductStock(2, 'dus', $owner, null, StockMovementType::Sale, 'Jual 2 dus');

        $product->refresh();
        $this->assertSame(20.0, (float) $product->stock);
        $this->assertSame(-2.0, (float) $movement->quantity);
        $this->assertSame(-80.0, (float) $movement->base_quantity);
        $this->assertSame(100.0, (float) $movement->stock_before);
        $this->assertSame(20.0, (float) $movement->stock_after);
        $this->assertSame(StockMovementType::Sale, $movement->type);

        $this->expectException(InsufficientStockException::class);
        app(StockService::class)->deduct($product, 1, 'dus', $owner);
    }

    public function test_sale_transaction_debt_payment_and_shift_cycle(): void
    {
        $kasir = User::factory()->create(['role' => UserRole::Kasir]);
        $product = $this->createProductWithUnits(initialStock: 200);
        $customer = Customer::create([
            'code' => 'PLG-TEST-1',
            'name' => 'Mama Ani',
            'credit_limit' => 500000,
        ]);

        $shiftService = app(ShiftService::class);
        $txService = app(TransactionService::class);
        $debtService = app(DebtService::class);

        $shift = $shiftService->openShift($kasir, 300000, 'Shift pagi');
        $shiftService->recordCashMovement($shift, $kasir, CashMovementType::Out, 20000, 'Beli es batu');
        $shiftService->recordCashMovement($shift, $kasir, CashMovementType::In, 50000, 'Tambah kembalian');

        // Cash sale: 1 dus Indomie (128.000) - diskon item 3.000 - diskon nota 5.000 = 120.000, bayar 150.000 -> kembali 30.000
        $cashTx = $txService->createSale([
            'shift_id' => $shift->id,
            'payment_method' => PaymentMethod::Tunai,
            'discount_amount' => 5000,
            'paid_amount' => 150000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit' => 'dus',
                    'quantity' => 1,
                    'discount_amount' => 3000,
                ],
            ],
        ], $kasir);

        $this->assertSame(128000.0, (float) $cashTx->subtotal);
        $this->assertSame(3000.0, (float) $cashTx->item_discount_total);
        $this->assertSame(5000.0, (float) $cashTx->discount_amount);
        $this->assertSame(120000.0, (float) $cashTx->total_amount);
        $this->assertSame(30000.0, (float) $cashTx->change_amount);
        $this->assertSame(TransactionStatus::Completed, $cashTx->status);

        // Kasbon sale: 10 pcs Indomie (grosir 3.250 x 10 = 32.500), DP 10.000 -> utang 22.500
        $kasbonTx = $txService->createSale([
            'shift_id' => $shift->id,
            'customer_id' => $customer->id,
            'payment_method' => PaymentMethod::Kasbon,
            'paid_amount' => 10000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 10,
                ],
            ],
        ], $kasir);

        $customer->refresh();
        $product->refresh();

        $this->assertSame(32500.0, (float) $kasbonTx->total_amount);
        $this->assertSame(22500.0, (float) $kasbonTx->debt_amount);
        $this->assertSame(22500.0, (float) $customer->debt_balance);
        $this->assertSame(150.0, (float) $product->stock); // 200 - 40 - 10

        // Cicilan utang tunai 12.500 -> sisa utang 10.000
        $debtPayment = $debtService->recordPayment(
            customer: $customer,
            user: $kasir,
            amount: 12500,
            method: PaymentMethod::Tunai,
            shift: $shift,
            transaction: $kasbonTx,
        );

        $customer->refresh();
        $this->assertSame(22500.0, (float) $debtPayment->balance_before);
        $this->assertSame(10000.0, (float) $debtPayment->balance_after);
        $this->assertSame(10000.0, (float) $customer->debt_balance);

        // Tutup shift: expected = 300.000 + 120.000 + 12.500 + 50.000 - 20.000 = 462.500
        $closedShift = $shiftService->closeShift($shift, $kasir, 460000, 'Tutup shift');

        $this->assertSame(ShiftStatus::Closed, $closedShift->status);
        $this->assertSame(462500.0, (float) $closedShift->expected_cash);
        $this->assertSame(460000.0, (float) $closedShift->actual_cash);
        $this->assertSame(-2500.0, (float) $closedShift->cash_difference);
    }

    public function test_seeder_populates_indonesian_sembako_products_and_accounts(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['email' => 'owner@poskios.test', 'role' => 'owner']);
        $this->assertDatabaseHas('users', ['email' => 'kasir@poskios.test', 'role' => 'kasir']);
        $this->assertDatabaseHas('products', ['name' => 'Indomie Goreng']);
        $this->assertDatabaseHas('products', ['name' => 'Kopi Sachet']);
        $this->assertDatabaseHas('products', ['name' => 'Minyak Goreng 1L']);
        $this->assertDatabaseHas('products', ['name' => 'Gula Pasir']);
        $this->assertDatabaseHas('products', ['name' => 'Beras']);

        $response = $this->get('/');
        $response->assertOk();
    }

    private function createProductWithUnits(float $initialStock = 0): Product
    {
        $category = Category::create(['name' => 'Mie Instan', 'slug' => 'mie-instan-'.uniqid()]);
        $supplier = Supplier::create(['code' => 'SUP-'.uniqid(), 'name' => 'Supplier Test']);

        $product = Product::create([
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-'.uniqid(),
            'name' => 'Indomie Goreng',
            'base_unit' => 'pcs',
            'stock' => $initialStock,
            'min_stock' => 10,
            'cost_price' => 2800,
            'retail_price' => 3500,
            'wholesale_price' => 3250,
            'wholesale_min_qty' => 10,
        ]);

        $product->units()->createMany([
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
                'cost_price' => 110000,
                'retail_price' => 128000,
                'wholesale_price' => 124000,
                'wholesale_min_qty' => 3,
                'is_base' => false,
                'is_default' => false,
            ],
        ]);

        return $product->load('units');
    }
}
