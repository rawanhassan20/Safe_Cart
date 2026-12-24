<div class="mb-3">
    <label class="form-label" for="title">Title</label>
    <input id="title" type="text" name="title" class="form-control" required
           value="{{ old('title', $product->title ?? '') }}">
</div>
<div class="mb-3">
    <label class="form-label" for="description">Description</label>
    <textarea id="description" name="description" class="form-control" rows="4" required>{{ old('description', $product->description ?? '') }}</textarea>
</div>
<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label" for="price">Price (EGP)</label>
        <input id="price" type="number" step="0.01" min="0" name="price" class="form-control" required
               value="{{ old('price', $product->price ?? '') }}">
    </div>
    <div class="col-md-6 mb-3">
        <label class="form-label" for="condition">Condition</label>
        <select id="condition" name="condition" class="form-select">
            <option value="new" {{ old('condition', $product->condition ?? 'new') === 'new' ? 'selected' : '' }}>New</option>
            <option value="used" {{ old('condition', $product->condition ?? '') === 'used' ? 'selected' : '' }}>Used</option>
        </select>
    </div>
</div>
<div class="mb-3">
    <label class="form-label" for="image">Image (optional, JPG/PNG/WebP, max 2 MB)</label>
    <input id="image" type="file" name="image" class="form-control" accept="image/*">
    @if (!empty($product->image))
        <img class="mt-2 rounded" style="max-height:120px" src="{{ asset('storage/'.$product->image) }}" alt="Current product image">
    @endif
</div>
