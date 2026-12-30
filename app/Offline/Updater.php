<?php

namespace App\Offline;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches a newer laptop program from the website and checks it. The laptop program itself
 * (clinic-laptop/) puts it in place when nobody is working.
 */
class Updater
{
    public function fetch(): void
    {
        $offered = Laptop::get('package');
        $version = config('otocloud.offline.version');
        if (! $offered || ! $version || (Laptop::get('error')['kind'] ?? null) === 'offline' || version_compare($offered['version'], $version, '<=')) {
            return;
        }

        $dir = storage_path('app/update');
        $ready = $dir.'/ready.json';
        if (is_file($ready) && (json_decode((string) file_get_contents($ready), true)['version'] ?? null) === $offered['version']) {
            return;
        }

        // The laptop program could not put this version in place: tried again after a day.
        $failed = $dir.'/failed.json';
        if (is_file($failed) && filemtime($failed) > time() - 86400 && (json_decode((string) file_get_contents($failed), true)['version'] ?? null) === $offered['version']) {
            return;
        }

        $file = $dir.'/otocloud-laptop.zip';
        try {
            File::ensureDirectoryExists($dir);
            File::delete([$ready, $file]);
            $answer = Http::withToken(Crypt::decryptString(Laptop::get('token')))->connectTimeout(8)->timeout(1800)
                ->sink($file)->get(Laptop::get('address').'/package');
            // A download that is cut off or changed on the way is never installed.
            if (! $answer->successful() || ! hash_equals($offered['sha256'], (string) hash_file('sha256', $file))) {
                File::delete($file);

                return;
            }
            File::put($ready, json_encode(['version' => $offered['version'], 'file' => $file]));
        } catch (Throwable) {
            File::delete($file); // no internet any more: next time
        }
    }
}
