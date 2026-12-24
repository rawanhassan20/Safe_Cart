<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenBeautyFactsService
{
    // Only the fields the catalog page displays (keeps responses small).
    private array $fields = [
        'code', 'product_name', 'product_name_en', 'generic_name', 'generic_name_en',
        'brands', 'brands_tags', 'categories', 'categories_tags',
        'image_url', 'image_small_url', 'image_front_url',
        'quantity', 'product_quantity', 'product_quantity_unit',
        'ingredients_text', 'ingredients_text_en', 'completeness', 'url',
    ];

    /**
     * Search the Open Beauty Facts catalog by product name or brand.
     *
     * Returns ['available' => bool, 'products' => [...], 'count' => int,
     *          'page' => int, 'page_count' => int]
     * Successful results are cached for one hour to respect API rate limits.
     */
    public function search(string $query, int $page = 1, int $perPage = 12): array
    {
        $query = trim($query);
        $page = max(1, $page);
        $perPage = max(1, min($perPage, 24));

        $empty = ['available' => true, 'products' => [], 'count' => 0, 'page' => $page, 'page_count' => 1];
        if ($query === '') {
            return $empty;
        }

        $cacheKey = 'obf-search-' . sha1(strtolower($query) . '|' . $page . '|' . $perPage);
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $baseUrl = rtrim(config('services.open_beauty_facts.base_url'), '/');

        try {
            $response = Http::withHeaders([
                'User-Agent' => config('services.open_beauty_facts.user_agent'),
            ])
                ->timeout(10)
                ->acceptJson()
                ->get($baseUrl . '/cgi/search.pl', [
                    'search_terms' => $query,
                    'json' => 1,
                    'page' => $page,
                    'page_size' => $perPage,
                    'fields' => implode(',', $this->fields),
                ]);

            if (! $response->successful()) {
                Log::warning('Open Beauty Facts search failed.', ['status' => $response->status()]);

                return ['available' => false, 'products' => [], 'count' => 0, 'page' => $page, 'page_count' => 1];
            }

            $data = $response->json();
            if (! is_array($data) || ! isset($data['products']) || ! is_array($data['products'])) {
                Log::warning('Open Beauty Facts search returned an unexpected response.');

                return ['available' => false, 'products' => [], 'count' => 0, 'page' => $page, 'page_count' => 1];
            }

            $result = [
                'available' => true,
                'products' => array_map(fn ($p) => $this->mapProduct(is_array($p) ? $p : []), $data['products']),
                'count' => (int) ($data['count'] ?? count($data['products'])),
                'page' => (int) ($data['page'] ?? $page),
                'page_count' => max(1, (int) ($data['page_count'] ?? 1)),
            ];

            Cache::put($cacheKey, $result, now()->addHour());

            return $result;
        } catch (\Throwable $e) {
            Log::warning('Open Beauty Facts search failed.', ['error' => $e->getMessage()]);

            return ['available' => false, 'products' => [], 'count' => 0, 'page' => $page, 'page_count' => 1];
        }
    }

    // Pick the display values we need, with fallbacks for sparse API records.
    private function mapProduct(array $product): array
    {
        $barcode = $product['code'] ?? $product['_id'] ?? null;

        $categories = $product['categories'] ?? null;
        if (! $categories && ! empty($product['categories_tags'])) {
            $tags = array_map(fn ($t) => preg_replace('/^[^:]+:/', '', $t), (array) $product['categories_tags']);
            $categories = implode(', ', $tags);
        }

        $brand = $product['brands'] ?? null;
        if (! $brand && ! empty($product['brands_tags'])) {
            $tags = array_map(
                fn ($t) => ucwords(str_replace('-', ' ', preg_replace('/^[^:]+:/', '', $t))),
                (array) $product['brands_tags']
            );
            $brand = implode(', ', $tags);
        }

        $quantity = $product['quantity'] ?? null;
        if (! $quantity && ! empty($product['product_quantity'])) {
            $quantity = trim($product['product_quantity'] . ' ' . ($product['product_quantity_unit'] ?? ''));
        }

        $completeness = isset($product['completeness']) && is_numeric($product['completeness'])
            ? max(0.0, min(1.0, (float) $product['completeness']))
            : null;

        return [
            'name' => $product['product_name_en'] ?? $product['product_name'] ?? $product['generic_name_en'] ?? $product['generic_name'] ?? 'Unknown product',
            'brand' => $brand ?: 'Unknown brand',
            'barcode' => $barcode,
            'categories' => $categories,
            'image' => $product['image_small_url'] ?? $product['image_front_url'] ?? $product['image_url']
                ?? data_get($product, 'selected_images.front.display.en'),
            'quantity' => $quantity,
            'ingredients' => $product['ingredients_text_en'] ?? $product['ingredients_text'] ?? null,
            'completeness' => $completeness,
            'url' => $product['url'] ?? ($barcode ? rtrim(config('services.open_beauty_facts.base_url'), '/') . '/product/' . $barcode : null),
        ];
    }
}
