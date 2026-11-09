<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

use CompanyEnrich\Internal\HttpClient;

/** Suggests up to 10 values for a search filter, ordered by popularity. Free. */
final class Autocomplete
{
    /** @internal */
    public function __construct(
        private readonly HttpClient $http,
        private readonly string $path,
    ) {
    }

    public function autocomplete(string $query, ?array $options = null): array
    {
        return $this->http->request('GET', $this->path, ['query' => $query], options: $options);
    }
}
