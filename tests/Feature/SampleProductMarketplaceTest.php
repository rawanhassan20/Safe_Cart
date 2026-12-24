<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SampleProductMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private function makeSeller(string $email = 'seller@test.test'): User
    {
        $seller = User::create([
            'name' => 'Test Seller',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'manual_review',
            'verified_at' => now(),
        ]);
        return $seller->fresh();
    }

    private function makeBuyer(string $email = 'buyer@test.test'): User
    {
        return User::create([
            'name' => 'Test Buyer',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'buyer',
        ]);
    }

    private function makeSampleProduct(User $seller): Product
    {
        return Product::create([
            'seller_id' => $seller->id,
            'title' => 'CeraVe Hydrating Cleanser (Sample)',
            'description' => 'Sample demo listing for Safe Cart marketplace testing.',
            'price' => 350.00,
            'condition' => 'new',
            'is_sample' => true,
        ]);
    }

    public function test_buyer_can_create_transaction_for_sample_product(): void
    {
        $seller = $this->makeSeller('demo-seller@safecart.test');
        $buyer = $this->makeBuyer();
        $product = $this->makeSampleProduct($seller);

        $response = $this->actingAs($buyer)->post(route('transactions.buySample', $product), [
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
        ]);

        $transaction = Transaction::first();
        $this->assertNotNull($transaction);
        $response->assertRedirect(route('transactions.show', $transaction));
        $this->assertEquals('pending_agreement', $transaction->status);
        $this->assertEquals($product->id, $transaction->product_id);
    }

    public function test_buyer_purchase_records_correct_seller_and_buyer(): void
    {
        $seller = $this->makeSeller('demo-seller2@safecart.test');
        $buyer = $this->makeBuyer('buyer2@test.test');
        $product = $this->makeSampleProduct($seller);

        $this->actingAs($buyer)->post(route('transactions.buySample', $product), [
            'expected_delivery_date' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $this->assertEquals($seller->id, $transaction->seller_id);
        $this->assertEquals($buyer->id, $transaction->buyer_id);
        $this->assertEquals($product->id, $transaction->product_id);
        $this->assertEquals($product->title, $transaction->title);
        $this->assertEquals($product->description, $transaction->description);
        $this->assertEquals('350.00', $transaction->amount);
        $this->assertNotNull($transaction->token);
        $this->assertNotNull($transaction->delivery);
    }

    public function test_buyer_cannot_purchase_non_sample_product_through_buyer_route(): void
    {
        $seller = $this->makeSeller('real-seller@test.test');
        $buyer = $this->makeBuyer('buyer3@test.test');
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Real Seller Product',
            'description' => 'Not a sample product.',
            'price' => 100.00,
            'condition' => 'new',
            'is_sample' => false,
        ]);

        $this->actingAs($buyer)->post(route('transactions.buySample', $product), [
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
        ])->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_seller_cannot_use_buyer_purchase_route(): void
    {
        $demoSeller = $this->makeSeller('demo-seller3@safecart.test');
        $seller = $this->makeSeller('seller2@test.test');
        $product = $this->makeSampleProduct($demoSeller);

        $this->actingAs($seller)->post(route('transactions.buySample', $product), [
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
        ])->assertForbidden();

        $this->assertDatabaseCount('transactions', 0);
    }

    public function test_existing_seller_created_transaction_workflow_still_works(): void
    {
        $seller = $this->makeSeller('seller4@test.test');
        $buyer = $this->makeBuyer('buyer4@test.test');

        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Seller Own Product',
            'description' => 'Regular product',
            'price' => 50.00,
            'condition' => 'new',
            'is_sample' => false,
        ]);

        $response = $this->actingAs($seller)->post(route('transactions.store'), [
            'product_id' => $product->id,
            'title' => 'Seller Own Product',
            'description' => 'Regular product',
            'amount' => 50.00,
            'expected_delivery_date' => now()->addDays(4)->toDateString(),
            'conditions' => 'Handle with care',
        ]);

        $transaction = Transaction::firstOrFail();
        $response->assertRedirect(route('transactions.show', $transaction));
        $this->assertEquals($seller->id, $transaction->seller_id);
        $this->assertNull($transaction->buyer_id);
        $this->assertEquals('pending_agreement', $transaction->status);

        // Buyer can still join via token and accept as before.
        $this->actingAs($buyer)->get(route('transactions.byToken', $transaction->token))->assertOk();
        $this->assertEquals($buyer->id, $transaction->fresh()->buyer_id);

        $this->actingAs($buyer)->post(route('transactions.accept', $transaction->fresh()))->assertRedirect();
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);
    }
}
