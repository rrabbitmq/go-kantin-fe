<?php

namespace App\Controllers;

use App\Core\Controller;
use App\Models\Antrian;
use App\Models\KategoriProduk;
use App\Models\Produk;

final class LandingController extends Controller
{
    private const PER_PAGE = 10;
    private const CATEGORY_ORDER = ['makanan', 'minuman', 'snack'];

    public function index(): void
    {
        $this->requireGuest();

        $query = trim((string) ($_GET['q'] ?? ''));
        $categories = KategoriProduk::all();

        $this->render('landing/beranda', [
            'pageTitle' => 'Beranda - Go Kantin',
            'activeNav' => 'beranda',
            'menuCount' => count(Produk::all()),
            'queueDensity' => Antrian::kepadatan(),
            'carousels' => $this->buildCarousels($categories, $query),
        ], 'layouts/guest');
    }

    public function katalog(): void
    {
        $this->requireGuest();

        $query = trim((string) ($_GET['q'] ?? ''));
        $categoryId = isset($_GET['kategori']) ? (int) $_GET['kategori'] : 0;
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $categories = KategoriProduk::all();
        $bySlug = [];
        foreach ($categories as $category) {
            $bySlug[(string) ($category['slug'] ?? '')] = $category;
        }

        $tabCategories = [];
        foreach (self::CATEGORY_ORDER as $slug) {
            if (isset($bySlug[$slug])) {
                $tabCategories[] = $bySlug[$slug];
            }
        }

        $allProducts = Produk::all();
        $allCount = count($allProducts);

        $categoryCounts = [];
        foreach ($tabCategories as $category) {
            $id = (int) $category['id'];
            $categoryCounts[$id] = count(array_filter(
                $allProducts,
                static fn(array $product): bool => (int) $product['category_id'] === $id
            ));
        }

        $validCategoryIds = array_map(
            static fn(array $category): int => (int) $category['id'],
            $tabCategories
        );
        if ($categoryId > 0 && !in_array($categoryId, $validCategoryIds, true)) {
            $categoryId = 0;
        }

        $filtered = $categoryId > 0
            ? array_values(array_filter(
                $allProducts,
                static fn(array $product): bool => (int) $product['category_id'] === $categoryId
            ))
            : $allProducts;

        if ($query !== '') {
            $needle = mb_strtolower($query);
            $filtered = array_values(array_filter(
                $filtered,
                static fn(array $product): bool => str_contains(mb_strtolower((string) $product['name']), $needle)
                    || str_contains(mb_strtolower((string) ($product['category_name'] ?? '')), $needle)
            ));
        }

        $totalProducts = count($filtered);
        $totalPages = max(1, (int) ceil($totalProducts / self::PER_PAGE));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $offset = ($page - 1) * self::PER_PAGE;
        $products = array_slice($filtered, $offset, self::PER_PAGE);

        $this->render('landing/katalog', [
            'pageTitle' => 'Katalog Menu - Go Kantin',
            'activeNav' => 'katalog',
            'products' => $products,
            'categories' => $tabCategories,
            'activeCategoryId' => $categoryId,
            'query' => $query,
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'totalPages' => $totalPages,
            'totalProducts' => $totalProducts,
            'allCount' => $allCount,
            'categoryCounts' => $categoryCounts,
        ], 'layouts/guest');
    }

    public function faq(): void
    {
        $this->requireGuest();

        $this->render('landing/faq', [
            'pageTitle' => 'FAQ - Go Kantin',
            'activeNav' => 'faq',
        ], 'layouts/guest');
    }

    /** @param array<int, array> $categories */
    private function buildCarousels(array $categories, string $query): array
    {
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $products = array_values(array_filter(
                Produk::all(),
                static fn(array $product): bool => str_contains(mb_strtolower($product['name']), $needle)
                    || str_contains(mb_strtolower((string) ($product['category_name'] ?? '')), $needle)
            ));

            return [[
                'title' => 'Hasil pencarian',
                'subtitle' => 'Menu yang cocok dengan pencarianmu',
                'products' => $products,
                'more_href' => '/katalog.php',
                'more_label' => 'Selengkapnya',
            ]];
        }

        $bySlug = [];
        foreach ($categories as $category) {
            $bySlug[(string) ($category['slug'] ?? '')] = $category;
        }

        $bestsellers = Produk::bestsellers(8);
        if ($bestsellers === []) {
            $bestsellers = array_slice(Produk::all(), 0, 8);
        }

        $carousels = [[
            'title' => 'Menu Best Seller',
            'subtitle' => 'Rekomendasi menu yang paling banyak disukai dan dibeli',
            'products' => $bestsellers,
            'more_href' => '/katalog.php',
            'more_label' => 'Selengkapnya',
        ]];

        $copy = [
            'makanan' => 'Hidangan utama yang siap mengenyangkan',
            'minuman' => 'Minuman segar dan hangat pilihan kantin',
            'snack' => 'Camilan ringan untuk teman istirahat',
        ];

        foreach (self::CATEGORY_ORDER as $slug) {
            $category = $bySlug[$slug] ?? null;
            if (!$category) {
                continue;
            }

            $carousels[] = [
                'title' => 'Menu ' . $category['name'],
                'subtitle' => $copy[$slug] ?? (string) ($category['description'] ?? ''),
                'products' => array_slice(Produk::all((int) $category['id']), 0, 8),
                'more_href' => '/katalog.php',
                'more_label' => 'Selengkapnya',
            ];
        }

        return $carousels;
    }
}
