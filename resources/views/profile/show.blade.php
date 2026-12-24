@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
<div class="row justify-content-center">
    <div class="col-md-7">
        <div class="card sc-card p-4 mb-3">
            <h1 class="h4 mb-1">My Profile</h1>
            <p class="text-muted small mb-3">
                Account type: <strong>{{ ucfirst($user->role) }}</strong>
                <span class="text-muted">(account type cannot be changed here)</span>
            </p>

            @if ($user->role === 'buyer')
                <h2 class="h6">Buyer profile</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Name</dt><dd class="col-sm-8">{{ $user->name }}</dd>
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $user->email }}</dd>
                    <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd>
                </dl>
            @elseif ($user->role === 'seller' && $profile)
                <h2 class="h6">{{ $profile->seller_type === 'business' ? 'Business seller profile' : 'Individual seller profile' }}</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Account name</dt><dd class="col-sm-8">{{ $user->name }}</dd>
                    <dt class="col-sm-4">{{ $profile->seller_type === 'business' ? 'Business / legal name' : 'Legal name' }}</dt>
                    <dd class="col-sm-8">{{ $profile->legal_name }}</dd>
                    <dt class="col-sm-4">Display name</dt><dd class="col-sm-8">{{ $profile->display_name }}</dd>
                    <dt class="col-sm-4">Seller type</dt><dd class="col-sm-8">{{ ucfirst($profile->seller_type) }}</dd>
                    <dt class="col-sm-4">Contact email</dt><dd class="col-sm-8">{{ $profile->contact_email }}</dd>
                    <dt class="col-sm-4">Contact phone</dt><dd class="col-sm-8">{{ $profile->contact_phone ?: '—' }}</dd>
                    <dt class="col-sm-4">Verification status</dt>
                    <dd class="col-sm-8">@include('partials.status', ['status' => $profile->status])</dd>
                </dl>
            @elseif ($user->role === 'seller')
                <h2 class="h6">Seller profile</h2>
                <p class="text-muted mb-0">No seller profile is linked to this account yet.</p>
                <dl class="row mb-0 mt-2">
                    <dt class="col-sm-4">Account name</dt><dd class="col-sm-8">{{ $user->name }}</dd>
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $user->email }}</dd>
                    <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd>
                </dl>
            @else
                <h2 class="h6">Admin details</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-4">Name</dt><dd class="col-sm-8">{{ $user->name }}</dd>
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8">{{ $user->email }}</dd>
                    <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ $user->phone ?: '—' }}</dd>
                </dl>
            @endif

            <hr>
            <h2 class="h6">Edit profile</h2>
            <form method="POST" action="{{ route('profile.update') }}" class="mb-0">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="name">Name</label>
                    <input id="name" type="text" name="name" class="form-control" value="{{ old('name', $user->name) }}" maxlength="255" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="phone">Phone</label>
                    <input id="phone" type="text" name="phone" class="form-control" value="{{ old('phone', $user->phone) }}" maxlength="30">
                </div>

                @if ($user->role === 'seller' && $profile)
                    <div class="mb-3">
                        <label class="form-label" for="display_name">Display name</label>
                        <input id="display_name" type="text" name="display_name" class="form-control" value="{{ old('display_name', $profile->display_name) }}" maxlength="255" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="contact_phone">Contact phone</label>
                        <input id="contact_phone" type="text" name="contact_phone" class="form-control" value="{{ old('contact_phone', $profile->contact_phone) }}" maxlength="30">
                    </div>
                @endif

                <button class="btn btn-sc-primary" type="submit">Save changes</button>
            </form>
        </div>
    </div>
</div>
@endsection
