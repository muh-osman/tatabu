<?php

namespace App\Services\Tracking;

use App\Models\PageView;
use App\Models\Product;
use App\Models\TrackingSession;
use Illuminate\Support\Collection;

class JourneyVisitPresenter
{
    public function __construct(private EntryUrlNormalizer $urls) {}

    /**
     * Products that can supply a visit thumbnail, indexed for URL and name lookup.
     *
     * @param  Collection<int, Product>  $products
     * @return array{
     *     page: array<string, array{image: ?string, name: ?string}>,
     *     path: array<string, array{image: ?string, name: ?string}>,
     *     external: array<string, array{image: ?string, name: ?string}>,
     *     name: array<string, array{image: ?string, name: ?string}>
     * }
     */
    public function index(Collection $products): array
    {
        $index = [
            'page' => [],
            'path' => [],
            'external' => [],
            'name' => [],
        ];

        foreach ($products as $product) {
            $hit = [
                'image' => $this->httpImage($product->image_url),
                'name' => $this->collapse($product->name) ?: null,
            ];

            $page = $this->pageKey($product->url);
            if ($page !== null) {
                $this->remember($index['page'], $page, $hit);
            }

            $path = $this->pathKey($product->url);
            if ($path !== null && ! $this->isHomePath($path)) {
                $this->remember($index['path'], $path, $hit);
            }

            $external = trim((string) $product->external_product_id);
            if ($external !== '') {
                $this->remember($index['external'], $external, $hit);
            }

            $name = $this->normalizeName($hit['name']);
            if ($name !== '') {
                $this->remember($index['name'], $name, $hit);
            }
        }

        return $index;
    }

    /**
     * @param  array{
     *     page: array<string, array{image: ?string, name: ?string}>,
     *     path: array<string, array{image: ?string, name: ?string}>,
     *     external: array<string, array{image: ?string, name: ?string}>,
     *     name: array<string, array{image: ?string, name: ?string}>
     * }  $index
     * @return array{page_title: ?string, product_image_url: ?string, is_product: bool}
     */
    public function describe(TrackingSession $session, ?string $storeName, array $index): array
    {
        $views = $session->pageViews
            ->sortBy(fn (PageView $view) => $view->viewed_at?->getTimestamp() ?? 0)
            ->values();
        $entry = $this->entryView($views, $session->entry_url);
        $title = $this->displayTitle($entry?->title, $storeName);
        if ($this->isHome($session->entry_url)) {
            return [
                'page_title' => $title,
                'product_image_url' => null,
                'is_product' => false,
            ];
        }

        $hit = $this->match($session->entry_url, $title, $index);

        return [
            'page_title' => $title ?: ($hit['name'] ?? null),
            'product_image_url' => $hit['image'] ?? null,
            'is_product' => $hit !== null,
        ];
    }

    /**
     * @param  Collection<int, PageView>  $views
     */
    private function entryView(Collection $views, ?string $entryUrl): ?PageView
    {
        $key = $this->pageKey($entryUrl);
        if ($key !== null) {
            $samePage = $views->filter(fn (PageView $view) => $this->pageKey($view->url) === $key)->values();
            $withTitle = $samePage->first(fn (PageView $view) => $this->collapse($view->title) !== '');
            if ($withTitle instanceof PageView) {
                return $withTitle;
            }
            $first = $samePage->first();
            if ($first instanceof PageView) {
                return $first;
            }
        }

        $first = $views->first();

        return $first instanceof PageView ? $first : null;
    }

    private function displayTitle(?string $title, ?string $storeName): ?string
    {
        $title = $this->collapse($title);
        if ($title === '') {
            return null;
        }

        $storeName = $this->collapse($storeName);
        if ($storeName !== '') {
            foreach ([' | ', ' - ', ' – ', ' — ', ' · '] as $separator) {
                $suffix = $separator.$storeName;
                if (mb_strlen($title) <= mb_strlen($suffix)) {
                    continue;
                }
                $end = mb_substr($title, -mb_strlen($suffix));
                if (mb_strtolower($end) !== mb_strtolower($suffix)) {
                    continue;
                }
                $title = $this->collapse(mb_substr($title, 0, mb_strlen($title) - mb_strlen($suffix)));
                break;
            }
        }

        if ($title === '' || ($storeName !== '' && mb_strtolower($title) === mb_strtolower($storeName))) {
            return null;
        }

        return $title;
    }

    /**
     * @param  array{
     *     page: array<string, array{image: ?string, name: ?string}>,
     *     path: array<string, array{image: ?string, name: ?string}>,
     *     external: array<string, array{image: ?string, name: ?string}>,
     *     name: array<string, array{image: ?string, name: ?string}>
     * }  $index
     * @return array{image: ?string, name: ?string}|null
     */
    private function match(?string $entryUrl, ?string $title, array $index): ?array
    {
        $page = $this->pageKey($entryUrl);
        if ($page !== null && isset($index['page'][$page])) {
            return $index['page'][$page];
        }

        $path = $this->pathKey($entryUrl);
        if ($path !== null && $path !== '/' && isset($index['path'][$path])) {
            return $index['path'][$path];
        }

        if ($path !== null && preg_match('#/p(\d+)(?:/|$)#', $path, $matches) === 1) {
            $external = $matches[1];
            if (isset($index['external'][$external])) {
                return $index['external'][$external];
            }
        }

        if ($path !== null && $path !== '/') {
            $name = $this->normalizeName($title);
            if ($name !== '' && isset($index['name'][$name])) {
                return $index['name'][$name];
            }
        }

        return null;
    }

    private function pageKey(?string $url): ?string
    {
        $parts = $this->parts($url);
        if ($parts === null) {
            return null;
        }

        return $parts['host'].$parts['path'];
    }

    private function pathKey(?string $url): ?string
    {
        return $this->parts($url)['path'] ?? null;
    }

    /**
     * @return array{host: string, path: string}|null
     */
    private function parts(?string $url): ?array
    {
        $canonical = $this->urls->canonical($url);
        if ($canonical === '') {
            return null;
        }

        $parts = parse_url($canonical);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $path = $parts['path'] ?? '/';
        if ($path === '') {
            $path = '/';
        }

        return ['host' => $host, 'path' => $path];
    }

    /**
     * @param  array<string, array{image: ?string, name: ?string}>  $bucket
     * @param  array{image: ?string, name: ?string}  $hit
     */
    private function remember(array &$bucket, string $key, array $hit): void
    {
        if (! isset($bucket[$key]) || ($hit['image'] !== null && $bucket[$key]['image'] === null)) {
            $bucket[$key] = $hit;
        }
    }

    private function isHome(?string $url): bool
    {
        $path = $this->pathKey($url);

        return $path !== null && $this->isHomePath($path);
    }

    private function isHomePath(string $path): bool
    {
        $path = rtrim($path, '/') ?: '/';

        return in_array($path, ['/', '/ar', '/en'], true);
    }

    private function httpImage(?string $url): ?string
    {
        $url = trim((string) $url);
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        return $url;
    }

    private function normalizeName(?string $value): string
    {
        $value = $this->collapse($value);

        return $value === '' ? '' : mb_strtolower($value);
    }

    private function collapse(?string $value): string
    {
        $value = trim((string) $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
