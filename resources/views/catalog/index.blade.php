@extends('layouts.app')

@section('title', 'Explore Products')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <h1 class="h3 mb-0">Explore Products</h1>
    @if (auth()->check() && auth()->user()->role === 'buyer')
        <a class="btn btn-outline-primary" href="{{ route('transactions.external.create') }}">Create a Transaction Using a Product Link</a>
    @endif
</div>
<p class="text-muted mb-3">
    Browse beauty products from well-known global brands.
</p>

<form method="GET" action="{{ route('catalog.index') }}" class="row g-2 mb-4">
    <div class="col-md-9">
        <label class="visually-hidden" for="catalogSearch">Search products</label>
        <input id="catalogSearch" type="search" name="q" class="form-control"
               placeholder="Search products (e.g. CeraVe, L'Oréal, Maybelline)"
               value="{{ $query }}">
    </div>
    <div class="col-md-3">
        <button class="btn btn-sc-primary w-100" type="submit">Search</button>
    </div>
</form>

@if ($sampleProducts->isEmpty())
    <div class="card sc-card p-5 text-center text-muted">
        @if ($query !== '')
            <p class="mb-1 fw-semibold">No sample products found for "{{ $query }}".</p>
            <p class="mb-0 small">Try a different product name or brand.</p>
        @else
            <p class="mb-1 fw-semibold">No sample products available yet.</p>
            <p class="mb-0 small">Please check back later.</p>
        @endif
    </div>
@else
    <p class="text-muted">{{ $sampleProducts->count() }} product(s) available</p>

    <div class="row g-3">
        @foreach ($sampleProducts as $product)
            <div class="col-sm-6 col-lg-4">
                <div class="card sc-card h-100">
                    @if ($product->image)
                        <img class="card-img-top" style="height:200px;object-fit:contain;background:#fff"
                             src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->title }}">
                    @else
                        <div class="card-img-top d-flex align-items-center justify-content-center text-muted"
                             style="height:200px;background:#eef1f6">Product image</div>
                    @endif
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title">{{ $product->title }}</h5>
                        <p class="card-text text-muted">{{ Str::limit($product->description, 120) }}</p>
                        <p class="fw-bold mb-1">EGP {{ number_format($product->price, 2) }}</p>
                        <p class="small text-muted mb-3">Condition: {{ ucfirst($product->condition) }}</p>

                        <div class="mt-auto">
                            @auth
                                @if (auth()->user()->role === 'buyer')
                                    <form method="POST" action="{{ route('transactions.buySample', $product) }}" class="d-grid gap-2">
                                        @csrf
                                        <label class="form-label small mb-1" for="edd-{{ $product->id }}">Expected delivery date</label>
                                        <input id="edd-{{ $product->id }}" type="date" name="expected_delivery_date"
                                               class="form-control form-control-sm"
                                               min="{{ now()->toDateString() }}" required>
                                        <button type="submit" class="btn btn-sc-primary btn-sm">Buy</button>
                                    </form>
                                @else
                                    <div class="alert alert-light border small mb-0">Only buyers can purchase products.</div>
                                @endif
                            @else
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('login') }}">Log in as buyer to purchase</a>
                            @endauth
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
