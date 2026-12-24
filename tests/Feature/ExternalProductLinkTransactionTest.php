<?php

namespace Tests\Feature;

use App\Mail\DeliveryOtpMail;
use App\Models\DeliveryOtp;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExternalProductLinkTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function makeVerifiedSeller(string $email = 'external-seller@test.test'): User
    {
        $seller = $this->makeUser('seller', $email);
        $seller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => 'External Seller Shop',
            'contact_email' => $seller->email,
            'status' => 'verified',
            'verification_source' => 'manual_review',
            'verified_at' => now(),
        ]);

        return $seller->fresh();
    }

    private function validPayload(User $seller): array
    {
        return [
            'external_url' => 'https://example.com/products/limited-edition-cream',
            'title' => 'Limited Edition Cream',
            'amount' => 450.00,
            'seller_id' => $seller->id,
            'expected_delivery_date' => now()->addDays(5)->toDateString(),
            'description' => '50 ml jar, sealed.',
        ];
    }

    public function test_buyer_dashboard_and_sidebar_expose_both_transaction_entry_paths(): void
    {
        $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer@test.test');

        $html = $this->actingAs($buyer)->get(route('buyer.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Browse Safe Cart Products', $html);
        $this->assertStringContainsString('Create a Transaction Using a Product Link', $html);
        $this->assertStringContainsString(route('catalog.index'), $html);
        $this->assertStringContainsString(route('transactions.external.create'), $html);

        $createHtml = $this->actingAs($buyer)->get(route('transactions.external.create'))
            ->assertOk()
            ->assertSee('External product URL')
            ->assertSee('Seller account')
            ->assertSee('External Seller Shop')
            ->getContent();

        $this->assertSame(1, substr_count($createHtml, 'sc-sidebar-link active'));
    }

    public function test_buyer_can_create_external_link_transaction_with_agreement_details(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer2@test.test');

        $this->actingAs($buyer)
            ->post(route('transactions.external.store'), $this->validPayload($seller))
            ->assertRedirect();

        $transaction = Transaction::firstOrFail();
        $this->assertEquals($buyer->id, $transaction->buyer_id);
        $this->assertEquals($seller->id, $transaction->seller_id);
        $this->assertNull($transaction->product_id);
        $this->assertEquals('https://example.com/products/limited-edition-cream', $transaction->external_url);
        $this->assertEquals('Limited Edition Cream', $transaction->title);
        $this->assertEquals('450.00', $transaction->amount);
        $this->assertEquals('50 ml jar, sealed.', $transaction->description);
        $this->assertEquals('pending_agreement', $transaction->status);
        $this->assertNotNull($transaction->delivery);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('deliveries', 1);

        $this->actingAs($buyer)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('https://example.com/products/limited-edition-cream')
            ->assertSee('External Seller Shop')
            ->assertSee('Product reference only');
    }

    public function test_invalid_urls_and_missing_agreement_details_are_rejected(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer3@test.test');

        foreach (['not-a-url', 'ftp://example.com/product', 'javascript:alert(1)'] as $badUrl) {
            $this->actingAs($buyer)
                ->post(route('transactions.external.store'), array_merge($this->validPayload($seller), [
                    'external_url' => $badUrl,
                ]))
                ->assertSessionHasErrors('external_url');
        }

        $required = ['external_url', 'title', 'amount', 'seller_id', 'expected_delivery_date'];
        foreach ($required as $field) {
            $payload = $this->validPayload($seller);
            unset($payload[$field]);

            $this->actingAs($buyer)
                ->post(route('transactions.external.store'), $payload)
                ->assertSessionHasErrors($field);
        }

        $this->actingAs($buyer)
            ->post(route('transactions.external.store'), array_merge($this->validPayload($seller), [
                'expected_delivery_date' => now()->subDay()->toDateString(),
                'amount' => 0,
            ]))
            ->assertSessionHasErrors(['expected_delivery_date', 'amount']);

        $this->assertEquals(0, Transaction::count());
    }

    public function test_unauthorized_users_cannot_create_external_transactions(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer4@test.test');
        $admin = $this->makeUser('admin', 'ext-admin@test.test');

        $this->get(route('transactions.external.create'))->assertRedirect(route('login'));
        $this->post(route('transactions.external.store'), $this->validPayload($seller))->assertRedirect(route('login'));

        $this->actingAs($seller)->get(route('transactions.external.create'))->assertForbidden();
        $this->actingAs($seller)->post(route('transactions.external.store'), $this->validPayload($seller))->assertForbidden();
        $this->actingAs($admin)->get(route('transactions.external.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('transactions.external.store'), $this->validPayload($seller))->assertForbidden();
        $this->assertEquals(0, Transaction::count());

        // Cannot name a buyer or admin as the seller, or an unverified seller.
        $this->actingAs($buyer)->post(route('transactions.external.store'), array_merge($this->validPayload($seller), [
            'seller_id' => $buyer->id,
        ]))->assertSessionHasErrors('seller_id');

        $this->actingAs($buyer)->post(route('transactions.external.store'), array_merge($this->validPayload($seller), [
            'seller_id' => $admin->id,
        ]))->assertSessionHasErrors('seller_id');

        $unverifiedSeller = $this->makeUser('seller', 'unverified-ext@test.test');
        $unverifiedSeller->sellerProfile()->create([
            'seller_type' => 'individual',
            'legal_name' => $unverifiedSeller->name,
            'display_name' => $unverifiedSeller->name,
            'contact_email' => $unverifiedSeller->email,
            'status' => 'pending',
            'verification_source' => 'none',
        ]);

        $this->actingAs($buyer)->post(route('transactions.external.store'), array_merge($this->validPayload($seller), [
            'seller_id' => $unverifiedSeller->id,
        ]))->assertSessionHasErrors('seller_id');

        $this->assertEquals(0, Transaction::count());
    }

    public function test_seller_sees_resulting_transaction_and_other_buyer_cannot_access_it(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer5@test.test');
        $otherBuyer = $this->makeUser('buyer', 'ext-other-buyer@test.test');

        $this->actingAs($buyer)->post(route('transactions.external.store'), $this->validPayload($seller))->assertRedirect();
        $transaction = Transaction::firstOrFail();

        $this->actingAs($seller)->get(route('seller.dashboard'))
            ->assertOk()
            ->assertSee('Limited Edition Cream');
        $this->actingAs($seller)->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Limited Edition Cream');
        $this->actingAs($seller)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('https://example.com/products/limited-edition-cream');

        $this->actingAs($otherBuyer)->get(route('transactions.show', $transaction))->assertForbidden();
        $this->actingAs($otherBuyer)->post(route('transactions.accept', $transaction))->assertForbidden();
    }

    public function test_external_link_transaction_uses_existing_payment_and_otp_workflow(): void
    {
        Mail::fake();

        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer6@test.test');

        $this->actingAs($buyer)->post(route('transactions.external.store'), $this->validPayload($seller));
        $transaction = Transaction::firstOrFail();

        $this->actingAs($buyer)->post(route('transactions.accept', $transaction))->assertRedirect();
        $this->assertEquals('awaiting_payment', $transaction->fresh()->status);

        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'local_transfer',
            'test_card_code' => Payment::TEST_CARD_APPROVED,
        ])->assertRedirect();
        $this->assertEquals('paid', $transaction->fresh()->status);
        $this->assertEquals('held', $transaction->fresh()->payment->status);

        $this->actingAs($seller)->post(route('transactions.updateDelivery', $transaction), [
            'delivery_status' => 'delivered',
            'tracking_info' => 'Courier EXT-1',
        ])->assertRedirect();
        $this->assertEquals('delivered', $transaction->fresh()->delivery->status);

        $code = null;
        Mail::assertSent(DeliveryOtpMail::class, function ($mail) use (&$code, $buyer) {
            $code = $mail->code;
            return $mail->hasTo($buyer->email);
        });
        $this->assertEquals(6, strlen($code));
        $this->assertTrue(Hash::check($code, DeliveryOtp::latest()->first()->code_hash));

        $this->actingAs($buyer)->post(route('transactions.confirmDelivery', $transaction), [
            'otp' => $code,
        ])->assertRedirect();

        $this->assertEquals('completed', $transaction->fresh()->status);
        $this->assertEquals('released', $transaction->fresh()->payment->status);
    }

    public function test_external_link_transaction_uses_existing_dispute_and_evidence_workflow(): void
    {
        $seller = $this->makeVerifiedSeller();
        $buyer = $this->makeUser('buyer', 'ext-buyer7@test.test');
        $admin = $this->makeUser('admin', 'ext-admin2@test.test');

        $this->actingAs($buyer)->post(route('transactions.external.store'), $this->validPayload($seller));
        $transaction = Transaction::firstOrFail();
        $this->actingAs($buyer)->post(route('transactions.accept', $transaction));
        $this->actingAs($buyer)->post(route('payments.process', $transaction), [
            'method' => 'local_transfer',
            'test_card_code' => Payment::TEST_CARD_APPROVED,
        ]);

        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwcJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAD8AKp//2Q==');
        $file = UploadedFile::fake()->createWithContent('proof.jpg', $jpeg);

        $this->actingAs($buyer)->post(route('disputes.store', $transaction), [
            'title' => 'Wrong item delivered',
            'description' => 'The product does not match the external link.',
            'evidence' => $file,
            'evidence_note' => 'Package photo',
        ])->assertRedirect();

        $this->assertEquals('disputed', $transaction->fresh()->status);
        $this->assertDatabaseHas('dispute_evidence', ['note' => 'Package photo']);

        $dispute = $transaction->fresh()->disputes()->first();
        $this->actingAs($admin)->post(route('disputes.resolve', $dispute), [
            'decision' => 'refund_buyer',
            'admin_notes' => 'Item did not match the agreed link.',
        ])->assertRedirect();

        $this->assertEquals('resolved', $dispute->fresh()->status);
        $this->assertEquals('refunded', $transaction->fresh()->payment->status);
        $this->assertEquals('cancelled', $transaction->fresh()->status);
    }
}
