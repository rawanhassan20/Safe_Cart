@extends('layouts.app')

@section('title', 'Transaction #' . $transaction->id)

@section('content')
@php
    $user = auth()->user();
    $isSeller = $user && $transaction->seller_id === $user->id;
    $isBuyer = $user && $transaction->buyer_id === $user->id;
    $isAdmin = $user && $user->role === 'admin';
    $openDispute = $transaction->disputes->firstWhere('status', 'open') ?: $transaction->disputes->firstWhere('status', 'under_review');
@endphp

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h3 mb-0">Transaction #{{ $transaction->id }}</h1>
    @include('partials.status', ['status' => $transaction->status])
</div>

@if (session('payment_confirmation'))
    @php $confirmation = session('payment_confirmation'); @endphp
    <div class="alert alert-success border-success p-4 mb-3">
        <h2 class="h5 mb-2">Payment confirmed</h2>
        <p class="mb-2">
            Your payment of <strong>EGP {{ number_format($confirmation['amount'], 2) }}</strong>
            via <strong>{{ $confirmation['method'] }}</strong> has been recorded and is held until you confirm delivery.
        </p>
        <p class="small mb-0">Reference: <strong>{{ $confirmation['reference'] }}</strong></p>
    </div>
@endif

@if ($isSeller || $isAdmin)
    <div class="card sc-card p-3 mb-3">
        <h2 class="h6">Share this link with the buyer</h2>
        <div class="input-group">
            <input id="transactionLink" type="text" class="form-control" readonly
                   value="{{ route('transactions.byToken', $transaction->token) }}">
            <button id="copyLinkBtn" class="btn btn-sc-primary" type="button" onclick="copyTransactionLink()">Copy link</button>
        </div>
        <p class="small text-muted mt-2 mb-0">Only a logged-in buyer can accept this agreement. The first buyer who opens the link is recorded on this transaction.</p>
    </div>
@endif

<div class="row g-3">
    <div class="col-lg-8">
        {{-- Agreement --}}
        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-3">Agreement</h2>
            @if ($transaction->product && $transaction->product->image)
                <img class="img-fluid rounded mb-3" style="max-height:260px" src="{{ asset('storage/'.$transaction->product->image) }}" alt="{{ $transaction->title }}">
            @endif
            <dl class="row mb-0">
                <dt class="col-sm-4">Product</dt><dd class="col-sm-8">{{ $transaction->title }}</dd>
                @if ($transaction->external_url)
                    <dt class="col-sm-4">External product link</dt>
                    <dd class="col-sm-8">
                        <a href="{{ $transaction->external_url }}" target="_blank" rel="noopener noreferrer">{{ $transaction->external_url }}</a>
                        <div class="small text-muted mt-1">Product reference only — Safe Cart does not verify the external shop or process a payment there.</div>
                    </dd>
                @endif
                <dt class="col-sm-4">Description</dt><dd class="col-sm-8">{{ $transaction->description }}</dd>
                <dt class="col-sm-4">Amount</dt><dd class="col-sm-8 fw-bold">EGP {{ number_format($transaction->amount, 2) }}</dd>
                <dt class="col-sm-4">Expected delivery</dt><dd class="col-sm-8">{{ $transaction->expected_delivery_date->format('d M Y') }}</dd>
                <dt class="col-sm-4">Conditions</dt><dd class="col-sm-8">{{ $transaction->conditions ?: '—' }}</dd>
                <dt class="col-sm-4">Seller</dt><dd class="col-sm-8">{{ $transaction->seller->displayName() }} ({{ $transaction->seller->email }})</dd>
                <dt class="col-sm-4">Buyer</dt><dd class="col-sm-8">{{ $transaction->buyer ? $transaction->buyer->name.' ('.$transaction->buyer->email.')' : 'Not assigned yet' }}</dd>
                @if ($transaction->product)
                    <dt class="col-sm-4">Condition</dt><dd class="col-sm-8">{{ ucfirst($transaction->product->condition) }}</dd>
                @endif
            </dl>
        </div>

        {{-- Delivery --}}
        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-3">Delivery tracking</h2>
            @if ($transaction->delivery)
                <dl class="row">
                    <dt class="col-sm-4">Delivery status</dt>
                    <dd class="col-sm-8">@include('partials.status', ['status' => $transaction->delivery->status])</dd>
                    <dt class="col-sm-4">Tracking info</dt><dd class="col-sm-8">{{ $transaction->delivery->tracking_info ?: '—' }}</dd>
                    <dt class="col-sm-4">Expected date</dt><dd class="col-sm-8">{{ $transaction->expected_delivery_date->format('d M Y') }}</dd>
                    @if ($transaction->delivery->delivered_at)
                        <dt class="col-sm-4">Delivered at</dt><dd class="col-sm-8">{{ $transaction->delivery->delivered_at->format('d M Y H:i') }}</dd>
                    @endif
                </dl>
            @else
                <p class="text-muted mb-0">No delivery record yet.</p>
            @endif

            @if ($isSeller && in_array($transaction->status, ['paid', 'shipped', 'disputed'], true) && ! $openDispute)
                <hr>
                <form method="POST" action="{{ route('transactions.updateDelivery', $transaction) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-5">
                        <span class="form-label d-block">Delivery status</span>
                        @foreach (['preparing' => 'Preparing', 'shipped' => 'Shipped', 'out_for_delivery' => 'Out for Delivery', 'delivered' => 'Delivered'] as $value => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="delivery_status"
                                       id="delivery_{{ $value }}" value="{{ $value }}"
                                       {{ ($transaction->delivery->status ?? '') === $value ? 'checked' : '' }}>
                                <label class="form-check-label" for="delivery_{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tracking_info">Tracking info</label>
                        <input id="tracking_info" type="text" name="tracking_info" class="form-control"
                               value="{{ $transaction->delivery->tracking_info ?? '' }}" placeholder="e.g. Courier + tracking no.">
                    </div>
                    <div class="col-md-3"><button class="btn btn-sc-primary w-100" type="submit">Update</button></div>
                </form>
            @endif

            @if ($isBuyer && in_array($transaction->status, ['paid', 'shipped'], true)
                && $transaction->delivery && $transaction->delivery->status === 'delivered' && ! $openDispute)
                <div class="card sc-card p-3 mb-3 border-primary">
                    <h2 class="h5 mb-2">Have you received your order, and is everything okay?</h2>
                    <p class="small text-muted">
                        A confirmation code was sent to your email (<strong>{{ $transaction->buyer->email }}</strong>).
                        The code expires in 10 minutes and can only be used once.
                        @if (config('mail.default') === 'log')
                            <br>With the <code>log</code> mail driver the email is written to
                            <code>storage/logs/laravel.log</code> — search for “delivery confirmation code”.
                        @endif
                    </p>
                    <div class="row g-3">
                        <div class="col-md-7 border rounded p-3">
                            <h3 class="h6 mb-1">Option A — Yes, everything is okay</h3>
                            <p class="small text-muted mb-2">Enter your one-time code to confirm receipt and release the held payment to the seller.</p>
                            <form method="POST" action="{{ route('transactions.confirmDelivery', $transaction) }}" class="row g-2 align-items-end mb-2" data-confirm="Confirm that you received this product?">
                                @csrf
                                <div class="col-sm-6">
                                    <label class="form-label" for="otp">6-digit code</label>
                                    <input id="otp" type="text" inputmode="numeric" autocomplete="one-time-code" name="otp" maxlength="6" class="form-control" required>
                                </div>
                                <div class="col-sm-6"><button class="btn btn-success w-100" type="submit">Confirm delivery</button></div>
                            </form>
                            <form method="POST" action="{{ route('transactions.requestOtp', $transaction) }}">
                                @csrf
                                <button class="btn btn-outline-primary btn-sm" type="submit">Request a new code (resend email)</button>
                            </form>
                        </div>
                        <div class="col-md-5 border rounded p-3">
                            <h3 class="h6 mb-1">Option B — No, I have a problem</h3>
                            <p class="small text-muted mb-2">Open a dispute and upload evidence. Your payment stays held while an admin reviews the case.</p>
                            <a class="btn btn-outline-danger w-100" href="{{ route('disputes.create', $transaction) }}">Open a dispute</a>
                        </div>
                    </div>
                </div>
            @elseif ($isBuyer && in_array($transaction->status, ['paid', 'shipped'], true) && ! $openDispute)
                <p class="small text-muted mb-3">
                    Waiting for the seller to mark this order as delivered. Once delivered, a confirmation
                    code will be emailed to you at <strong>{{ $transaction->buyer->email }}</strong> — enter it
                    here to complete the transaction.
                </p>
            @endif
        </div>

        {{-- Buyer decision + payment actions --}}
        @if ($isBuyer && $transaction->status === 'pending_agreement')
            <div class="card sc-card p-3 mb-3 border-warning">
                <h2 class="h5">Your decision</h2>
                <p class="text-muted">Accepting means you agree to pay EGP {{ number_format($transaction->amount, 2) }} for this product.</p>
                <div class="d-flex gap-2">
                    <form method="POST" action="{{ route('transactions.accept', $transaction) }}">
                        @csrf
                        <button class="btn btn-success" type="submit">Accept agreement</button>
                    </form>
                    <form method="POST" action="{{ route('transactions.reject', $transaction) }}" data-confirm="Reject this agreement?">
                        @csrf
                        <button class="btn btn-outline-danger" type="submit">Reject agreement</button>
                    </form>
                </div>
            </div>
        @endif

        @if ($isBuyer && $transaction->status === 'awaiting_payment')
            <div class="card sc-card p-3 mb-3 border-primary">
                <h2 class="h5">Ready to pay</h2>
                <p class="text-muted">Your payment is held until you confirm delivery with the OTP.</p>
                <a class="btn btn-sc-primary" href="{{ route('payments.show', $transaction) }}">Proceed to checkout</a>
            </div>
        @endif
    </div>

    <div class="col-lg-4">
        {{-- Payment --}}
        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-3">Payment</h2>
            @if ($transaction->payment)
                <dl class="row mb-0">
                    <dt class="col-5">Status</dt><dd class="col-7">@include('partials.status', ['status' => $transaction->payment->status])</dd>
                    <dt class="col-5">Amount</dt><dd class="col-7">EGP {{ number_format($transaction->payment->amount, 2) }}</dd>
                    <dt class="col-5">Reference</dt><dd class="col-7">{{ $transaction->payment->reference }}</dd>
                    <dt class="col-5">Method</dt><dd class="col-7">{{ $transaction->payment->methodLabel() }}</dd>
                    @if ($transaction->payment->paid_at)
                        <dt class="col-5">Paid at</dt><dd class="col-7">{{ $transaction->payment->paid_at->format('d M Y H:i') }}</dd>
                    @endif
                    @if ($transaction->payment->released_at)
                        <dt class="col-5">Released at</dt><dd class="col-7">{{ $transaction->payment->released_at->format('d M Y H:i') }}</dd>
                    @endif
                    @if ($transaction->payment->refunded_at)
                        <dt class="col-5">Refunded at</dt><dd class="col-7">{{ $transaction->payment->refunded_at->format('d M Y H:i') }}</dd>
                    @endif
                </dl>
            @else
                <p class="mb-0 text-muted">No payment recorded yet. Payment becomes available after the buyer accepts the agreement.</p>
            @endif
        </div>

        {{-- Disputes --}}
        <div class="card sc-card p-3">
            <h2 class="h5 mb-3">Disputes</h2>
            @if ($transaction->disputes->isEmpty())
                <p class="text-muted small">No disputes on this transaction.</p>
            @else
                <div class="list-group mb-3">
                    @foreach ($transaction->disputes as $dispute)
                        <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                           href="{{ route('disputes.show', $dispute) }}">
                            <span>{{ $dispute->title }}</span>
                            @include('partials.status', ['status' => $dispute->status])
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($openDispute)
                <div class="alert alert-danger mb-0">An open dispute blocks payment release and delivery confirmation.</div>
            @endif
        </div>
    </div>
</div>
@endsection
