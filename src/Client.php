<?php

declare(strict_types=1);

namespace CompanyEnrich;

use CompanyEnrich\Internal\CurlTransport;
use CompanyEnrich\Internal\HttpClient;
use CompanyEnrich\Internal\Transport;
use CompanyEnrich\Resources\Autocomplete;
use CompanyEnrich\Resources\Batches;
use CompanyEnrich\Resources\Companies;
use CompanyEnrich\Resources\Geo;
use CompanyEnrich\Resources\Industries;
use CompanyEnrich\Resources\People;

/** Client for the CompanyEnrich API. */
final class Client
{
    public readonly Companies $companies;

    public readonly People $people;

    public readonly Batches $batches;

    public readonly Geo $geo;

    public readonly Industries $industries;

    public readonly Autocomplete $keywords;

    public readonly Autocomplete $technologies;

    public readonly Autocomplete $positions;

    private readonly HttpClient $http;

    /**
     * @param string|null $apiKey Defaults to the COMPANYENRICH_API_KEY environment variable.
     * @param string $baseUrl API origin, for proxies.
     * @param float|null $timeout Timeout in seconds for each attempt. Null disables it.
     * @param int $maxRetries How many times to retry a failed request.
     * @param array<string, string> $defaultHeaders Headers sent with every request.
     * @param Transport|null $transport @internal Replaces the HTTP layer in tests.
     */
    public function __construct(
        #[\SensitiveParameter] ?string $apiKey = null,
        string $baseUrl = HttpClient::DEFAULT_BASE_URL,
        ?float $timeout = HttpClient::DEFAULT_TIMEOUT,
        int $maxRetries = HttpClient::DEFAULT_MAX_RETRIES,
        array $defaultHeaders = [],
        ?Transport $transport = null,
    ) {
        $this->http = new HttpClient($apiKey, $baseUrl, $timeout, $maxRetries, $defaultHeaders, $transport ?? new CurlTransport());
        $this->companies = new Companies($this->http);
        $this->people = new People($this->http);
        $this->batches = new Batches($this->http);
        $this->geo = new Geo($this->http);
        $this->industries = new Industries($this->http);
        $this->keywords = new Autocomplete($this->http, '/v2/keywords/autocomplete');
        $this->technologies = new Autocomplete($this->http, '/v2/technologies/autocomplete');
        $this->positions = new Autocomplete($this->http, '/v2/positions/autocomplete');
    }

    /** Returns the authenticated user, including credit balance and plan capabilities. Free. */
    public function me(?array $options = null): array
    {
        return $this->http->request('GET', '/v2/me', options: $options);
    }
}
