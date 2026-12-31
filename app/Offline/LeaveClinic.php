<?php

namespace App\Offline;

use App\Support\LabFiles;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Takes a clinic off its laptop, so that the laptop can be set up for another one. Asked for on
 * the PIN page, done by the background worker between two syncs, and only when the website has
 * everything that was entered here.
 */
class LeaveClinic
{
    /** Not started by then (worker not running, a very long download): the clinic stays. */
    private const MINUTES = 10;

    public static function isUnderWay(): bool
    {
        return (int) Laptop::get('leaving', 0) > now()->timestamp - self::MINUTES * 60;
    }

    /** Asks the worker to do it. Returns what stands in the way, or null. */
    public function request(): ?string
    {
        $kind = Laptop::get('error')['kind'] ?? null;
        if ($kind === 'offline') {
            return 'This needs the internet. Connect the laptop and try again in a minute.';
        }
        // While it is connected, the worker sends what is still waiting first.
        if ($kind === 'disconnected' && $problem = $this->unsent()) {
            return $problem;
        }
        Laptop::put(['leaving' => now()->timestamp, 'leave_problem' => null, 'sync_requested' => true]);

        return null;
    }

    /** Called by the worker right after a sync. */
    public function finish(): void
    {
        if (! Laptop::is() || ! self::isUnderWay()) {
            return;
        }
        $address = Laptop::get('address');
        $token = Laptop::get('token');
        $connected = (Laptop::get('error')['kind'] ?? null) !== 'disconnected';

        try {
            $problem = $this->unsent() ?? $this->emptyDatabase();
        } catch (Throwable $e) {
            report($e);
            $problem = 'The clinic could not be removed from this laptop. Please try again.';
        }
        if ($problem) {
            Laptop::put(['leaving' => 0, 'leave_problem' => $problem]);

            return;
        }

        $this->deleteFiles();
        if ($connected && $address && $token) {
            $this->tellWebsite($address, $token);
        }
    }

    /** Why the clinic cannot go yet: entries or pictures that exist only here. */
    private function unsent(): ?string
    {
        $entries = Laptop::waiting();
        if (! $entries && ! Laptop::get('files_open')) {
            return null;
        }
        $what = $entries ? $entries.' '.str('entry')->plural($entries).' on this laptop '.($entries === 1 ? 'is' : 'are').' not on the website yet' : 'Some pictures on this laptop are not on the website yet';

        return (Laptop::get('error')['kind'] ?? null) === 'disconnected'
            ? "{$what} and cannot be sent any more, because this laptop is not connected. Open OtoCloud with the PIN and print or write down what you need. To delete everything anyway, uninstall OtoCloud in the Windows settings."
            : "{$what}, so nothing was removed. Open OtoCloud with the PIN and look under Lab settings, Offline.";
    }

    /** Leaves the tables as they are on a new laptop. */
    private function emptyDatabase(): ?string
    {
        $problem = Schema::withoutForeignKeyConstraints(fn () => DB::transaction(function () {
            // Something may have been saved in another tab in the last second.
            if ($problem = $this->unsent()) {
                return $problem;
            }
            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                if ($table !== 'migrations' && ! str_starts_with($table, 'sqlite_')) {
                    DB::table($table)->delete();
                }
            }
            Laptop::put(['clinic_removed' => true]);

            return null;
        }));

        if ($problem === null && DB::getDriverName() === 'sqlite') {
            // Deleted rows can otherwise still be read in the database file.
            try {
                DB::statement('VACUUM');
                DB::select('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $problem;
    }

    /** Pictures, sign-ins, uploads and PDFs in progress, and logs. */
    private function deleteFiles(): void
    {
        try {
            LabFiles::disk()->deleteDirectory('labs');
            Cache::flush();
            File::cleanDirectory(storage_path('app/private'));
            foreach ([...File::glob(storage_path('framework/sessions/*')), ...File::glob(storage_path('logs/*.log'))] as $file) {
                File::delete($file);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** So that the clinic's page does not wait for this laptop any more. Not important enough to try twice. */
    private function tellWebsite(string $address, string $token): void
    {
        try {
            Http::withToken(Crypt::decryptString($token))->acceptJson()->connectTimeout(8)->timeout(20)->post($address.'/leave');
        } catch (Throwable) {
            // The website keeps showing the laptop until the clinic sets up another one.
        }
    }
}
