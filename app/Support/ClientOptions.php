<?php

namespace App\Support;

use App\Models\Lab;

/** Option lists for the Clients screen (labs can override categories in settings). */
final class ClientOptions
{
    public const DEFAULT_CATEGORIES = [
        'Adult', 'Paediatric', 'Hearing aid user', 'Tinnitus', 'Industrial screening',
        'Cochlear implant', 'Referral', 'Follow-up',
    ];

    /** @return list<string> */
    public static function categories(?Lab $lab): array
    {
        $custom = $lab?->setting('client_categories');

        return is_array($custom) && $custom !== [] ? array_values($custom) : self::DEFAULT_CATEGORIES;
    }
}
