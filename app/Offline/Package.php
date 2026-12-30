<?php

namespace App\Offline;

/**
 * The laptop program offered by this website: storage/app/offline/manifest.json and the files
 * it names (made by clinic-laptop/build.ps1). Without them the download buttons stay hidden.
 */
final class Package
{
    private function __construct(
        public readonly string $version,
        public readonly string $sha256,
        public readonly int $size,
        private readonly string $file,
        private readonly string $installer,
    ) {}

    public static function current(): ?self
    {
        $manifest = self::directory().'/manifest.json';
        $data = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;
        if (! is_array($data) || ! isset($data['version'], $data['sha256'], $data['file'], $data['installer'])) {
            return null;
        }
        $package = new self($data['version'], $data['sha256'], (int) ($data['size'] ?? 0), basename($data['file']), basename($data['installer']));

        return is_file($package->path()) && is_file($package->installerPath()) ? $package : null;
    }

    public static function directory(): string
    {
        return config('otocloud.offline.package_dir') ?: storage_path('app/offline');
    }

    public function path(): string
    {
        return self::directory().'/'.$this->file;
    }

    public function installerPath(): string
    {
        return self::directory().'/'.$this->installer;
    }
}
