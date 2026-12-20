<?php

namespace App\Enums;

enum JournalEntryType: string
{
    case Note = 'note';
    case Counseling = 'counseling';
    case FollowUp = 'follow_up';
    case Referral = 'referral';

    public function label(): string
    {
        return match ($this) {
            self::Note => 'Note',
            self::Counseling => 'Counseling',
            self::FollowUp => 'Follow-up',
            self::Referral => 'Referral',
        };
    }
}
