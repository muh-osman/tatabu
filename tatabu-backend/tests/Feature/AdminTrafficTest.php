<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\TrackingSession;
use App\Models\TrafficRule;
use App\Models\User;
use App\Services\Tracking\SessionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTrafficTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_cannot_open_admin_traffic(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/admin/traffic/rules')->assertForbidden();
        $this->getJson('/api/admin/traffic/visits')->assertForbidden();
    }

    public function test_admin_can_manage_rules_and_sources(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/admin/traffic/rules')
            ->assertOk()
            ->assertJsonFragment(['kind' => 'source', 'method' => 'click_id', 'match_value' => 'gclid', 'result' => 'Google'])
            ->assertJsonFragment(['kind' => 'type', 'method' => 'utm', 'match_value' => 'organic', 'result' => 'organic']);

        $this->postJson('/api/admin/traffic/sources', [
            'name' => 'Perplexity',
        ])->assertStatus(422);

        $this->postJson('/api/admin/traffic/sources', [
            'name' => 'Pinterest',
            'logo' => 'data:image/png;base64,iVBORw0KGgo=',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Pinterest');

        $this->postJson('/api/admin/traffic/rules', [
            'kind' => 'source',
            'method' => 'utm',
            'match_value' => 'Pinterest',
            'result' => 'Pinterest',
        ])->assertCreated()
            ->assertJsonPath('data.match_value', 'pinterest');

        $this->postJson('/api/admin/traffic/rules', [
            'kind' => 'source',
            'method' => 'utm',
            'match_value' => 'pinterest',
            'result' => 'Pinterest',
        ])->assertStatus(422);

        $rule = TrafficRule::query()->where('match_value', 'gclid')->where('kind', 'source')->firstOrFail();
        $this->patchJson('/api/admin/traffic/rules/'.$rule->id, ['enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.enabled', false);
    }

    public function test_classification_follows_priority_and_stays_frozen(): void
    {
        $store = Store::factory()->create([
            'domain' => 'https://demo.salla.sa',
            'status' => 'active',
        ]);
        $resolver = app(SessionResolver::class);
        $visitor = (string) Str::uuid();

        $paid = $resolver->resolve(
            $store,
            $visitor,
            'https://demo.salla.sa/p?gclid=secret-click&utm_source=tiktok&utm_medium=cpc',
            now(),
            'https://www.google.com/search'
        )['session'];

        $this->assertSame(['gclid'], $paid->click_ids);
        $this->assertSame('tiktok', $paid->utm_source);
        $this->assertSame('cpc', $paid->utm_medium);
        $this->assertSame('google.com', $paid->referrer_host);
        $this->assertSame('click_id', $paid->source_method);
        $this->assertSame('Google', $paid->source_name);
        $this->assertSame('click_id', $paid->visit_type_method);
        $this->assertSame('ad', $paid->visit_type);

        TrafficRule::query()
            ->where('kind', 'source')
            ->where('method', 'click_id')
            ->where('match_value', 'gclid')
            ->update(['enabled' => false]);

        $paid->refresh();
        $this->assertSame('Google', $paid->source_name);

        $later = $resolver->resolve(
            $store,
            (string) Str::uuid(),
            'https://demo.salla.sa/p?gclid=secret-click&utm_source=tiktok',
            now()
        )['session'];

        $this->assertSame('utm', $later->source_method);
        $this->assertSame('TikTok', $later->source_name);
        $this->assertSame('Google', $paid->fresh()->source_name);
    }

    public function test_source_and_type_are_independent_and_specific_referrer_wins(): void
    {
        $store = Store::factory()->create(['domain' => 'https://shop.example', 'status' => 'active']);
        $resolver = app(SessionResolver::class);

        $meta = $resolver->resolve(
            $store,
            (string) Str::uuid(),
            'https://shop.example/?fbclid=abc',
            now(),
            'https://shop.example/cart'
        )['session'];

        $this->assertSame('Meta', $meta->source_name);
        $this->assertSame('click_id', $meta->source_method);
        $this->assertNull($meta->referrer_host);
        $this->assertSame('unspecified', $meta->visit_type);
        $this->assertNull($meta->visit_type_method);

        $gemini = $resolver->resolve(
            $store,
            (string) Str::uuid(),
            'https://shop.example/item',
            now(),
            'https://gemini.google.com/app'
        )['session'];

        $this->assertSame('gemini.google.com', $gemini->referrer_host);
        $this->assertSame('referrer', $gemini->source_method);
        $this->assertSame('Gemini', $gemini->source_name);
        $this->assertSame('unspecified', $gemini->visit_type);

        $conflict = $resolver->resolve(
            $store,
            (string) Str::uuid(),
            'https://shop.example/?gclid=a&ttclid=b&utm_medium=organic',
            now()
        )['session'];

        $this->assertNull($conflict->source_name);
        $this->assertNull($conflict->source_method);
        $this->assertSame('ad', $conflict->visit_type);
        $this->assertSame('click_id', $conflict->visit_type_method);
    }

    public function test_admin_visit_review_redacts_click_ids_and_filters(): void
    {
        $store = Store::factory()->create(['name' => 'متجر التجربة', 'domain' => 'https://demo.salla.sa', 'status' => 'active']);
        $resolver = app(SessionResolver::class);
        $resolver->resolve(
            $store,
            (string) Str::uuid(),
            'https://demo.salla.sa/products/1?gclid=super-secret&utm_source=google&email=a@b.com',
            now(),
            'https://google.com/'
        );

        Sanctum::actingAs($this->admin());

        $response = $this->getJson('/api/admin/traffic/visits?kind=source&result=known');
        $response->assertOk();
        $url = $response->json('data.0.url');
        $this->assertStringNotContainsString('super-secret', $url);
        $this->assertStringNotContainsString('a@b.com', $url);
        $this->assertStringContainsString('utm_source=google', $url);
        $this->assertSame('Google', $response->json('data.0.source_name'));
        $this->assertSame('متجر التجربة', $response->json('data.0.store_name'));
        $this->assertSame(1, $response->json('stats.known'));

        $this->getJson('/api/admin/traffic/visits?kind=type&result=ad')
            ->assertOk()
            ->assertJsonPath('data.0.visit_type', 'ad');
    }

    public function test_same_session_keeps_the_first_classification(): void
    {
        $store = Store::factory()->create(['status' => 'active']);
        $resolver = app(SessionResolver::class);
        $visitor = (string) Str::uuid();

        $first = $resolver->resolve($store, $visitor, 'https://demo.salla.sa/?utm_medium=organic', now()->subMinutes(5), 'https://t.me/channel');
        $second = $resolver->resolve($store, $visitor, 'https://demo.salla.sa/checkout?gclid=later', now(), 'https://tiktok.com/');

        $this->assertSame($first['session']->id, $second['session']->id);
        $this->assertSame(1, TrackingSession::query()->count());
        $fresh = $first['session']->fresh();
        $this->assertSame('Telegram', $fresh->source_name);
        $this->assertSame('organic', $fresh->visit_type);
        $this->assertSame([], $fresh->click_ids);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@tatabu.io')->firstOrFail();
    }
}
