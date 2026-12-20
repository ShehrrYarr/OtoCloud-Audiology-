<?php

namespace App\Enums;

/** Audiometer "Output" selections from the Diagnostic Suite channel panel. */
enum Transducer: string
{
    case Phone = 'phone';
    case Insert = 'insert';
    case Bone = 'bone';
    case FreeField = 'free_field';
    case HfPhone = 'hf_phone';
}
