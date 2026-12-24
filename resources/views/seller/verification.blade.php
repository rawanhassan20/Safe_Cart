@extends('layouts.app')

@section('title', 'Seller Verification')

@section('content')
<h1 class="h3 mb-3">Seller verification</h1>

@if (! $profile)
    <div class="alert alert-warning">No seller profile found for your account.</div>
@else
    <div class="card sc-card p-3 mb-4">
        <h2 class="h5 mb-3">Profile status</h2>
        <p class="mb-1">Status: <span class="badge bg-secondary">{{ $profile->status }}</span></p>
        <p class="mb-0">Verification source: {{ $profile->verification_source }}</p>
    </div>

    <div class="card sc-card p-3 mb-4">
        <h2 class="h5 mb-3">Required documents</h2>
        @if (count($requiredTypes) > 0)
            <ul class="list-unstyled mb-0">
                @foreach ($requiredTypes as $type)
                    <li>{{ $type }}</li>
                @endforeach
            </ul>
        @else
            <p class="mb-0 text-muted">No required documents.</p>
        @endif
    </div>

    <div class="card sc-card p-3 mb-4">
        <h2 class="h5 mb-3">Latest verification request</h2>
        @if ($latestVerification)
            <p class="mb-1">Status: <span class="badge bg-secondary">{{ $latestVerification->status }}</span></p>
            @if ($latestVerification->seller_notes)
                <p class="mb-1"><strong>Notes:</strong> {{ $latestVerification->seller_notes }}</p>
            @endif
            @if ($latestVerification->seller_visible_notes)
                <p class="mb-1"><strong>Feedback:</strong> {{ $latestVerification->seller_visible_notes }}</p>
            @endif
            @if ($latestVerification->submitted_at)
                <p class="mb-0 text-muted">Submitted at {{ $latestVerification->submitted_at->format('Y-m-d H:i') }}</p>
            @endif
        @else
            <p class="mb-0 text-muted">No verification request yet.</p>
        @endif
    </div>

    @if ($latestVerification && in_array($latestVerification->status, ['submitted', 'under_review'], true))
        <div class="card sc-card p-3 mb-4">
            <h2 class="h5 mb-3">Upload a document</h2>
            <form method="POST" action="{{ route('seller.verification.documents.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="seller_verification_id" value="{{ $latestVerification->id }}">
                <div class="mb-3">
                    <label class="form-label" for="document_type">Document type</label>
                    <select id="document_type" name="type" class="form-select">
                        @foreach (['government_id', 'proof_of_address', 'business_license', 'tax_document', 'representative_authority'] as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="document">Document</label>
                    <input id="document" type="file" name="document" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-sc-primary">Upload document</button>
            </form>
        </div>
    @endif

    @if ($latestVerification)
        <div class="card sc-card p-3">
            <h2 class="h5 mb-3">Uploaded documents</h2>
            @php
                $documents = $latestVerification->documents()->get();
            @endphp
            @if ($documents->isEmpty())
                <p class="mb-0 text-muted">No documents uploaded yet.</p>
            @else
                <ul class="list-group">
                    @foreach ($documents as $document)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $document->original_name }}</span>
                            <span class="badge bg-secondary">{{ $document->type }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
@endif
@endsection
