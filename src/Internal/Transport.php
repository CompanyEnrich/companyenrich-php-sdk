<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/** @internal */
interface Transport
{
    /**
     * Sends a request and returns once the response headers have arrived.
     *
     * @throws TransportException
     */
    public function send(TransportRequest $request): TransportResponse;

    public function pause(float $seconds): void;
}
