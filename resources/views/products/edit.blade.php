@extends('layouts.app')

@section('title', 'Edit Product')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-3">Edit product</h1>
            <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data">
                @csrf @method('PUT')
                @include('products._form', ['product' => $product])
                <button class="btn btn-sc-primary" type="submit">Save changes</button>
                <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">Cancel</a>
            </form>
        </div>
    </div>
</div>
@endsection
