@extends('layouts.app')

@section('title', 'Buyer Dashboard')

@section('content')
<h1 class="h3 mb-2">Buyer dashboard</h1>
<p class="text-muted mb-3">Hello {{ auth()->user()->name }}. Choose how you want to start a protected transaction.</p>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card sc-card p-3 h-100">
            <h2 class="h6 mb-1">Browse Safe Cart Products</h2>
            <p class="text-muted small mb-3">Buy directly from products listed in the Safe Cart catalog.</p>
            <a class="btn btn-sc-primary" href="{{ route('catalog.index') }}">Browse Safe Cart Products</a>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card sc-card p-3 h-100">
            <h2 class="h6 mb-1">Create a Transaction Using a Product Link</h2>
            <p class="text-muted small mb-3">Found a product elsewhere? Record the agreement with a verified seller.</p>
            <a class="btn btn-outline-primary" href="{{ route('transactions.external.create') }}">Buy with Safe Cart</a>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card sc-card p-3"><div class="text-muted small">Waiting for your decision</div><div class="fs-2 fw-bold">{{ $pendingCount }}</div></div></div>
    <div class="col-md-4"><div class="card sc-card p-3"><div class="text-muted small">In progress</div><div class="fs-2 fw-bold">{{ $activeCount }}</div></div></div>
    <div class="col-md-4"><div class="card sc-card p-3"><div class="text-muted small">Completed</div><div class="fs-2 fw-bold">{{ $completedCount }}</div></div></div>
</div>

<div class="card sc-card p-3">
    <h2 class="h5 mb-3">My transactions</h2>
    @if ($transactions->isEmpty())
        <p class="mb-0 text-muted">No transactions yet. Ask a seller for your Safe Cart link.</p>
    @else
        <div class="list-group">
            @foreach ($transactions as $transaction)
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                   href="{{ route('transactions.show', $transaction) }}">
                    <span>#{{ $transaction->id }} — {{ $transaction->title }} <span class="text-muted">({{ $transaction->seller->displayName() }})</span></span>
                    @include('partials.status', ['status' => $transaction->status])
                </a>
            @endforeach
        </div>
    @endif
    <a class="btn btn-sc-primary mt-3" href="{{ route('transactions.index') }}">View full history</a>
</div>
@endsection
