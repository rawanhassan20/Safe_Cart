@php
    $labels = [
        'pending_agreement' => ['Pending agreement', 'warning'],
        'rejected' => ['Rejected', 'danger'],
        'awaiting_payment' => ['Awaiting payment', 'info'],
        'paid' => ['Paid (held)', 'primary'],
        'shipped' => ['Shipped', 'primary'],
        'disputed' => ['Disputed', 'danger'],
        'completed' => ['Completed', 'success'],
        'cancelled' => ['Cancelled', 'secondary'],
        'open' => ['Open', 'danger'],
        'under_review' => ['Under review', 'warning'],
        'resolved' => ['Resolved', 'success'],
        'pending' => ['Pending', 'warning'],
        'held' => ['Held', 'primary'],
        'released' => ['Released', 'success'],
        'refunded' => ['Refunded', 'secondary'],
        'failed' => ['Failed', 'danger'],
        'preparing' => ['Preparing', 'secondary'],
        'in_transit' => ['In transit', 'primary'],
        'out_for_delivery' => ['Out for delivery', 'primary'],
        'delivered' => ['Delivered', 'success'],
    ];
    [$label, $color] = $labels[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'secondary'];
@endphp
<span class="badge bg-{{ $color }} sc-badge-status">{{ $label }}</span>
