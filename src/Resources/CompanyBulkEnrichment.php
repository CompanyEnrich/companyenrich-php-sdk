<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

/** Asynchronous enrichment of up to 10,000 domains. */
final class CompanyBulkEnrichment extends BatchJob
{
    /** Starts the job. It runs in the background and consumes credits as it progresses. */
    public function create(array $domains, ?array $expand = null, ?bool $waitForEnrichment = null, ?array $options = null): array
    {
        return $this->createJob(['domains' => $domains, 'expand' => $expand, 'waitForEnrichment' => $waitForEnrichment], $options);
    }
}
