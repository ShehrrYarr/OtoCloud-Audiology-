<?php

namespace App\Offline;

use RuntimeException;

/** One record that cannot be taken; the reason is shown to the clinic. */
class Refused extends RuntimeException {}
