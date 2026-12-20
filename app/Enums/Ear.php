<?php

namespace App\Enums;

/** Chart side an audiogram point belongs to (OtoAccess: Right/FF1 and Left/FF2). */
enum Ear: string
{
    case Right = 'right';
    case Left = 'left';
    case FF1 = 'ff1';
    case FF2 = 'ff2';

    public function chartSide(): string
    {
        return in_array($this, [self::Right, self::FF1], true) ? 'right' : 'left';
    }
}
