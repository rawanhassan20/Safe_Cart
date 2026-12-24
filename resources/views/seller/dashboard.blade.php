@extends('layouts.app')

@section('title', 'Seller Dashboard')

@section('content')
<h1 class="h3 mb-3">Seller dashboard</h1>
<p class="text-muted">Hello {{ auth()->user()->name }}.</p>

<div class="d-flex gap-2 mb-4 flex-wrap">
    <a class="btn btn-sc-primary" href="{{ route('products.create') }}">Add product</a>
    <a class="btn btn-outline-primary" href="{{ route('products.index') }}">My products</a>
    <a class="btn btn-outline-primary" href="{{ route('transactions.create') }}">Create transaction</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Products</div><div class="fs-2 fw-bold">{{ $productsCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Waiting buyer</div><div class="fs-2 fw-bold">{{ $pendingCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Completed</div><div class="fs-2 fw-bold">{{ $completedCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">All transactions</div><div class="fs-2 fw-bold">{{ $transactions->count() > 0 ? $transactions->count() : 0 }} shown</div></div></div>
</div>

<div class="card sc-card p-3">
    <h2 class="h5 mb-3">Recent transactions</h2>
    @if ($transactions->isEmpty())
        <p class="mb-0 text-muted">No transactions yet. Add a product, then create a transaction and share its link.</p>
    @else
        <div class="list-group">
            @foreach ($transactions as $transaction)
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                   href="{{ route('transactions.show', $transaction) }}">
                    <span>#{{ $transaction->id }} — {{ $transaction->title }}
                        <span class="text-muted">({{ $transaction->buyer ? $transaction->buyer->name : 'waiting for buyer' }})</span></span>
                    @include('partials.status', ['status' => $transaction->status])
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
