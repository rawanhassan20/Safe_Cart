<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SimulatedPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function makeSeller(string $email): User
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

    private function makeBuyer(string $email): User
    {
        return User::create([
            'name' => 'Test Buyer',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'buyer',
        ]);
    }

    private function makeTransaction(User $seller, User $buyer, float $amount = 100.00): Transaction
    {
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Test Product',
            'description' => 'A test product',
            'price' => $amount,
            'condition' => 'new',
        ]);

        return Transaction::create([
            'token' => 'test-token-' . uniqid(),
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'product_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'amount' => $amount,
            'expected_delivery_date' => now()->addDays(7),
            'conditions' => null,
            'status' => 'awaiting_payment',
        ]);
    }

    public function test_buyer_can_simulate_demo_payment(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $seller = $this->makeSeller('seller-sim@test.test');
        $buyer = $this->makeBuyer('buyer-sim@test.test');
        $transaction = $this->makeTransaction($seller, $buyer);

        $response = $this->actingAs($buyer)
            ->post(route('payments.process', $transaction), [
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_APPROVED,
            ]);

        $response->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment confirmed and held until delivery is confirmed.');

        $payment = Payment::where('transaction_id', $transaction->id)->first();
        $this->assertNotNull($payment);
        $this->assertEquals('local_transfer', $payment->method);
        $this->assertEquals('held', $payment->status);
        $this->assertEquals($buyer->id, $payment->payer_id);
        $this->assertEquals((float) $transaction->amount, (float) $payment->amount);
        $this->assertStringStartsWith('SC-', $payment->reference);
        $this->assertNotNull($payment->paid_at);

        $this->assertEquals('paid', $transaction->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_duplicate_simulation_prevented(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $seller = $this->makeSeller('seller-sim2@test.test');
        $buyer = $this->makeBuyer('buyer-sim2@test.test');
        $transaction = $this->makeTransaction($seller, $buyer);

        // First checkout creates the payment.
        $this->actingAs($buyer)
            ->post(route('payments.process', $transaction), [
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_APPROVED,
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        // Resubmitting must not create a second payment.
        $this->actingAs($buyer)
            ->post(route('payments.process', $transaction))
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment already recorded (held). No further payment is due.');

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_wrong_buyer_forbidden(): void
    {
        $seller = $this->makeSeller('seller-sim3@test.test');
        $buyer = $this->makeBuyer('buyer-sim3@test.test');
        $other = $this->makeBuyer('other-sim@test.test');
        $transaction = $this->makeTransaction($seller, $buyer);

        $response = $this->actingAs($other)
            ->post(route('payments.process', $transaction));

        $response->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_invalid_transaction_status(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $seller = $this->makeSeller('seller-sim4@test.test');
        $buyer = $this->makeBuyer('buyer-sim4@test.test');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['status' => 'pending_agreement']);

        $response = $this->actingAs($buyer)
            ->post(route('payments.process', $transaction));

        $response->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('error', 'Payment is only available after the agreement is accepted.');
        $this->assertDatabaseCount('payments', 0);
        $this->assertEquals('pending_agreement', $transaction->fresh()->status);
    }
}
