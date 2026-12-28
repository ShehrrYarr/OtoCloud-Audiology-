<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Clinical report: what is typed on the suite's Report tab (history, otoscopy,
 * edited result sentences, management plan). The report also becomes every lab's
 * default; the previous default is kept as reports.previous_default_template.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audiology_sessions', function (Blueprint $table) {
            $table->json('report_json')->nullable()->after('recommendations');
        });

        $this->eachLabSettings(function (array $settings) {
            $previous = data_get($settings, 'reports.default_template');
            if ($previous === null) {
                return null;
            }
            unset($settings['reports']['default_template']);
            $settings['reports']['previous_default_template'] = $previous;

            return $settings;
        });
    }

    public function down(): void
    {
        $this->eachLabSettings(function (array $settings) {
            $previous = data_get($settings, 'reports.previous_default_template');
            if ($previous === null) {
                return null;
            }
            unset($settings['reports']['previous_default_template']);
            $settings['reports']['default_template'] = $previous;

            return $settings;
        });

        Schema::table('audiology_sessions', function (Blueprint $table) {
            $table->dropColumn('report_json');
        });
    }

    private function eachLabSettings(callable $change): void
    {
        foreach (DB::table('labs')->whereNotNull('settings_json')->get(['id', 'settings_json']) as $lab) {
            $settings = json_decode($lab->settings_json, true);
            $changed = is_array($settings) ? $change($settings) : null;
            if ($changed !== null) {
                DB::table('labs')->where('id', $lab->id)->update(['settings_json' => json_encode($changed)]);
            }
        }
    }
};
