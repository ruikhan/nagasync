<?php

namespace App\Services\Analytics;

use App\Models\MarketPrice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MarketAnalytics
{
    private const CACHE_KEY = 'market:trends';
    private const DOWN_KEY = 'market:trends:down';
    private const RR_KEY = 'market:trends:rr_cursor';

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::DOWN_KEY);
        Cache::forget(self::RR_KEY);
    }

    /** @return array{available: bool, data: array<int, array<string, mixed>>} */
    public function trends(): array
    {
        if ($cached = Cache::get(self::CACHE_KEY)) {
            return $cached;
        }

        $rows = MarketPrice::where('recorded_on', '>=', now()->subDays(60)->toDateString())
            ->orderBy('recorded_on')->get();

        // Circuit breaker: after all nodes fail, skip HTTP calls for 30 seconds
        if (Cache::has(self::DOWN_KEY)) {
            return ['available' => false, 'data' => $this->latestOnly($rows)];
        }

        $nodes = $this->analyticsNodes();
        if ($nodes === []) {
            return ['available' => false, 'data' => $this->latestOnly($rows)];
        }

        $payload = [
            'points' => $rows->map(fn ($r) => [
                'commodity'   => $r->commodity,
                'unit'        => $r->unit,
                'recorded_on' => $r->recorded_on->toDateString(),
                'price'       => $r->price / 100,
                'srp'         => $r->srp !== null ? $r->srp / 100 : null,
            ])->values()->all(),
        ];

        $count = count($nodes);
        $cursor = (int) Cache::get(self::RR_KEY, 0);
        Cache::put(self::RR_KEY, ($cursor + 1) % $count, now()->addMinutes(10));

        // Round-robin starting index with automatic failover to healthy nodes
        $lastError = null;
        for ($offset = 0; $offset < $count; $offset++) {
            $idx = ($cursor + $offset) % $count;
            $baseUrl = rtrim($nodes[$idx], '/');
            $nodeDownKey = self::DOWN_KEY . ':' . md5($baseUrl);

            if (Cache::has($nodeDownKey)) {
                continue;
            }

            try {
                $response = Http::withHeaders(['X-Internal-Key' => (string) config('nagasync.analytics.key')])
                    ->timeout(4)->acceptJson()
                    ->post($baseUrl . '/api/analytics/price-trends', $payload)
                    ->throw();

                $result = ['available' => true, 'data' => $response->json('data')];
                Cache::put(self::CACHE_KEY, $result, now()->addMinutes(5));

                return $result;
            } catch (\Throwable $e) {
                $lastError = $e;
                Cache::put($nodeDownKey, true, now()->addSeconds(30));
                Log::warning("Market analytics node unavailable ({$baseUrl}): " . $e->getMessage());
            }
        }

        if ($lastError !== null) {
            Log::warning('All market analytics nodes unavailable: ' . $lastError->getMessage());
        }
        Cache::put(self::DOWN_KEY, true, now()->addSeconds(30));

        return ['available' => false, 'data' => $this->latestOnly($rows)];
    }

    /** @return array<int, string> */
    private function analyticsNodes(): array
    {
        $configured = config('nagasync.analytics.urls');
        if (is_array($configured) && $configured !== []) {
            return array_values(array_filter(array_map('strval', $configured)));
        }

        $single = (string) config('nagasync.analytics.url', '');
        return $single !== '' ? [$single] : [];
    }

    private function latestOnly($rows): array
    {
        return $rows->groupBy(fn ($r) => $r->commodity . '|' . $r->unit)->map(function ($g) {
            $r = $g->last();

            return [
                'commodity' => $r->commodity, 'unit' => $r->unit,
                'latest_price' => $r->price / 100, 'latest_date' => $r->recorded_on->toDateString(),
                'avg_7d' => null, 'prev_avg_7d' => null, 'change_pct' => null,
                'status' => 'unknown', 'sparkline' => [],
            ];
        })->values()->all();
    }
}