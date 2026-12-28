<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCashierTest extends TestCase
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

    public function test_guest_is_redirected_and_both_owner_and_kasir_can_access_pos(): void
    {
        $this->get('/pos')->assertRedirect('/login');
        $this->actingAs($this->owner)->get('/pos')->assertOk();
        $this->actingAs($this->kasir)->get('/pos')->assertOk();
    }

    public function test_kasir_login_redirects_to_pos(): void
    {
        $this->post('/login', [
            'login' => 'kasir@poskios.test',
            'password' => 'password',
        ])->assertRedirect('/pos');
    }

    public function test_kasir_can_run_checkout_cash_movement_and_close_shift(): void
    {
        $indomie = Product::where('sku', 'PRD-IND-001')->firstOrFail();
        $customer = Customer::where('code', 'PLG-002')->firstOrFail();
        $stockBefore = (float) $indomie->stock;
        $debtBefore = (float) $customer->debt_balance;
        $shift = $this->kasir->activeShift()->firstOrFail();
        $expectedBefore = $shift->calculateExpectedCash();

        // Catat kas keluar operasional 15.000
        $this->actingAs($this->kasir)
            ->post('/pos/shift/cash-movement', [
                'type' => 'out',
                'amount' => 15000,
                'category' => 'operasional',
                'description' => 'Beli lakban paket',
            ])
            ->assertRedirect();

        // Checkout tunai: 1 dus Indomie (128.000) - diskon nota 8.000 = 120.000, bayar 150.000
        $this->actingAs($this->kasir)
            ->post('/pos/checkout', [
                'payment_method' => 'tunai',
                'discount_amount' => 8000,
                'paid_amount' => 150000,
                'items' => [
                    [
                        'product_id' => $indomie->id,
                        'unit' => 'dus',
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('last_transaction');

        $indomie->refresh();
        $this->assertSame($stockBefore - 40.0, (float) $indomie->stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $indomie->id,
            'type' => StockMovementType::Sale->value,
            'unit_name' => 'dus',
            'base_quantity' => -40,
        ]);

        // Checkout kasbon: 10 pcs Indomie (grosir otomatis 3.250 x 10 = 32.500), DP 2.500 -> utang 30.000
        $this->actingAs($this->kasir)
            ->post('/pos/checkout', [
                'payment_method' => 'kasbon',
                'customer_id' => $customer->id,
                'paid_amount' => 2500,
                'items' => [
                    [
                        'product_id' => $indomie->id,
                        'unit' => 'pcs',
                        'quantity' => 10,
                    ],
                ],
            ])
            ->assertRedirect();

        $customer->refresh();
        $this->assertSame($debtBefore + 30000.0, (float) $customer->debt_balance);

        // Penolakan saat stok tidak cukup
        $this->actingAs($this->kasir)
            ->post('/pos/checkout', [
                'payment_method' => 'tunai',
                'paid_amount' => 99999999,
                'items' => [
                    [
                        'product_id' => $indomie->id,
                        'unit' => 'dus',
                        'quantity' => 999,
                    ],
                ],
            ])
            ->assertSessionHasErrors('checkout');

        // Tutup shift: expected = expectedBefore - 15.000 + 120.000
        $expectedFinal = $expectedBefore - 15000.0 + 120000.0;
        $this->actingAs($this->kasir)
            ->post('/pos/shift/close', [
                'actual_cash' => $expectedFinal - 5000.0,
                'notes' => 'Tutup kasir sore',
            ])
            ->assertRedirect();

        $shift->refresh();
        $this->assertSame(ShiftStatus::Closed, $shift->status);
        $this->assertSame($expectedFinal, (float) $shift->expected_cash);
        $this->assertSame(-5000.0, (float) $shift->cash_difference);

        // Buka shift baru setelah shift sebelumnya ditutup
        $this->actingAs($this->kasir)
            ->post('/pos/shift/open', [
                'opening_cash' => 250000,
                'notes' => 'Shift malam',
            ])
            ->assertRedirect();

        $this->assertSame(1, Shift::where('user_id', $this->kasir->id)->where('status', ShiftStatus::Open->value)->count());
    }
}
