@extends('layouts.app')

@section('title', 'Add Product')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-3">Add product</h1>
            <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data">
                @csrf
                @include('products._form')
                <button class="btn btn-sc-primary" type="submit">Save product</button>
                <a class="btn btn-outline-secondary" href="{{ route('products.index') }}">Cancel</a>
            </form>
        </div>
    </div>
</div>
@endsection
