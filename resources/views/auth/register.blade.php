@extends('layouts.app')

@section('title', 'Register')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card sc-card p-4">
            <h1 class="h4 mb-3">Create your account</h1>
            <form method="POST" action="{{ route('register') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="name">Full name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="phone">Phone (optional)</label>
                    <input id="phone" type="text" name="phone" value="{{ old('phone') }}" class="form-control">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="role">I am a…</label>
                    <select id="role" name="role" class="form-select" required>
                        <option value="buyer" {{ old('role') === 'buyer' ? 'selected' : '' }}>Buyer</option>
                        <option value="seller" {{ old('role') === 'seller' ? 'selected' : '' }}>Seller</option>
                    </select>
                </div>
                <div class="mb-3" id="sellerTypeGroup" style="display:none">
                    <label class="form-label" for="seller_type">Seller type</label>
                    <select id="seller_type" name="seller_type" class="form-select">
                        <option value="individual" {{ old('seller_type') === 'individual' ? 'selected' : '' }}>Individual seller</option>
                        <option value="business" {{ old('seller_type') === 'business' ? 'selected' : '' }}>Business seller</option>
                    </select>
                    <div class="form-text">Sellers must complete verification before publishing products or creating transactions.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password (min. 8 characters)</label>
                    <input id="password" type="password" name="password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required>
                </div>
                <button class="btn btn-sc-primary w-100" type="submit">Register</button>
            </form>
            <p class="small mt-3 mb-0">Already have an account? <a href="{{ route('login') }}">Login</a></p>
        </div>
    </div>
</div>

<script>
    // Show the seller-type field only for sellers (the server validates it either way).
    var roleSelect = document.getElementById('role');
    var sellerTypeGroup = document.getElementById('sellerTypeGroup');
    var sellerTypeSelect = document.getElementById('seller_type');
    function toggleSellerType() {
        var isSeller = roleSelect.value === 'seller';
        sellerTypeGroup.style.display = isSeller ? 'block' : 'none';
        sellerTypeSelect.required = isSeller;
        sellerTypeSelect.disabled = !isSeller;
    }
    roleSelect.addEventListener('change', toggleSellerType);
    toggleSellerType();
</script>
@endsection
