@extends('layouts.app')

@section('title', 'How It Works')

@section('content')
<div class="card sc-card p-4">
    <h1 class="h3 mb-4">How Safe Cart works</h1>
    <ol class="fs-6">
        <li class="mb-2"><strong>Seller creates a transaction</strong> — product, price, expected delivery date, and conditions.</li>
        <li class="mb-2"><strong>Seller shares the unique link</strong> (e.g. WhatsApp) with the buyer.</li>
        <li class="mb-2"><strong>Buyer reviews the agreement</strong> and accepts or rejects it.</li>
        <li class="mb-2"><strong>Buyer pays</strong> — the payment is recorded as <em>held</em>.</li>
        <li class="mb-2"><strong>Seller ships</strong> and updates the delivery status.</li>
        <li class="mb-2"><strong>Buyer confirms receipt with an OTP</strong> — the transaction completes and the payment is <em>released</em>.</li>
    </ol>
    <h2 class="h5 mt-4">If there is a problem</h2>
    <ol>
        <li>Either party opens a dispute and uploads evidence.</li>
        <li>The other party responds with their own evidence.</li>
        <li>An admin reviews everything and records a decision: refund the buyer, release payment to the seller, or no action.</li>
        <li>While a dispute is open, payment cannot be released.</li>
    </ol>
</div>
@endsection
