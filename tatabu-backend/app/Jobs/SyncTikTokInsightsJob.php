<?php

namespace App\Jobs;

use App\Models\TiktokConnection;
use App\Services\TikTok\TikTokApiException;
use App\Services\TikTok\TikTokInsightsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncTikTokInsightsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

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
            if (! $insights->syncNow($connection, $this->advertiserId, $this->from, $this->to)) {
                $this->release(20);
            }
        } catch (TikTokApiException $e) {
            $connection->update([
                'sync_status' => 'failed',
                'sync_error' => $e->getMessage(),
            ]);

            throw $e;
        } catch (Throwable $e) {
            $connection->update([
                'sync_status' => 'failed',
                'sync_error' => $e->getMessage() ?: 'تعذّر جلب البيانات',
            ]);

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $connection = TiktokConnection::query()->find($this->connectionId);
        if (! $connection) {
            return;
        }

        if (in_array($connection->sync_status, ['complete', 'partial'], true)) {
            return;
        }

        $connection->update([
            'sync_status' => 'failed',
            'sync_error' => $e?->getMessage() ?: ($connection->sync_error ?: 'تعذّر جلب البيانات'),
        ]);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }
}
