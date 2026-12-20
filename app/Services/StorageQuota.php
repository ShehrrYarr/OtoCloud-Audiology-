<?php

namespace App\Services;

use App\Models\Lab;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Plan storage limit (plans.max_storage_mb). Every lab file lives under
 * labs/{id}/ on the private lab_files disk, so usage is the size of that folder.
 */
class StorageQuota
{
    public function usedBytes(Lab $lab): int
    {
        return Cache::remember($this->key($lab), now()->addMinutes(10), fn () => collect(\App\Support\LabFiles::disk()->allFiles("labs/{$lab->id}"))
            ->sum(fn (string $path) => \App\Support\LabFiles::disk()->size($path)));
    }

    public function limitBytes(Lab $lab): ?int
    {
        $mb = $lab->plan?->max_storage_mb;

        return $mb === null ? null : $mb * 1024 * 1024;
    }

    /** @param  UploadedFile|list<UploadedFile>  $files */
    public function ensureRoom(Lab $lab, UploadedFile|array $files, string $field): void
    {
        $limit = $this->limitBytes($lab);
        if ($limit === null) {
            return;
        }

        $incoming = collect(is_array($files) ? $files : [$files])->sum(fn (UploadedFile $f) => $f->getSize());

        if ($this->usedBytes($lab) + $incoming > $limit) {
            throw ValidationException::withMessages([
                $field => 'Your plan\'s storage ('.$lab->plan->max_storage_mb.' MB) is full. Remove pictures you no longer need or ask the OtoCloud team to upgrade.',
            ]);
        }
    }

    public function forget(Lab|int $lab): void
    {
        Cache::forget($this->key($lab));
    }

    private function key(Lab|int $lab): string
    {
        return 'lab-storage-'.($lab instanceof Lab ? $lab->id : $lab);
    }
}
