<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminSellerVerificationReviewTest extends TestCase
{
    use RefreshDatabase;

    // ---- helpers ----

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Admin User',
            'email' => 'admin@test.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);
    }

    private function makeSeller(string $email): User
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

    private function makeBuyer(): User
    {
        return User::create([
            'name' => 'Buyer User',
            'email' => 'buyer@test.test',
            'password' => Hash::make('password'),
            'role' => 'buyer',
        ]);
    }

    private function makeSubmittedVerification(User $seller): SellerVerification
    {
        return $seller->sellerProfile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }

    private function addDocument(SellerVerification $verification, string $type, string $filePath, ?int $uploadedBy = null): SellerVerificationDocument
    {
        return $verification->documents()->create([
            'seller_verification_id' => $verification->id,
            'type' => $type,
            'file_path' => $filePath,
            'original_name' => basename($filePath),
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by' => $uploadedBy ?? $verification->submitter_id,
        ]);
    }

    // ---- access control ----

    public function test_buyer_and_seller_cannot_access_admin_verification_routes(): void
    {
        $buyer = $this->makeBuyer();
        $seller = $this->makeSeller('seller-access@test.test');
        $verification = $this->makeSubmittedVerification($seller);
        $admin = $this->makeAdmin();

        // Buyer
        $this->actingAs($buyer)->get(route('admin.verifications'))->assertForbidden();
        $this->actingAs($buyer)->get(route('admin.verifications', $verification))->assertForbidden();
        $this->actingAs($buyer)->post(route('admin.verifications.review', $verification), [])->assertForbidden();

        // Seller
        $this->actingAs($seller)->get(route('admin.verifications'))->assertForbidden();
        $this->actingAs($seller)->get(route('admin.verifications', $verification))->assertForbidden();
        $this->actingAs($seller)->post(route('admin.verifications.review', $verification), [])->assertForbidden();
    }

    // ---- list and view ----

    public function test_admin_can_list_and_view_verification_requests(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('list-view@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $response = $this->actingAs($admin)->get(route('admin.verifications'));
        $response->assertOk();
        $response->assertSee($seller->sellerProfile->display_name);
        $response->assertSee($seller->sellerProfile->seller_type);

        $response = $this->actingAs($admin)->get(route('admin.verifications.show', $verification));
        $response->assertOk();
        $response->assertSee($seller->sellerProfile->display_name);
        $response->assertSee('Documents');
    }

    // ---- document download ----

    public function test_admin_can_download_document_of_selected_verification(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('download@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $filePath = 'seller-verification-documents/government_id.pdf';
        Storage::disk('verification')->makeDirectory('seller-verification-documents');
        Storage::disk('verification')->put($filePath, 'PDF content');
        $document = $this->addDocument($verification, 'government_id', $filePath, $seller->id);

        $response = $this->actingAs($admin)->get(route('admin.verifications.document', [$verification, $document]));
        $response->assertOk();
    }

    public function test_cross_verification_document_access_is_denied(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('cross@test.test');
        $verification1 = $this->makeSubmittedVerification($seller);
        $verification2 = $this->makeSubmittedVerification($seller);

        $filePath1 = 'seller-verification-documents/government_id.pdf';
        Storage::disk('verification')->makeDirectory('seller-verification-documents');
        Storage::disk('verification')->put($filePath1, 'PDF content');
        $doc1 = $this->addDocument($verification1, 'government_id', $filePath1, $seller->id);

        // document of verification2 requested via verification1 route
        $filePath2 = 'seller-verification-documents/proof_of_address.pdf';
        Storage::disk('verification')->put($filePath2, 'PDF content');
        $doc2 = $this->addDocument($verification2, 'proof_of_address', $filePath2, $seller->id);

        $this->actingAs($admin)->get(route('admin.verifications.document', [$verification1, $doc2]))->assertNotFound();
    }

    public function test_document_types_are_displayed_human_readable(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('doc-types@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        Storage::disk('verification')->makeDirectory('seller-verification-documents');
        $this->addDocument($verification, 'government_id', 'seller-verification-documents/government_id.pdf', $seller->id);
        $this->addDocument($verification, 'proof_of_address', 'seller-verification-documents/proof_of_address.pdf', $seller->id);
        $this->addDocument($verification, 'business_license', 'seller-verification-documents/business_license.pdf', $seller->id);

        $response = $this->actingAs($admin)->get(route('admin.verifications.show', $verification));
        $response->assertOk();
        $response->assertSee('Government ID');
        $response->assertSee('Proof of Address');
        $response->assertSee('Business License');
    }

    // ---- approval ----

    public function test_approval_succeeds_when_required_documents_exist(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('approve-ok@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        // Individual requires government_id + proof_of_address
        $this->addDocument($verification, 'government_id', 'seller-verification-documents/government_id.pdf', $seller->id);
        $this->addDocument($verification, 'proof_of_address', 'seller-verification-documents/proof_of_address.pdf', $seller->id);

        $response = $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'approved',
            'feedback' => 'All good',
        ]);

        $response->assertSessionHas('success', 'Verification request approved.');
        $this->assertDatabaseHas('seller_verifications', [
            'id' => $verification->id,
            'status' => 'approved',
            'reviewer_id' => $admin->id,
            'seller_visible_notes' => 'All good',
        ]);
        $this->assertDatabaseHas('seller_profiles', [
            'user_id' => $seller->id,
            'status' => 'verified',
            'verification_source' => 'manual_review',
        ]);

        // Seller notified
        $this->assertDatabaseHas('notifications', [
            'user_id' => $seller->id,
            'title' => 'Verification approved',
        ]);
    }

    public function test_approval_fails_when_required_documents_missing(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('approve-missing@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        // Only government_id present; proof_of_address missing
        $this->addDocument($verification, 'government_id', 'seller-verification-documents/government_id.pdf', $seller->id);

        $response = $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'approved',
            'feedback' => 'Should approve',
        ]);

        $response->assertSessionHasErrors('decision');
        $this->assertDatabaseHas('seller_verifications', [
            'id' => $verification->id,
            'status' => 'submitted',
        ]);
        $this->assertDatabaseHas('seller_profiles', [
            'user_id' => $seller->id,
            'status' => 'pending',
        ]);
    }

    // ---- rejection ----

    public function test_rejection_saves_seller_visible_feedback(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('reject@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        $response = $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'rejected',
            'feedback' => 'Incomplete documents.',
        ]);

        $response->assertSessionHas('success', 'Verification request rejected.');
        $this->assertDatabaseHas('seller_verifications', [
            'id' => $verification->id,
            'status' => 'rejected',
            'reviewer_id' => $admin->id,
            'seller_visible_notes' => 'Incomplete documents.',
        ]);
        $this->assertDatabaseHas('seller_profiles', [
            'user_id' => $seller->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $seller->id,
            'title' => 'Verification rejected',
        ]);
    }

    // ---- resubmission after rejection ----

    public function test_seller_can_submit_new_request_after_rejection(): void
    {
        $seller = $this->makeSeller('resubmit@test.test');
        $profile = $seller->sellerProfile;

        // A previous rejected verification
        $profile->verifications()->create([
            'submitted_by' => $seller->id,
            'status' => 'rejected',
            'seller_visible_notes' => 'Incomplete documents.',
            'submitted_at' => now(),
        ]);

        // Seller submits a new request
        $this->actingAs($seller)->post(route('seller.verification.store'), [])
            ->assertRedirect(route('seller.verification'))
            ->assertSessionHas('success', 'Verification request submitted.');

        $this->assertEquals(2, SellerVerification::count());
    }

    // ---- cannot review twice ----

    public function test_approved_or_rejected_requests_cannot_be_reviewed_again(): void
    {
        $admin = $this->makeAdmin();
        $seller = $this->makeSeller('noreview@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        // Reject it first
        $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'rejected',
            'feedback' => 'No',
        ])->assertSessionHas('success');

        // Second review attempt should 422
        $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'approved',
            'feedback' => 'No',
        ])->assertStatus(422);
    }

    // ---- approved seller can access verified-seller routes ----

    public function test_approved_seller_can_access_verified_seller_routes(): void
    {
        $seller = $this->makeSeller('verified-seller@test.test');
        $verification = $this->makeSubmittedVerification($seller);

        // Complete required documents for individual
        $this->addDocument($verification, 'government_id', 'seller-verification-documents/government_id.pdf', $seller->id);
        $this->addDocument($verification, 'proof_of_address', 'seller-verification-documents/proof_of_address.pdf', $seller->id);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.verifications.review', $verification), [
            'decision' => 'approved',
            'feedback' => 'All good',
        ])->assertSessionHas('success');

        // Now the seller can access the verified-seller route.
        // Re-fetch a fresh seller instance so the sellerProfile relation is not
        // the stale cached "pending" relation loaded before approval.
        $seller = $seller->fresh();
        $this->actingAs($seller)->get(route('products.create'))->assertOk();
    }
}
