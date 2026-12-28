<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->owner = User::where('email', 'owner@poskios.test')->firstOrFail();
        $this->kasir = User::where('email', 'kasir@poskios.test')->firstOrFail();
    }

    public function test_guest_is_redirected_to_login_and_kasir_is_forbidden(): void
    {
        $routes = ['/dashboard', '/products', '/stocks', '/debts', '/reports'];

        foreach ($routes as $route) {
            $this->get($route)->assertRedirect('/login');
        }

        foreach ($routes as $route) {
            $this->actingAs($this->kasir)->get($route)->assertForbidden();
        }
    }

    public function test_owner_can_login_access_all_pages_and_logout(): void
    {
        $this->post('/login', [
            'login' => 'owner@poskios.test',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();
        $this->get('/products')->assertOk();
        $this->get('/stocks')->assertOk();
        $this->get('/debts')->assertOk();
        $this->get('/reports')->assertOk();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_owner_can_create_update_and_delete_product_with_conversion_units(): void
    {
        $category = Category::firstOrFail();
        $supplier = Supplier::firstOrFail();

        $this->actingAs($this->owner)
            ->post('/products', [
                'name' => 'Teh Celup Melati',
                'sku' => 'PRD-TEH-099',
                'barcode' => '8999999000999',
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'base_unit' => 'kotak',
                'initial_stock' => 25,
                'min_stock' => 10,
                'cost_price' => 5500,
                'retail_price' => 7000,
                'wholesale_price' => 6500,
                'wholesale_min_qty' => 5,
                'is_active' => true,
                'units' => [
                    [
                        'unit_name' => 'dus',
                        'conversion_factor' => 24,
                        'barcode' => '8999999000998',
                        'cost_price' => 128000,
                        'retail_price' => 156000,
                        'wholesale_price' => 150000,
                        'wholesale_min_qty' => 2,
                    ],
                ],
            ])
            ->assertRedirect();

        $product = Product::where('sku', 'PRD-TEH-099')->firstOrFail();
        $this->assertSame(25.0, (float) $product->stock);
        $this->assertDatabaseHas('product_units', [
            'product_id' => $product->id,
            'unit_name' => 'dus',
            'conversion_factor' => 24,
            'wholesale_price' => 150000,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovementType::Purchase->value,
            'base_quantity' => 25,
        ]);

        $dusUnit = $product->units()->where('unit_name', 'dus')->firstOrFail();

        $this->actingAs($this->owner)
            ->put("/products/{$product->id}", [
                'name' => 'Teh Celup Melati Jumbo',
                'sku' => 'PRD-TEH-099',
                'barcode' => '8999999000999',
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'base_unit' => 'kotak',
                'min_stock' => 12,
                'cost_price' => 5600,
                'retail_price' => 7500,
                'wholesale_price' => 6800,
                'wholesale_min_qty' => 5,
                'is_active' => true,
                'units' => [
                    [
                        'id' => $dusUnit->id,
                        'unit_name' => 'dus',
                        'conversion_factor' => 24,
                        'barcode' => '8999999000998',
                        'cost_price' => 130000,
                        'retail_price' => 160000,
                        'wholesale_price' => 154000,
                        'wholesale_min_qty' => 2,
                    ],
                ],
            ])
            ->assertRedirect();

        $product->refresh();
        $this->assertSame('Teh Celup Melati Jumbo', $product->name);
        $this->assertSame(7500.0, (float) $product->retail_price);

        $this->actingAs($this->owner)
            ->delete("/products/{$product->id}")
            ->assertRedirect();

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_owner_can_record_restock_and_stock_opname(): void
    {
        $indomie = Product::where('sku', 'PRD-IND-001')->firstOrFail();
        $supplier = Supplier::firstOrFail();
        $stockBefore = (float) $indomie->stock;

        $this->actingAs($this->owner)
            ->post('/stocks/restock', [
                'product_id' => $indomie->id,
                'supplier_id' => $supplier->id,
                'unit' => 'dus',
                'quantity' => 2,
                'unit_cost' => 110000,
                'notes' => 'Faktur pembelian test',
            ])
            ->assertRedirect();

        $indomie->refresh();
        $this->assertSame($stockBefore + 80.0, (float) $indomie->stock);

        $this->actingAs($this->owner)
            ->post('/stocks/opname', [
                'product_id' => $indomie->id,
                'unit' => 'pcs',
                'actual_quantity' => 200,
                'notes' => 'Hasil hitung fisik gudang',
            ])
            ->assertRedirect();

        $indomie->refresh();
        $this->assertSame(200.0, (float) $indomie->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $indomie->id,
            'type' => StockMovementType::Adjustment->value,
            'stock_after' => 200,
        ]);
    }

    public function test_owner_can_record_debt_payment_and_filter_reports(): void
    {
        $customer = Customer::where('debt_balance', '>', 0)->firstOrFail();
        $balanceBefore = (float) $customer->debt_balance;

        $this->actingAs($this->owner)
            ->post("/debts/{$customer->id}/pay", [
                'amount' => 30000,
                'payment_method' => 'transfer',
                'notes' => 'Cicilan via transfer bank',
            ])
            ->assertRedirect();

        $customer->refresh();
        $this->assertSame($balanceBefore - 30000.0, (float) $customer->debt_balance);

        $this->actingAs($this->owner)
            ->get('/reports?start_date='.now()->startOfMonth()->toDateString().'&end_date='.now()->toDateString().'&payment_method=tunai')
            ->assertOk();
    }
}
