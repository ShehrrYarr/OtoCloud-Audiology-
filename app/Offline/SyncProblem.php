<?php

namespace App\Offline;

use RuntimeException;

/** Why a sync could not finish, in words for the clinic. */
class SyncProblem extends RuntimeException
{
    /** @param  'offline'|'server'|'update'|'disconnected'|'refused'  $kind */
    public function __construct(string $message, public readonly string $kind = 'refused')
    {
        parent::__construct($message);
    }
}
