<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Lab uploads (patient pictures, otoscopy images, branding, report images) used to
 * sit on the public disk, reachable by anyone with the URL. Move them to the private
 * lab_files disk; paths stay the same (labs/{id}/...), so no database change is needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $from = Storage::disk('public');
        $to = Storage::disk('lab_files');

        foreach ($from->allFiles('labs') as $path) {
            if (! $to->exists($path)) {
                $to->writeStream($path, $from->readStream($path));
            }
            $from->delete($path);
        }

        $from->deleteDirectory('labs');
    }

    public function down(): void
    {
        $from = Storage::disk('lab_files');
        $to = Storage::disk('public');

        foreach ($from->allFiles('labs') as $path) {
            if (! $to->exists($path)) {
                $to->writeStream($path, $from->readStream($path));
            }
        }
    }
};
