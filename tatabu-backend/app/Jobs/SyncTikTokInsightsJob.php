<?php

namespace App\Jobs;

use App\Models\TiktokConnection;
use App\Services\TikTok\TikTokApiException;
use App\Services\TikTok\TikTokInsightsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncTikTokInsightsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $connectionId,
        public string $advertiserId,
        public string $from,
        public string $to,
    ) {}

    public function handle(TikTokInsightsService $insights): void
    {
        $connection = TiktokConnection::query()->find($this->connectionId);
        if (! $connection?->isActive()) {
            return;
        }

        try {
            $insights->syncNow($connection, $this->advertiserId, $this->from, $this->to);
        } catch (TikTokApiException $e) {
            $connection->update([
                'sync_status' => 'failed',
                'sync_error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
