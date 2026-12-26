<?php

namespace App\Exceptions;

use RuntimeException;

/** More would go out of stock than there is. The message is shown to the person who tried it. */
class NotEnoughStock extends RuntimeException {}
