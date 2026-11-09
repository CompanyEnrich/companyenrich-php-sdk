<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/** @internal */
final class TransportException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }
}
