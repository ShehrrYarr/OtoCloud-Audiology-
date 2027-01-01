<?php

namespace App\Offline;

use App\Models\Lab;
use App\Models\OfflineClinic;
use App\Support\ClinicClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What a clinic laptop knows about itself. On the website is() is false and nothing here applies. */
final class Laptop
{
    /** Without internet for this long, OtoCloud closes on the laptop until it was online once. */
    public const DAYS = 30;

    public const REMIND_AFTER_DAYS = 7;

    public static function is(): bool
    {
        return (bool) config('otocloud.offline.laptop');
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = DB::table('offline_state')->where('key', $key)->value('value');

        return $value === null ? $default : json_decode($value, true);
    }

    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('offline_state')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        }
    }

    public static function lab(): ?Lab
    {
        return Lab::query()->first();
    }

    public static function pinHash(): ?string
    {
        return OfflineClinic::query()->value('pin_hash');
    }

    /** The first download is finished, so the clinic can work. */
    public static function isReady(): bool
    {
        return self::get('ready') === true;
    }

    /** The website's address without the API path, e.g. https://otocloud.online */
    public static function website(): ?string
    {
        $address = self::get('address');

        return $address ? preg_replace('#/api/offline/?$#', '', $address) : null;
    }

    /** This computer's time in ms, corrected by how far its clock was off at the last contact. */
    public static function nowMs(): int
    {
        return (int) now()->valueOf() + (self::is() ? (int) self::get('clock_offset', 0) : 0);
    }

    public static function lastContact(): ?Carbon
    {
        $ms = self::get('last_contact_ms');

        return $ms ? Carbon::createFromTimestampMs($ms) : null;
    }

    public static function daysWithoutContact(): int
    {
        $last = self::get('last_contact_ms');
        if (! $last) {
            return 0;
        }

        return (int) floor(max(0, self::latestMs() - $last) / 86_400_000);
    }

    /** The latest time this laptop knows of: a clock that is set back does not give extra days. */
    public static function latestMs(): int
    {
        return max(self::nowMs(), (int) self::get('latest_seen_ms', 0));
    }

    /** Today's date in the clinic, whatever the computer's clock was set back to. */
    public static function today(): string
    {
        return ClinicClock::show(Carbon::createFromTimestampMs(self::latestMs()))->toDateString();
    }

    /**
     * Remembers the time. The worker says how long it has been running since the last call: that
     * time has passed for sure, also when the clock is set back again and again.
     */
    public static function noteTime(int $passedMs): void
    {
        self::put(['latest_seen_ms' => max(self::nowMs(), (int) self::get('latest_seen_ms', 0) + $passedMs)]);
    }

    public static function isExpired(): bool
    {
        return self::is() && self::daysWithoutContact() >= self::DAYS;
    }

    public static function waiting(): int
    {
        return DB::table('sync_records')->where('pending', true)->count();
    }

    /** Asks the background worker to sync now instead of at its next turn. */
    public static function requestSync(): void
    {
        self::put(['sync_requested' => true]);
    }
}
