<?php

namespace App\Reports\Frame;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Throwable;

/** QR codes as one path, sharp at any size on paper. */
final class Qr
{
    /** White modules around the code, which phones need to find it. */
    public const EDGE = 2;

    /** @return array{size: int, path: string}|null modules per side, and the dark ones as a path */
    public static function make(string $value): ?array
    {
        if ($value === '') {
            return null;
        }
        try {
            $matrix = Encoder::encode($value, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        } catch (Throwable) {
            return null; // too long
        }
        $path = '';
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $start = $x;
                while ($x < $matrix->getWidth() && $matrix->get($x, $y) === 1) {
                    $x++;
                }
                if ($x > $start) {
                    $path .= 'M'.$start.' '.$y.'h'.($x - $start).'v1h-'.($x - $start).'z';
                }
            }
        }

        return ['size' => $matrix->getWidth(), 'path' => $path];
    }

    /** What is encoded: a web address typed without https:// would only be read as text. */
    public static function value(string $value): string
    {
        return preg_match('/^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}([\/?#]\S*)?$/i', $value) ? 'https://'.$value : (preg_match('/^\+?[\d\s()-]{7,20}$/', $value) ? 'tel:'.preg_replace('/[^\d+]/', '', $value) : $value);
    }
}
