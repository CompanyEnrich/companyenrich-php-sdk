<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/** @internal */
final class TransportResponse
{
    /**
     * @param array<string, string> $headers Header values keyed by lowercase name.
     * @param iterable<string> $chunks The body, read from the network as it is iterated.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly iterable $chunks,
    ) {
    }

    public function readBody(): string
    {
        $body = '';
        foreach ($this->chunks as $chunk) {
            $body .= $chunk;
        }

        return $body;
    }
}
