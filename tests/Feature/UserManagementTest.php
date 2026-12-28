<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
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

    public function test_guest_and_kasir_cannot_access_user_management(): void
    {
        $this->get('/users')->assertRedirect('/login');
        $this->post('/users', [])->assertRedirect('/login');
        $this->put('/users/settings/kasir-add-product', ['enabled' => true])->assertRedirect('/login');

        $this->actingAs($this->kasir)->get('/users')->assertForbidden();
        $this->actingAs($this->kasir)->post('/users', [])->assertForbidden();
        $this->actingAs($this->kasir)->put('/users/settings/kasir-add-product', ['enabled' => true])->assertForbidden();
        $this->actingAs($this->kasir)->patch("/users/{$this->kasir->id}/toggle-add-product")->assertForbidden();
    }

    public function test_owner_can_create_admin_and_kasir_and_admin_can_manage_app(): void
    {
        $this->actingAs($this->owner)
            ->post('/users', [
                'name' => 'Admin Toko',
                'username' => 'AdminToko',
                'email' => 'ADMIN@poskios.test',
                'phone' => '081248009001',
                'role' => UserRole::Admin->value,
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $admin = User::where('username', 'admintoko')->firstOrFail();
        $this->assertSame('admin@poskios.test', $admin->email);
        $this->assertSame(UserRole::Admin, $admin->role);
        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->isAdminOrOwner());
        $this->assertTrue($admin->canAddProducts());

        // Login sebagai admin baru mengarah ke dashboard dan bisa akses halaman manajemen.
        $this->post('/logout');
        $this->post('/login', [
            'login' => 'admintoko',
            'password' => 'secret123',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();
        $this->get('/products')->assertOk();
        $this->get('/users')->assertOk();
        $this->get('/pos')->assertOk();

        // Admin dapat menambah akun kasir baru.
        $this->post('/users', [
            'name' => 'Kasir Baru',
            'username' => 'kasir2',
            'email' => 'kasir2@poskios.test',
            'phone' => '081248009002',
            'role' => UserRole::Kasir->value,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'is_active' => true,
            'can_add_product' => false,
        ])->assertRedirect();

        $kasir2 = User::where('username', 'kasir2')->firstOrFail();
        $this->assertSame(UserRole::Kasir, $kasir2->role);
        $this->assertFalse($kasir2->can_add_product);
        $this->assertFalse($kasir2->canAddProducts());
    }

    public function test_admin_cannot_modify_or_delete_owner(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin1',
            'email' => 'admin1@poskios.test',
            'role' => UserRole::Admin,
            'is_active' => true,
            'can_add_product' => true,
        ]);

        $this->actingAs($admin)
            ->put("/users/{$this->owner->id}", [
                'name' => 'Diubah Admin',
                'username' => $this->owner->username,
                'email' => $this->owner->email,
                'role' => UserRole::Owner->value,
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch("/users/{$this->owner->id}/toggle-active")
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete("/users/{$this->owner->id}")
            ->assertForbidden();
    }

    public function test_self_deactivation_demotion_and_deletion_are_blocked(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin2',
            'email' => 'admin2@poskios.test',
            'role' => UserRole::Admin,
            'is_active' => true,
            'can_add_product' => true,
        ]);

        $this->actingAs($admin)
            ->patch("/users/{$admin->id}/toggle-active")
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->is_active);

        $this->actingAs($admin)
            ->put("/users/{$admin->id}", [
                'name' => $admin->name,
                'username' => $admin->username,
                'email' => $admin->email,
                'role' => UserRole::Kasir->value,
                'is_active' => true,
            ])
            ->assertSessionHas('error');
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);

        $this->actingAs($admin)
            ->delete("/users/{$admin->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_cannot_delete_user_with_operational_history_but_can_delete_unused_user(): void
    {
        // Kasir dari seeder punya shift dan transaksi.
        $this->actingAs($this->owner)
            ->delete("/users/{$this->kasir->id}")
            ->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $this->kasir->id]);

        $unusedUser = User::factory()->create([
            'username' => 'kasir_hapus',
            'email' => 'hapus@poskios.test',
            'role' => UserRole::Kasir,
        ]);

        $this->actingAs($this->owner)
            ->delete("/users/{$unusedUser->id}")
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $unusedUser->id]);
    }

    public function test_admin_can_toggle_kasir_add_product_globally_and_individually(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin_set',
            'email' => 'admin_set@poskios.test',
            'role' => UserRole::Admin,
            'is_active' => true,
            'can_add_product' => true,
        ]);

        $kasir2 = User::factory()->create([
            'username' => 'kasir_kedua',
            'email' => 'kasir_kedua@poskios.test',
            'role' => UserRole::Kasir,
            'is_active' => true,
            'can_add_product' => false,
        ]);

        // Aktifkan global.
        $this->actingAs($admin)
            ->put('/users/settings/kasir-add-product', ['enabled' => true])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(AppSetting::getBool(AppSetting::KEY_KASIR_CAN_ADD_PRODUCT));
        $this->assertTrue($this->kasir->fresh()->can_add_product);
        $this->assertTrue($kasir2->fresh()->can_add_product);

        // Toggle individu hanya untuk kasir2 -> nonaktif.
        $this->actingAs($admin)
            ->patch("/users/{$kasir2->id}/toggle-add-product")
            ->assertRedirect();

        $this->assertTrue($this->kasir->fresh()->can_add_product);
        $this->assertFalse($kasir2->fresh()->can_add_product);

        // Nonaktifkan global.
        $this->actingAs($admin)
            ->put('/users/settings/kasir-add-product', ['enabled' => false])
            ->assertRedirect();

        $this->assertFalse(AppSetting::getBool(AppSetting::KEY_KASIR_CAN_ADD_PRODUCT));
        $this->assertFalse($this->kasir->fresh()->can_add_product);
        $this->assertFalse($kasir2->fresh()->can_add_product);
    }
}
