<?php

namespace App\Support;

use App\Models\User;

/**
 * Lab admins choose between the top bar (default) and the sidebar. The choice
 * lives in a plain cookie so the server renders the right layout on the first
 * paint; other roles always get the sidebar.
 */
final class LabLayout
{
    public const COOKIE = 'otocloud_layout';

    public const TOP_BAR = 'topbar';

    public const SIDEBAR = 'sidebar';

    public static function for(?User $user): string
    {
        if (! $user?->isLabAdmin()) {
            return self::SIDEBAR;
        }

        return request()->cookie(self::COOKIE) === self::SIDEBAR ? self::SIDEBAR : self::TOP_BAR;
    }

    public static function usesTopBar(?User $user): bool
    {
        return self::for($user) === self::TOP_BAR;
    }
}
