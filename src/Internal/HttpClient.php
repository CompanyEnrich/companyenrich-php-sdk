<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

use CompanyEnrich\Exception\ApiConnectionException;
use CompanyEnrich\Exception\ApiException;
use CompanyEnrich\Exception\ApiTimeoutException;
use CompanyEnrich\Exception\CompanyEnrichException;
use CompanyEnrich\Version;

/**
 * Sends requests, applies the retry policy, and maps failures to SDK exceptions.
 *
 * @internal
 */
final class HttpClient
{
    public const DEFAULT_BASE_URL = 'https://api.companyenrich.com';
    public const DEFAULT_TIMEOUT = 120.0;
    public const DEFAULT_MAX_RETRIES = 2;

    private const BASE_BACKOFF = 0.5;
    private const MAX_BACKOFF = 8.0;
    private const MAX_SERVER_REQUESTED_WAIT = 60.0;
    private const RETRYABLE_STATUSES = [408, 500, 502, 503, 504];
    private const OBJECT_FIELDS = ['filter', 'semantic', 'lookalike', 'company'];

    private readonly string $apiKey;

    private readonly string $baseUrl;

    /**
     * @param array<string, string> $defaultHeaders
     */
    public function __construct(
        #[\SensitiveParameter] ?string $apiKey,
        string $baseUrl,
        private readonly ?float $timeout,
        private readonly int $maxRetries,
        private readonly array $defaultHeaders,
        private readonly Transport $transport,
    ) {
        $resolved = $apiKey ?? self::environmentApiKey();
        if ($resolved === null || $resolved === '') {
            throw new CompanyEnrichException(
                'Missing API key. Pass `apiKey` or set the COMPANYENRICH_API_KEY environment variable.',
            );
        }
        $this->apiKey = $resolved;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** Keeps the API key out of var_dump and print_r output. */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl];
    }

    /** Sends a request and parses the JSON response. */
    public function request(
        string $method,
        string $path,
        ?array $query = null,
        ?array $body = null,
        ?bool $retrySafe = null,
        ?array $options = null,
    ): array {
        [$response, $content] = $this->execute($method, $path, $query, $body, $retrySafe, $options, 'application/json', false);

        return $this->parseJson((string) $content, $response->status);
    }

    /** Sends a GET request and yields the response body as it arrives. */
    public function streamChunks(string $path, ?array $query = null, ?array $options = null): \Generator
    {
        [$response] = $this->execute('GET', $path, $query, null, null, $options, '*/*', true);
        try {
            foreach ($response->chunks as $chunk) {
                yield $chunk;
            }
        } catch (TransportException $error) {
            // A download that has started is never repeated, which would duplicate records.
            throw $error->timedOut
                ? new ApiTimeoutException('Download timed out: ' . $error->getMessage(), 0, $error)
                : new ApiConnectionException('Download was interrupted: ' . $error->getMessage(), 0, $error);
        }
    }

    /** Sends a GET request to an NDJSON endpoint and yields one parsed record per line. */
    public function streamNdjson(string $path, ?array $query = null, ?array $options = null): \Generator
    {
        $decoder = new NdjsonDecoder();
        foreach ($this->streamChunks($path, $query, $options) as $chunk) {
            foreach ($decoder->feed($chunk) as $record) {
                yield $record;
            }
        }
        foreach ($decoder->flush() as $record) {
            yield $record;
        }
    }

    public function pause(float $seconds): void
    {
        $this->transport->pause($seconds);
    }

    /**
     * @return array{0: TransportResponse, 1: ?string}
     */
    private function execute(
        string $method,
        string $path,
        ?array $query,
        ?array $body,
        ?bool $retrySafe,
        ?array $options,
        string $accept,
        bool $stream,
    ): array {
        $options ??= [];
        $maxRetries = $options['maxRetries'] ?? $this->maxRetries;
        $safe = $retrySafe ?? $method === 'GET';
        $request = new TransportRequest(
            $method,
            $this->baseUrl . $path . $this->queryString($query),
            $this->headers($method, $accept, $options),
            $body === null ? null : $this->encodeBody($body),
            array_key_exists('timeout', $options) ? ($options['timeout'] === null ? null : (float) $options['timeout']) : $this->timeout,
            $stream,
        );

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($request);
                if ($response->status >= 200 && $response->status < 300) {
                    return [$response, $stream ? null : $response->readBody()];
                }
                $failure = ApiException::fromResponse(
                    $response->status,
                    $response->headers,
                    $this->parseErrorBody($response->readBody()),
                );
                $delay = $this->retryDelay($failure, $attempt, $safe);
            } catch (TransportException $error) {
                $failure = $error->timedOut
                    ? new ApiTimeoutException('Request timed out: ' . $error->getMessage(), 0, $error)
                    : new ApiConnectionException('Could not reach the CompanyEnrich API: ' . $error->getMessage(), 0, $error);
                $delay = $safe ? $this->backoff($attempt) : null;
            }

            if ($delay === null || $attempt >= $maxRetries) {
                throw $failure;
            }
            $this->transport->pause($delay);
        }
    }

    private function queryString(?array $query): string
    {
        $pairs = [];
        foreach ($query ?? [] as $key => $value) {
            if ($value === null) {
                continue;
            }
            foreach (is_array($value) ? $value : [$value] as $item) {
                $text = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
                $pairs[] = rawurlencode((string) $key) . '=' . rawurlencode($text);
            }
        }

        return $pairs === [] ? '' : '?' . implode('&', $pairs);
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $method, string $accept, array $options): array
    {
        $headers = [
            'accept' => $accept,
            'authorization' => 'Bearer ' . $this->apiKey,
            'user-agent' => 'companyenrich-php/' . Version::VERSION,
        ];
        if ($method === 'POST') {
            $headers['content-type'] = 'application/json';
        }
        foreach ([$this->defaultHeaders, $options['headers'] ?? []] as $extra) {
            foreach ($extra as $name => $value) {
                $headers[strtolower((string) $name)] = (string) $value;
            }
        }

        return $headers;
    }

    private function encodeBody(array $body): string
    {
        return json_encode(
            $this->withObjects($body),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * PHP encodes an empty array as a JSON list, but these fields are JSON objects.
     */
    private function withObjects(array $body): array|\stdClass
    {
        if ($body === []) {
            return new \stdClass();
        }
        foreach ($body as $key => $value) {
            if (is_array($value) && in_array($key, self::OBJECT_FIELDS, true)) {
                $body[$key] = $this->withObjects($value);
            }
        }

        return $body;
    }

    /** @return float|null How long to wait before retrying, or null if the request must not be retried. */
    private function retryDelay(ApiException $failure, int $attempt, bool $safe): ?float
    {
        $status = $failure->status;
        // A 429 is rejected before any work happens, so it is safe to repeat for every request.
        if ($status !== 429 && !($safe && in_array($status, self::RETRYABLE_STATUSES, true))) {
            return null;
        }

        $requested = $this->parseRetryAfter($failure->headers['retry-after'] ?? null);
        if ($requested === null && $status === 429) {
            $requested = $this->parseTimespan($failure->headers['x-ratelimit-window'] ?? null);
        }
        if ($requested === null) {
            return $this->backoff($attempt);
        }

        return $requested <= self::MAX_SERVER_REQUESTED_WAIT ? $requested : null;
    }

    private function backoff(int $attempt): float
    {
        $ceiling = min(self::MAX_BACKOFF, self::BASE_BACKOFF * (2 ** min($attempt, 16)));

        return $ceiling * (0.75 + (mt_rand() / mt_getrandmax()) * 0.25);
    }

    private function parseRetryAfter(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }
        $when = strtotime($value);

        return $when === false ? null : max(0.0, (float) ($when - time()));
    }

    /** Parses a .NET TimeSpan such as 00:00:35.7551671 into seconds. */
    private function parseTimespan(?string $value): ?float
    {
        if ($value === null || preg_match('/^(\d+):(\d{2}):(\d{2}(?:\.\d+)?)$/', $value, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 3600 + (int) $match[2] * 60 + (float) $match[3];
    }

    private function parseJson(string $content, int $status): array
    {
        if ($content === '') {
            return [];
        }
        try {
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new CompanyEnrichException("The API returned an invalid JSON response (status {$status})", 0, $error);
        }
        if (!is_array($decoded)) {
            throw new CompanyEnrichException("The API returned an invalid JSON response (status {$status})");
        }

        return $decoded;
    }

    private function parseErrorBody(string $content): mixed
    {
        $decoded = json_decode($content, true);

        return $decoded ?? $content;
    }

    private static function environmentApiKey(): ?string
    {
        $value = getenv('COMPANYENRICH_API_KEY');
        if ($value !== false && $value !== '') {
            return $value;
        }
        $fromEnv = $_ENV['COMPANYENRICH_API_KEY'] ?? null;

        return is_string($fromEnv) ? $fromEnv : null;
    }
}
