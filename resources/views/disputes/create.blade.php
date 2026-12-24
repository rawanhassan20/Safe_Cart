@extends('layouts.app')

@section('title', 'Open Dispute')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-1">Open a dispute</h1>
            <p class="text-muted small">Transaction #{{ $transaction->id }} — {{ $transaction->title }} (EGP {{ number_format($transaction->amount, 2) }})</p>
            <div class="alert alert-warning small">Opening a dispute blocks payment release and delivery confirmation until an admin decides.</div>

            <form method="POST" action="{{ route('disputes.store', $transaction) }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="title">Title</label>
                    <input id="title" type="text" name="title" class="form-control" value="{{ old('title') }}" required
                           placeholder="e.g. Product not received">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="description">What happened?</label>
                    <textarea id="description" name="description" class="form-control" rows="4" required>{{ old('description') }}</textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="evidence">Evidence (optional, JPG/PNG/WebP/PDF, max 5 MB)</label>
                    <input id="evidence" type="file" name="evidence" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="evidence_note">Evidence note (optional)</label>
                    <input id="evidence_note" type="text" name="evidence_note" class="form-control" value="{{ old('evidence_note') }}">
                </div>
                <button class="btn btn-danger" type="submit">Open dispute</button>
                <a class="btn btn-outline-secondary" href="{{ route('transactions.show', $transaction) }}">Cancel</a>
            </form>
        </div>
    </div>
</div>
@endsection
