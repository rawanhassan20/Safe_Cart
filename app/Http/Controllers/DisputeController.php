<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    // List disputes: admin sees all, buyer/seller see disputes on their transactions.
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Dispute::with(['transaction.seller.sellerProfile', 'transaction.buyer', 'opener'])->latest();

        if ($user->role === 'buyer') {
            $query->whereHas('transaction', fn ($q) => $q->where('buyer_id', $user->id));
        } elseif ($user->role === 'seller') {
            $query->whereHas('transaction', fn ($q) => $q->where('seller_id', $user->id));
        }

        $disputes = $query->paginate(10);

        return view('disputes.index', compact('disputes'));
    }

    // Only the buyer who owns the transaction can open a dispute.
    public function create(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);
        abort_if($transaction->status === 'completed', 422,
            'A dispute cannot be opened on a completed transaction.');

        return view('disputes.create', compact('transaction'));
    }

    public function store(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'evidence_note' => ['nullable', 'string', 'max:255'],
        ]);

        abort_if($transaction->hasOpenDispute(), 422, 'There is already an open dispute for this transaction.');
        abort_if($transaction->status === 'completed', 422,
            'A dispute cannot be opened on a completed transaction.');
        abort_if(in_array($transaction->status, ['pending_agreement', 'rejected', 'cancelled'], true), 422,
            'A dispute cannot be opened before the agreement is accepted.');

        $dispute = Dispute::create([
            'transaction_id' => $transaction->id,
            'opened_by' => $request->user()->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'status' => 'open',
        ]);

        if ($request->hasFile('evidence')) {
            $file = $request->file('evidence');
            DisputeEvidence::create([
                'dispute_id' => $dispute->id,
                'user_id' => $request->user()->id,
                'file_path' => $file->store('evidence', 'public'),
                'file_name' => $file->getClientOriginalName(),
                'note' => $data['evidence_note'] ?? null,
            ]);
        }

        // Block completion / payment release while this dispute is open.
        if ($transaction->status !== 'completed') {
            $transaction->update(['status' => 'disputed']);
        }

        $other = $transaction->seller_id === $request->user()->id ? $transaction->buyer : $transaction->seller;
        if ($other) {
            AppNotification::notifyUser($other, 'Dispute opened',
                "A dispute was opened on transaction #{$transaction->id}.", route('disputes.show', $dispute));
        }

        User::where('role', 'admin')->each(fn ($admin) => AppNotification::notifyUser(
            $admin, 'New dispute', "Dispute #{$dispute->id} needs review.", route('disputes.show', $dispute)
        ));

        return redirect()->route('disputes.show', $dispute)->with('success', 'Dispute opened. Please add your response and evidence.');
    }

    public function show(Request $request, Dispute $dispute)
    {
        $user = $request->user();
        $transaction = $dispute->transaction;

        abort_unless(
            $user->role === 'admin' || $transaction->involves($user->id),
            403
        );

        $dispute->load(['transaction.seller.sellerProfile', 'transaction.buyer', 'transaction.payment', 'opener', 'resolver', 'evidence.user', 'messages.user']);

        return view('disputes.show', compact('dispute', 'transaction'));
    }

    // Buyer/seller response message.
    public function respond(Request $request, Dispute $dispute)
    {
        $transaction = $dispute->transaction;
        abort_unless($transaction->involves($request->user()->id), 403);
        abort_if($dispute->status === 'resolved', 422, 'This dispute is already resolved.');

        $data = $request->validate(['message' => ['required', 'string']]);
        $dispute->messages()->create(['user_id' => $request->user()->id, 'message' => $data['message']]);

        return back()->with('success', 'Response posted.');
    }

    // Upload an evidence file (image or PDF, max 5 MB).
    public function uploadEvidence(Request $request, Dispute $dispute)
    {
        $transaction = $dispute->transaction;
        abort_unless($transaction->involves($request->user()->id), 403);
        abort_if($dispute->status === 'resolved', 422, 'This dispute is already resolved.');

        $data = $request->validate([
            'evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $file = $request->file('evidence');
        DisputeEvidence::create([
            'dispute_id' => $dispute->id,
            'user_id' => $request->user()->id,
            'file_path' => $file->store('evidence', 'public'),
            'file_name' => $file->getClientOriginalName(),
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', 'Evidence uploaded.');
    }

    // Admin records a decision. This settles the payment status accordingly.
    public function resolve(Request $request, Dispute $dispute)
    {
        abort_unless($request->user()->role === 'admin', 403);
        abort_if($dispute->status === 'resolved', 422, 'This dispute is already resolved.');

        $data = $request->validate([
            'decision' => ['required', 'in:refund_buyer,release_seller,no_action'],
            'admin_notes' => ['required', 'string'],
        ]);

        $transaction = $dispute->transaction;
        $transaction->loadMissing('payment');

        $dispute->update([
            'status' => 'resolved',
            'decision' => $data['decision'],
            'admin_notes' => $data['admin_notes'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $payment = $transaction->payment;

        if ($data['decision'] === 'refund_buyer' && $payment) {
            $payment->update(['status' => 'refunded', 'refunded_at' => now()]);
            $transaction->update(['status' => 'cancelled']);
        } elseif ($data['decision'] === 'release_seller' && $payment) {
            $payment->update(['status' => 'released', 'released_at' => now()]);
            $transaction->update(['status' => 'completed', 'completed_at' => now()]);
        } elseif ($data['decision'] === 'no_action') {
            // Restore the pre-dispute stage based on payment/delivery state.
            $restored = $payment && $payment->status === 'held' ? 'paid' : 'awaiting_payment';
            if ($payment && $payment->status === 'released') {
                $restored = 'completed';
            }
            $transaction->update(['status' => $restored]);
        }

        foreach ([$transaction->buyer, $transaction->seller] as $party) {
            if ($party) {
                AppNotification::notifyUser($party, 'Dispute resolved',
                    "Dispute #{$dispute->id} was resolved: {$data['decision']}.", route('disputes.show', $dispute));
            }
        }

        return back()->with('success', 'Decision recorded and transaction settled (payment status updated).');
    }
}
