<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * The clock on the clinic's wall (Pakistan).
 *
 * OtoCloud keeps two kinds of times:
 * - Clinic times, such as a session, a journal entry, an appointment or a Sentiero test. They are
 *   stored exactly as someone in the clinic reads or types them. Use now() here to save or compare them.
 * - Moments, such as created_at, last_sync_at or when a code expires. They stay in UTC, because the
 *   sync between the website and the laptops compares them. Use Laravel's now() for them, and show()
 *   to put one on the screen.
 */
final class ClinicClock
{
    /**
     * What the clinic's clock says now. It carries the app's time zone, like every clinic time read
     * from the database, so the two can be compared.
     */
    public static function now(): Carbon
    {
        return self::show(now())->shiftTimezone(config('app.timezone'));
    }

    /** Today's date in the clinic, e.g. 2026-12-31. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** A stored moment as the clinic's clock showed it. For display only. */
    public static function show(DateTimeInterface $moment): Carbon
    {
        return Carbon::instance($moment)->setTimezone(self::zone());
    }

    /** The moment a day (Y-m-d) begins in the clinic, to look for moments by date. */
    public static function startOf(string $day): Carbon
    {
        return Carbon::parse($day, self::zone())->startOfDay()->setTimezone(config('app.timezone'));
    }

    private static function zone(): string
    {
        return config('otocloud.timezone');
    }
}
