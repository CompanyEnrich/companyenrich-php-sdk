<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Support;

final class People
{
    public readonly PersonSearchExport $searchExport;

    /** @internal */
    public function __construct(private readonly HttpClient $http)
    {
        $this->searchExport = new PersonSearchExport($http, '/v2/people/search/export');
    }

    /** Retrieves a person by their CompanyEnrich ID. */
    public function get(int|string $personId, ?array $expand = null, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/people/' . rawurlencode((string) $personId), ['expand' => $expand], options: $options);
    }

    /** Identifies a person from an email. Throws NotFoundException if there is no match. */
    public function enrich(string $email, ?array $expand = null, ?array $options = null): array
    {
        return $this->http->request('POST', '/v2/people/enrich', body: Support::compact(compact('email', 'expand')), options: $options);
    }

    /** Finds a person's work email. Check status: only "found" includes email. */
    public function findEmail(int|string $personId, ?string $domain = null, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/people/' . rawurlencode((string) $personId) . '/email', ['domain' => $domain], options: $options);
    }

    /** Returns one page of people matching filters, a semantic query, or a company query. */
    public function search(
        ?array $filter = null,
        ?array $semantic = null,
        ?array $company = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $expand = null,
        ?array $options = null,
    ): array {
        $body = Support::compact(compact('filter', 'semantic', 'company', 'pageSize', 'cursor', 'expand'));

        return $this->http->request('POST', '/v2/people/search', body: $body, options: $options);
    }

    /**
     * Iterates over every matching person, fetching pages as needed.
     * Credits are charged per page, so set $pageSize close to what you will consume.
     */
    public function searchAll(
        ?array $filter = null,
        ?array $semantic = null,
        ?array $company = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $expand = null,
        ?array $options = null,
    ): \Generator {
        return Support::paginate(
            fn (?string $next): array => $this->search($filter, $semantic, $company, $pageSize, $next, $expand, $options),
            $cursor,
        );
    }

    /** Counts matching people. Free. */
    public function count(?array $filter = null, ?array $semantic = null, ?array $company = null, ?array $options = null): array
    {
        $body = Support::compact(compact('filter', 'semantic', 'company'));

        return $this->http->request('POST', '/v2/people/search/count', body: $body, retrySafe: true, options: $options);
    }

    /** Returns up to 10 person summaries. Free, but requires a plan with previews. */
    public function preview(?array $filter = null, ?array $semantic = null, ?array $company = null, ?array $options = null): array
    {
        $body = Support::compact(compact('filter', 'semantic', 'company'));

        return $this->http->request('POST', '/v2/people/search/preview', body: $body, retrySafe: true, options: $options);
    }
}
