<?php

namespace App\Enums;

enum SessionStatus: string
{
    case Draft = 'draft';
    case Final = 'final';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
