<?php

namespace App\Charts;

use App\Models\Lab;

/**
 * How graphs look on paper. Always without shading, because a black and white
 * printer turns light colours into dark grey. The clinic chooses in Lab settings
 * whether the lines are in colour or solid black.
 */
enum Ink: string
{
    case Colour = 'colour';
    case Black = 'black';

    public static function forLab(Lab $lab): self
    {
        return self::tryFrom((string) $lab->setting('reports.ink')) ?? self::Colour;
    }

    public function label(): string
    {
        return match ($this) {
            self::Colour => 'Colour (right ear red, left ear blue)',
            self::Black => 'Black and white (solid black lines)',
        };
    }

    /** Finishes a drawing for the printer: in black and white, every colour except white becomes black. */
    public function finish(string $svg): string
    {
        if ($this === self::Colour) {
            return $svg;
        }

        return preg_replace_callback('/\b(stroke|fill)="#([0-9a-fA-F]{3,6})"/', function (array $m) {
            return preg_match('/^f+$/i', $m[2]) ? $m[0] : $m[1].'="#000"';
        }, $svg);
    }
}
