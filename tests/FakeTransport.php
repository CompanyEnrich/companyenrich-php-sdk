<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Internal\Transport;
use CompanyEnrich\Internal\TransportException;
use CompanyEnrich\Internal\TransportRequest;
use CompanyEnrich\Internal\TransportResponse;

/** Plays back responses in order and records every request and pause. */
final class FakeTransport implements Transport
{
    /** @var list<TransportRequest> */
    public array $requests = [];

    /** @var list<float> */
    public array $pauses = [];

    /**
     * @param list<TransportResponse|TransportException> $responses
     */
    public function __construct(private array $responses)
    {
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $this->requests[] = $request;
        if ($this->responses === []) {
            throw new \LogicException('Unexpected extra request to ' . $request->url);
        }
        $next = array_shift($this->responses);
        if ($next instanceof TransportException) {
            throw $next;
        }

        return $next;
    }

    public function pause(float $seconds): void
    {
        $this->pauses[] = $seconds;
    }
}
