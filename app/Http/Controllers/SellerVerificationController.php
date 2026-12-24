<?php

namespace App\Http\Controllers;

use App\Models\SellerProfile;
use App\Models\SellerVerification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SellerVerificationController extends Controller
{
    // GET /seller/verification — status/submission page.
    public function index(Request $request)
    {
        $user = $request->user();
        $profile = $user->sellerProfile;

        $latestVerification = null;
        if ($profile) {
            $latestVerification = $profile->verifications()->latest()->first();
        }

        // Required document types per seller_type (matches the DB enum).
        $requiredTypes = [];
        if ($profile && in_array($profile->seller_type, ['individual', 'business'], true)) {
            $requiredTypes = $profile->seller_type === 'individual'
                ? ['government_id', 'proof_of_address']
                : ['business_license', 'proof_of_address'];
        }

        return view('seller.verification', [
            'profile' => $profile,
            'latestVerification' => $latestVerification,
            'requiredTypes' => $requiredTypes,
        ]);
    }

    // POST /seller/verification — submit a verification request for the
    // authenticated seller's own SellerProfile.
    public function store(Request $request)
    {
        $user = $request->user();

        $profile = $user->sellerProfile;
        if (! $profile) {
            abort(403, 'No seller profile found for your account.');
        }

        $data = $request->validate([
            'seller_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        // Only one active (submitted/under_review) request is allowed per profile.
        $verification = DB::transaction(function () use ($profile, $data, $user) {
            // Serialize submissions per profile: lock the profile row so the
            // duplicate check and the insert are atomic under concurrency.
            SellerProfile::whereKey($profile->id)->lockForUpdate();

            if ($profile->verifications()->whereIn('status', ['submitted', 'under_review'])->exists()) {
                return null;
            }

            return $profile->verifications()->create([
                'submitted_by' => $user->id,
                'status' => 'submitted',
                'seller_notes' => $data['seller_notes'] ?? null,
                'submitted_at' => now(),
            ]);
        });

        if (! $verification) {
            return back()->with('error', 'You already have an active verification request.');
        }

        return redirect()->route('seller.verification')->with('success', 'Verification request submitted.');
    }

    // POST /seller/verification/documents — upload one document for the
    // authenticated seller's own verification request.
    public function uploadDocument(Request $request)
    {
        $user = $request->user();

        $profile = $user->sellerProfile;
        if (! $profile) {
            abort(403, 'No seller profile found for your account.');
        }

        $data = $request->validate([
            'seller_verification_id' => ['required', 'integer'],
            'type' => ['required', 'string', 'in:government_id,proof_of_address,business_license,tax_document,representative_authority'],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ]);

        // Only the owner's verification request may receive documents.
        $verification = SellerVerification::find($data['seller_verification_id']);
        if (! $verification || $verification->seller_profile_id !== $profile->id) {
            abort(403, 'You can only upload documents to your own verification request.');
        }

        // Only submitted/under_review verifications accept documents.
        if (! in_array($verification->status, ['submitted', 'under_review'], true)) {
            abort(422, 'Documents can only be uploaded to a submitted or under_review verification request.');
        }

        // Validate the actual detected MIME type, not just the extension.
        $file = $request->file('document');
        $mime = $file->getMimeType();
        $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($mime, $allowedMimes, true)) {
            abort(422, 'Unsupported file type.');
        }

        // Prevent duplicate document types for the same verification.
        // The check and insert run in a transaction, serialized by a row
        // lock on the verification.
        $document = DB::transaction(function () use ($verification, $data, $user, $file, $mime) {
            SellerVerification::whereKey($verification->id)->lockForUpdate();

            if ($verification->documents()->where('type', $data['type'])->exists()) {
                return null;
            }

            return $verification->documents()->create([
                'seller_verification_id' => $verification->id,
                'type' => $data['type'],
                'file_path' => $file->store('seller-verification-documents', 'verification'),
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $mime,
                'file_size' => $file->getSize(),
                'uploaded_by' => $user->id,
            ]);
        });

        if (! $document) {
            return back()->with('error', 'A document of this type has already been uploaded for this verification request.');
        }

        return back()->with('success', 'Document uploaded.');
    }
}
