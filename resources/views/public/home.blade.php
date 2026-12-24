@extends('layouts.app')

@section('title', 'Home')

@section('content')
<div class="sc-hero p-5 mb-4 text-center">
    <h1 class="fw-bold">Buy online without fear of being cheated.</h1>
    <p class="lead mb-4">Safe Cart documents the agreement, records the payment, tracks delivery,
    and confirms receipt with an OTP before the seller is paid.</p>
    <a href="{{ route('register') }}" class="btn btn-light btn-lg me-2">Create free account</a>
    <a href="{{ route('howItWorks') }}" class="btn btn-outline-light btn-lg">How it works</a>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card sc-card h-100 p-3">
            <h5>1. Clear agreement</h5>
            <p class="mb-0">The seller creates a transaction with the product, price and expected delivery date.
            The buyer accepts or rejects it before paying.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card sc-card h-100 p-3">
            <h5>2. Payment held</h5>
            <p class="mb-0">After accepting, the buyer completes the internal checkout.
            The payment is recorded as <em>held</em> — not yet released to the seller.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card sc-card h-100 p-3">
            <h5>3. OTP delivery confirmation</h5>
            <p class="mb-0">When the buyer matches the OTP, delivery is confirmed and the payment is released.
            Problems? Open a dispute and an admin decides.</p>
        </div>
    </div>
</div>
@endsection
