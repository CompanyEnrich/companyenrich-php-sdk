<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** The API responded with a non-2xx status. */
class ApiException extends CompanyEnrichException
{
    public readonly int $status;

    /** @var array<string, string> Response headers, with lowercase names. */
    public readonly array $headers;

    /** The parsed response body, or the raw text if it was not JSON. */
    public readonly mixed $body;

    public readonly ?string $type;

    public readonly ?string $title;

    public readonly ?string $detail;

    public readonly ?string $instance;

    /** @var array<string, array<int, string>>|null Field-level validation messages. */
    public readonly ?array $errors;

    /** Value of the x-trace-id response header. Include it in support requests. */
    public readonly ?string $traceId;

    /**
     * @param array<string, string> $headers
     */
    final public function __construct(int $status, array $headers, mixed $body)
    {
        $problem = is_array($body) ? $body : [];
        parent::__construct(self::formatMessage($status, $problem), $status);
        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
        $this->type = $problem['type'] ?? null;
        $this->title = $problem['title'] ?? null;
        $this->detail = $problem['detail'] ?? null;
        $this->instance = $problem['instance'] ?? null;
        $this->errors = $problem['errors'] ?? null;
        $this->traceId = $headers['x-trace-id'] ?? null;
    }

    /**
     * @internal
     * @param array<string, string> $headers
     */
    public static function fromResponse(int $status, array $headers, mixed $body): self
    {
        $class = match (true) {
            $status === 400 => BadRequestException::class,
            $status === 401 => AuthenticationException::class,
            $status === 402 => PaymentRequiredException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 422 => ValidationException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class($status, $headers, $body);
    }

    private static function formatMessage(int $status, array $problem): string
    {
        $summary = implode(': ', array_filter(
            [$problem['title'] ?? null, $problem['detail'] ?? null],
            static fn (mixed $part): bool => $part !== null && $part !== '',
        ));
        $fields = [];
        foreach ($problem['errors'] ?? [] as $field => $messages) {
            $fields[] = $field . ': ' . implode(', ', (array) $messages);
        }

        $parts = [(string) $status];
        if ($summary !== '') {
            $parts[] = $summary;
        }
        if ($fields !== []) {
            $parts[] = '(' . implode('; ', $fields) . ')';
        }

        return implode(' ', $parts);
    }
}
