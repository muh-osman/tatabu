<?php

namespace App\Services\Tracking;

use Carbon\Carbon;

class VisitReportPeriod
{
    /**
     * Interpret from/to as calendar dates in the visit-report timezone, then convert to UTC.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function bounds(string $from, string $to): array
    {
        $tz = (string) config('tatabu.analytics_timezone', 'Asia/Riyadh');

        return [
            Carbon::parse($from, $tz)->startOfDay()->utc(),
            Carbon::parse($to, $tz)->endOfDay()->utc(),
        ];
    }
}
