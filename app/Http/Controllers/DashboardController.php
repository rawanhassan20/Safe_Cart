<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function buyer(Request $request)
    {
        $user = $request->user();

        $transactions = $user->purchases()
            ->with(['seller.sellerProfile', 'payment', 'delivery'])
            ->latest()
            ->take(10)
            ->get();

        return view('buyer.dashboard', [
            'transactions' => $transactions,
            'pendingCount' => $user->purchases()->where('status', 'pending_agreement')->count(),
            'activeCount' => $user->purchases()->whereIn('status', ['awaiting_payment', 'paid', 'shipped'])->count(),
            'completedCount' => $user->purchases()->where('status', 'completed')->count(),
        ]);
    }

    public function seller(Request $request)
    {
        $user = $request->user();

        $transactions = $user->sales()
            ->with(['buyer', 'payment', 'delivery'])
            ->latest()
            ->take(10)
            ->get();

        return view('seller.dashboard', [
            'transactions' => $transactions,
            'productsCount' => $user->products()->count(),
            'pendingCount' => $user->sales()->where('status', 'pending_agreement')->count(),
            'completedCount' => $user->sales()->where('status', 'completed')->count(),
        ]);
    }
}
