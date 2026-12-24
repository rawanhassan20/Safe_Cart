@extends('layouts.app')

@section('title', 'Admin Dashboard')

@section('content')
<h1 class="h3 mb-3">Admin dashboard</h1>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Users</div><div class="fs-2 fw-bold">{{ $usersCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Transactions</div><div class="fs-2 fw-bold">{{ $transactionsCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Open disputes</div><div class="fs-2 fw-bold text-danger">{{ $openDisputesCount }}</div></div></div>
    <div class="col-md-3"><div class="card sc-card p-3"><div class="text-muted small">Completed</div><div class="fs-2 fw-bold">{{ $completedCount }}</div></div></div>
</div>

<div class="d-flex gap-2 mb-4">
    <a class="btn btn-sc-primary" href="{{ route('admin.users') }}">Manage users</a>
    <a class="btn btn-outline-primary" href="{{ route('admin.transactions') }}">All transactions</a>
    <a class="btn btn-outline-primary" href="{{ route('admin.verifications') }}">Seller verifications</a>
    <a class="btn btn-outline-danger" href="{{ route('disputes.index') }}">Disputes</a>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card sc-card p-3 h-100">
            <h2 class="h5 mb-3">Recent transactions</h2>
            @forelse ($recentTransactions as $transaction)
                <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                    <span>#{{ $transaction->id }} {{ $transaction->title }}</span>
                    <span>@include('partials.status', ['status' => $transaction->status])</span>
                </div>
            @empty
                <p class="text-muted mb-0">None yet.</p>
            @endforelse
        </div>
    </div>
    <div class="col-md-6">
        <div class="card sc-card p-3 h-100">
            <h2 class="h5 mb-3">Recent disputes</h2>
            @forelse ($recentDisputes as $dispute)
                <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                    <a href="{{ route('disputes.show', $dispute) }}">#{{ $dispute->id }} {{ $dispute->title }}</a>
                    <span>@include('partials.status', ['status' => $dispute->status])</span>
                </div>
            @empty
                <p class="text-muted mb-0">None yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
