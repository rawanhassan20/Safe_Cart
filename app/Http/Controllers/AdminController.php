<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Dispute;
use App\Models\SellerVerification;
use App\Models\SellerVerificationDocument;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function dashboard()
    {
        return view('admin.dashboard', [
            'usersCount' => User::count(),
            'transactionsCount' => Transaction::count(),
            'openDisputesCount' => Dispute::where('status', '!=', 'resolved')->count(),
            'completedCount' => Transaction::where('status', 'completed')->count(),
            'recentTransactions' => Transaction::with(['seller.sellerProfile', 'buyer'])->latest()->take(8)->get(),
            'recentDisputes' => Dispute::with(['transaction', 'opener'])->latest()->take(8)->get(),
        ]);
    }

    public function users(Request $request)
    {
        $query = User::latest();

        $role = $request->query('role');
        if (in_array($role, ['buyer', 'seller', 'admin'], true)) {
            $query->where('role', $role);
        }

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users', compact('users'));
    }

    public function updateUserRole(Request $request, User $user)
    {
        $data = $request->validate(['role' => ['required', 'in:buyer,seller,admin']]);
        $user->update($data);

        return back()->with('success', "Role for {$user->name} changed to {$data['role']}.");
    }

    public function transactions(Request $request)
    {
        $query = Transaction::with(['seller.sellerProfile', 'buyer', 'payment'])->latest();
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        $transactions = $query->paginate(15)->withQueryString();

        return view('admin.transactions', compact('transactions'));
    }

    // List verification requests that are still open for review
    // (submitted or under_review).
    public function verifications(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'admin', 403);

        $verifications = SellerVerification::whereIn('status', ['submitted', 'under_review'])
            ->with(['sellerProfile.user', 'submitter'])
            ->latest()
            ->paginate(15);

        return view('admin.verifications', compact('verifications'));
    }

    // Show one verification request with seller details and documents.
    public function verificationShow(Request $request, SellerVerification $verification)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'admin', 403);

        $verification->loadMissing(['sellerProfile.user', 'submitter', 'reviewer', 'documents.uploader']);

        return view('admin.verification-show', compact('verification'));
    }

    // Download a verification document from the private verification disk.
    // The document must belong to the requested verification.
    public function verificationDocument(Request $request, SellerVerification $verification, SellerVerificationDocument $document)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'admin', 403);

        abort_unless($document->seller_verification_id === $verification->id, 404);

        return Storage::disk('verification')->download($document->file_path);
    }

    // Approve or reject a verification request.
    public function review(Request $request, SellerVerification $verification)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'admin', 403);

        // Only submitted/under_review requests can be reviewed.
        if (! in_array($verification->status, ['submitted', 'under_review'], true)) {
            abort(422, 'This verification request has already been reviewed.');
        }

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'feedback' => ['required', 'string', 'max:2000'],
        ]);

        // Transaction with row lock to prevent conflicting review actions.
        $verification = DB::transaction(function () use ($verification, $data, $user) {
            SellerVerification::whereKey($verification->id)->lockForUpdate();
            $verification = $verification->fresh();

            // Re-check status under lock.
            if (! in_array($verification->status, ['submitted', 'under_review'], true)) {
                abort(422, 'This verification request has already been reviewed.');
            }

            // Approval requires all required documents:
            // individual: government_id + proof_of_address; business: business_license + proof_of_address.
            if ($data['decision'] === 'approved') {
                $required = $verification->sellerProfile && $verification->sellerProfile->seller_type === 'business'
                    ? ['business_license', 'proof_of_address']
                    : ['government_id', 'proof_of_address'];

                $types = $verification->documents()->pluck('type')->all();
                $missing = array_values(array_diff($required, $types));

                if ($missing) {
                    throw ValidationException::withMessages([
                        'decision' => 'Missing required document(s): ' . implode(', ', $missing),
                    ]);
                }
            }

            $verification->update([
                'status' => $data['decision'],
                'reviewer_id' => $user->id,
                'reviewed_at' => now(),
                'seller_visible_notes' => $data['feedback'],
            ]);

            if ($data['decision'] === 'approved') {
                // Enable the real-verified state on the seller profile.
                $verification->sellerProfile->update([
                    'status' => 'verified',
                    'verification_source' => 'manual_review',
                    'verified_at' => now(),
                ]);
            } else {
                // Rejected: profile is marked rejected so it does not count as verified.
                $verification->sellerProfile->update([
                    'status' => 'rejected',
                ]);
            }

            return $verification;
        });

        // Notify the seller (submitter) about the decision.
        $seller = $verification->submitter;
        if ($seller) {
            AppNotification::notifyUser($seller, $data['decision'] === 'approved' ? 'Verification approved' : 'Verification rejected',
                "Your verification request #{$verification->id} was " . $data['decision'] . '.',
                route('seller.verification'));
        }

        return back()->with('success', 'Verification request ' . $data['decision'] . '.');
    }
}
