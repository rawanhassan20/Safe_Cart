@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Notifications</h1>
    <form method="POST" action="{{ route('notifications.markAllRead') }}">
        @csrf
        <button class="btn btn-outline-primary btn-sm" type="submit">Mark all as read</button>
    </form>
</div>

<div class="card sc-card p-3">
    @forelse ($notifications as $notification)
        <form method="POST" action="{{ route('notifications.markRead', $notification) }}">
            @csrf
            <button type="submit" class="list-group-item list-group-item-action border-0 border-bottom text-start w-100 {{ $notification->is_read ? '' : 'fw-semibold' }}">
                @unless ($notification->is_read) <span class="unread-dot me-1"></span> @endunless
                {{ $notification->title }}
                <span class="d-block small text-muted fw-normal">{{ $notification->message }} · {{ $notification->created_at->diffForHumans() }}</span>
            </button>
        </form>
    @empty
        <p class="mb-0 text-muted">You have no notifications.</p>
    @endforelse
    <div class="mt-3">{{ $notifications->links() }}</div>
</div>
@endsection
