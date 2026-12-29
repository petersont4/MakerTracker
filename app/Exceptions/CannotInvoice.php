<?php

namespace App\Exceptions;

use RuntimeException;

/** A project isn't ready for an invoice. The message is shown to the person who tried it. */
class CannotInvoice extends RuntimeException {}
