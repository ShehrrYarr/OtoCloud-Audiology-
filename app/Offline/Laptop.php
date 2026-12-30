<?php

namespace App\Offline;

use App\Models\Lab;
use App\Models\OfflineClinic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What a clinic laptop knows about itself. On the website is() is false and nothing here applies. */
final class Laptop
{
    /** Without internet for longer than this, results can only be viewed and printed. */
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
        // A clock that is set back does not give extra days.
        $now = max(self::nowMs(), (int) self::get('latest_seen_ms', 0));

        return (int) floor(max(0, $now - $last) / 86_400_000);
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
