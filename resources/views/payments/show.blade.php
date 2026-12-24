@extends('layouts.app')

@section('title', 'Checkout')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h3 mb-0">Checkout</h1>
    <a class="btn btn-outline-secondary" href="{{ route('transactions.show', $transaction) }}">Back to transaction</a>
</div>

<form method="POST" action="{{ route('payments.process', $transaction) }}">
    @csrf
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card sc-card p-4 mb-3">
                <h2 class="h5 mb-3">Select a payment method</h2>
                <div class="d-grid gap-2 mb-3">
                    @foreach ($methods as $value => $label)
                        <label class="border rounded p-3 d-flex align-items-start gap-3 mb-0" for="method_{{ $value }}"
                               style="cursor:pointer">
                            <input class="form-check-input mt-1" type="radio" name="method"
                                   id="method_{{ $value }}" value="{{ $value }}"
                                   {{ old('method') === $value ? 'checked' : '' }} required>
                            <span class="d-block fw-semibold">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('method')
                    <div class="text-danger small mb-3">{{ $message }}</div>
                @enderror

                <div class="sc-method-panel border rounded p-3" data-method="local_transfer">
                    <h3 class="h6 mb-2">Local transfer / test card details</h3>
                    <label class="form-label" for="test_card_code">Test card code</label>
                    <input id="test_card_code" type="text" name="test_card_code" class="form-control"
                           value="{{ old('test_card_code') }}" placeholder="TEST-4242">
                    <div class="form-text">
                        Test values only: enter <code>TEST-4242</code> to approve or <code>TEST-0002</code> to decline.
                        Do not enter real card numbers, CVVs, PINs, or banking details.
                    </div>
                    @error('test_card_code')
                        <div class="text-danger small mt-2">{{ $message }}</div>
                    @enderror
                </div>

                <div class="sc-method-panel border rounded p-3" data-method="voucher">
                    <h3 class="h6 mb-2">Redeem a Safe Cart voucher</h3>
                    <label class="form-label" for="voucher_code">Voucher code</label>
                    <input id="voucher_code" type="text" name="voucher_code" class="form-control"
                           value="{{ old('voucher_code') }}" placeholder="Enter voucher code">
                    <div class="form-text">The voucher must be active, unused, unexpired, and cover the order amount.</div>
                    @error('voucher_code')
                        <div class="text-danger small mt-2">{{ $message }}</div>
                    @enderror
                </div>

                <div class="sc-method-panel border rounded p-3" data-method="wallet">
                    <h3 class="h6 mb-2">Safe Cart Wallet</h3>
                    <p class="mb-1">Available balance: <strong>EGP {{ number_format($walletBalance, 2) }}</strong></p>
                    <p class="small text-muted mb-0">The exact order amount is deducted from your wallet when you pay.</p>
                </div>
            </div>

            <div class="card sc-card p-4">
                <h2 class="h5 mb-2">Safe Cart protection</h2>
                <p class="text-muted mb-0">
                    Your payment is recorded as <strong>held</strong> until you receive the order and confirm delivery
                    with your one-time code. If anything goes wrong, you can open a dispute for admin review.
                </p>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card sc-card p-4">
                <h2 class="h5 mb-3">Order summary</h2>
                <dl class="row mb-3">
                    <dt class="col-5 text-muted">Product</dt><dd class="col-7 fw-semibold">{{ $transaction->title }}</dd>
                    <dt class="col-5 text-muted">Seller</dt>
                    <dd class="col-7">{{ $transaction->seller->displayName() }}<div class="small text-muted">{{ $transaction->seller->email }}</div></dd>
                    <dt class="col-5 text-muted">Buyer</dt><dd class="col-7">{{ $transaction->buyer->name }}</dd>
                    <dt class="col-5 text-muted">Expected delivery</dt><dd class="col-7">{{ $transaction->expected_delivery_date->format('d M Y') }}</dd>
                    @if ($transaction->external_url)
                        <dt class="col-5 text-muted">Product link</dt>
                        <dd class="col-7 text-break"><a href="{{ $transaction->external_url }}" target="_blank" rel="noopener noreferrer">View product</a></dd>
                    @endif
                </dl>
                @if ($transaction->description)
                    <p class="small text-muted border-top pt-3 mb-3">{{ $transaction->description }}</p>
                @endif
                <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-2">
                    <span class="fw-semibold">Total</span>
                    <span class="fs-4 fw-bold">EGP {{ number_format($transaction->amount, 2) }}</span>
                </div>
                <p class="small text-muted mb-3">Safe Cart Wallet balance: <strong>EGP {{ number_format($walletBalance, 2) }}</strong></p>
                <button class="btn btn-sc-primary btn-lg w-100" type="submit">Pay Now</button>
                <p class="small text-muted text-center mt-2 mb-0">Local checkout — no card or banking details are collected.</p>
            </div>
        </div>
    </div>
</form>
@endsection
