<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\TrackingLink;
use App\Models\TrackingSession;
use App\Models\User;
use App\Services\Tracking\SessionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackingLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_link_is_created_and_attached_without_splitting_the_entry_page(): void
    {
        [$store] = $this->actingStore('https://shop.test');
        $from = now('Asia/Riyadh')->subDays(7)->toDateString();
        $to = now('Asia/Riyadh')->toDateString();

        $created = $this->postJson('/api/tracking-links', [
            'name' => 'إعلان سناب حملة الصيف',
            'destination_url' => 'https://shop.test/products/car?utm_source=snap#offer',
        ])->assertCreated();

        $url = $created->json('data.url');
        $this->assertStringContainsString('tt=', $url);
        $this->assertStringContainsString('utm_source=snap', $url);
        $this->assertStringEndsWith('#offer', $url);
        $this->assertSame(5, strlen($created->json('data.code')));

        $this->postJson('/api/tracking-links', [
            'name' => 'خارج المتجر',
            'destination_url' => 'https://example.com/',
        ])->assertStatus(422);

        $this->postJson('/api/tracking-links', [
            'name' => 'معرف سابق',
            'destination_url' => $url,
        ])->assertStatus(422);

        app(SessionResolver::class)->resolve($store, 'visitor-link', $url);
        app(SessionResolver::class)->resolve($store, 'visitor-other', 'https://shop.test/?tt='.$created->json('data.code'));

        $attached = TrackingSession::query()->where('store_id', $store->id)->get();
        $this->assertSame($created->json('data.id'), $attached->firstWhere('visitor_id', \App\Models\Visitor::query()->where('visitor_id', 'visitor-link')->value('id'))->tracking_link_id);
        $other = $attached->first(fn (TrackingSession $session) => $session->tracking_link_id === null && str_contains($session->entry_url, 'tt='));
        $this->assertNotNull($other);

        $linkSession = $attached->firstWhere('tracking_link_id', $created->json('data.id'));
        Order::query()->create([
            'store_id' => $store->id,
            'salla_order_id' => 4401,
            'visitor_id' => $linkSession->visitor_id,
            'tracking_session_id' => $linkSession->id,
            'first_entry_url' => 'https://shop.test/products/car',
            'total' => 90,
            'ordered_at' => now(),
        ]);

        $this->makePlainSession($store, 'https://shop.test/products/car?tt=zzzzz');

        $this->getJson("/api/entry-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('total', 2);

        $rows = collect($this->getJson("/api/entry-links?from={$from}&to={$to}")->json('data'))->keyBy('entry_url');
        $this->assertArrayHasKey('https://shop.test/products/car', $rows->all());
        $this->assertArrayNotHasKey('https://shop.test/products/car?tt=zzzzz', $rows->all());

        $this->getJson("/api/tracking-links?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('summary.link_count', 1)
            ->assertJsonPath('data.0.unique_visitors', 1)
            ->assertJsonPath('data.0.buyers', 1)
            ->assertJsonPath('data.0.sales', 90)
            ->assertJsonPath('data.0.name', 'إعلان سناب حملة الصيف');

        $this->patchJson('/api/tracking-links/'.$created->json('data.id'), ['name' => 'اسم معدّل'])
            ->assertOk()
            ->assertJsonPath('data.code', $created->json('data.code'))
            ->assertJsonPath('data.name', 'اسم معدّل');

        $this->getJson('/api/tracking-links/'.$created->json('data.id')."/behavior?from={$from}&to={$to}")
            ->assertOk()
            ->assertJsonPath('data.page_title', 'اسم معدّل')
            ->assertJsonPath('data.visits', 1)
            ->assertJsonPath('data.orders_30_days', 1)
            ->assertJsonPath('data.buyers', 1)
            ->assertJsonPath('data.sales', 90);

        $this->postJson('/api/tracking-links/'.$created->json('data.id').'/archive')
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');
        $this->postJson('/api/tracking-links/'.$created->json('data.id').'/restore')
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
        $this->postJson('/api/tracking-links/'.$created->json('data.id').'/archive')->assertOk();
        app(SessionResolver::class)->resolve($store, 'visitor-after-archive', $url);
        $this->assertNull(
            TrackingSession::query()->whereHas('visitor', fn ($query) => $query->where('visitor_id', 'visitor-after-archive'))->value('tracking_link_id')
        );
    }

    public function test_active_tracking_link_overrides_source_and_keeps_the_rule_result(): void
    {
        [$store] = $this->actingStore('https://shop.test');
        $created = $this->postJson('/api/tracking-links', [
            'name' => 'من شات جي بي تي',
            'destination_url' => 'https://shop.test/?utm_source=chatgpt',
        ])->assertCreated();

        app(SessionResolver::class)->resolve($store, 'visitor-tt', $created->json('data.url'));
        $session = TrackingSession::query()->where('tracking_link_id', $created->json('data.id'))->firstOrFail();
        $this->assertSame('tracking_link', $session->source_method);
        $this->assertSame('رابط تتبع', $session->source_name);
        $this->assertSame('ChatGPT', $session->original_source_name);
        $this->assertSame('utm', $session->original_source_method);
        $this->assertSame('unspecified', $session->visit_type);

        app(SessionResolver::class)->resolve($store, 'visitor-bad', 'https://shop.test/?tt=zzzzz&utm_source=chatgpt');
        $invalid = TrackingSession::query()->whereNull('tracking_link_id')->latest('id')->firstOrFail();
        $this->assertSame('utm', $invalid->source_method);
        $this->assertSame('ChatGPT', $invalid->source_name);
        $this->assertNull($invalid->original_source_name);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function actingStore(string $domain): array
    {
        $user = User::factory()->create();
        $store = Store::factory()->create(['domain' => $domain]);
        $store->users()->attach($user);
        Sanctum::actingAs($user);
        $this->withHeader('X-Store-Id', (string) $store->id);

        return [$store, $user];
    }

    private function makePlainSession(Store $store, string $url): void
    {
        $visitor = \App\Models\Visitor::factory()->create(['store_id' => $store->id]);
        TrackingSession::factory()->create([
            'store_id' => $store->id,
            'visitor_id' => $visitor->id,
            'entry_url' => $url,
            'started_at' => now()->subDay(),
            'last_activity_at' => now()->subDay(),
        ]);
    }
}
