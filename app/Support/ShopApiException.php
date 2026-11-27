<?php

namespace App\Support;

use RuntimeException;

class ShopApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly array $body = [])
    {
        parent::__construct($message, $status);
    }

    public function isAuth(): bool
    {
        return $this->status === 401;
    }
}
