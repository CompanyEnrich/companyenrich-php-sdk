<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Support;

/** Geographic reference data for search filters. Every endpoint here is free. */
final class Geo
{
    /** @internal */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /** Lists all regions and their country codes. */
    public function regions(?array $options = null): array
    {
        return $this->http->request('GET', '/v2/geo/regions', options: $options);
    }

    /** Retrieves a country by its two-letter code. */
    public function country(string $countryCode, ?array $options = null): array
    {
        return $this->http->request('GET', '/v2/geo/countries/' . rawurlencode($countryCode), options: $options);
    }

    public function searchCountries(?string $query = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): array
    {
        return $this->search('/v2/geo/countries', compact('query', 'pageSize', 'cursor'), $options);
    }

    public function searchCountriesAll(?string $query = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): \Generator
    {
        return Support::paginate(fn (?string $next): array => $this->searchCountries($query, $pageSize, $next, $options), $cursor);
    }

    public function searchStates(?array $countryCodes = null, ?string $query = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): array
    {
        return $this->search('/v2/geo/states', compact('countryCodes', 'query', 'pageSize', 'cursor'), $options);
    }

    public function searchStatesAll(?array $countryCodes = null, ?string $query = null, ?int $pageSize = null, ?string $cursor = null, ?array $options = null): \Generator
    {
        return Support::paginate(fn (?string $next): array => $this->searchStates($countryCodes, $query, $pageSize, $next, $options), $cursor);
    }

    public function searchCities(
        ?array $stateIds = null,
        ?array $countryCodes = null,
        ?string $query = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $options = null,
    ): array {
        return $this->search('/v2/geo/cities', compact('stateIds', 'countryCodes', 'query', 'pageSize', 'cursor'), $options);
    }

    public function searchCitiesAll(
        ?array $stateIds = null,
        ?array $countryCodes = null,
        ?string $query = null,
        ?int $pageSize = null,
        ?string $cursor = null,
        ?array $options = null,
    ): \Generator {
        return Support::paginate(fn (?string $next): array => $this->searchCities($stateIds, $countryCodes, $query, $pageSize, $next, $options), $cursor);
    }

    private function search(string $path, array $body, ?array $options): array
    {
        return $this->http->request('POST', $path, body: Support::compact($body), retrySafe: true, options: $options);
    }
}
