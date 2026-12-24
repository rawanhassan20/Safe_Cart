@extends('layouts.app')

@section('title', 'Dispute #' . $dispute->id)

@section('content')
@php $user = auth()->user(); $isAdmin = $user->role === 'admin'; @endphp

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h3 mb-0">Dispute #{{ $dispute->id }} — {{ $dispute->title }}</h1>
    @include('partials.status', ['status' => $dispute->status])
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card sc-card p-3 mb-3">
            <h2 class="h5">Details</h2>
            <p><strong>Opened by:</strong> {{ $dispute->opener->name }} on {{ $dispute->created_at->format('d M Y H:i') }}</p>
            <p class="mb-0">{{ $dispute->description }}</p>
            @if ($dispute->status === 'resolved')
                <hr>
                <p><strong>Decision:</strong> {{ ucfirst(str_replace('_', ' ', $dispute->decision)) }}
                    @if ($dispute->resolver) <span class="text-muted">by {{ $dispute->resolver->name }}</span> @endif</p>
                <p class="mb-0"><strong>Admin notes:</strong> {{ $dispute->admin_notes }}</p>
            @endif
        </div>

        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-3">Responses</h2>
            @forelse ($dispute->messages as $message)
                <div class="border rounded p-2 mb-2">
                    <div class="small text-muted">{{ $message->user->name }} · {{ $message->created_at->format('d M Y H:i') }}</div>
                    <div>{{ $message->message }}</div>
                </div>
            @empty
                <p class="text-muted">No responses yet.</p>
            @endforelse

            @if ($dispute->status !== 'resolved' && ! $isAdmin)
                <form method="POST" action="{{ route('disputes.respond', $dispute) }}" class="mt-3">
                    @csrf
                    <label class="form-label" for="message">Your response</label>
                    <textarea id="message" name="message" class="form-control mb-2" rows="3" required></textarea>
                    <button class="btn btn-sc-primary" type="submit">Post response</button>
                </form>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-2">Transaction</h2>
            <p class="mb-1">#{{ $transaction->id }} — {{ $transaction->title }}</p>
            <p class="mb-1">Seller: {{ $transaction->seller->displayName() }}</p>
            <p class="mb-1">Buyer: {{ $transaction->buyer->name ?? '—' }}</p>
            <p class="mb-2">Amount: EGP {{ number_format($transaction->amount, 2) }}</p>
            @if ($transaction->payment)
                <p class="mb-2">Payment: @include('partials.status', ['status' => $transaction->payment->status]) <span class="text-muted">({{ $transaction->payment->reference }})</span></p>
            @endif
            <a class="btn btn-outline-primary btn-sm" href="{{ route('transactions.show', $transaction) }}">View transaction</a>
        </div>

        <div class="card sc-card p-3 mb-3">
            <h2 class="h5 mb-3">Evidence</h2>
            @forelse ($dispute->evidence as $item)
                <div class="d-flex justify-content-between align-items-center border rounded p-2 mb-2">
                    <span class="small">
                        <a href="{{ asset('storage/'.$item->file_path) }}" target="_blank" rel="noopener">{{ $item->file_name }}</a>
                        @if ($item->note) <div class="text-muted">{{ $item->note }}</div> @endif
                        <div class="text-muted">by {{ $item->user->name }}</div>
                    </span>
                </div>
            @empty
                <p class="text-muted small">No evidence uploaded yet.</p>
            @endforelse

            @if ($dispute->status !== 'resolved' && ! $isAdmin)
                <form method="POST" action="{{ route('disputes.evidence', $dispute) }}" enctype="multipart/form-data" class="mt-2">
                    @csrf
                    <label class="form-label" for="evidence">Upload evidence (JPG/PNG/WebP/PDF, max 5 MB)</label>
                    <input id="evidence" type="file" name="evidence" class="form-control mb-2" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
                    <input type="text" name="note" class="form-control mb-2" placeholder="Short note (optional)">
                    <button class="btn btn-outline-primary btn-sm" type="submit">Upload</button>
                </form>
            @endif
        </div>

        @if ($isAdmin && $dispute->status !== 'resolved')
            <div class="card sc-card p-3 border-danger">
                <h2 class="h5 mb-3">Admin decision</h2>
                <form method="POST" action="{{ route('disputes.resolve', $dispute) }}" data-confirm="Record this decision? This settles the payment status.">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="decision">Decision</label>
                        <select id="decision" name="decision" class="form-select" required>
                            <option value="refund_buyer">Refund buyer</option>
                            <option value="release_seller">Release payment to seller</option>
                            <option value="no_action">No action — resume transaction</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="admin_notes">Admin notes</label>
                        <textarea id="admin_notes" name="admin_notes" class="form-control" rows="3" required></textarea>
                    </div>
                    <button class="btn btn-danger w-100" type="submit">Record decision</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection
