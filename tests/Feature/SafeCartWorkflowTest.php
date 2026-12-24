<?php

namespace Tests\Feature;

use App\Mail\DeliveryOtpMail;
use App\Models\AppNotification;
use App\Models\DeliveryOtp;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SafeCartWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '@test.test',
            'password' => Hash::make('password'),
            'role' => $role,
        ]);

        // Test sellers act as really verified (manual_review) so workflow tests can sell.
        if ($role === 'seller') {
            $user->sellerProfile()->create([
                'seller_type' => 'individual',
                'legal_name' => $user->name,
                'display_name' => $user->name,
                'contact_email' => $user->email,
                'status' => 'verified',
                'verification_source' => 'manual_review',
                'verified_at' => now(),
            ]);
        }

        return $user;
    }

    // A seller with a pending SellerProfile (no verification request yet).
    private function makePendingSeller(string $email): User
    {
        $seller = User::create([
            'name' => 'Pending Seller',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'pending',
            'verification_source' => 'none',
        ]);
        return $seller->fresh();
    }

    private function makeTransaction($seller, $buyer = null): Transaction
    {
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Test Phone',
            'description' => 'A phone',
            'price' => 100,
            'condition' => 'new',
        ]);

        return Transaction::create([
            'token' => 'test-token-123',
            'seller_id' => $seller->id,
            'buyer_id' => $buyer?->id,
            'product_id' => $product->id,
            'title' => 'Test Phone',
            'description' => 'A phone',
            'amount' => 100,
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
            'status' => $buyer ? 'pending_agreement' : 'pending_agreement',
        ]);
    }

    // Paid transaction with a delivery record, ready for seller delivery updates.
    private function makePaidTransaction($seller, $buyer, string $deliveryStatus = 'preparing'): Transaction
    {
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['status' => 'paid']);
        $transaction->delivery()->create(['status' => $deliveryStatus]);

        return $transaction->fresh();
    }

    private function deliveryNotificationsFor($buyer): int
    {
        return AppNotification::where('user_id', $buyer->id)->where('title', 'Delivery update')->count();
    }

    // Seller marks a shipped order delivered; returns [transaction, plainCode, otpRow, sentMail].
    private function deliveredTransactionWithOtp($seller, $buyer): array
    {
        Mail::fake();
        $transaction = $this->makePaidTransaction($seller, $buyer, 'shipped');

        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'delivered',
                'tracking_info' => 'Courier 9',
            ])->assertRedirect(route('transactions.show', $transaction));

        $code = null;
        $sentMail = null;
        Mail::assertSent(DeliveryOtpMail::class, function ($mail) use (&$code, &$sentMail, $buyer) {
            $code = $mail->code;
            $sentMail = $mail;
            return $mail->hasTo($buyer->email);
        });

        return [$transaction->fresh(), $code, DeliveryOtp::latest()->first(), $sentMail];
    }

    public function test_guest_is_redirected_from_dashboard(): void
    {
        $this->get('/buyer/dashboard')->assertRedirect('/login');
    }

    public function test_buyer_cannot_access_seller_or_admin_pages(): void
    {
        $buyer = $this->makeUser('buyer');

        $this->actingAs($buyer)->get('/seller/dashboard')->assertForbidden();
        $this->actingAs($buyer)->get('/admin')->assertForbidden();
        $this->actingAs($buyer)->get('/products/create')->assertForbidden();
    }

    public function test_full_happy_path_transaction_to_completion(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);

        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makeTransaction($seller);
        $this->assertNull($transaction->buyer_id);

        // Seller creates delivery record via store flow shape (ensure exists)
        $transaction->delivery()->create(['status' => 'preparing']);

        // Buyer opens the shared link -> becomes the buyer
        $this->actingAs($buyer)->get('/t/test-token-123')->assertOk();
        $this->assertEquals($buyer->id, $transaction->fresh()->buyer_id);

        // Buyer accepts
        $this->actingAs($buyer)->post(route('transactions.accept', $transaction), [
                '_token' => csrf_token(),
            ])
            ->assertRedirect();
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);

        // Buyer opens the checkout page
        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertOk()
            ->assertSee('Pay Now')
            ->assertSee('Select a payment method')
            ->assertDontSee('card_number')
            ->assertDontSee('card_name')
            ->assertDontSee('cvv');

        // Buyer confirms local checkout -> held, transaction paid
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
                '_token' => csrf_token(),
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_APPROVED,
            ])
            ->assertRedirect(route('transactions.show', $transaction));
        $transactionWithPayment = $transaction->fresh()->load('payment');
        $this->assertEquals('paid', $transactionWithPayment->status);
        $this->assertEquals('held', $transactionWithPayment->payment->status);
        $this->assertEquals('local_transfer', $transactionWithPayment->payment->method);

        // Seller ships
        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'shipped',
            'tracking_info' => 'Courier 123',
        ]);
        $this->assertEquals('shipped', $transaction->fresh()->status);

        // Seller marks delivered -> OTP is generated (hash only) and emailed to the buyer.
        Mail::fake();
        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'delivered',
            'tracking_info' => 'Courier 123',
        ]);
        $this->assertEquals('delivered', $transaction->fresh()->delivery->status);

        $code = null;
        Mail::assertSent(DeliveryOtpMail::class, function ($mail) use (&$code, $buyer) {
            $code = $mail->code;
            return $mail->hasTo($buyer->email);
        });
        $this->assertEquals(6, strlen($code));
        $otpRow = DeliveryOtp::latest()->first();
        $this->assertNotEquals($code, $otpRow->code_hash);
        $this->assertTrue(Hash::check($code, $otpRow->code_hash));
        $this->assertEquals($buyer->id, $otpRow->buyer_id);
        $this->assertEquals($transaction->id, $otpRow->transaction_id);

        // The code is emailed, never displayed on the buyer's page.
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('A confirmation code was sent to your email')
            ->assertSee($buyer->email)
            ->assertDontSee($code, false);

        // Wrong code fails (and counts as an attempt); right code completes + releases the simulated payment.
        $wrongCode = $code === '000000' ? '111111' : '000000';
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $wrongCode,
        ])->assertStatus(422);
        $this->assertEquals(1, $otpRow->fresh()->attempts);
        $this->assertNotEquals('completed', $transaction->fresh()->status);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertRedirect();
        $this->assertNotNull($otpRow->fresh()->used_at);

        $this->assertEquals('completed', $transaction->fresh()->status);
        $this->assertEquals('released', $transaction->fresh()->payment->status);

        // Duplicate confirmation is prevented
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertStatus(422);
    }

    public function test_other_buyer_cannot_accept_someone_elses_transaction(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $other = User::create([
            'name' => 'Other', 'email' => 'other@test.test',
            'password' => Hash::make('password'), 'role' => 'buyer',
        ]);
        $transaction = $this->makeTransaction($seller, $buyer);

        $this->actingAs($other)->post(route('transactions.accept', $transaction), [
                '_token' => csrf_token(),
            ])->assertForbidden();
        $this->actingAs($other)->get('/t/test-token-123')->assertForbidden();
    }

    public function test_dispute_blocks_otp_and_admin_refund_settles_as_refunded(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $admin = $this->makeUser('admin');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->delivery()->create(['status' => 'shipped']);

        // Move to paid/shipped with held payment
        $transaction->update(['status' => 'shipped']);
        $transaction->payment()->create([
            'payer_id' => $buyer->id,
            'amount' => 100,
            'method' => 'demo',
            'reference' => 'DEMO-TEST1',
            'status' => 'held',
            'paid_at' => now(),
        ]);

        // Buyer opens dispute with evidence
        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwcJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAD8AKp//2Q==');
        $file = UploadedFile::fake()->createWithContent('proof.jpg', $jpeg);
        $response = $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Not received',
            'description' => 'The item never arrived.',
            'evidence' => $file,
            'evidence_note' => 'Screenshot',
        ]);
        $response->assertRedirect();
        $this->assertEquals('disputed', $transaction->fresh()->status);
        $this->assertDatabaseHas('dispute_evidence', ['note' => 'Screenshot']);

        $dispute = $transaction->fresh()->disputes()->first();

        // OTP request + confirm are blocked while dispute is open
        $this->actingAs($buyer)->post(route('transactions.requestOtp', $transaction))->assertStatus(422);

        // Seller responds
        $this->actingAs($seller)->post(route('disputes.respond', $dispute), [
            'message' => 'It was shipped, tracking attached.',
        ])->assertRedirect();
        $this->assertDatabaseHas('dispute_messages', ['message' => 'It was shipped, tracking attached.']);

        // Non-admin cannot resolve
        $this->actingAs($seller)->post(route('disputes.resolve', $dispute), [
            'decision' => 'refund_buyer', 'admin_notes' => 'x',
        ])->assertForbidden();

        // Admin refunds buyer
        $this->actingAs($admin)->post(route('disputes.resolve', $dispute), [
            'decision' => 'refund_buyer',
            'admin_notes' => 'No delivery proof. Refund buyer.',
        ])->assertRedirect();

        $this->assertEquals('resolved', $dispute->fresh()->status);
        $this->assertEquals('refunded', $transaction->fresh()->payment->status);
        $this->assertEquals('cancelled', $transaction->fresh()->status);
    }

    public function test_seller_creates_product_and_transaction(): void
    {
        $seller = $this->makeUser('seller');

        $this->actingAs($seller)->post(route('products.store'), [
            'title' => 'Chair',
            'description' => 'Wooden chair',
            'price' => 40,
            'condition' => 'used',
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['title' => 'Chair', 'seller_id' => $seller->id]);
        $product = Product::first();

        $this->actingAs($seller)->post(route('transactions.store'), [
            'product_id' => $product->id,
            'title' => 'Chair',
            'description' => 'Wooden chair',
            'amount' => 40,
            'expected_delivery_date' => now()->addDays(2)->toDateString(),
            'conditions' => 'Pickup only',
        ])->assertRedirect();

        $this->assertDatabaseHas('transactions', ['title' => 'Chair', 'amount' => 40]);
        $this->assertNotEmpty(Transaction::first()->token);
        $this->assertNotNull(Transaction::first()->delivery);
    }

    public function test_already_paid_buyer_revisit_redirects_without_duplicate_payment(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['status' => 'awaiting_payment']);

        // First (successful) local checkout.
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
                '_token' => csrf_token(),
                'method' => 'local_transfer',
                'test_card_code' => Payment::TEST_CARD_APPROVED,
            ])
            ->assertRedirect(route('transactions.show', $transaction));
        $transactionWithPayment = $transaction->fresh()->load('payment');
        $paymentId = $transactionWithPayment->payment->id;
        $reference = $transactionWithPayment->payment->reference;
        $this->assertEquals('paid', $transactionWithPayment->status);

        // Revisiting the payment page must not 422 and must not pay again.
        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment already recorded (held). No further payment is due.');

        // Resubmitting the payment form must not create a second payment.
        $this->actingAs($buyer)->post(route('payments.process', $transaction))
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Payment already recorded (held). No further payment is due.');

        $this->assertEquals(1, Payment::count());
        $this->assertEquals($paymentId, $transactionWithPayment->payment->id);
        $this->assertEquals($reference, $transactionWithPayment->payment->reference);
        $this->assertEquals('paid', $transactionWithPayment->status);
        $this->assertEquals('held', $transactionWithPayment->payment->status);
    }

    public function test_payment_invalid_status_friendly_error_and_other_buyer_forbidden(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $other = User::create([
            'name' => 'Other', 'email' => 'other@test.test',
            'password' => Hash::make('password'), 'role' => 'buyer',
        ]);
        $transaction = $this->makeTransaction($seller, $buyer);
        $this->assertEquals('pending_agreement', $transaction->status);

        // Assigned buyer, wrong status: friendly redirect, no 422 page, no payment.
        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('error', 'Payment is only available after the agreement is accepted.');

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
                '_token' => csrf_token(),
            ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('error', 'Payment is only available after the agreement is accepted.');

        // Another invalid status behaves the same way.
        $transaction->update(['status' => 'rejected']);
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
                '_token' => csrf_token(),
            ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('error', 'Payment is only available after the agreement is accepted.');

        $this->assertEquals(0, Payment::count());
        $this->assertEquals('rejected', $transaction->fresh()->status);

        // Ownership check is unchanged: another buyer still gets 403.
        $this->actingAs($other)->get(route('payments.show', $transaction))->assertForbidden();
        $this->actingAs($other)->post(route('payments.process', $transaction))->assertForbidden();
        $this->assertEquals(0, Payment::count());
    }

    public function test_seller_sees_four_visible_delivery_status_radio_options(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'preparing');

        $response = $this->actingAs($seller)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Preparing')
            ->assertSee('Shipped')
            ->assertSee('Out for Delivery')
            ->assertSee('Delivered')
            ->assertDontSee('<select', false);

        // Radio inputs with the endpoint values; current status pre-checked.
        $this->assertStringContainsString('name="delivery_status"', $response->getContent());
        $this->assertStringContainsString('value="preparing"', $response->getContent());
        $this->assertStringContainsString('value="shipped"', $response->getContent());
        $this->assertStringContainsString('value="out_for_delivery"', $response->getContent());
        $this->assertStringContainsString('value="delivered"', $response->getContent());
        $this->assertMatchesRegularExpression('/value="preparing"\s+checked/', $response->getContent());
    }

    public function test_seller_can_change_delivery_status_to_shipped(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'preparing');

        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'shipped',
                'tracking_info' => 'Courier 123',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Delivery status updated to Shipped.');

        $this->assertEquals('shipped', $transaction->fresh()->delivery->status);
        $this->assertEquals('Courier 123', $transaction->fresh()->delivery->tracking_info);
        $this->assertEquals('shipped', $transaction->fresh()->status);
        $this->assertEquals(1, $this->deliveryNotificationsFor($buyer));
    }

    public function test_seller_can_change_delivery_status_to_out_for_delivery(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'shipped');

        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'out_for_delivery',
                'tracking_info' => 'Courier 123',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Delivery status updated to Out for Delivery.');

        $this->assertEquals('out_for_delivery', $transaction->fresh()->delivery->status);
        $this->assertEquals('shipped', $transaction->fresh()->status);
        $this->assertEquals(1, $this->deliveryNotificationsFor($buyer));
    }

    public function test_submitting_unchanged_delivery_informs_without_notification(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'preparing');

        // Same status + same (empty) tracking: informational only, no buyer notification.
        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'preparing',
                'tracking_info' => '',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('info', 'No changes submitted. Delivery status remains Preparing.')
            ->assertSessionMissing('success');

        $this->assertEquals('preparing', $transaction->fresh()->delivery->status);
        $this->assertEquals('paid', $transaction->fresh()->status);
        $this->assertEquals(0, $this->deliveryNotificationsFor($buyer));

        // Same status but new tracking info IS meaningful: notify the buyer.
        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'preparing',
                'tracking_info' => 'NEW-TRACK-1',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Tracking information updated.');

        $this->assertEquals('NEW-TRACK-1', $transaction->fresh()->delivery->tracking_info);
        $this->assertEquals(1, $this->deliveryNotificationsFor($buyer));
    }

    public function test_delivery_update_security_restrictions_remain_intact(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $otherSeller = User::create([
            'name' => 'Other Seller', 'email' => 'other-seller@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $transaction = $this->makePaidTransaction($seller, $buyer, 'preparing');

        // Another seller cannot update someone else's delivery.
        $this->actingAs($otherSeller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'shipped', 'tracking_info' => 'X',
        ])->assertForbidden();

        // The buyer cannot use the seller-only endpoint.
        $this->actingAs($buyer)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'shipped', 'tracking_info' => 'X',
        ])->assertForbidden();

        // Invalid status values are still rejected by validation.
        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'bogus', 'tracking_info' => 'X',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHasErrors('delivery_status');

        $this->assertEquals('preparing', $transaction->fresh()->delivery->status);
        $this->assertEquals(0, $this->deliveryNotificationsFor($buyer));

        // An open dispute still blocks delivery updates entirely.
        $transaction->disputes()->create([
            'opened_by' => $buyer->id,
            'title' => 'Problem',
            'description' => 'Something is wrong.',
            'status' => 'open',
        ]);
        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'shipped', 'tracking_info' => 'X',
        ])->assertStatus(422);

        $this->assertEquals('preparing', $transaction->fresh()->delivery->status);
        $this->assertEquals(0, $this->deliveryNotificationsFor($buyer));
    }

    public function test_otp_generated_and_emailed_when_seller_marks_delivered(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp, $sentMail] = $this->deliveredTransactionWithOtp($seller, $buyer);

        // Email went to the buyer's registered address and renders with the code.
        $this->assertEquals(6, strlen($code));
        $this->assertStringContainsString($code, $sentMail->render());

        // Only a hash is stored, tied to this transaction + buyer, expiring in ~10 minutes.
        $this->assertNotEquals($code, $otp->code_hash);
        $this->assertTrue(Hash::check($code, $otp->code_hash));
        $this->assertEquals($transaction->id, $otp->transaction_id);
        $this->assertEquals($buyer->id, $otp->buyer_id);
        $this->assertNull($otp->used_at);
        $this->assertEquals(0, $otp->attempts);
        $this->assertTrue($otp->expires_at->isAfter(now()->addMinutes(9)));
        $this->assertTrue($otp->expires_at->isBefore(now()->addMinutes(11)));

        // Buyer is told a code was emailed; the code itself never appears on the page.
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('A confirmation code was sent to your email')
            ->assertSee($buyer->email)
            ->assertDontSee($code, false);
    }

    public function test_correct_otp_completes_transaction_and_notifies_both_parties(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $transaction->payment()->create([
            'payer_id' => $buyer->id,
            'amount' => 100,
            'method' => 'demo',
            'reference' => 'DEMO-OTPTEST',
            'status' => 'held',
            'paid_at' => now(),
        ]);

        $this->actingAs($buyer)->from(route('transactions.show', $transaction))
            ->post(route('transactions.confirmDelivery', $transaction), ['otp' => $code])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Delivery confirmed. Transaction completed and payment released.');

        $fresh = $transaction->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertNotNull($fresh->completed_at);
        $this->assertEquals('delivered', $fresh->delivery->status);
        $this->assertNotNull($fresh->delivery->delivered_at);
        $this->assertEquals('released', $fresh->payment->status);
        $this->assertNotNull($otp->fresh()->used_at);

        // Both parties notified, and no notification contains the code.
        foreach ([$seller, $buyer] as $party) {
            $note = AppNotification::where('user_id', $party->id)->where('title', 'Delivery confirmed')->first();
            $this->assertNotNull($note, "Missing Delivery confirmed notification for {$party->email}");
            $this->assertStringNotContainsString($code, $note->message);
        }
    }

    public function test_incorrect_otp_rejected_and_attempt_counted(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $wrongCode = $code === '000000' ? '111111' : '000000';
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $wrongCode,
        ])->assertStatus(422);

        $this->assertEquals(1, $otp->fresh()->attempts);
        $this->assertNull($otp->fresh()->used_at);
        $this->assertNotEquals('completed', $transaction->fresh()->status);

        // One wrong try does not lock the buyer out: the correct code still works.
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertRedirect();
        $this->assertEquals('completed', $transaction->fresh()->status);
    }

    public function test_expired_otp_is_rejected(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $otp->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertStatus(422);

        $this->assertNull($otp->fresh()->used_at);
        $this->assertNotEquals('completed', $transaction->fresh()->status);
    }

    public function test_reused_otp_cannot_confirm_again(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertRedirect();
        $usedAt = $otp->fresh()->used_at;
        $this->assertNotNull($usedAt);
        $this->assertEquals('completed', $transaction->fresh()->status);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertStatus(422);

        $this->assertEquals($usedAt->toDateTimeString(), $otp->fresh()->used_at->toDateTimeString());
        $this->assertEquals('completed', $transaction->fresh()->status);
    }

    public function test_unauthorized_buyer_cannot_confirm_delivery(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $other = User::create([
            'name' => 'Other', 'email' => 'other@test.test',
            'password' => Hash::make('password'), 'role' => 'buyer',
        ]);
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $this->actingAs($other)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertForbidden();

        $this->actingAs($seller)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertForbidden();

        // Nothing was consumed or counted against the real buyer's code.
        $this->assertEquals(0, $otp->fresh()->attempts);
        $this->assertNull($otp->fresh()->used_at);
        $this->assertNotEquals('completed', $transaction->fresh()->status);
    }

    public function test_confirmation_before_delivered_status_is_rejected(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'shipped');
        $transaction->update(['status' => 'shipped']);

        // Even a valid (manually seeded) code must not confirm before "delivered".
        $otp = $transaction->otps()->create([
            'buyer_id' => $buyer->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Waiting for the seller to mark this order as delivered')
            ->assertDontSee('name="otp"', false);

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => '123456',
        ])->assertStatus(422);

        $this->actingAs($buyer)->post(route('transactions.requestOtp', $transaction))
            ->assertStatus(422);

        $this->assertEquals(0, $otp->fresh()->attempts);
        $this->assertNull($otp->fresh()->used_at);
        $this->assertEquals('shipped', $transaction->fresh()->status);
    }

    public function test_otp_attempt_limit_locks_code_after_five_wrong_tries(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        [$transaction, $code, $otp] = $this->deliveredTransactionWithOtp($seller, $buyer);

        $wrongCode = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
                'otp' => $wrongCode,
            ])->assertStatus(422);
        }
        $this->assertEquals(5, $otp->fresh()->attempts);

        // Locked: even the correct code is now rejected.
        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertStatus(422);

        $this->assertNull($otp->fresh()->used_at);
        $this->assertNotEquals('completed', $transaction->fresh()->status);
    }

    public function test_failed_email_is_reported_honestly_when_marking_delivered(): void
    {
        config(['mail.default' => 'bogus-mailer']);

        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'shipped');

        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'delivered',
                'tracking_info' => 'Courier 9',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('error', 'Delivery status updated to Delivered, but the confirmation '
                . 'code could not be emailed to the buyer. They can request a new code from the transaction page.')
            ->assertSessionMissing('success');

        // Delivery was saved and a (hashed) code exists, but success was never claimed.
        $this->assertEquals('delivered', $transaction->fresh()->delivery->status);
        $otp = DeliveryOtp::where('transaction_id', $transaction->id)->latest()->first();
        $this->assertNotNull($otp);
        $this->assertNotEmpty($otp->code_hash);
        $this->assertNull($otp->used_at);
    }

    public function test_dispute_cannot_be_opened_on_completed_transaction(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $this->makeUser('admin');

        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['status' => 'completed', 'completed_at' => now()]);
        $transaction->payment()->create([
            'payer_id' => $buyer->id,
            'amount' => 100,
            'method' => 'demo',
            'reference' => 'DEMO-COMPLETED',
            'status' => 'released',
            'paid_at' => now(),
            'released_at' => now(),
        ]);
        $completedAt = $transaction->fresh()->completed_at->toDateTimeString();
        $this->assertEquals(0, AppNotification::count());

        $payload = ['title' => 'Too late', 'description' => 'Trying to dispute a completed order.'];

        // Buyer is rejected because the order is completed; only the buyer can open disputes.
        $this->actingAs($buyer)->get(route('disputes.create', $transaction))->assertStatus(422);
        $this->actingAs($seller)->get(route('disputes.create', $transaction))->assertForbidden();
        $this->actingAs($buyer)->post(route('disputes.store', $transaction), $payload)->assertStatus(422);
        $this->actingAs($seller)->post(route('disputes.store', $transaction), $payload)->assertForbidden();

        // Nothing was created: no dispute, no notifications to anyone.
        $this->assertEquals(0, $transaction->fresh()->disputes()->count());
        $this->assertEquals(0, AppNotification::count());

        // The completed transaction and its released payment are untouched.
        $fresh = $transaction->fresh();
        $this->assertEquals('completed', $fresh->status);
        $this->assertEquals($completedAt, $fresh->completed_at->toDateTimeString());
        $this->assertEquals('released', $fresh->payment->status);

        // The Open Dispute button is hidden for both parties.
        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()->assertDontSee('Open a dispute');
        $this->actingAs($seller)->get(route('transactions.show', $transaction))
            ->assertOk()->assertDontSee('Open a dispute');
    }

    public function test_dispute_can_still_be_opened_before_completion(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'shipped');

        $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Not received',
            'description' => 'The item never arrived.',
        ])->assertRedirect(route('disputes.show', $transaction->fresh()->disputes()->first()));

        $this->assertEquals(1, $transaction->fresh()->disputes()->count());
        $this->assertEquals('disputed', $transaction->fresh()->status);
    }

    public function test_registration_redirects_buyer_to_buyer_dashboard(): void
    {
        $this->post('/register', [
            'name' => 'New Buyer',
            'email' => 'newbuyer@test.test',
            'role' => 'buyer',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/buyer/dashboard');

        $this->assertDatabaseHas('users', ['email' => 'newbuyer@test.test', 'role' => 'buyer']);
    }

    public function test_seller_registration_individual_creates_pending_profile(): void
    {
        $this->post('/register', [
            'name' => 'Indie Seller',
            'email' => 'indie@test.test',
            'phone' => '01000000001',
            'role' => 'seller',
            'seller_type' => 'individual',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/seller/dashboard');

        $this->assertAuthenticated();
        $seller = User::where('email', 'indie@test.test')->first();
        $this->assertEquals('seller', $seller->role);

        $profile = $seller->sellerProfile;
        $this->assertNotNull($profile);
        $this->assertEquals('individual', $profile->seller_type);
        $this->assertEquals('Indie Seller', $profile->legal_name);
        $this->assertEquals('Indie Seller', $profile->display_name);
        $this->assertEquals('indie@test.test', $profile->contact_email);
        $this->assertEquals('01000000001', $profile->contact_phone);
        $this->assertEquals('pending', $profile->status);
        $this->assertEquals('none', $profile->verification_source);
        $this->assertNull($profile->verified_at);
        $this->assertFalse($profile->isReallyVerified());
        $this->assertFalse($profile->isDemoVerified());
    }

    public function test_seller_registration_business_creates_pending_profile(): void
    {
        $this->post('/register', [
            'name' => 'Biz Owner',
            'email' => 'biz@test.test',
            'role' => 'seller',
            'seller_type' => 'business',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/seller/dashboard');

        $profile = User::where('email', 'biz@test.test')->first()->sellerProfile;
        $this->assertNotNull($profile);
        $this->assertEquals('business', $profile->seller_type);
        $this->assertEquals('pending', $profile->status);
        $this->assertEquals('none', $profile->verification_source);
    }

    public function test_seller_registration_requires_a_valid_seller_type(): void
    {
        $base = [
            'name' => 'No Type',
            'role' => 'seller',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];

        // Missing seller_type for a seller account.
        $this->post('/register', $base + ['email' => 'missing-type@test.test'])
            ->assertSessionHasErrors('seller_type');
        $this->assertDatabaseMissing('users', ['email' => 'missing-type@test.test']);

        // Invalid seller_type value.
        $this->post('/register', $base + [
            'email' => 'invalid-type@test.test',
            'seller_type' => 'company',
        ])->assertSessionHasErrors('seller_type');
        $this->assertDatabaseMissing('users', ['email' => 'invalid-type@test.test']);

        $this->assertEquals(0, SellerProfile::count());
    }

    public function test_buyer_registration_unchanged_and_creates_no_profile(): void
    {
        $this->post('/register', [
            'name' => 'Plain Buyer',
            'email' => 'plain-buyer@test.test',
            'role' => 'buyer',
            'seller_type' => 'business',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/buyer/dashboard');

        $buyer = User::where('email', 'plain-buyer@test.test')->first();
        $this->assertEquals('buyer', $buyer->role);
        $this->assertNull($buyer->sellerProfile);
        $this->assertEquals(0, SellerProfile::count());
    }

    public function test_unverified_sellers_cannot_publish_products_or_create_transactions(): void
    {
        $error = 'Your seller account is not verified yet. You can publish products '
            . 'and create selling transactions once verification is approved.';

        // A seller with no profile at all is also blocked.
        $noProfile = User::create([
            'name' => 'No Profile', 'email' => 'no-profile@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $this->actingAs($noProfile)->post(route('products.store'), [
            'title' => 'Blocked', 'description' => 'Should not be saved.',
            'price' => 10, 'condition' => 'new',
        ])->assertRedirect(route('seller.dashboard'))->assertSessionHas('error', $error);
        $this->assertEquals(0, Product::where('seller_id', $noProfile->id)->count());

        foreach (['pending', 'under_review', 'rejected', 'suspended'] as $status) {
            $seller = User::create([
                'name' => "Seller $status", 'email' => "$status@test.test",
                'password' => Hash::make('password'), 'role' => 'seller',
            ]);
            $seller->sellerProfile()->create([
                'seller_type' => 'individual',
                'legal_name' => $seller->name,
                'display_name' => $seller->name,
                'contact_email' => $seller->email,
                'status' => $status,
                'verification_source' => 'none',
            ]);

            $this->actingAs($seller)->get(route('products.create'))
                ->assertRedirect(route('seller.dashboard'))->assertSessionHas('error', $error);
            $this->actingAs($seller)->post(route('products.store'), [
                'title' => 'Blocked', 'description' => 'Should not be saved.',
                'price' => 10, 'condition' => 'new',
            ])->assertRedirect(route('seller.dashboard'))->assertSessionHas('error', $error);
            $this->actingAs($seller)->get(route('transactions.create'))
                ->assertRedirect(route('seller.dashboard'))->assertSessionHas('error', $error);
            $this->actingAs($seller)->post(route('transactions.store'), [
                'title' => 'Blocked', 'description' => 'Should not be saved.',
                'amount' => 10,
                'expected_delivery_date' => now()->addDays(2)->toDateString(),
            ])->assertRedirect(route('seller.dashboard'))->assertSessionHas('error', $error);

            $this->assertEquals(0, Product::where('seller_id', $seller->id)->count());
            $this->assertEquals(0, Transaction::where('seller_id', $seller->id)->count());
        }
    }

    public function test_demo_simulated_seller_retains_local_demo_selling_access(): void
    {
        $seller = User::create([
            'name' => 'Demo Seller', 'email' => 'demo-seller@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
            'verified_at' => now(),
        ]);

        $this->actingAs($seller)->get(route('products.create'))->assertOk();
        $this->actingAs($seller)->post(route('products.store'), [
            'title' => 'Demo Product', 'description' => 'Demo workflow still works.',
            'price' => 15, 'condition' => 'new',
        ])->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', [
            'seller_id' => $seller->id, 'title' => 'Demo Product',
        ]);
    }

    public function test_suspended_seller_can_still_update_delivery_for_existing_transaction(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makePaidTransaction($seller, $buyer, 'preparing');

        // Suspension happens after the transaction already exists.
        $seller->sellerProfile->update(['status' => 'suspended']);

        $this->actingAs($seller)->from(route('transactions.show', $transaction))
            ->post(route('transactions.updateDelivery', $transaction), [
                'delivery_status' => 'shipped',
                'tracking_info' => 'Courier 123',
            ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success', 'Delivery status updated to Shipped.');

        $this->assertEquals('shipped', $transaction->fresh()->delivery->status);
        $this->assertEquals('shipped', $transaction->fresh()->status);
    }

    private function unverifiedSellerErrorMessage(): string
    {
        return 'Your seller account is not verified yet. You can publish products '
            . 'and create selling transactions once verification is approved.';
    }

    public function test_real_verified_seller_can_access_publishing_routes(): void
    {
        $seller = $this->makeUser('seller');

        $this->actingAs($seller)->get(route('products.create'))->assertOk();
        $this->actingAs($seller)->get(route('transactions.create'))->assertOk();
        $this->actingAs($seller)->post(route('products.store'), [
            'title' => 'Really Verified Product',
            'description' => 'Real verification grants publishing access.',
            'price' => 20,
            'condition' => 'new',
        ])->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', [
            'seller_id' => $seller->id,
            'title' => 'Really Verified Product',
        ]);
    }

    public function test_verified_status_with_none_source_is_blocked(): void
    {
        $seller = $this->makeUser('seller');
        $seller->sellerProfile->update(['verification_source' => 'none']);

        $this->actingAs($seller)->get(route('products.create'))
            ->assertRedirect(route('seller.dashboard'))
            ->assertSessionHas('error', $this->unverifiedSellerErrorMessage());
    }

    public function test_demo_simulated_seller_access_is_environment_gated(): void
    {
        $seller = User::create([
            'name' => 'Demo Seller', 'email' => 'demo-env@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
            'verified_at' => now(),
        ]);

        // phpunit runs with APP_ENV=testing, so demo_simulated access is allowed here.
        $this->actingAs($seller)->get(route('products.create'))->assertOk();

        $originalEnv = app()->environment();
        try {
            app()->detectEnvironment(function () {
                return 'production';
            });

            $this->actingAs($seller)->get(route('products.create'))
                ->assertRedirect(route('seller.dashboard'))
                ->assertSessionHas('error', $this->unverifiedSellerErrorMessage());
        } finally {
            app()->detectEnvironment(function () use ($originalEnv) {
                return $originalEnv;
            });
        }

        $this->assertEquals($originalEnv, app()->environment());
    }

    public function test_buyer_cannot_direct_post_to_seller_write_routes(): void
    {
        $buyer = $this->makeUser('buyer');

        $this->actingAs($buyer)->post(route('products.store'), [
            'title' => 'Blocked', 'description' => 'Should not be saved.',
            'price' => 10, 'condition' => 'new',
        ])->assertForbidden();

        $this->actingAs($buyer)->post(route('transactions.store'), [
            'title' => 'Blocked', 'description' => 'Should not be saved.',
            'amount' => 10,
            'expected_delivery_date' => now()->addDays(2)->toDateString(),
        ])->assertForbidden();
    }

    public function test_product_with_transaction_history_cannot_be_deleted(): void
    {
        $seller = $this->makeUser('seller');
        $transaction = $this->makeTransaction($seller);
        $product = Product::find($transaction->product_id);

        $this->actingAs($seller)->delete(route('products.destroy', $product))->assertStatus(409);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id]);
    }

    public function test_unlinked_product_can_be_deleted_by_owner(): void
    {
        // A seller without a verified profile (pending) can still delete an unlinked own product.
        $seller = User::create([
            'name' => 'Pending Seller', 'email' => 'pending-del@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'pending',
            'verification_source' => 'none',
        ]);
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Unlinked Product',
            'description' => 'No transactions reference it.',
            'price' => 5,
            'condition' => 'new',
        ]);

        $this->actingAs($seller)->from(route('products.index'))
            ->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_destroy_other_sellers_product_is_forbidden(): void
    {
        $sellerA = User::create([
            'name' => 'Owner A', 'email' => 'owner-a@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $sellerB = User::create([
            'name' => 'Owner B', 'email' => 'owner-b@test.test',
            'password' => Hash::make('password'), 'role' => 'seller',
        ]);
        $product = Product::create([
            'seller_id' => $sellerB->id,
            'title' => 'Someone Elses Product',
            'description' => 'Not owned by A.',
            'price' => 5,
            'condition' => 'new',
        ]);

        $this->actingAs($sellerA)->delete(route('products.destroy', $product))->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_seller_can_submit_verification_request(): void
    {
        $seller = $this->makePendingSeller('submit@test.test');

        $this->actingAs($seller)->post(route('seller.verification.store'), [
            'seller_notes' => 'Please review my business licence.',
        ])->assertRedirect(route('seller.verification'))
            ->assertSessionHas('success', 'Verification request submitted.');

        $verification = SellerVerification::where('seller_profile_id', $seller->sellerProfile->id)->first();
        $this->assertNotNull($verification);
        $this->assertEquals($seller->id, $verification->submitted_by);
        $this->assertEquals('submitted', $verification->status);
        $this->assertEquals('Please review my business licence.', $verification->seller_notes);
        $this->assertNotNull($verification->submitted_at);

        // The status page shows the latest verification request.
        $this->actingAs($seller)->get(route('seller.verification'))->assertOk()->assertSee('submitted');
    }

    public function test_buyer_cannot_access_verification_page_or_submit(): void
    {
        $buyer = $this->makeUser('buyer');

        $this->actingAs($buyer)->get(route('seller.verification'))->assertForbidden();
        $this->actingAs($buyer)->post(route('seller.verification.store'), [])->assertForbidden();
    }

    public function test_seller_cannot_submit_for_another_seller(): void
    {
        $sellerA = $this->makePendingSeller('seller-a@test.test');
        $sellerB = $this->makePendingSeller('seller-b@test.test');

        $this->actingAs($sellerA)->post(route('seller.verification.store'), [])->assertRedirect(route('seller.verification'));

        $this->assertEquals(1, SellerVerification::count());
        $this->assertDatabaseHas('seller_verifications', [
            'seller_profile_id' => $sellerA->sellerProfile->id,
            'submitted_by' => $sellerA->id,
        ]);
        $this->assertDatabaseMissing('seller_verifications', [
            'seller_profile_id' => $sellerB->sellerProfile->id,
        ]);
    }

    public function test_seller_without_profile_is_denied(): void
    {
        $seller = User::create([
            'name' => 'No Profile Seller',
            'email' => 'no-profile-seller@test.test',
            'password' => Hash::make('password'),
            'role' => 'seller',
        ]);

        // The page is reachable but explains there is no profile...
        $this->actingAs($seller)->get(route('seller.verification'))->assertOk()->assertSee('No seller profile found');
        // ...and submitting is denied.
        $this->actingAs($seller)->post(route('seller.verification.store'), [])->assertForbidden();
    }

    public function test_duplicate_active_submission_is_prevented(): void
    {
        $seller = $this->makePendingSeller('dup@test.test');

        $this->actingAs($seller)->post(route('seller.verification.store'), [])->assertRedirect(route('seller.verification'));
        $this->actingAs($seller)->post(route('seller.verification.store'), ['seller_notes' => 'Second attempt'])
            ->assertSessionHas('error', 'You already have an active verification request.');

        $this->assertEquals(1, SellerVerification::count());
    }

    public function test_under_review_submission_is_also_blocked(): void
    {
        $seller = $this->makePendingSeller('under@test.test');
        $profile = $seller->sellerProfile;

        $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'under_review',
            'submitted_at' => now(),
        ]);

        $this->actingAs($seller)->post(route('seller.verification.store'), [])
            ->assertSessionHas('error', 'You already have an active verification request.');
        $this->assertEquals(1, SellerVerification::count());
    }

    public function test_rejected_verification_allows_new_submission(): void
    {
        $seller = $this->makePendingSeller('resubmit@test.test');
        $profile = $seller->sellerProfile;

        $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'rejected',
            'seller_visible_notes' => 'Incomplete documents.',
            'submitted_at' => now(),
        ]);

        $this->actingAs($seller)->post(route('seller.verification.store'), [])->assertRedirect(route('seller.verification'))
            ->assertSessionHas('success', 'Verification request submitted.');
        $this->assertEquals(2, SellerVerification::count());
    }

    public function test_demo_verified_seller_profile_not_downgraded(): void
    {
        $seller = User::create([
            'name' => 'Demo Seller',
            'email' => 'demo-verify@test.test',
            'password' => Hash::make('password'),
            'role' => 'seller',
        ]);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
            'verified_at' => now(),
        ]);

        $this->actingAs($seller)->get(route('seller.verification'))->assertOk();
        $this->assertDatabaseHas('seller_profiles', [
            'user_id' => $seller->id,
            'status' => 'verified',
            'verification_source' => 'demo_simulated',
        ]);
    }

    // Helper: create a submitted (active) verification request for a seller's profile.
    private function makeSubmittedVerification(User $seller): SellerVerification
    {
        $profile = $seller->sellerProfile;
        return $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }

    public function test_seller_can_upload_document_and_metadata_is_stored(): void
    {
        $seller = $this->makePendingSeller('upload@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $file = UploadedFile::fake()->create('government_id.pdf', 100, 'application/pdf');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertSessionHas('success', 'Document uploaded.');

        $document = SellerVerificationDocument::where('seller_verification_id', $verification->id)->first();
        $this->assertNotNull($document);
        $this->assertEquals('government_id', $document->type);
        $this->assertEquals($seller->id, $document->uploaded_by);
        $this->assertEquals($file->getClientOriginalName(), $document->original_name);
        $this->assertEquals('application/pdf', $document->mime_type);
        $this->assertEquals($file->getSize(), $document->file_size);
        $this->assertNotNull($document->file_path);
        $this->assertTrue(Storage::disk('verification')->exists($document->file_path));
        $this->assertFalse(Storage::disk('public')->exists($document->file_path));
    }

    public function test_buyer_cannot_upload_document(): void
    {
        $buyer = $this->makeUser('buyer');

        $this->actingAs($buyer)->post(route('seller.verification.documents.store'), [])->assertForbidden();
    }

    public function test_another_seller_cannot_upload_to_request(): void
    {
        $sellerA = $this->makePendingSeller('seller-a@test.test');
        $sellerB = $this->makePendingSeller('seller-b@test.test');
        $verification = $this->makeSubmittedVerification($sellerA);

        $file = UploadedFile::fake()->create('government_id.pdf', 10, 'application/pdf');

        $this->actingAs($sellerB)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertForbidden();
        $this->assertEquals(0, SellerVerificationDocument::count());
    }

    public function test_upload_with_invalid_file_type_is_rejected(): void
    {
        $seller = $this->makePendingSeller('badtype@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $file = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertSessionHasErrors('document');
        $this->assertEquals(0, SellerVerificationDocument::count());
    }

    public function test_oversized_file_is_rejected(): void
    {
        $seller = $this->makePendingSeller('bigfile@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $file = UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertSessionHasErrors('document');
        $this->assertEquals(0, SellerVerificationDocument::count());
    }

    public function test_upload_rejected_for_rejected_request(): void
    {
        $seller = $this->makePendingSeller('rejected-upload@test.test');
        $profile = $seller->sellerProfile;
        $verification = $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'rejected',
            'seller_visible_notes' => 'Incomplete.',
            'submitted_at' => now(),
        ]);

        $file = UploadedFile::fake()->create('government_id.pdf', 10, 'application/pdf');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertStatus(422);
        $this->assertEquals(0, SellerVerificationDocument::count());
    }

    public function test_duplicate_document_type_is_prevented(): void
    {
        $seller = $this->makePendingSeller('dupdoc@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $file1 = UploadedFile::fake()->create('government_id.pdf', 10, 'application/pdf');
        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file1,
        ])->assertSessionHas('success', 'Document uploaded.');

        $file2 = UploadedFile::fake()->create('government_id2.pdf', 20, 'application/pdf');
        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file2,
        ])->assertSessionHas('error', 'A document of this type has already been uploaded for this verification request.');

        $this->assertEquals(1, SellerVerificationDocument::count());
    }

    public function test_under_review_request_allows_upload(): void
    {
        $seller = $this->makePendingSeller('under-upload@test.test');
        $profile = $seller->sellerProfile;
        $verification = $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'under_review',
            'submitted_at' => now(),
        ]);

        $file = UploadedFile::fake()->create('government_id.pdf', 10, 'application/pdf');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertSessionHas('success', 'Document uploaded.');

        $this->assertDatabaseHas('seller_verification_documents', [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
        ]);
    }

    public function test_uploaded_files_are_not_publicly_accessible(): void
    {
        $seller = $this->makePendingSeller('private@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $file = UploadedFile::fake()->create('government_id.pdf', 10, 'application/pdf');

        $this->actingAs($seller)->post(route('seller.verification.documents.store'), [
            'seller_verification_id' => $verification->id,
            'type' => 'government_id',
            'document' => $file,
        ])->assertSessionHas('success', 'Document uploaded.');

        $document = SellerVerificationDocument::first();
        $this->assertNotNull($document);
        $this->assertTrue(Storage::disk('verification')->exists($document->file_path));
        $this->assertFalse(Storage::disk('public')->exists($document->file_path));
    }

    // ---- EGP currency display tests ----

    public function test_payment_page_displays_egp(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['status' => 'awaiting_payment']);
        $transaction->payment()->create([
            'payer_id' => $buyer->id,
            'amount' => 100.00,
            'method' => 'demo',
            'reference' => 'DEMO-TEST123',
            'status' => 'held',
            'paid_at' => now(),
        ]);

        $this->actingAs($buyer)->get(route('payments.show', $transaction))
            ->assertOk()
            ->assertSee('EGP 100.00');
    }

    public function test_transaction_show_displays_egp(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['amount' => 40.00, 'status' => 'paid']);

        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('EGP 40.00');
    }

    public function test_products_create_shows_egp_price_label(): void
    {
        $seller = $this->makeUser('seller');

        $this->actingAs($seller)->get(route('products.create'))
            ->assertOk()
            ->assertSee('Price (EGP)');
    }

    public function test_transactions_create_shows_egp_amount_label(): void
    {
        $seller = $this->makeUser('seller');

        $this->actingAs($seller)->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('Price / amount (EGP)');
    }

    public function test_products_index_displays_egp(): void
    {
        $seller = $this->makeUser('seller');
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Test Product',
            'description' => 'A test product',
            'price' => 25.00,
            'condition' => 'new',
        ]);

        $this->actingAs($seller)->get(route('products.index'))
            ->assertOk()
            ->assertSee('EGP 25.00');
    }

    public function test_no_dollar_symbol_remains_in_views(): void
    {
        $seller = $this->makeUser('seller');
        $buyer = $this->makeUser('buyer');
        $transaction = $this->makeTransaction($seller, $buyer);
        $transaction->update(['amount' => 10.00, 'status' => 'awaiting_payment']);

        $response = $this->actingAs($buyer)->get(route('transactions.show', $transaction));
        $response->assertOk();
        $response->assertDontSee('$');
    }
}
