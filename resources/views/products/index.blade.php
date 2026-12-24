@extends('layouts.app')

@section('title', 'My Products')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">My products</h1>
    <a class="btn btn-sc-primary" href="{{ route('products.create') }}">Add product</a>
</div>

@if ($products->isEmpty())
    <div class="card sc-card p-4 text-muted">You have no products yet.</div>
@else
    <div class="row g-3">
        @foreach ($products as $product)
            <div class="col-md-4">
                <div class="card sc-card h-100">
                    @if ($product->image)
                        <img class="card-img-top" style="height:180px;object-fit:cover" src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->title }}">
                    @endif
                    <div class="card-body">
                        <h5 class="card-title">{{ $product->title }}</h5>
                        <p class="card-text text-muted">{{ Str::limit($product->description, 90) }}</p>
                        <p class="fw-bold">EGP {{ number_format($product->price, 2) }} <span class="badge bg-secondary">{{ $product->condition }}</span></p>
                        <div class="d-flex gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('products.edit', $product) }}">Edit</a>
                            <form method="POST" action="{{ route('products.destroy', $product) }}" data-confirm="Delete this product?">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="mt-3">{{ $products->links() }}</div>
@endif
@endsection
