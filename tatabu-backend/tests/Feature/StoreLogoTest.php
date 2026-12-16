<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\Stores\StoreLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_zid_logo_uses_the_storefront_header_when_the_profile_has_none(): void
    {
        Http::fake([
            'https://api.zid.sa/*' => Http::response([
                'user' => ['store' => ['logo' => null, 'logos' => [], 'icon' => null]],
            ]),
            'https://shop.test/*' => Http::response(<<<'HTML'
                <a href="/" class="shrink-0" aria-label="الرئيسية">
                    <img width="106" height="44" src="https://img.zid.store/img/w=220,q=90,f=auto/https://media.zid.store/stores/logo.png">
                </a>
            HTML),
        ]);

        $store = Store::factory()->zid()->create([
            'domain' => 'https://shop.test/',
            'access_token' => 'manager-token',
            'authorization_token' => 'auth-token',
        ]);

        $this->assertSame(
            'https://media.zid.store/stores/logo.png',
            app(StoreLogo::class)->url($store)
        );
        $this->assertSame('https://media.zid.store/stores/logo.png', $store->fresh()->logo_url);
    }
}
