<?php

namespace App\Enums;

enum CurveType: string
{
    case HL = 'HL';
    case MCL = 'MCL';
    case UCL = 'UCL';
    case Tinnitus = 'tinnitus';
}
