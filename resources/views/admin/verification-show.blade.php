@extends('layouts.app')

@section('title', 'Verification #' . $verification->id)

@section('content')
<h1 class="h3 mb-3">Verification #{{ $verification->id }}</h1>

<div class="card sc-card p-3 mb-3">
    <h2 class="h5 mb-3">Verification</h2>
    <dl class="row mb-0">
        <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ ucfirst($verification->status) }}</dd>
        <dt class="col-sm-4">Submitted at</dt><dd class="col-sm-8">{{ $verification->submitted_at ? $verification->submitted_at->format('d M Y H:i') : '—' }}</dd>
        <dt class="col-sm-4">Reviewed at</dt><dd class="col-sm-8">{{ $verification->reviewed_at ? $verification->reviewed_at->format('d M Y H:i') : '—' }}</dd>
    </dl>
    @if ($verification->seller_notes)
        <p class="mb-1"><strong>Notes:</strong> {{ $verification->seller_notes }}</p>
    @endif
    @if ($verification->internal_notes)
        <p class="mb-1"><strong>Internal notes:</strong> {{ $verification->internal_notes }}</p>
    @endif
    @if ($verification->seller_visible_notes)
        <p class="mb-1"><strong>Feedback:</strong> {{ $verification->seller_visible_notes }}</p>
    @endif
</div>

<div class="card sc-card p-3 mb-3">
    <h2 class="h5 mb-3">Seller profile</h2>
    <dl class="row mb-0">
        <dt class="col-sm-4">Seller</dt><dd class="col-sm-8">{{ $verification->sellerProfile->display_name }}</dd>
        <dt class="col-sm-4">Type</dt><dd class="col-sm-8">{{ $verification->sellerProfile->seller_type }}</dd>
        <dt class="col-sm-4">Contact email</dt><dd class="col-sm-8">{{ $verification->sellerProfile->contact_email }}</dd>
        <dt class="col-sm-4">Submitter</dt><dd class="col-sm-8">{{ $verification->submitter->name ?? '—' }}</dd>
    </dl>
</div>

<div class="card sc-card p-3 mb-3">
    <h2 class="h5 mb-3">Documents</h2>
    @php
        $documentTypeLabels = [
            'government_id' => 'Government ID',
            'proof_of_address' => 'Proof of Address',
            'business_license' => 'Business License',
            'tax_document' => 'Tax Document',
            'representative_authority' => 'Representative Authority',
        ];
    @endphp
    @if ($verification->documents->isEmpty())
        <p class="mb-0">No documents uploaded.</p>
    @else
        <ul class="list-group">
            @foreach ($verification->documents as $document)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <div class="me-3">
                        <strong>{{ $document->original_name }}</strong>
                        <div class="small text-muted">{{ $documentTypeLabels[$document->type] ?? $document->type }}</div>
                    </div>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.verifications.document', [$verification, $document]) }}">Download</a>
                </li>
            @endforeach
        </ul>
    @endif
</div>

@if (in_array($verification->status, ['submitted', 'under_review'], true))
<div class="card sc-card p-3">
    <h2 class="h5 mb-3">Review</h2>
    <form method="POST" action="{{ route('admin.verifications.review', $verification) }}">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="decision">Decision</label>
            <select id="decision" name="decision" class="form-select">
                <option value="approved">Approve</option>
                <option value="rejected">Reject</option>
            </select>
        </div>
        <div class="mb-3">
            <label class="form-label" for="feedback">Feedback</label>
            <textarea id="feedback" name="feedback" class="form-control" rows="2" required></textarea>
        </div>
        <button type="submit" class="btn btn-sc-primary">Submit review</button>
    </form>
@endif
@endsection
