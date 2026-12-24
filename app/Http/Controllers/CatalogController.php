<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    // Explore Products: shows sample/demo marketplace products from the database.
    // These are clearly labeled demo listings (not real brand partnerships).
    public function index(Request $request)
    {
        $query = trim((string) $request->query('q', ''));

        $sampleProducts = Product::where('is_sample', true)
            ->when($query !== '', function ($q) use ($query) {
                $q->where(function ($inner) use ($query) {
                    $inner->where('title', 'like', "%{$query}%")
                        ->orWhere('description', 'like', "%{$query}%");
                });
            })
            ->latest()
            ->get();

        return view('catalog.index', [
            'sampleProducts' => $sampleProducts,
            'query' => $query,
        ]);
    }
}
