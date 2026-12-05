<?php

namespace MockKit\Laravel\Export;

use RuntimeException;

/**
 * An error that stops the whole export (as opposed to an error on a single page).
 */
class ExportException extends RuntimeException
{
}
