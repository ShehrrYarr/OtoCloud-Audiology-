<?php

namespace App\Support;

use Livewire\Mechanisms\HandleRequests\HandleRequests;

/**
 * Livewire builds its update endpoint as a root path ("/livewire/update"), dropping the
 * base path when the app runs under a sub-path such as http://host/oca. Put it back.
 */
class BasePathLivewireRequests extends HandleRequests
{
    function getUpdateUri()
    {
        return rtrim(request()->getBaseUrl(), '/').parent::getUpdateUri();
    }
}
