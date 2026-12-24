@extends('layouts.app')

@section('title', 'About')

@section('content')
<div class="card sc-card p-4">
    <h1 class="h3">About Safe Cart</h1>
    <p>A university student paid online for a purchase and never received the product.
    Safe Cart was built to answer one question: <em>how can we make sure the service is delivered?</em></p>
    <p>Instead of trusting a stranger, both sides work inside one documented transaction:</p>
    <ul>
        <li>The seller describes the product, price, and delivery date.</li>
        <li>The buyer reviews and accepts (or rejects) that written agreement.</li>
        <li>Payment is recorded as held until delivery is confirmed with an OTP.</li>
        <li>If something goes wrong, either side can open a dispute, upload evidence,
            and an admin reviews everything and records a decision.</li>
    </ul>
</div>
@endsection
