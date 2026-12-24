@extends('layouts.app')

@section('title', 'Disputes')

@section('content')
<h1 class="h3 mb-3">Disputes</h1>
<div class="card sc-card p-3">
    @if ($disputes->isEmpty())
        <p class="mb-0 text-muted">No disputes found.</p>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>#</th><th>Title</th><th>Transaction</th><th>Opened by</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($disputes as $dispute)
                        <tr>
                            <td>{{ $dispute->id }}</td>
                            <td>{{ $dispute->title }}</td>
                            <td>#{{ $dispute->transaction_id }} — {{ $dispute->transaction->title }}</td>
                            <td>{{ $dispute->opener->name }}</td>
                            <td>@include('partials.status', ['status' => $dispute->status])</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('disputes.show', $dispute) }}">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $disputes->links() }}</div>
    @endif
</div>
@endsection
