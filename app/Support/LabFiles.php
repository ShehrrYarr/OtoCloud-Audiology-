<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where lab uploads live (a private disk) and how pages link to them
 * (through the authorised lab-files.show route, never a public URL).
 */
final class LabFiles
{
    public const DISK = 'lab_files';

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    public static function url(?string $path): ?string
    {
        return $path ? route('lab-files.show', ['path' => $path]) : null;
    }

    /** @return array{0: int, 1: string}|null [lab id, path inside the lab folder] */
    public static function parse(string $path): ?array
    {
        if (str_contains($path, '..') || str_contains($path, '\\') || ! preg_match('#^labs/(\d+)/([A-Za-z0-9._/-]+)$#', $path, $m)) {
            return null;
        }

        return [(int) $m[1], $m[2]];
    }
}
