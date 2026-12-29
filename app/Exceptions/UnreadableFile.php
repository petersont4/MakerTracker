<?php

namespace App\Exceptions;

use RuntimeException;

/** An uploaded file can't be imported. The message is shown to the person who uploaded it. */
class UnreadableFile extends RuntimeException {}
