<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Support;

/**
 * An asynchronous job: create it, wait with batches->waitForCompletion(), then download its results.
 */
abstract class BatchJob
{
    /** @internal */
    public function __construct(
        protected readonly HttpClient $http,
        protected readonly string $path,
    ) {
    }

    /** Downloads every settled record as one JSON document. */
    public function results(string $batchId, ?string $sig = null, ?array $options = null): array
    {
        return $this->http->request('GET', $this->resultsPath($batchId), ['format' => 'json', 'sig' => $sig], options: $options);
    }

    /** Streams settled records one at a time. Prefer this for large jobs. */
    public function stream(string $batchId, ?string $sig = null, ?array $options = null): \Generator
    {
        return $this->http->streamNdjson($this->resultsPath($batchId), ['format' => 'ndjson', 'sig' => $sig], $options);
    }

    /** Downloads the results as CSV text. Use csvChunks() for large jobs. */
    public function csv(string $batchId, ?string $sig = null, ?array $options = null): string
    {
        $text = '';
        foreach ($this->csvChunks($batchId, $sig, $options) as $chunk) {
            $text .= $chunk;
        }

        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    /** Yields the CSV download as raw bytes, for example to write it to a file. */
    public function csvChunks(string $batchId, ?string $sig = null, ?array $options = null): \Generator
    {
        return $this->http->streamChunks($this->resultsPath($batchId), ['format' => 'csv', 'sig' => $sig], $options);
    }

    protected function createJob(array $body, ?array $options): array
    {
        return $this->http->request('POST', $this->path, body: Support::compact($body), options: $options);
    }

    private function resultsPath(string $batchId): string
    {
        return $this->path . '/' . rawurlencode($batchId) . '/results';
    }
}
