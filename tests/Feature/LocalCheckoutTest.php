<?php

namespace Tests\Feature;

use App\Mail\DeliveryOtpMail;
use App\Models\DeliveryOtp;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalCheckoutTest extends TestCase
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

    private function makeVerifiedSeller(): User
    {
        $seller = $this->makeUser('seller', 'checkout-seller@test.test', 'Glow Store');
        $seller->sellerProfile()->create([
            'seller_type' => 'business',
            'legal_name' => 'Glow Store LLC',
            'display_name' => 'Glow Store',
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'manual_review',
            'verified_at' => now(),
        ]);

        return $seller->fresh();
    }

    private function makeAwaitingPaymentTransaction(User $seller, User $buyer, float $amount = 250.00): Transaction
    {
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Hydrating Serum',
            'description' => '30 ml serum',
            'price' => $amount,
            'condition' => 'new',
            'is_sample' => true,
        ]);

        $transaction = Transaction::create([
            'token' => 'checkout-token-' . uniqid(),
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'product_id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'amount' => $amount,
            'expected_delivery_date' => now()->addDays(4),
            'status' => 'awaiting_payment',
        ]);
        $transaction->delivery()->create(['status' => 'preparing']);

        return $transaction;
    }

    private function seedWallet(User $buyer, float $balance): Wallet
    {
        $wallet = Wallet::create(['user_id' => $buyer->id, 'balance' => $balance]);
        $wallet->ledger()->create([
            'user_id' => $buyer->id,
            'type' => 'credit',
            'amount' => $balance,
            'balance_after' => $balance,
            'note' => 'Initial wallet top-up',
        ]);

        return $wallet;
    }

    private function createVoucher(string $code, float $value, array $overrides = []): Voucher
    {
        return Voucher::create(array_merge([
            'code' => $code,
            'value' => $value,
            'is_active' => true,
        ], $overrides));
    }

    private function payWithLocalTransfer(User $buyer, Transaction $transaction): void
    {
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'local_transfer',
            'test_card_code' => Payment::TEST_CARD_APPROVED,
        ])->assertRedirect(route('transactions.show', $transaction));
    }

    private function markDelivered(User $seller, Transaction $transaction): string
    {
        Mail::fake();
        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'delivered',
            'tracking_info' => 'COURIER-1',
        ])->assertRedirect();

        $code = null;
        Mail::assertSent(DeliveryOtpMail::class, function ($mail) use (&$code, $transaction) {
            $code = $mail->code;
            return $mail->hasTo($transaction->buyer->email);
        });

        return $code;
    }

    public function test_checkout_page_shows_method_forms_wallet_balance_and_no_dispute_action(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-buyer@test.test', 'Checkout Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);
        $this->seedWallet($buyer, 700.00);

        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertOk()
            ->assertSee('Checkout')
            ->assertSee('Order summary')
            ->assertSee('Hydrating Serum')
            ->assertSee('Glow Store')
            ->assertSee('checkout-seller@test.test')
            ->assertSee('EGP 250.00')
            ->assertSee('Select a payment method')
            ->assertSee('Test card code')
            ->assertSee('Voucher code')
            ->assertSee('Available balance: <strong>EGP 700.00</strong>', false)
            ->assertSee('Pay Now')
            ->assertDontSee('Open a dispute')
            ->assertDontSee('Simulate payment')
            ->assertDontSee('simulated')
            ->assertDontSee('Internal payment only')
            ->assertDontSee('card_number')
            ->assertDontSee('cvv');
    }

    public function test_local_transfer_approves_with_valid_test_code_and_shows_confirmation(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-transfer@test.test', 'Transfer Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer, 320.50);

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'local_transfer',
            'test_card_code' => Payment::TEST_CARD_APPROVED,
        ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment confirmed and held until delivery is confirmed.')
            ->assertSessionHas('payment_confirmation', function ($data) {
                return $data['method'] === 'Local Transfer / Test Card'
                    && (float) $data['amount'] === 320.50
                    && str_starts_with($data['reference'], 'SC-');
            });

        $payment = Payment::where('transaction_id', $transaction->id)->firstOrFail();
        $this->assertEquals('local_transfer', $payment->method);
        $this->assertEquals('held', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertEquals('paid', $transaction->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_local_transfer_declines_and_rejects_invalid_test_codes(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-decline@test.test', 'Decline Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);

        // Missing test code fails validation.
        $this->actingAs($buyer)->post(route('payments.process', $transaction), ['method' => 'local_transfer'])
            ->assertSessionHasErrors('test_card_code');

        // Arbitrary test code (including a real-looking card number) is rejected.
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'local_transfer',
            'test_card_code' => '4242424242424242',
        ])->assertSessionHasErrors('test_card_code');

        // Approved test code for decline shows a clear failure state and records nothing.
        $this->actingAs($buyer)->from(route('payments.show', $transaction))
            ->post(route('payments.process', $transaction), [
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_DECLINED,
            ])
            ->assertRedirect(route('payments.show', $transaction))
            ->assertSessionHasErrors('test_card_code', 'Test payment was declined. No payment was recorded.');

        $this->assertDatabaseCount('payments', 0);
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);
    }

    #[DataProvider('voucherFailureProvider')]
    public function test_voucher_rejects_invalid_codes(array $voucherOverrides, string $submittedCode, string $error): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-vfail@test.test', 'Voucher Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer, 250.00);

        if ($voucherOverrides) {
            $this->createVoucher('SAVE250', 250.00, $voucherOverrides);
        }

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'voucher',
            'voucher_code' => $submittedCode,
        ])->assertSessionHasErrors('voucher_code', $error);

        $this->assertDatabaseCount('payments', 0);
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);
        if ($voucherOverrides) {
            if (isset($voucherOverrides['used_at'])) {
                $this->assertNotNull(Voucher::firstOrFail()->used_at);
            } else {
                $this->assertNull(Voucher::firstOrFail()->used_at);
            }
        }
    }

    public static function voucherFailureProvider(): array
    {
        return [
            'missing code' => [[], '', 'The voucher code field is required.'],
            'unknown code' => [[], 'NOPE123', 'Voucher code not found.'],
            'inactive' => [['is_active' => false], 'SAVE250', 'This voucher is not active.'],
            'expired' => [['expires_at' => now()->subDay()], 'SAVE250', 'This voucher has expired.'],
            'already used' => [['used_at' => now()], 'SAVE250', 'This voucher has already been used.'],
            'insufficient value' => [['value' => 100.00], 'SAVE250', 'This voucher value is less than the transaction amount.'],
        ];
    }

    public function test_valid_voucher_is_marked_used_only_after_payment_and_cannot_be_reused(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-voucher@test.test', 'Voucher Buyer');
        $otherBuyer = $this->makeUser('buyer', 'checkout-voucher2@test.test', 'Second Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer, 250.00);
        $second = $this->makeAwaitingPaymentTransaction($seller, $otherBuyer, 250.00);
        $voucher = $this->createVoucher('save250', 300.00);

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'voucher',
            'voucher_code' => '  save250  ',
        ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment confirmed and held until delivery is confirmed.')
            ->assertSessionHas('payment_confirmation', fn ($data) => $data['method'] === 'Safe Cart Voucher');

        $payment = $transaction->fresh()->payment;
        $this->assertEquals('voucher', $payment->method);
        $this->assertEquals('held', $payment->status);
        $voucher->refresh();
        $this->assertNotNull($voucher->used_at);
        $this->assertEquals($buyer->id, $voucher->used_by_id);
        $this->assertEquals($payment->id, $voucher->payment_id);

        // Same voucher cannot be redeemed a second time (even on another buyer's transaction).
        $this->actingAs($otherBuyer)->post(route('payments.process', $second), [
            'method' => 'voucher',
            'voucher_code' => 'SAVE250',
        ])->assertSessionHasErrors('voucher_code', 'This voucher has already been used.');

        $this->assertDatabaseCount('payments', 1);
        $this->assertEquals('awaiting_payment', $second->fresh()->status);
    }

    public function test_voucher_concurrent_redemption_allows_only_one_payment(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyerA = $this->makeUser('buyer', 'checkout-race-a@test.test', 'Race Buyer A');
        $buyerB = $this->makeUser('buyer', 'checkout-race-b@test.test', 'Race Buyer B');
        $first = $this->makeAwaitingPaymentTransaction($seller, $buyerA, 100.00);
        $second = $this->makeAwaitingPaymentTransaction($seller, $buyerB, 100.00);
        $this->createVoucher('ONCE100', 100.00);

        $results = [];
        foreach ([[$buyerA, $first], [$buyerB, $second]] as [$buyer, $transaction]) {
            $results[] = $this->actingAs($buyer)->post(route('payments.process', $transaction), [
                'method' => 'voucher',
                'voucher_code' => 'ONCE100',
            ])->status();
        }

        $this->assertEquals([302, 302], $results);
        $paid = Transaction::whereIn('id', [$first->id, $second->id])->where('status', 'paid')->count();
        $this->assertEquals(1, $paid);
        $this->assertEquals(1, Voucher::whereNotNull('used_at')->count());
        $this->assertEquals(1, Payment::count());
    }

    public function test_wallet_deducts_exact_amount_records_ledger_and_prevents_duplicate_deduction(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-wallet@test.test', 'Wallet Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer, 320.50);
        $wallet = $this->seedWallet($buyer, 700.00);

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'wallet',
        ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'EGP 320.50 was deducted from your Safe Cart Wallet.')
            ->assertSessionHas('payment_confirmation', fn ($data) => $data['method'] === 'Safe Cart Wallet');

        $payment = $transaction->fresh()->payment;
        $this->assertEquals('wallet', $payment->method);
        $this->assertEquals('held', $payment->status);
        $this->assertEquals('379.50', $wallet->fresh()->balance);
        $this->assertEquals(1, WalletTransaction::where('type', 'debit')->count());
        $debit = WalletTransaction::where('type', 'debit')->firstOrFail();
        $this->assertEquals('320.50', $debit->amount);
        $this->assertEquals('379.50', $debit->balance_after);
        $this->assertEquals($payment->id, $debit->payment_id);

        // A second checkout attempt must not debit again.
        $this->actingAs($buyer)->post(route('payments.process', $transaction), ['method' => 'wallet'])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment already recorded (held). No further payment is due.');

        $this->assertEquals('379.50', $wallet->fresh()->balance);
        $this->assertEquals(1, WalletTransaction::where('type', 'debit')->count());
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_wallet_rejects_insufficient_balance_without_deducting(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-poor@test.test', 'Low Balance Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer, 250.00);
        $wallet = $this->seedWallet($buyer, 100.00);

        $this->actingAs($buyer)->from(route('payments.show', $transaction))
            ->post(route('payments.process', $transaction), ['method' => 'wallet'])
            ->assertRedirect(route('payments.show', $transaction))
            ->assertSessionHasErrors('method', 'Insufficient Safe Cart Wallet balance.');

        $this->assertEquals('100.00', $wallet->fresh()->balance);
        $this->assertEquals(0, WalletTransaction::where('type', 'debit')->count());
        $this->assertDatabaseCount('payments', 0);
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);
    }

    public function test_invalid_method_is_rejected(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-bad@test.test', 'Bad Method Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);

        $this->actingAs($buyer)->post(route('payments.process', $transaction))
            ->assertSessionHasErrors('method');
        $this->actingAs($buyer)->post(route('payments.process', $transaction), ['method' => 'visa_card'])
            ->assertSessionHasErrors('method');
        $this->actingAs($buyer)->post(route('payments.process', $transaction), ['method' => 'external_gateway'])
            ->assertSessionHasErrors('method');

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_other_users_cannot_pay_someone_elses_transaction(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-owner@test.test', 'Owner Buyer');
        $otherBuyer = $this->makeUser('buyer', 'checkout-other@test.test', 'Other Buyer');
        $admin = $this->makeUser('admin', 'checkout-admin@test.test', 'Admin User');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);

        foreach ([$otherBuyer, $seller, $admin] as $user) {
            $this->actingAs($user)->get(route('payments.show', $transaction))->assertForbidden();
            $this->actingAs($user)->post(route('payments.process', $transaction), [
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_APPROVED,
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);
    }

    public function test_otp_controls_appear_only_after_seller_marks_delivered_and_option_a_releases_payment(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-otp-ui@test.test', 'OTP Buyer');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);
        $this->payWithLocalTransfer($buyer, $transaction);

        // Before delivery: no OTP input and no delivery confirmation options.
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('name="otp"', false)
            ->assertDontSee('Have you received your order, and is everything okay?')
            ->assertDontSee('Open a dispute');
        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'shipped',
        ])->assertRedirect();
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('name="otp"', false)
            ->assertDontSee('Have you received your order, and is everything okay?');

        // Seller marks Delivered: buyer sees both options.
        $code = $this->markDelivered($seller, $transaction);
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Have you received your order, and is everything okay?')
            ->assertSee('Option A — Yes, everything is okay')
            ->assertSee('Option B — No, I have a problem')
            ->assertSee('name="otp"', false)
            ->assertSee('Open a dispute')
            ->assertDontSee($code, false);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), ['otp' => $code])
            ->assertRedirect()
            ->assertSessionHas('success', 'Delivery confirmed. Transaction completed and payment released.');

        $fresh = $transaction->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertEquals('delivered', $fresh->delivery->status);
        $this->assertNotNull($fresh->delivery->confirmed_at);
        $this->assertEquals('released', $fresh->payment->status);
        $this->assertNotNull($fresh->payment->released_at);

        // After OTP confirmation the buyer cannot open a new dispute.
        $this->actingAs($buyer)->get(route('disputes.create', $transaction))->assertStatus(422);
        $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Too late',
            'description' => 'Already confirmed.',
        ])->assertStatus(422);
        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_option_b_buyer_can_open_dispute_with_evidence_before_otp_and_admin_only_resolves(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-dispute-ui@test.test', 'Dispute Buyer');
        $admin = $this->makeUser('admin', 'checkout-resolver@test.test', 'Admin');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);
        $this->payWithLocalTransfer($buyer, $transaction);
        $code = $this->markDelivered($seller, $transaction);

        // Dispute form includes evidence upload.
        $this->actingAs($buyer)->get(route('disputes.create', $transaction))
            ->assertOk()
            ->assertSee('name="evidence"', false);

        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwcJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAD8AKp//2Q==');
        $file = UploadedFile::fake()->createWithContent('proof.jpg', $jpeg);
        $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Item damaged',
            'description' => 'Arrived damaged.',
            'evidence' => $file,
            'evidence_note' => 'Photo of damage',
        ])->assertRedirect();
        $dispute = Dispute::firstOrFail();
        $this->assertDatabaseHas('dispute_evidence', ['dispute_id' => $dispute->id, 'note' => 'Photo of damage']);

        // Payment stays held; OTP confirmation is blocked while the dispute is open.
        $this->assertEquals('held', $transaction->fresh()->payment->status);
        $this->assertEquals('disputed', $transaction->fresh()->status);
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), ['otp' => $code])
            ->assertStatus(422);
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('name="otp"', false);

        // Seller cannot open or resolve disputes; only admin decides.
        $this->actingAs($seller)->get(route('disputes.create', $transaction))->assertForbidden();
        $this->actingAs($seller)->post(route('disputes.store', $transaction), [
            'title' => 'Seller dispute',
            'description' => 'Not allowed.',
        ])->assertForbidden();
        $this->actingAs($seller)->post(route('disputes.resolve', $dispute), [
            'decision' => 'release_seller',
            'admin_notes' => 'Not allowed.',
        ])->assertForbidden();
        $this->actingAs($buyer)->post(route('disputes.resolve', $dispute), [
            'decision' => 'refund_buyer',
            'admin_notes' => 'Not allowed.',
        ])->assertForbidden();
        $this->assertEquals('held', $transaction->fresh()->payment->status);

        $this->actingAs($admin)->post(route('disputes.resolve', $dispute), [
            'decision' => 'refund_buyer',
            'admin_notes' => 'Evidence supports refund.',
        ])->assertRedirect();
        $this->assertEquals('refunded', $transaction->fresh()->payment->status);
        $this->assertEquals('cancelled', $transaction->fresh()->status);
    }

    public function test_marketplace_purchase_supports_all_checkout_methods_and_post_delivery(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-market@test.test', 'Market Buyer');
        $this->seedWallet($buyer, 500.00);
        $voucher = $this->createVoucher('MARKET200', 200.00);
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Marketplace Cleanser',
            'description' => 'Gentle cleanser',
            'price' => 180,
            'condition' => 'new',
            'is_sample' => true,
        ]);

        $this->actingAs($buyer)->post(route('transactions.buySample', $product), [
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
        ])->assertRedirect();
        $transaction = Transaction::firstOrFail();
        $this->actingAs($buyer)->post(route('transactions.accept', $transaction))->assertRedirect();

        $this->actingAs($buyer)->post(route('payments.process', $transaction), ['method' => 'wallet'])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'EGP 180.00 was deducted from your Safe Cart Wallet.');
        $this->assertEquals('320.00', $buyer->wallet->fresh()->balance);
        $this->assertEquals('held', $transaction->fresh()->payment->status);
        $this->assertNull($voucher->fresh()->used_at);

        $code = $this->markDelivered($seller, $transaction);
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), ['otp' => $code])
            ->assertRedirect();
        $this->assertEquals('completed', $transaction->fresh()->status);
        $this->assertEquals('released', $transaction->fresh()->payment->status);
    }

    public function test_external_link_transaction_supports_voucher_wallet_and_post_delivery(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-ext@test.test', 'External Buyer');
        $this->seedWallet($buyer, 1000.00);
        $voucher = $this->createVoucher('EXT275', 275.00);

        $this->actingAs($buyer)->post(route('transactions.external.store'), [
            'external_url' => 'https://example.com/product/serum',
            'title' => 'External Serum',
            'amount' => 275,
            'seller_id' => $seller->id,
            'expected_delivery_date' => now()->addDays(5)->toDateString(),
        ])->assertRedirect();
        $transaction = Transaction::firstOrFail();
        $this->actingAs($buyer)->post(route('transactions.accept', $transaction))->assertRedirect();

        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertOk()
            ->assertSee('External Serum')
            ->assertSee('View product')
            ->assertSee('EGP 1,000.00')
            ->assertDontSee('Open a dispute');

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'voucher',
            'voucher_code' => 'EXT275',
        ])->assertRedirect(route('transactions.show', $transaction));
        $this->assertEquals('voucher', $transaction->fresh()->payment->method);
        $this->assertEquals('held', $transaction->fresh()->payment->status);
        $this->assertNotNull($voucher->fresh()->used_at);
        $this->assertEquals('1000.00', $buyer->wallet->fresh()->balance);

        $code = $this->markDelivered($seller, $transaction);
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Have you received your order, and is everything okay?');
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), ['otp' => $code])
            ->assertRedirect();
        $this->assertEquals('completed', $transaction->fresh()->status);
        $this->assertEquals('released', $transaction->fresh()->payment->status);
    }

    #[DataProvider('disputeDecisionProvider')]
    public function test_admin_dispute_resolution_settles_local_payment(string $decision, string $expectedPaymentStatus, string $expectedTransactionStatus): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'checkout-dispute@test.test', 'Dispute Buyer');
        $admin = $this->makeUser('admin', 'checkout-admin2@test.test', 'Dispute Admin');
        $transaction = $this->makeAwaitingPaymentTransaction($seller, $buyer);
        $this->payWithLocalTransfer($buyer, $transaction);
        $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Item damaged',
            'description' => 'Arrived damaged.',
        ])->assertRedirect();
        $dispute = $transaction->fresh()->disputes()->first();

        $this->actingAs($admin)->post(route('disputes.resolve', $dispute), [
            'decision' => $decision,
            'admin_notes' => 'Reviewed the case.',
        ])->assertRedirect();

        $this->assertEquals('resolved', $dispute->fresh()->status);
        $this->assertEquals($expectedPaymentStatus, $transaction->fresh()->payment->status);
        $this->assertEquals($expectedTransactionStatus, $transaction->fresh()->status);
    }

    public static function disputeDecisionProvider(): array
    {
        return [
            'refund' => ['refund_buyer', 'refunded', 'cancelled'],
            'release' => ['release_seller', 'released', 'completed'],
        ];
    }
}
