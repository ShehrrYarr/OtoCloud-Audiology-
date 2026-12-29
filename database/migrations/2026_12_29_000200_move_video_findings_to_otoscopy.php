<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Otoscopy findings get a tab of their own; the Video tab keeps pictures and notes.
 * Notes of a session without pictures describe the findings, so they move as well.
 */
return new class extends Migration
{
    private const EARS = ['right', 'left'];

    public function up(): void
    {
        $this->each('video_otoscopy', function (object $row, array $video) {
            $moved = [];
            foreach (self::EARS as $ear) {
                $findings = (array) ($video["{$ear}_findings"] ?? []);
                if (in_array('normal', $findings, true)) {
                    $findings = ['clear_canal', 'intact_tm', ...array_diff($findings, ['normal'])];
                }
                $moved["{$ear}_findings"] = array_values($findings);
                $moved["{$ear}_notes"] = empty($video['images']) ? ($video["{$ear}_notes"] ?? null) : null;
            }
            $moved = array_filter($moved);

            if ($moved !== []) {
                $this->save($row, 'otoscopy', $moved);
                $this->save($row, 'video_otoscopy', array_diff_key($video, array_flip(['right_findings', 'left_findings']), $moved));
            }
        });
    }

    public function down(): void
    {
        $this->each('otoscopy', function (object $row, array $otoscopy) {
            $video = json_decode((string) DB::table('diagnostic_modules_data')->where('audiology_session_id', $row->audiology_session_id)
                ->where('module_key', 'video_otoscopy')->value('payload_json'), true) ?: [];

            foreach (self::EARS as $ear) {
                $findings = (array) ($otoscopy["{$ear}_findings"] ?? []);
                $normal = array_diff(['clear_canal', 'intact_tm'], $findings) === [];
                // The old list had no word for these on their own: keep them as notes.
                $words = array_intersect_key(['clear_canal' => 'Clear Canal', 'intact_tm' => 'Intact T.M', 'dull_tm' => 'Dull T.M'], array_flip($normal ? array_diff($findings, ['clear_canal', 'intact_tm']) : $findings));

                $video["{$ear}_findings"] = [...($normal ? ['normal'] : []), ...array_values(array_diff($findings, ['clear_canal', 'intact_tm', 'dull_tm']))];
                $video["{$ear}_notes"] = implode(', ', array_filter([...array_values($words), $otoscopy["{$ear}_notes"] ?? null, $video["{$ear}_notes"] ?? null]));
            }
            $this->save($row, 'video_otoscopy', array_filter($video));
            $this->save($row, 'otoscopy', []);
        });
    }

    private function each(string $module, callable $move): void
    {
        DB::transaction(fn () => DB::table('diagnostic_modules_data')->where('module_key', $module)->orderBy('id')->get()
            ->each(fn (object $row) => $move($row, json_decode((string) $row->payload_json, true) ?: [])));
    }

    /** Stores the payload for the row's session, or removes it when nothing is left. */
    private function save(object $row, string $module, array $payload): void
    {
        $where = ['audiology_session_id' => $row->audiology_session_id, 'module_key' => $module];

        $payload === []
            ? DB::table('diagnostic_modules_data')->where($where)->delete()
            : DB::table('diagnostic_modules_data')->updateOrInsert($where, [
                'lab_id' => $row->lab_id, 'payload_json' => json_encode($payload), 'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
            ]);
    }
};
