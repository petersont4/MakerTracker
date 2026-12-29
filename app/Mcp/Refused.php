<?php

namespace App\Mcp;

use RuntimeException;

/** Claude asked for something that isn't possible. The message says what to do instead. */
class Refused extends RuntimeException {}
