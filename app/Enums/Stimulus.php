<?php

namespace App\Enums;

/** Audiometer "Input" selections: pure tone, warble, narrow-band noise, white noise. */
enum Stimulus: string
{
    case Tone = 'tone';
    case Warble = 'warble';
    case NarrowBand = 'nb';
    case WhiteNoise = 'wn';
}
