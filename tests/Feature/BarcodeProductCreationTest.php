<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BarcodeProductCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $kasir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->owner = User::where('email', 'owner@poskios.test')->firstOrFail();
        $this->kasir = User::where('email', 'kasir@poskios.test')->firstOrFail();
        $this->admin = User::factory()->create([
            'username' => 'admin_scan',
            'email' => 'admin_scan@poskios.test',
            'role' => UserRole::Admin,
            'is_active' => true,
            'can_add_product' => true,
        ]);
    }

    public function test_lookup_barcode_finds_base_unit_sku_and_suggests_sku_for_unknown(): void
    {
        // Barcode dasar Indomie Goreng.
        $this->actingAs($this->kasir)
            ->getJson('/products/lookup-barcode?barcode=089686010015')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('product.sku', 'PRD-IND-001')
            ->assertJsonPath('pos_product.sku', 'PRD-IND-001');

        // Barcode satuan dus Indomie Goreng.
        $this->actingAs($this->kasir)
            ->getJson('/products/lookup-barcode?barcode=089686010404')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('product.sku', 'PRD-IND-001');

        // Pencarian via SKU.
        $this->actingAs($this->admin)
            ->getJson('/products/lookup-barcode?barcode=prd-ind-001')
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('product.sku', 'PRD-IND-001');

        // Barcode baru yang belum terdaftar.
        $this->actingAs($this->admin)
            ->getJson('/products/lookup-barcode?barcode=8997778889991')
            ->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('barcode', '8997778889991')
            ->assertJsonPath('suggested_sku', 'PRD-8997778889991');
    }

    public function test_owner_and_admin_can_create_product_with_auto_sku_from_barcode(): void
    {
        $category = Category::firstOrFail();

        // Via dashboard /products tanpa SKU manual.
        $this->actingAs($this->owner)
            ->post('/products', [
                'name' => 'Sabun Mandi Cair 250ml',
                'barcode' => '8991112223334',
                'category_id' => $category->id,
                'base_unit' => 'botol',
                'initial_stock' => 12,
                'min_stock' => 4,
                'cost_price' => 14000,
                'retail_price' => 18000,
            ])
            ->assertRedirect();

        $created = Product::where('barcode', '8991112223334')->firstOrFail();
        $this->assertSame('PRD-8991112223334', $created->sku);
        $this->assertSame(12.0, (float) $created->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $created->id,
            'type' => StockMovementType::Purchase->value,
            'base_quantity' => 12,
        ]);

        // Via quick-add JSON /pos/products oleh Admin.
        $response = $this->actingAs($this->admin)
            ->postJson('/pos/products', [
                'name' => 'Shampoo Sachet Renteng',
                'barcode' => '8994445556667',
                'category_id' => $category->id,
                'base_unit' => 'sachet',
                'initial_stock' => 24,
                'cost_price' => 1000,
                'retail_price' => 1500,
            ]);

        $response->assertCreated()
            ->assertJsonPath('product.name', 'Shampoo Sachet Renteng')
            ->assertJsonPath('product.barcode', '8994445556667')
            ->assertJsonPath('product.sku', 'PRD-8994445556667')
            ->assertJsonPath('product.stock', 24);
    }

    public function test_kasir_permission_controls_quick_add_product_in_pos(): void
    {
        $category = Category::firstOrFail();

        // Awalnya kasir tidak boleh tambah produk.
        $this->actingAs($this->kasir)
            ->get('/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pos/Index')
                ->where('canAddProduct', false)
            );

        $this->actingAs($this->kasir)
            ->postJson('/pos/products', [
                'name' => 'Air Mineral 600ml',
                'barcode' => '8990001112223',
                'category_id' => $category->id,
                'base_unit' => 'botol',
                'retail_price' => 4000,
            ])
            ->assertForbidden();

        // Admin mengaktifkan izin tambah produk untuk kasir.
        $this->actingAs($this->admin)
            ->put('/users/settings/kasir-add-product', ['enabled' => true])
            ->assertRedirect();

        $this->actingAs($this->kasir->fresh())
            ->get('/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pos/Index')
                ->where('canAddProduct', true)
            );

        $this->actingAs($this->kasir->fresh())
            ->postJson('/pos/products', [
                'name' => 'Air Mineral 600ml',
                'barcode' => '8990001112223',
                'category_id' => $category->id,
                'base_unit' => 'botol',
                'initial_stock' => 10,
                'cost_price' => 2500,
                'retail_price' => 4000,
            ])
            ->assertCreated()
            ->assertJsonPath('product.name', 'Air Mineral 600ml');

        // Admin mematikan kembali izin tambah produk untuk kasir.
        $this->actingAs($this->admin)
            ->put('/users/settings/kasir-add-product', ['enabled' => false])
            ->assertRedirect();

        $this->actingAs($this->kasir->fresh())
            ->postJson('/pos/products', [
                'name' => 'Biskuit Kaleng',
                'barcode' => '8990009998887',
                'base_unit' => 'kaleng',
                'retail_price' => 25000,
            ])
            ->assertForbidden();
    }

    public function test_duplicate_product_or_unit_barcode_returns_422(): void
    {
        // Sama dengan barcode dasar produk.
        $this->actingAs($this->admin)
            ->postJson('/pos/products', [
                'name' => 'Duplikat Indomie',
                'barcode' => '089686010015',
                'base_unit' => 'pcs',
                'retail_price' => 4000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['barcode']);

        // Sama dengan barcode satuan konversi (dus Indomie).
        $this->actingAs($this->admin)
            ->postJson('/pos/products', [
                'name' => 'Duplikat Dus Indomie',
                'barcode' => '089686010404',
                'base_unit' => 'dus',
                'retail_price' => 130000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['barcode']);
    }
}
