<?php

namespace App\Offline;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** This laptop had no internet for 30 days: OtoCloud is closed here until it connects once. */
class OfflineTooLong extends HttpException
{
    public const MESSAGE = 'This laptop had no internet for '.Laptop::DAYS.' days. Nothing is lost, but OtoCloud is closed here until you connect the laptop to the internet once. It opens again about a minute later.';

    public function __construct()
    {
        parent::__construct(423, self::MESSAGE);
    }
}
