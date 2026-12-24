@extends('layouts.app')

@section('title', 'Seller Verifications')

@section('content')
<h1 class="h3 mb-3">Seller verifications</h1>

<div class="card sc-card p-3">
    @if ($verifications->isEmpty())
        <p class="mb-0">No pending verification requests.</p>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Seller</th><th>Type</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                @foreach ($verifications as $verification)
                    <tr>
                        <td>{{ $verification->id }}</td>
                        <td>{{ $verification->sellerProfile->display_name }}</td>
                        <td>{{ $verification->sellerProfile->seller_type }}</td>
                        <td><span class="badge bg-warning text-dark">{{ ucfirst($verification->status) }}</span></td>
                        <td>{{ $verification->submitted_at ? $verification->submitted_at->format('d M Y') : '—' }}</td>
                        <td><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.verifications.show', $verification) }}">View</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
<div class="mt-3">{{ $verifications->links() }}</div>
@endsection
