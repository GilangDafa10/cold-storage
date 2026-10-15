<?php

namespace App\Exceptions;

use RuntimeException;

class ExpiredStockException extends RuntimeException
{
    public function __construct(public readonly string $userMessage)
    {
        parent::__construct('stock-expired');
    }
}
