@extends('layouts.app')

@section('title', 'Transactions Management')

@section('content')
<h1 class="h3 mb-3">All transactions</h1>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-3">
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
            <table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Product</th><th>Amount</th><th>Seller</th><th>Buyer</th><th>Payment</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td>{{ $transaction->id }}</td>
                            <td>{{ $transaction->title }}</td>
                            <td>${{ number_format($transaction->amount, 2) }}</td>
                            <td>{{ $transaction->seller->displayName() }}</td>
                            <td>{{ $transaction->buyer->name ?? '—' }}</td>
                            <td>{{ $transaction->payment ? $transaction->payment->status : '—' }}</td>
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
