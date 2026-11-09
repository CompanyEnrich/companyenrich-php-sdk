<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;

final class Industries
{
    /** @internal */
    public function __construct(private readonly HttpClient $http)
    {
    }

    /** Lists all industries and their NAICS code prefixes. Free. */
    public function list(?array $options = null): array
    {
        return $this->http->request('GET', '/v2/industries', options: $options);
    }
}
