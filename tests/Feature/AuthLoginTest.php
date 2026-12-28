<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthLoginTest extends TestCase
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

    public function test_owner_can_login_using_username(): void
    {
        $this->post('/login', [
            'login' => 'owner',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_owner_can_login_using_email(): void
    {
        $this->post('/login', [
            'login' => 'owner@poskios.test',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_kasir_can_login_using_username(): void
    {
        $this->post('/login', [
            'login' => 'kasir',
            'password' => 'password',
        ])->assertRedirect('/pos');

        $this->assertAuthenticatedAs($this->kasir);
    }

    public function test_kasir_can_login_using_email(): void
    {
        $this->post('/login', [
            'login' => 'kasir@poskios.test',
            'password' => 'password',
        ])->assertRedirect('/pos');

        $this->assertAuthenticatedAs($this->kasir);
    }

    public function test_login_trims_and_ignores_case(): void
    {
        $this->post('/login', [
            'login' => '  OWNER  ',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $this->post('/login', [
            'login' => 'owner',
            'password' => 'salah',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login_with_username_or_email(): void
    {
        $this->kasir->update(['is_active' => false]);

        $this->post('/login', [
            'login' => 'kasir',
            'password' => 'password',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();

        $this->post('/login', [
            'login' => 'kasir@poskios.test',
            'password' => 'password',
        ])->assertSessionHasErrors('login');
        $this->assertGuest();
    }
}
