<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Exception\ApiTimeoutException;
use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Support;

final class Batches
{
    /** @internal */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /** Returns one page of your batches, newest first. */
    public function list(?string $kind = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/batches', ['kind' => $kind, 'pageSize' => $pageSize, 'cursor' => $cursor], options: $options);
    }

    /** Iterates over all of your batches, newest first. */
    public function listAll(?string $kind = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): \Generator
    {
        return Support::paginate(fn (?string $next): array => $this->list($kind, $pageSize, $next, $options), $cursor);
    }

    /** Retrieves a batch's status and progress. */
    public function get(string $batchId, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/batches/' . rawurlencode($batchId), options: $options);
    }

    /** Stops remaining work. Results that were already charged stay downloadable. */
    public function cancel(string $batchId, ?array $options = null): array
    {
        return $this->http->request('POST', '/v2/batches/' . rawurlencode($batchId) . '/cancel', retrySafe: true, options: $options);
    }

    /** Streams the raw HTTP outcome of each request in the batch. */
    public function rawResults(string $batchId, ?string $sig = null, ?array $options = null): \Generator
    {
        return $this->http->streamNdjson('/v2/batches/' . rawurlencode($batchId) . '/results', ['sig' => $sig], $options);
    }

    /**
     * Polls until the batch is completed or cancelled, then returns its final status.
     *
     * Throws ApiTimeoutException if $timeout seconds pass first, and waits indefinitely by default.
     *
     * @param (callable(array): mixed)|null $onProgress Called with the latest status after every check.
     */
    public function waitForCompletion(
        string $batchId,
        float $pollInterval = 2.0,
        ?float $timeout = null,
        ?callable $onProgress = null,
        ?array $options = null,
    ): array {
        $deadline = $timeout === null ? null : hrtime(true) / 1e9 + $timeout;
        while (true) {
            $batch = $this->get($batchId, $options);
            if ($onProgress !== null) {
                $onProgress($batch);
            }
            if (in_array($batch['status'], ['completed', 'cancelled'], true)) {
                return $batch;
            }

            $wait = $pollInterval;
            if ($deadline !== null) {
                $remaining = $deadline - hrtime(true) / 1e9;
                if ($remaining <= 0) {
                    throw new ApiTimeoutException("Batch {$batchId} did not finish within {$timeout} seconds");
                }
                $wait = min($pollInterval, $remaining);
            }
            $this->http->pause($wait);
        }
    }
}
