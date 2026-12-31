<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* The clinics' own degrees become the standard scale: BSA, the standard until now, is replaced where it was saved. */
return new class extends Migration
{
    public function up(): void
    {
        $this->replace('bsa', 'clinic');
    }

    public function down(): void
    {
        $this->replace('clinic', 'bsa');
    }

    private function replace(string $from, string $to): void
    {
        foreach (DB::table('labs')->whereNotNull('settings_json')->get(['id', 'settings_json']) as $lab) {
            $settings = json_decode($lab->settings_json, true) ?: [];
            if (data_get($settings, 'audiogram.hearing_scale') === $from) {
                data_set($settings, 'audiogram.hearing_scale', $to);
                DB::table('labs')->where('id', $lab->id)->update(['settings_json' => json_encode($settings)]);
            }
        }
        DB::table('users')->where('hearing_scale', $from)->update(['hearing_scale' => $to]);
    }
};
