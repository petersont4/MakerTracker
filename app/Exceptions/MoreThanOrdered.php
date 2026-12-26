<?php

namespace App\Exceptions;

use RuntimeException;

/** More would be received or canceled than is still on order. The message is shown to the person who tried it. */
class MoreThanOrdered extends RuntimeException {}
