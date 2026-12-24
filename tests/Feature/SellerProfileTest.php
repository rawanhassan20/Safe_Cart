<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\SellerProfile;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SellerProfileTest extends TestCase
{
    use RefreshDatabase;

    private function makeAccount(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
        ]);
    }

    private function createProfile(User $seller, array $overrides = []): SellerProfile
    {
        return SellerProfile::create(array_merge([
            'user_id' => $seller->id,
            'seller_type' => 'individual',
            'legal_name' => $seller->name,
            'display_name' => $seller->name,
            'contact_email' => $seller->email,
        ], $overrides));
    }

    public function test_verification_source_matrix(): void
    {
        $cases = [
            // source            => [isVerified, isDemoVerified, isReallyVerified]
            'none' => [true, false, false],
            'demo_simulated' => [true, true, false],
            'manual_review' => [true, false, true],
            'provider' => [true, false, true],
        ];

        foreach ($cases as $source => [$verified, $demo, $really]) {
            $profile = new SellerProfile([
                'status' => 'verified',
                'verification_source' => $source,
            ]);

            $this->assertSame($verified, $profile->isVerified(), $source);
            $this->assertSame($demo, $profile->isDemoVerified(), $source);
            $this->assertSame($really, $profile->isReallyVerified(), $source);
        }

        // Non-verified statuses must never count, whatever the source.
        foreach (['pending', 'under_review', 'rejected', 'suspended'] as $status) {
            foreach (array_keys($cases) as $source) {
                $profile = new SellerProfile([
                    'status' => $status,
                    'verification_source' => $source,
                ]);

                $this->assertFalse($profile->isDemoVerified(), "$status/$source");
                $this->assertFalse($profile->isReallyVerified(), "$status/$source");
            }
        }
    }

    public function test_individual_seller_profile_creation_defaults_to_pending(): void
    {
        $seller = $this->makeAccount('seller', 'individual@test.test');

        $profile = $this->createProfile($seller);

        $this->assertEquals('individual', $profile->seller_type);
        $this->assertEquals('pending', $profile->status);
        $this->assertEquals('none', $profile->verification_source);
        $this->assertFalse($profile->isVerified());
        $this->assertFalse($profile->isDemoVerified());
        $this->assertNull($profile->verified_at);

        $this->assertDatabaseHas('seller_profiles', [
            'user_id' => $seller->id,
            'seller_type' => 'individual',
            'status' => 'pending',
        ]);
        $this->assertEquals($profile->id, $seller->fresh()->sellerProfile->id);
        $this->assertEquals($seller->id, $profile->user->id);
    }

    public function test_business_seller_profile_creation_with_encrypted_tax_id(): void
    {
        $seller = $this->makeAccount('seller', 'business@test.test');

        $profile = $this->createProfile($seller, [
            'seller_type' => 'business',
            'legal_name' => 'Acme Cosmetics Ltd',
            'display_name' => 'Acme Store',
            'slug' => 'acme-store',
            'contact_phone' => '01000000000',
            'country_code' => 'EG',
            'city' => 'Cairo',
            'business_license_number' => 'LIC-12345',
            'tax_id_encrypted' => 'TAX-987654',
        ]);

        $this->assertEquals('business', $profile->seller_type);
        $this->assertEquals('Acme Cosmetics Ltd', $profile->legal_name);
        $this->assertEquals('Acme Store', $profile->display_name);
        $this->assertEquals('pending', $profile->status);

        // Encrypted at rest, readable through the model only.
        $rawValue = DB::table('seller_profiles')->where('id', $profile->id)->value('tax_id_encrypted');
        $this->assertNotEquals('TAX-987654', $rawValue);
        $this->assertStringNotContainsString('TAX-987654', $rawValue);
        $this->assertEquals('TAX-987654', $profile->fresh()->tax_id_encrypted);
    }

    public function test_only_one_profile_per_seller_user(): void
    {
        $seller = $this->makeAccount('seller', 'unique@test.test');
        $this->createProfile($seller);

        try {
            $this->createProfile($seller, ['display_name' => 'Second Profile']);
            $this->fail('Expected a unique constraint violation for the second profile.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('UNIQUE', $e->getMessage());
        }

        $this->assertEquals(1, SellerProfile::where('user_id', $seller->id)->count());
    }

    public function test_buyer_account_cannot_have_a_seller_profile(): void
    {
        $buyer = $this->makeAccount('buyer', 'buyer-only@test.test');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Seller profiles can only be created for seller accounts.');

        try {
            $this->createProfile($buyer);
        } finally {
            $this->assertNull($buyer->fresh()->sellerProfile);
            $this->assertEquals(0, SellerProfile::count());
        }
    }

    public function test_existing_seller_backfill_creates_demo_simulated_individual_profile(): void
    {
        // Arrange a "legacy" database state: seller + buyer + product + transaction,
        // with the seller_profiles table not yet created.
        $seller = $this->makeAccount('seller', 'legacy@test.test');
        $buyer = $this->makeAccount('buyer', 'legacy-buyer@test.test');
        $product = Product::create([
            'seller_id' => $seller->id,
            'title' => 'Legacy Cream',
            'description' => 'Created before seller profiles existed.',
            'price' => 42,
            'condition' => 'new',
        ]);
        $transaction = Transaction::create([
            'token' => 'legacy-token',
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'product_id' => $product->id,
            'title' => 'Legacy Cream',
            'description' => 'Created before seller profiles existed.',
            'amount' => 42,
            'expected_delivery_date' => now()->addDays(2)->toDateString(),
            'status' => 'pending_agreement',
        ]);

        Schema::dropIfExists('seller_verification_documents');
        Schema::dropIfExists('seller_verifications');
        Schema::dropIfExists('seller_profiles');

        $migration = require database_path('migrations/2026_12_19_000011_create_seller_profiles_table.php');
        $migration->up();

        $profile = $seller->fresh()->sellerProfile;
        $this->assertNotNull($profile);
        $this->assertEquals('individual', $profile->seller_type);
        $this->assertEquals($seller->name, $profile->legal_name);
        $this->assertEquals($seller->email, $profile->contact_email);
        $this->assertEquals('verified', $profile->status);
        $this->assertEquals('demo_simulated', $profile->verification_source);
        $this->assertNotNull($profile->verified_at);
        $this->assertTrue($profile->isVerified());
        $this->assertTrue($profile->isDemoVerified());
        $this->assertFalse($profile->isReallyVerified());

        // Buyers get no profile; existing product/transaction ownership is unchanged.
        $this->assertNull($buyer->fresh()->sellerProfile);
        $this->assertEquals($seller->id, $product->fresh()->seller_id);
        $this->assertEquals($seller->id, $transaction->fresh()->seller_id);
        $this->assertEquals($product->id, $transaction->fresh()->product_id);
    }

    public function test_verification_history_and_document_relationships(): void
    {
        $seller = $this->makeAccount('seller', 'history@test.test');
        $admin = $this->makeAccount('admin', 'reviewer@test.test');
        $profile = $this->createProfile($seller);

        $first = $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'rejected',
            'reviewer_id' => $admin->id,
            'seller_visible_notes' => 'Please upload a clearer licence scan.',
            'submitted_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
        ]);
        $second = $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'submitted',
            'seller_notes' => 'Resubmitting with a clearer scan.',
            'submitted_at' => now(),
        ]);
        $second->documents()->create([
            'type' => 'government_id',
            'file_path' => 'verification-documents/demo-id.pdf',
            'original_name' => 'id.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 12345,
            'uploaded_by' => $seller->id,
        ]);
        $second->documents()->create([
            'type' => 'proof_of_address',
            'file_path' => 'verification-documents/demo-address.pdf',
            'original_name' => 'address.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 6789,
            'uploaded_by' => $seller->id,
        ]);

        $this->assertEquals(2, $profile->fresh()->verifications->count());
        $this->assertEquals(2, $seller->fresh()->sellerProfile->verifications->count());
        $this->assertEquals($profile->id, $second->sellerProfile->id);
        $this->assertEquals($seller->id, $second->submitter->id);
        $this->assertEquals($admin->id, $first->reviewer->id);
        $this->assertEquals(2, $second->documents->count());
        $this->assertEquals($second->id, $second->documents->first()->verification->id);
        $this->assertEquals($seller->id, $second->documents->first()->uploader->id);
    }

    public function test_foreign_key_constraints_and_cascade_delete(): void
    {
        $seller = $this->makeAccount('seller', 'fk@test.test');
        $profile = $this->createProfile($seller);
        $verification = $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'submitted',
        ]);
        $verification->documents()->create([
            'type' => 'business_license',
            'file_path' => 'verification-documents/licence.pdf',
            'original_name' => 'licence.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 999,
            'uploaded_by' => $seller->id,
        ]);

        // Bogus parent IDs are rejected by the foreign keys.
        try {
            SellerVerification::create([
                'seller_profile_id' => 999999,
                'submitted_by' => $seller->id,
                'status' => 'submitted',
            ]);
            $this->fail('Expected a foreign key violation for a bogus seller_profile_id.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            $verification->documents()->create([
                'type' => 'tax_document',
                'file_path' => 'verification-documents/tax.pdf',
                'original_name' => 'tax.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 111,
                'uploaded_by' => 999999,
            ]);
            $this->fail('Expected a foreign key violation for a bogus uploaded_by.');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Deleting the profile cascades to its verifications and their documents.
        $profile->delete();
        $this->assertEquals(0, SellerVerification::count());
        $this->assertEquals(0, SellerVerificationDocument::count());
    }
}
