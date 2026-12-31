<?php

use App\Reports\HistoryChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Existing labs start with the default history checks; new labs get them from ProvisionLab. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('labs')->get(['id', 'settings_json']) as $lab) {
            $settings = json_decode((string) $lab->settings_json, true) ?: [];
            if (! isset($settings[HistoryChecks::SETTING])) {
                DB::table('labs')->where('id', $lab->id)->update(['settings_json' => json_encode([...$settings, HistoryChecks::SETTING => HistoryChecks::defaults()])]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('labs')->whereNotNull('settings_json')->get(['id', 'settings_json']) as $lab) {
            $settings = json_decode($lab->settings_json, true) ?: [];
            unset($settings[HistoryChecks::SETTING]);
            DB::table('labs')->where('id', $lab->id)->update(['settings_json' => $settings === [] ? null : json_encode($settings)]);
        }
    }
};
