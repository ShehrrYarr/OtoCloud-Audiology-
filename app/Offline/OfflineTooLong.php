<?php

namespace App\Offline;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** This laptop had no internet for 30 days: nothing new can be saved until it connects once. */
class OfflineTooLong extends HttpException
{
    public const MESSAGE = 'This laptop had no internet for '.Laptop::DAYS.' days. You can still open and print everything. Connect it to the internet once to add or change entries again.';

    public function __construct()
    {
        parent::__construct(423, self::MESSAGE);
    }
}
