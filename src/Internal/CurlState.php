<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/**
 * Collects what cURL's callbacks report for one transfer.
 *
 * @internal
 */
final class CurlState
{
    public int $status = 0;

    /** @var array<string, string> */
    public array $headers = [];

    public bool $headersComplete = false;

    public bool $finished = false;

    public ?TransportException $failure = null;

    /** @var list<string> */
    public array $chunks = [];

    /** When data last arrived, or the caller last finished with it, in seconds. */
    public float $lastActivity;

    public function __construct()
    {
        $this->touch();
    }

    public function touch(): void
    {
        $this->lastActivity = hrtime(true) / 1e9;
    }

    public function onHeader(\CurlHandle $handle, string $line): int
    {
        $this->touch();
        $trimmed = trim($line);
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $trimmed, $match) === 1) {
            // A new status line starts a new header block, such as after 100 Continue.
            $this->status = (int) $match[1];
            $this->headers = [];
        } elseif ($trimmed === '') {
            $this->headersComplete = $this->status >= 200;
        } elseif (str_contains($trimmed, ':')) {
            [$name, $value] = explode(':', $trimmed, 2);
            $name = strtolower(trim($name));
            $value = trim($value);
            $this->headers[$name] = isset($this->headers[$name]) ? $this->headers[$name] . ', ' . $value : $value;
        }

        return strlen($line);
    }

    public function onBody(\CurlHandle $handle, string $data): int
    {
        $this->touch();
        $this->chunks[] = $data;

        return strlen($data);
    }
}
