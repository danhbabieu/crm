<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class IdleSessionClock
{
    private const LIFETIME_MS = 300_000;

    public static function start(): void
    {
        $id = (string) Str::uuid();
        session()->put('idle_session_id', $id);
        Cache::put('idle:'.$id, now()->getTimestampMs() + self::LIFETIME_MS, 301);
    }

    public static function remaining(string $id): int
    {
        return max(0, (int) Cache::get('idle:'.$id) - now()->getTimestampMs());
    }

    public static function recordActivity(string $id, int $ageMs): void
    {
        Cache::lock('idle-update:'.$id, 5)->block(2, function () use ($id, $ageMs): void {
            $now = now()->getTimestampMs();
            $deadline = (int) Cache::get('idle:'.$id);
            if ($deadline > $now) {
                Cache::put('idle:'.$id, max($deadline, $now + self::LIFETIME_MS - $ageMs), 301);
            }
        });
    }
}
