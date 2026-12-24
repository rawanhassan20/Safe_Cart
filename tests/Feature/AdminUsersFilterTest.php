<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUsersFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    public function test_admin_can_filter_users_by_each_role(): void
    {
        $admin = $this->makeUser('admin', 'admin-filter@test.test', 'Admin Filter');
        $this->makeUser('buyer', 'buyer-filter@test.test', 'Buyer Filter');
        $this->makeUser('seller', 'seller-filter@test.test', 'Seller Filter');

        $this->actingAs($admin)->get(route('admin.users', ['role' => 'buyer']))
            ->assertOk()
            ->assertSee('Buyer Filter')
            ->assertSee('buyer-filter@test.test')
            ->assertDontSee('Seller Filter')
            ->assertDontSee('seller-filter@test.test')
            ->assertDontSee('admin-filter@test.test');

        $this->actingAs($admin)->get(route('admin.users', ['role' => 'seller']))
            ->assertOk()
            ->assertSee('Seller Filter')
            ->assertSee('seller-filter@test.test')
            ->assertDontSee('Buyer Filter')
            ->assertDontSee('buyer-filter@test.test')
            ->assertDontSee('admin-filter@test.test');

        $this->actingAs($admin)->get(route('admin.users', ['role' => 'admin']))
            ->assertOk()
            ->assertSee('Admin Filter')
            ->assertSee('admin-filter@test.test')
            ->assertDontSee('Buyer Filter')
            ->assertDontSee('buyer-filter@test.test')
            ->assertDontSee('Seller Filter')
            ->assertDontSee('seller-filter@test.test');
    }

    public function test_all_roles_shows_all_users(): void
    {
        $admin = $this->makeUser('admin', 'admin-all@test.test', 'Admin All');
        $this->makeUser('buyer', 'buyer-all@test.test', 'Buyer All');
        $this->makeUser('seller', 'seller-all@test.test', 'Seller All');

        $this->actingAs($admin)->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Admin All')
            ->assertSee('Buyer All')
            ->assertSee('Seller All');

        $this->actingAs($admin)->get(route('admin.users', ['role' => '']))
            ->assertOk()
            ->assertSee('Admin All')
            ->assertSee('Buyer All')
            ->assertSee('Seller All');
    }

    public function test_invalid_role_filter_falls_back_to_all_users(): void
    {
        $admin = $this->makeUser('admin', 'admin-invalid@test.test', 'Admin Invalid');
        $this->makeUser('buyer', 'buyer-invalid@test.test', 'Buyer Invalid');
        $this->makeUser('seller', 'seller-invalid@test.test', 'Seller Invalid');

        $this->actingAs($admin)->get(route('admin.users', ['role' => 'hacker']))
            ->assertOk()
            ->assertSee('Admin Invalid')
            ->assertSee('Buyer Invalid')
            ->assertSee('Seller Invalid');
    }

    public function test_non_admin_cannot_access_users_management(): void
    {
        $buyer = $this->makeUser('buyer', 'buyer-no@test.test', 'Buyer No');
        $seller = $this->makeUser('seller', 'seller-no@test.test', 'Seller No');

        $this->actingAs($buyer)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($seller)->get(route('admin.users'))->assertForbidden();
    }
}
