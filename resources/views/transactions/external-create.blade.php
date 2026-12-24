@extends('layouts.app')

@section('title', 'Buy with Safe Cart')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-1">Create a transaction using a product link</h1>
            <p class="text-muted small">
                Record the agreement for a product you found outside Safe Cart. The link is a product reference only;
                Safe Cart does not verify the external shop or process a payment there.
            </p>

            @if ($sellers->isEmpty())
                <div class="alert alert-info mb-0">
                    No verified seller accounts are available yet. A seller must register and be verified before
                    a protected transaction can be created.
                </div>
            @else
                <form method="POST" action="{{ route('transactions.external.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="external_url">External product URL</label>
                        <input id="external_url" type="url" name="external_url" class="form-control"
                               value="{{ old('external_url') }}" placeholder="https://example.com/product/123" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="title">Product name</label>
                        <input id="title" type="text" name="title" class="form-control"
                               value="{{ old('title') }}" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="amount">Agreed price (EGP)</label>
                            <input id="amount" type="number" step="0.01" min="0.01" name="amount" class="form-control"
                                   value="{{ old('amount') }}" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label" for="expected_delivery_date">Expected delivery date</label>
                            <input id="expected_delivery_date" type="date" name="expected_delivery_date" class="form-control"
                                   value="{{ old('expected_delivery_date') }}" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="seller_id">Seller account</label>
                        <select id="seller_id" name="seller_id" class="form-select" required>
                            <option value="">— Select the seller —</option>
                            @foreach ($sellers as $seller)
                                <option value="{{ $seller->id }}" {{ (string) old('seller_id') === (string) $seller->id ? 'selected' : '' }}>
                                    {{ $seller->displayName() }} ({{ $seller->email }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="description">Product description (optional)</label>
                        <textarea id="description" name="description" class="form-control" rows="3">{{ old('description') }}</textarea>
                    </div>
                    <button class="btn btn-sc-primary" type="submit">Create transaction</button>
                    <a class="btn btn-outline-secondary ms-2" href="{{ route('catalog.index') }}">Browse Safe Cart Products</a>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
