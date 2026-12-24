<?php

namespace App\Http\Controllers;

use App\Mail\DeliveryOtpMail;
use App\Models\AppNotification;
use App\Models\Delivery;
use App\Models\DeliveryOtp;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    // Seller: list own transactions. Buyer: history. Admin: everything.
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Transaction::with(['seller.sellerProfile', 'buyer', 'payment', 'delivery'])->latest();

        if ($user->role === 'seller') {
            $query->where('seller_id', $user->id);
        } elseif ($user->role === 'buyer') {
            $query->where('buyer_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $transactions = $query->paginate(10)->withQueryString();

        return view('transactions.index', compact('transactions'));
    }

    public function create(Request $request)
    {
        $products = $request->user()->products()->latest()->get();

        return view('transactions.create', compact('products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['nullable', 'exists:products,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expected_delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'conditions' => ['nullable', 'string', 'max:2000'],
        ]);

        // A seller may only build a transaction from their own product.
        if (! empty($data['product_id'])) {
            $product = Product::findOrFail($data['product_id']);
            abort_unless($product->seller_id === $request->user()->id, 403);
        }

        $transaction = Transaction::create([
            'token' => Str::random(40),
            'seller_id' => $request->user()->id,
            'product_id' => $data['product_id'] ?? null,
            'buyer_id' => null,
            'title' => $data['title'],
            'description' => $data['description'],
            'amount' => $data['amount'],
            'expected_delivery_date' => $data['expected_delivery_date'],
            'conditions' => $data['conditions'] ?? null,
            'status' => 'pending_agreement',
        ]);

        Delivery::create(['transaction_id' => $transaction->id]);

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaction created. Share the link below with your buyer.');
    }

    // Buyer-initiated purchase for sample/demo catalog products only.
    public function buySample(Request $request, Product $product)
    {
        abort_unless($request->user()->role === 'buyer', 403);
        abort_unless($product->is_sample, 403, 'Only sample products can be purchased from the catalog.');

        $data = $request->validate([
            'expected_delivery_date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $transaction = Transaction::create([
            'token' => Str::random(40),
            'seller_id' => $product->seller_id,
            'product_id' => $product->id,
            'buyer_id' => $request->user()->id,
            'title' => $product->title,
            'description' => $product->description,
            'amount' => $product->price,
            'expected_delivery_date' => $data['expected_delivery_date'],
            'conditions' => null,
            'status' => 'pending_agreement',
        ]);

        Delivery::create(['transaction_id' => $transaction->id]);

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Sample product selected. Please review and accept the agreement to continue.');
    }

    // Buyer-initiated transaction for a product found outside Safe Cart.
    public function createExternal(Request $request)
    {
        abort_unless($request->user()->role === 'buyer', 403);

        $sellers = User::where('role', 'seller')
            ->with('sellerProfile')
            ->get()
            ->filter(fn (User $seller) => $this->sellerCanSell($seller))
            ->values();

        return view('transactions.external-create', compact('sellers'));
    }

    public function storeExternal(Request $request)
    {
        abort_unless($request->user()->role === 'buyer', 403);

        $data = $request->validate([
            'external_url' => ['required', 'string', 'max:2048', 'url', 'regex:/^https?:\/\//i'],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'seller_id' => ['required', 'integer', 'exists:users,id'],
            'expected_delivery_date' => ['required', 'date', 'after_or_equal:today'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $seller = User::findOrFail($data['seller_id']);

        if ($seller->role !== 'seller') {
            throw ValidationException::withMessages(['seller_id' => 'The selected account is not a seller.']);
        }
        if ($seller->id === $request->user()->id) {
            throw ValidationException::withMessages(['seller_id' => 'You cannot be both the buyer and the seller.']);
        }
        if (! $this->sellerCanSell($seller)) {
            throw ValidationException::withMessages(['seller_id' => 'The selected seller is not verified yet.']);
        }

        // Same agreement snapshot, delivery record and status as every other transaction.
        $transaction = Transaction::create([
            'token' => Str::random(40),
            'seller_id' => $seller->id,
            'buyer_id' => $request->user()->id,
            'product_id' => null,
            'external_url' => $data['external_url'],
            'title' => $data['title'],
            'description' => $data['description'] ?? '',
            'amount' => $data['amount'],
            'expected_delivery_date' => $data['expected_delivery_date'],
            'conditions' => null,
            'status' => 'pending_agreement',
        ]);

        Delivery::create(['transaction_id' => $transaction->id]);

        return redirect()->route('transactions.show', $transaction)
            ->with('success', 'Transaction created. Review and accept the agreement to continue.');
    }

    // Matches EnsureVerifiedSellerMiddleware: verified sellers may sell transactions.
    private function sellerCanSell(User $seller): bool
    {
        $profile = $seller->sellerProfile;

        return (bool) $profile && ($profile->isReallyVerified()
            || (in_array(app()->environment(), ['local', 'testing'], true) && $profile->isDemoVerified()));
    }

    // Detail page by id (owner, assigned buyer, or admin only).
    public function show(Request $request, Transaction $transaction)
    {
        $this->authorizeAccess($request, $transaction);
        $transaction->load(['seller.sellerProfile', 'buyer', 'product', 'payment', 'delivery', 'disputes']);

        return view('transactions.show', compact('transaction'));
    }

    // Shared link page: /t/{token}
    public function showByToken(Request $request, string $token)
    {
        $transaction = Transaction::where('token', $token)
            ->with(['seller.sellerProfile', 'buyer', 'product', 'payment', 'delivery', 'disputes'])
            ->firstOrFail();

        $user = $request->user();

        // Guests must log in first (Laravel sends them back here after login).
        if (! $user) {
            return redirect()->guest(route('transactions.byToken', $token));
        }

        // The seller or an admin can open their own link to preview / copy it.
        if ($user->role === 'admin' || $transaction->seller_id === $user->id) {
            return view('transactions.show', compact('transaction'));
        }

        abort_unless($user->role === 'buyer', 403);

        // First buyer to open the link becomes the buyer on this transaction.
        if ($transaction->buyer_id === null) {
            $transaction->update(['buyer_id' => $user->id]);
            $transaction->refresh();
        }

        abort_unless($transaction->buyer_id === $user->id, 403, 'This transaction belongs to another buyer.');

        return view('transactions.show', compact('transaction'));
    }

    public function accept(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);
        abort_unless($transaction->status === 'pending_agreement', 422, 'This agreement can no longer be accepted.');

        $transaction->update([
            'status' => 'awaiting_payment',
            'accepted_at' => now(),
        ]);

        AppNotification::notifyUser($transaction->seller, 'Agreement accepted',
            "The buyer accepted transaction #{$transaction->id}.", route('transactions.show', $transaction));

        return back()->with('success', 'Agreement accepted. You can now proceed to checkout.');
    }

    public function reject(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);
        abort_unless($transaction->status === 'pending_agreement', 422, 'This agreement can no longer be rejected.');

        $transaction->update([
            'status' => 'rejected',
            'rejected_at' => now(),
        ]);

        AppNotification::notifyUser($transaction->seller, 'Agreement rejected',
            "The buyer rejected transaction #{$transaction->id}.", route('transactions.show', $transaction));

        return back()->with('success', 'Agreement rejected.');
    }

    // Seller updates delivery progress.
    public function updateDelivery(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->seller_id === $request->user()->id, 403);

        $data = $request->validate([
            'delivery_status' => ['required', 'in:preparing,shipped,in_transit,out_for_delivery,delivered'],
            'tracking_info' => ['nullable', 'string', 'max:255'],
        ]);

        abort_if($transaction->hasOpenDispute(), 422, 'Delivery cannot be changed while a dispute is open.');

        $labels = [
            'preparing' => 'Preparing',
            'shipped' => 'Shipped',
            'in_transit' => 'In transit',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
        ];
        $newStatusLabel = $labels[$data['delivery_status']];

        $delivery = $transaction->delivery ?: Delivery::create(['transaction_id' => $transaction->id]);
        $wasDelivered = $delivery->status === 'delivered';
        $newTrackingInfo = $data['tracking_info'] ?? $delivery->tracking_info;
        $statusChanged = $data['delivery_status'] !== $delivery->status;
        $trackingChanged = $newTrackingInfo !== $delivery->tracking_info;

        // Nothing actually changed: inform the seller, do not notify the buyer.
        if (! $statusChanged && ! $trackingChanged) {
            return back()->with('info', "No changes submitted. Delivery status remains {$newStatusLabel}.");
        }

        $delivery->update([
            'status' => $data['delivery_status'],
            'tracking_info' => $newTrackingInfo,
            'delivered_at' => $data['delivery_status'] === 'delivered' ? now() : $delivery->delivered_at,
        ]);

        if (in_array($data['delivery_status'], ['shipped', 'in_transit', 'out_for_delivery'], true)
            && $transaction->status === 'paid') {
            $transaction->update(['status' => 'shipped']);
        }

        if ($transaction->buyer) {
            AppNotification::notifyUser($transaction->buyer, 'Delivery update',
                "Delivery for transaction #{$transaction->id} is now: {$delivery->status}.",
                route('transactions.show', $transaction));
        }

        // Becoming "delivered" creates the buyer's confirmation code and emails it.
        $otpEmailed = null;
        if (! $wasDelivered && $data['delivery_status'] === 'delivered') {
            $otpEmailed = $this->sendNewDeliveryOtp($transaction);
        }

        if ($otpEmailed === false) {
            return back()->with('error', 'Delivery status updated to Delivered, but the confirmation '
                . 'code could not be emailed to the buyer. They can request a new code from the transaction page.');
        }

        $success = $statusChanged
            ? "Delivery status updated to {$newStatusLabel}."
            : 'Tracking information updated.';
        if ($otpEmailed) {
            $success .= ' A confirmation code was emailed to the buyer.';
        }

        return back()->with('success', $success);
    }

    // Buyer asks for a new confirmation code (resend). The code is emailed, never shown here.
    public function requestOtp(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);
        abort_unless(in_array($transaction->status, ['paid', 'shipped'], true), 422,
            'A confirmation code is only available after payment and shipment.');
        abort_unless($transaction->delivery && $transaction->delivery->status === 'delivered', 422,
            'The seller has not marked this order as delivered yet.');
        abort_if($transaction->hasOpenDispute(), 422, 'Cannot confirm delivery while a dispute is open.');

        if (! $this->sendNewDeliveryOtp($transaction)) {
            return back()->with('error', 'The confirmation code could not be emailed. Please try again later.');
        }

        return back()->with('success', 'A new confirmation code was emailed to '
            . $transaction->buyer->email . '. It expires in 10 minutes.');
    }

    // Buyer confirms receipt with the OTP. This completes the transaction.
    public function confirmDelivery(Request $request, Transaction $transaction)
    {
        abort_unless($transaction->buyer_id === $request->user()->id, 403);

        $data = $request->validate([
            'otp' => ['required', 'string', 'size:6'],
        ]);

        abort_if($transaction->hasOpenDispute(), 422, 'Cannot confirm delivery while a dispute is open.');
        abort_unless(in_array($transaction->status, ['paid', 'shipped'], true), 422,
            'This transaction cannot be confirmed now.');
        abort_unless($transaction->delivery && $transaction->delivery->status === 'delivered', 422,
            'The seller has not marked this order as delivered yet.');

        $otp = DeliveryOtp::where('transaction_id', $transaction->id)
            ->where('buyer_id', $request->user()->id)
            ->whereNull('used_at')
            ->latest()
            ->first();

        abort_unless($otp && $otp->isUsable(), 422, 'No valid code. Please request a new code.');

        if (! Hash::check($data['otp'], $otp->code_hash)) {
            $otp->increment('attempts');
            abort(422, 'Incorrect code.');
        }

        $otp->update(['used_at' => now()]);

        $delivery = $transaction->delivery ?: Delivery::create(['transaction_id' => $transaction->id]);
        $delivery->update([
            'status' => 'delivered',
            'delivered_at' => now(),
            'confirmed_at' => now(),
        ]);

        // No open dispute => the held payment can be released to the seller.
        $transaction->update(['status' => 'completed', 'completed_at' => now()]);

        $payment = $transaction->payment;
        if ($payment && $payment->status === 'held') {
            $payment->update(['status' => 'released', 'released_at' => now()]);
        }

        AppNotification::notifyUser($transaction->seller, 'Delivery confirmed',
            "Transaction #{$transaction->id} was completed. Payment marked released.",
            route('transactions.show', $transaction));
        AppNotification::notifyUser($transaction->buyer, 'Delivery confirmed',
            "Transaction #{$transaction->id} was completed. Thank you for confirming delivery.",
            route('transactions.show', $transaction));

        return back()->with('success', 'Delivery confirmed. Transaction completed and payment released.');
    }

    // Create a fresh code for this transaction's buyer and email it.
    // Only the bcrypt hash is stored. Returns false if the email could not be sent.
    private function sendNewDeliveryOtp(Transaction $transaction): bool
    {
        $buyer = $transaction->buyer;
        if (! $buyer) {
            return false;
        }

        // Invalidate any previous unused codes for this transaction.
        DeliveryOtp::where('transaction_id', $transaction->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DeliveryOtp::create([
            'transaction_id' => $transaction->id,
            'buyer_id' => $buyer->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);

        try {
            Mail::to($buyer->email)->send(new DeliveryOtpMail($transaction->id, $code));
        } catch (\Throwable $e) {
            // Never log the code itself; just record that sending failed.
            Log::error('Could not send delivery confirmation code email.', [
                'transaction_id' => $transaction->id,
                'buyer_id' => $buyer->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    private function authorizeAccess(Request $request, Transaction $transaction): void
    {
        $user = $request->user();

        if ($user->role === 'admin') {
            return;
        }

        abort_unless($transaction->involves($user->id), 403);
    }
}
