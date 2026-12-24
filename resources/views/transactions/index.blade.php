@extends('layouts.app')

@section('title', 'Transactions')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h3 mb-0">{{ auth()->user()->role === 'seller' ? 'My sales' : (auth()->user()->role === 'buyer' ? 'My purchases / history' : 'All transactions') }}</h1>
    @if (auth()->user()->role === 'seller')
        <a class="btn btn-sc-primary" href="{{ route('transactions.create') }}">Create transaction</a>
    @elseif (auth()->user()->role === 'buyer')
        <a class="btn btn-sc-primary" href="{{ route('transactions.external.create') }}">Buy with Safe Cart</a>
    @endif
</div>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-4">
        <select name="status" class="form-select">
            <option value="">All statuses</option>
            @foreach (['pending_agreement','awaiting_payment','paid','shipped','disputed','completed','rejected','cancelled'] as $s)
                <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $s)) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2"><button class="btn btn-outline-primary w-100" type="submit">Filter</button></div>
</form>

<div class="card sc-card p-3">
    @if ($transactions->isEmpty())
        <p class="mb-0 text-muted">No transactions found.</p>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr><th>#</th><th>Product</th><th>Amount</th><th>Seller</th><th>Buyer</th><th>Delivery</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td>{{ $transaction->id }}</td>
                            <td>{{ $transaction->title }}</td>
                            <td>EGP {{ number_format($transaction->amount, 2) }}</td>
                            <td>{{ $transaction->seller->displayName() }}</td>
                            <td>{{ $transaction->buyer->name ?? '—' }}</td>
                            <td>{{ $transaction->expected_delivery_date->format('d M Y') }}</td>
                            <td>@include('partials.status', ['status' => $transaction->status])</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('transactions.show', $transaction) }}">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $transactions->links() }}</div>
    @endif
</div>
@endsection
