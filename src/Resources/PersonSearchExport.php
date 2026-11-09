<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

/** Asynchronous export of a people search. */
final class PersonSearchExport extends BatchJob
{
    /** Starts the export. It runs in the background and consumes credits as it progresses. */
    public function create(
        int $limit,
        ?array $filter = null,
        ?array $semantic = null,
        ?array $company = null,
        ?array $expand = null,
        ?array $options = null,
    ): array {
        return $this->createJob(
            ['limit' => $limit, 'filter' => $filter, 'semantic' => $semantic, 'company' => $company, 'expand' => $expand],
            $options,
        );
    }
}
