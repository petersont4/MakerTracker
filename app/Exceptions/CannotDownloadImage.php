<?php

namespace App\Exceptions;

use RuntimeException;

/** An image could not be downloaded from a URL. The message is for the person who entered it. */
class CannotDownloadImage extends RuntimeException {}
