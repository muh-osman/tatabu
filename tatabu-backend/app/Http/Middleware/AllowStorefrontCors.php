<?php

namespace App\Http\Middleware;

use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AllowStorefrontCors
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/collect') || $request->is('collect')) {
            $origin = $request->headers->get('Origin');
            $host = $origin ? parse_url($origin, PHP_URL_HOST) : null;

            if (is_string($origin) && is_string($host) && $this->allowed($host)) {
                $origins = config('cors.allowed_origins', []);
                $origins[] = $origin;
                config(['cors.allowed_origins' => array_values(array_unique($origins))]);
            }
        }

        return $next($request);
    }

    protected function allowed(string $host): bool
    {
        $host = strtolower($host);

        if (str_ends_with($host, '.salla.sa')
            || str_ends_with($host, '.salla.dev')
            || str_ends_with($host, '.zid.store')
            || $host === 'zid.store') {
            return true;
        }

        return Store::query()
            ->where('status', 'active')
            ->whereNotNull('domain')
            ->where('domain', 'like', '%'.$host.'%')
            ->exists();
    }
}
