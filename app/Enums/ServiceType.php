<?php

namespace App\Enums;

enum ServiceType: string
{
    case HearingScreening = 'hearing_screening';
    case FullAudiometry = 'full_audiometry';
    case Tympanometry = 'tympanometry';
    case Consultation = 'consultation';
    case HearingAidFitting = 'hearing_aid_fitting';

    public function label(): string
    {
        return match ($this) {
            self::HearingScreening => 'Hearing screening',
            self::FullAudiometry => 'Full audiometry',
            self::Tympanometry => 'Tympanometry',
            self::Consultation => 'Consultation',
            self::HearingAidFitting => 'Hearing aid fitting',
        };
    }
}
