<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Support;

final class Companies
{
    public readonly CompanyBulkEnrichment $bulkEnrichment;

    public readonly CompanySearchExport $searchExport;

    /** @internal */
    public function __construct(private readonly HttpClient $http)
    {
        $this->bulkEnrichment = new CompanyBulkEnrichment($http, '/v2/companies/enrich/bulk');
        $this->searchExport = new CompanySearchExport($http, '/v2/companies/search/export');
    }

    /** Retrieves a stored company by its CompanyEnrich ID. */
    public function get(string $companyId, ?array $expand = null, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/companies/' . rawurlencode($companyId), ['expand' => $expand], options: $options);
    }

    /** Enriches a company by domain. Throws NotFoundException when there is no match. */
    public function enrich(string $domain, ?array $expand = null, ?bool $waitForEnrichment = null, ?array $options = null): array
    {
        $query = ['domain' => $domain, 'expand' => $expand, 'waitForEnrichment' => $waitForEnrichment];

        return $this->http->request('GET', '/v2/companies/enrich', $query, options: $options);
    }

    /** Enriches a company from identifying properties such as its name or LinkedIn URL. */
    public function enrichByProperties(
        ?string $name = null,
        ?string $linkedinUrl = null,
        ?string $linkedinId = null,
        ?string $twitterUrl = null,
        ?string $facebookUrl = null,
        ?string $instagramUrl = null,
        ?string $youtubeUrl = null,
        ?array $expand = null,
        ?array $options = null,
    ): array {
        $body = Support::compact(compact(
            'name',
            'linkedinUrl',
            'linkedinId',
            'twitterUrl',
            'facebookUrl',
            'instagramUrl',
            'youtubeUrl',
            'expand',
        ));

        return $this->http->request('POST', '/v2/companies/enrich', body: $body, options: $options);
    }

    /** Enriches up to 50 domains in one request. */
    public function enrichBatch(array $domains, ?array $expand = null, ?bool $waitForEnrichment = null, ?array $options = null): array
    {
        $body = Support::compact(compact('domains', 'expand', 'waitForEnrichment'));

        return $this->http->request('POST', '/v2/companies/enrich/batch', body: $body, options: $options);
    }

    /** Suggests up to 10 companies whose domain matches the query. */
    public function autocomplete(string $query, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/companies/autocomplete', ['query' => $query], options: $options);
    }

    /**
     * Retrieves workforce insights for exactly one of $companyId or $domain.
     * Pass nextCursor from the response as $cursor to go back another 12 months.
     */
    public function workforce(?string $companyId = null, ?string $domain = null, ?string $cursor = null, ?array $options = null): array
    {
        if (($companyId === null) === ($domain === null)) {
            throw new \InvalidArgumentException('Provide exactly one of $companyId or $domain.');
        }

        return $this->http->request('GET', '/v2/companies/workforce', ['id' => $companyId, 'domain' => $domain, 'cursor' => $cursor], options: $options);
    }

    /** Returns one page of companies matching filters, a semantic query, or lookalike seeds. */
    public function search(
        ?array $filter = null,
        ?array $semantic = null,
        ?array $lookalike = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $expand = null,
        ?array $options = null,
    ): array {
        $body = Support::compact(compact('filter', 'semantic', 'lookalike', 'pageSize', 'cursor', 'expand'));

        return $this->http->request('POST', '/v2/companies/search', body: $body, options: $options);
    }

    /**
     * Iterates over every matching company, fetching pages as needed.
     * Credits are charged per page, so set $pageSize close to what you will consume.
     */
    public function searchAll(
        ?array $filter = null,
        ?array $semantic = null,
        ?array $lookalike = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $expand = null,
        ?array $options = null,
    ): \Generator {
        return Support::paginate(
            fn (?string $next): array => $this->search($filter, $semantic, $lookalike, $pageSize, $next, $expand, $options),
            $cursor,
        );
    }

    /** Counts matching companies. Free. */
    public function count(?array $filter = null, ?array $semantic = null, ?array $lookalike = null, ?array $options = null): array
    {
        $body = Support::compact(compact('filter', 'semantic', 'lookalike'));

        return $this->http->request('POST', '/v2/companies/search/count', body: $body, retrySafe: true, options: $options);
    }

    /** Returns up to 25 company summaries. Free, but requires a plan with previews. */
    public function preview(?array $filter = null, ?array $semantic = null, ?array $lookalike = null, ?array $options = null): array
    {
        $body = Support::compact(compact('filter', 'semantic', 'lookalike'));

        return $this->http->request('POST', '/v2/companies/search/preview', body: $body, retrySafe: true, options: $options);
    }
}
