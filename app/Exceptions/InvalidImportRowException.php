<?php

namespace App\Exceptions;

use RuntimeException;

/** One row of an import file cannot be used; the rest of the file still can. */
class InvalidImportRowException extends RuntimeException {}
