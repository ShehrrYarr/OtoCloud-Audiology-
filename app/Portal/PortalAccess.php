<?php

namespace App\Portal;

use App\Enums\SessionStatus;
use App\Models\AudiologySession;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a signed-in customer may see: their own patient record and its
 * finalised sessions. Draft sessions stay with the lab until signed off.
 */
class PortalAccess
{
    public static function patient(): Patient
    {
        return Patient::where('user_id', auth()->id())->firstOrFail();
    }

    /** @return Builder<AudiologySession> */
    public static function sessions(?Patient $patient = null): Builder
    {
        $patient ??= self::patient();

        return AudiologySession::query()
            ->where('patient_id', $patient->id)
            ->where('status', SessionStatus::Final->value)
            ->latest('session_datetime');
    }

    public static function session(AudiologySession|int $session): AudiologySession
    {
        $id = $session instanceof AudiologySession ? $session->id : $session;

        return self::sessions()->whereKey($id)->firstOr(fn () => abort(404));
    }

    /** Plain-language explanation of a hearing grade for patients (the 'help' of HearingLossGrade::forEar). */
    public static function gradeHelp(?string $grade): ?string
    {
        return match ($grade) {
            'Normal hearing' => 'You can hear quiet sounds and conversation without difficulty.',
            'Slight' => 'Very quiet sounds and soft speech may be missed, especially at a distance.',
            'Partial' => 'You hear some pitches well, but others only when they are louder.',
            'Mild' => 'Quiet speech and conversation in noise may be hard to follow.',
            'Moderate' => 'Normal conversation can be hard to follow, especially in noise.',
            'Moderately severe' => 'Most conversation is difficult without hearing support.',
            'Severe' => 'Most conversation and many loud sounds are hard to hear.',
            'Profound', 'Complete or total' => 'Very loud sounds and speech are very hard or impossible to hear.',
            default => null,
        };
    }
}
