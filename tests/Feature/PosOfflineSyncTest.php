<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosOfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $kasir;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->owner = User::where('email', 'owner@poskios.test')->firstOrFail();
        $this->kasir = User::where('email', 'kasir@poskios.test')->firstOrFail();
    }

    public function test_guest_cannot_sync_transactions(): void
    {
        $this->post('/api/sync-transactions', [
            'transactions' => [],
        ])->assertRedirect('/login');
    }

    public function test_sync_transactions_is_idempotent_and_handles_partial_failures(): void
    {
        $indomie = Product::where('sku', 'PRD-IND-001')->firstOrFail();
        $customer = Customer::where('code', 'PLG-002')->firstOrFail();
        $stockBefore = (float) $indomie->stock;
        $debtBefore = (float) $customer->debt_balance;

        $uuidCash = (string) Str::uuid();
        $uuidKasbon = (string) Str::uuid();
        $uuidOverstock = (string) Str::uuid();

        $payload = [
            'transactions' => [
                [
                    'client_uuid' => $uuidCash,
                    'payment_method' => 'tunai',
                    'discount_amount' => 0,
                    'paid_amount' => 130000,
                    'transacted_at' => now()->toIso8601String(),
                    'items' => [
                        [
                            'product_id' => $indomie->id,
                            'unit' => 'dus',
                            'quantity' => 1,
                        ],
                    ],
                ],
                [
                    'client_uuid' => $uuidKasbon,
                    'customer_id' => $customer->id,
                    'payment_method' => 'kasbon',
                    'paid_amount' => 2500,
                    'transacted_at' => now()->toIso8601String(),
                    'items' => [
                        [
                            'product_id' => $indomie->id,
                            'unit' => 'pcs',
                            'quantity' => 10,
                        ],
                    ],
                ],
                [
                    'client_uuid' => $uuidOverstock,
                    'payment_method' => 'tunai',
                    'paid_amount' => 99999999,
                    'items' => [
                        [
                            'product_id' => $indomie->id,
                            'unit' => 'dus',
                            'quantity' => 999,
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->actingAs($this->kasir)
            ->postJson('/api/sync-transactions', $payload)
            ->assertOk()
            ->assertJsonPath('synced_count', 2)
            ->assertJsonPath('failed_count', 1);

        $this->assertSame($uuidOverstock, $response->json('failed.0.client_uuid'));

        $indomie->refresh();
        $customer->refresh();
        $this->assertSame($stockBefore - 50.0, (float) $indomie->stock); // 40 (1 dus) + 10 (pcs)
        $this->assertSame($debtBefore + 30000.0, (float) $customer->debt_balance); // 32.500 - 2.500
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $indomie->id,
            'type' => StockMovementType::Sale->value,
            'base_quantity' => -40,
        ]);

        // Kirim ulang UUID yang sama -> idempoten, tidak menduplikasi transaksi atau memotong stok lagi
        $txCountBefore = Transaction::count();

        $this->actingAs($this->kasir)
            ->postJson('/api/sync-transactions', [
                'transactions' => [$payload['transactions'][0]],
            ])
            ->assertOk()
            ->assertJsonPath('synced_count', 1)
            ->assertJsonPath('failed_count', 0)
            ->assertJsonPath('synced.0.duplicate', true);

        $indomie->refresh();
        $this->assertSame($txCountBefore, Transaction::count());
        $this->assertSame($stockBefore - 50.0, (float) $indomie->stock);
    }

    public function test_pwa_manifest_and_service_worker_routes_serve_built_files(): void
    {
        if (is_file(public_path('build/manifest.webmanifest'))) {
            $this->get('/manifest.webmanifest')
                ->assertOk()
                ->assertHeader('Content-Type', 'application/manifest+json; charset=utf-8');
        }

        if (is_file(public_path('build/sw.js'))) {
            $this->get('/sw.js')
                ->assertOk()
                ->assertHeader('Service-Worker-Allowed', '/');
        }

        $this->assertTrue(is_file(public_path('icons/icon-192.png')));
        $this->assertTrue(is_file(public_path('icons/icon-512.png')));
    }
}
