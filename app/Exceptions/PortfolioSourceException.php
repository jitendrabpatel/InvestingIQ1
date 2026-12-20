<?php

namespace App\Exceptions;

use RuntimeException;

class PortfolioSourceException extends RuntimeException
{
    /**
     * @param  bool  $permanent  asking again would give the same answer
     */
    public function __construct(string $message, public readonly bool $permanent = false)
    {
        parent::__construct($message);
    }
}
