<?php

declare(strict_types=1);

namespace Elegantly\Forex\Exceptions;

use RuntimeException;
use Throwable;

class RateLimitExceededException extends RuntimeException
{
    public function __construct(
        public readonly string $client,
        public readonly int $retryAfter,
        ?string $message = null,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message ?? "{$client} rate limit reached, retry in {$retryAfter} seconds.",
            $code,
            $previous,
        );
    }
}
