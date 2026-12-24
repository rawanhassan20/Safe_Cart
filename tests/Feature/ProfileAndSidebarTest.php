<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileAndSidebarTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email, string $name, ?string $phone = null): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function makeSeller(string $email, string $name, string $type = 'individual', ?string $displayName = null): User
    {
        $seller = $this->makeUser('seller', $email, $name, '+201000000001');
        $seller->sellerProfile()->create([
            'seller_type' => $type,
            'legal_name' => $name,
            'display_name' => $displayName ?? $name,
            'contact_email' => $email,
            'contact_phone' => '+201000000001',
            'status' => 'pending',
            'verification_source' => 'none',
        ]);

        return $seller->fresh();
    }

    public function test_guest_is_redirected_from_profile(): void
    {
        $this->get(route('profile.show'))->assertRedirect(route('login'));
    }

    public function test_buyer_profile_and_buyer_only_sidebar(): void
    {
        $buyer = $this->makeUser('buyer', 'buyer@test.test', 'Buyer One', '+201111111111');

        $this->actingAs($buyer)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Buyer profile')
            ->assertSee('Buyer One')
            ->assertSee('buyer@test.test')
            ->assertSee('+201111111111')
            ->assertSee('Explore Products')
            ->assertSee('Transactions')
            ->assertSee('Logout')
            ->assertDontSee('Seller Verification')
            ->assertDontSee('Admin Dashboard');
    }

    public function test_buyer_can_update_name_and_phone_but_not_role(): void
    {
        $buyer = $this->makeUser('buyer', 'buyer2@test.test', 'Buyer Two');

        $this->actingAs($buyer)->post(route('profile.update'), [
            'name' => 'Buyer Updated',
            'phone' => '+201222222222',
            'role' => 'admin', // ignored: role is never editable here
            'email' => 'hacked@test.test',
        ])->assertRedirect(route('profile.show'))->assertSessionHas('success', 'Profile updated.');

        $buyer->refresh();
        $this->assertEquals('Buyer Updated', $buyer->name);
        $this->assertEquals('+201222222222', $buyer->phone);
        $this->assertEquals('buyer', $buyer->role);
        $this->assertEquals('buyer2@test.test', $buyer->email);
    }

    public function test_individual_seller_profile_and_seller_only_sidebar(): void
    {
        $seller = $this->makeSeller('ind@test.test', 'Individual Seller');

        $this->actingAs($seller)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Individual seller profile')
            ->assertSee('Legal name')
            ->assertSee('Individual Seller')
            ->assertSee('Individual')
            ->assertSee('ind@test.test')
            ->assertSee('+201000000001')
            ->assertSee('Verification status')
            ->assertSee('Seller Verification')
            ->assertSee('Logout')
            ->assertDontSee('Explore Products')
            ->assertDontSee('Admin Dashboard');
    }

    public function test_business_seller_profile_and_profile_update(): void
    {
        $seller = $this->makeSeller('biz@test.test', 'Glow Beauty LLC', 'business', 'Glow Beauty');

        $this->actingAs($seller)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Business seller profile')
            ->assertSee('Business / legal name')
            ->assertSee('Glow Beauty LLC')
            ->assertSee('Glow Beauty')
            ->assertSee('Business');

        $this->actingAs($seller)->post(route('profile.update'), [
            'name' => 'Glow Beauty LLC',
            'phone' => '+201333333333',
            'display_name' => 'Glow Beauty Store',
            'contact_phone' => '+201444444444',
        ])->assertRedirect(route('profile.show'));

        $seller->refresh();
        $profile = SellerProfile::where('user_id', $seller->id)->first();
        $this->assertEquals('Glow Beauty Store', $profile->display_name);
        $this->assertEquals('+201444444444', $profile->contact_phone);
        $this->assertEquals('seller', $seller->role);
    }

    public function test_admin_profile_and_admin_only_sidebar(): void
    {
        $admin = $this->makeUser('admin', 'admin@test.test', 'Admin One', '+201555555555');

        $this->actingAs($admin)->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Admin details')
            ->assertSee('Admin One')
            ->assertSee('admin@test.test')
            ->assertSee('+201555555555')
            ->assertSee('Admin Dashboard')
            ->assertSee('Users')
            ->assertSee('Seller Verification')
            ->assertSee('Logout')
            ->assertDontSee('Explore Products');
    }

    public function test_sidebar_marks_active_link(): void
    {
        $buyer = $this->makeUser('buyer', 'buyer3@test.test', 'Buyer Three');

        $html = $this->actingAs($buyer)->get(route('profile.show'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/sc-sidebar-link active[^>]*href="' . preg_quote(route('profile.show'), '/') . '"/', $html);
    }

    public function test_transaction_views_show_seller_display_name_not_buyer_label(): void
    {
        $seller = $this->makeSeller('seller-id@test.test', 'New Test Seller', 'individual', 'Glow Beauty');
        $buyer = $this->makeUser('buyer', 'buyer-id@test.test', 'Buyer Viewer');

        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Cleanser',
            'description' => 'Sample cleanser',
            'price' => 100,
            'condition' => 'new',
        ]);

        $transaction = Transaction::create([
            'token' => 'identity-token',
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'product_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'amount' => 100,
            'expected_delivery_date' => now()->addDays(5),
            'status' => 'awaiting_payment',
        ]);

        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Glow Beauty')
            ->assertDontSee('New Test Seller')
            ->assertDontSee('(buyer)');

        $this->actingAs($buyer)->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Glow Beauty')
            ->assertDontSee('New Test Seller');
    }
}
