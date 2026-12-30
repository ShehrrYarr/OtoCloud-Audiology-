<?php

namespace App\Offline;

use Closure;

/**
 * Lab settings name the lab's own report template by its row number ("12"), which differs
 * between laptop and website. On the way it travels as "sync:<permanent number>".
 */
final class TemplateKeys
{
    private const KEYS = ['default_template', 'previous_default_template'];

    public static function toPermanent(?string $json, Closure $idOf): ?string
    {
        return self::map($json, fn (string $key) => ctype_digit($key) && ($id = $idOf((int) $key)) ? 'sync:'.$id : $key);
    }

    public static function toLocal(?string $json, Closure $rowOf): ?string
    {
        return self::map($json, fn (string $key) => str_starts_with($key, 'sync:') ? (string) ($rowOf(substr($key, 5)) ?? '') : $key);
    }

    private static function map(?string $json, Closure $change): ?string
    {
        $settings = $json === null ? null : json_decode($json, true);
        if (! is_array($settings)) {
            return $json;
        }
        foreach (self::KEYS as $key) {
            if (isset($settings['reports'][$key])) {
                $settings['reports'][$key] = $change((string) $settings['reports'][$key]);
            }
        }

        return json_encode($settings);
    }
}
