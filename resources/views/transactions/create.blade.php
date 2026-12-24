@extends('layouts.app')

@section('title', 'Create Transaction')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-1">Create transaction</h1>
            <p class="text-muted small">These details become the agreement. The buyer must accept them before paying.</p>

            <form method="POST" action="{{ route('transactions.store') }}">
                @csrf
                @if ($products->isNotEmpty())
                    <div class="mb-3">
                        <label class="form-label" for="product_id">Start from one of my products (optional)</label>
                        <select id="productPicker" class="form-select">
                            <option value="">— Enter details manually —</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}"
                                        data-title="{{ $product->title }}"
                                        data-description="{{ $product->description }}"
                                        data-price="{{ $product->price }}">
                                    {{ $product->title }} — EGP {{ number_format($product->price, 2) }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="product_id" id="product_id" value="">
                    </div>
                @endif

                <div class="mb-3">
                    <label class="form-label" for="title">Product title</label>
                    <input id="title" type="text" name="title" class="form-control" value="{{ old('title') }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="description">Product description</label>
                    <textarea id="description" name="description" class="form-control" rows="3" required>{{ old('description') }}</textarea>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="amount">Price / amount (EGP)</label>
                        <input id="amount" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="expected_delivery_date">Expected delivery date</label>
                        <input id="expected_delivery_date" type="date" name="expected_delivery_date" class="form-control"
                               value="{{ old('expected_delivery_date') }}" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="conditions">Additional conditions (optional)</label>
                    <textarea id="conditions" name="conditions" class="form-control" rows="3" placeholder="e.g. Cash on pickup not allowed; delivery by courier only.">{{ old('conditions') }}</textarea>
                </div>
                <button class="btn btn-sc-primary" type="submit">Create transaction</button>
            </form>
        </div>
    </div>
</div>

<script>
    // Fill the form from the chosen product (simple helper, server still validates).
    var picker = document.getElementById('productPicker');
    if (picker) {
        picker.addEventListener('change', function () {
            var opt = picker.options[picker.selectedIndex];
            document.getElementById('product_id').value = opt.value || '';
            if (opt.dataset.title) {
                document.getElementById('title').value = opt.dataset.title;
                document.getElementById('description').value = opt.dataset.description;
                document.getElementById('amount').value = opt.dataset.price;
            }
        });
    }
</script>
@endsection
