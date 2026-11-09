<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/** @internal */
final class TransportRequest
{
    /**
     * @param array<string, string> $headers Header values keyed by lowercase name.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly ?string $body,
        public readonly ?float $timeout,
        public readonly bool $stream,
    ) {
    }
}
