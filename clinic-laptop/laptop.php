<?php

/* The laptop program's own web server (php -S) asks this file for every address: files in
   public/ are sent as they are, everything else goes to OtoCloud. */

$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if ($path !== '/' && is_file(__DIR__.'/public'.$path) && ! str_ends_with($path, '.php')) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/public/index.php';
require __DIR__.'/public/index.php';
