<?php

namespace App\DeviceTests;

use App\Offline\Laptop;

/**
 * The OtoCloud Helper offered by this website: storage/app/helper/manifest.json and the program
 * it names. Lab admins download it once; after that the Helper fetches newer versions by itself.
 */
final class HelperProgram
{
    private function __construct(
        public readonly string $version,
        public readonly string $sha256,
        public readonly int $size,
        private readonly string $file,
    ) {}

    public static function current(): ?self
    {
        $manifest = self::directory().'/manifest.json';
        $data = ! Laptop::is() && is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
        if (! is_array($data) || ! isset($data['version'], $data['sha256'], $data['size'], $data['file'])) {
            return null;
        }
        $program = new self($data['version'], $data['sha256'], (int) $data['size'], basename($data['file']));

        // Half an upload is not offered. The Helper itself checks the whole file before it uses it.
        return is_file($program->path()) && filesize($program->path()) === $program->size ? $program : null;
    }

    public static function directory(): string
    {
        return config('otocloud.helper_dir') ?: storage_path('app/helper');
    }

    public function path(): string
    {
        return self::directory().'/'.$this->file;
    }

    /** What the Helper is told when it asks. */
    public function offer(): array
    {
        return ['version' => $this->version, 'sha256' => $this->sha256, 'size' => $this->size];
    }
}
