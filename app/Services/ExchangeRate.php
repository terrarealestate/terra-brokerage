<?php

namespace App\Services;

use App\Models\Property;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the USD rate (setting `usd_rate`) up to date, once a day, from a free public source.
 * When the source fails or returns something strange, the last good rate stays in use.
 * Admin can switch to a fixed rate in System settings.
 */
class ExchangeRate
{
    /** Same data on two hosts; no key, no credit link needed (public domain). */
    private const SOURCES = [
        'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.min.json',
        'https://latest.currency-api.pages.dev/v1/currencies/usd.min.json',
    ];

    /** A bigger jump than this is treated as an error at the source. */
    private const MAX_CHANGE = 0.25;

    public static function isLive(): bool
    {
        return setting('usd_rate_mode', 'live') === 'live';
    }

    public static function updatedAt(): ?Carbon
    {
        return ($at = setting('usd_rate_updated_at')) ? Carbon::parse($at) : null;
    }

    /** Called after a page was sent. At most one try per hour, and none once today's rate is in. */
    public static function refreshIfDue(): void
    {
        if (! config('services.exchange_rate.enabled', true) || ! static::isLive() || static::updatedAt()?->gt(now()->subDay())) {
            return;
        }
        if (cache()->add('usd_rate_try', true, now()->addHour())) {
            static::refresh();
        }
    }

    public static function refresh(): bool
    {
        $current = Property::usdRate();

        foreach (self::SOURCES as $url) {
            try {
                $rate = Http::connectTimeout(3)->timeout(6)->get($url)->throw()->json('usd.rwf');
            } catch (Throwable $e) {
                Log::warning('USD rate: source not available', ['url' => $url, 'error' => $e->getMessage()]);

                continue;
            }
            if (! is_numeric($rate) || abs($rate - $current) > $current * self::MAX_CHANGE) {
                Log::warning('USD rate: strange value ignored', ['url' => $url, 'rate' => $rate, 'current' => $current]);

                continue;
            }

            Setting::put('usd_rate', round((float) $rate, 2));
            Setting::put('usd_rate_updated_at', now()->toDateTimeString());
            Property::refreshUsdPrices();

            return true;
        }

        return false;
    }
}
