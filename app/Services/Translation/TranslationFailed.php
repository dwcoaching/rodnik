<?php

declare(strict_types=1);

namespace App\Services\Translation;

use RuntimeException;
use Throwable;

final class TranslationFailed extends RuntimeException
{
    /**
     * @param  bool  $retryable  Whether the same request may succeed later (outage, rate limit, timeout).
     * @param  int|null  $retryAfter  Seconds the provider asked to wait before the next try.
     */
    public function __construct(
        string $message,
        public readonly bool $retryable,
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
