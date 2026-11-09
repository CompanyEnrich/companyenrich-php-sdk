<?php

declare(strict_types=1);

namespace CompanyEnrich\Resources;

/** Asynchronous export of a company search. */
final class CompanySearchExport extends BatchJob
{
    /** Starts the export. It runs in the background and consumes credits as it progresses. */
    public function create(
        int $limit,
        ?array $filter = null,
        ?array $semantic = null,
        ?array $lookalike = null,
        ?array $expand = null,
        ?array $options = null,
    ): array {
        return $this->createJob(
            ['limit' => $limit, 'filter' => $filter, 'semantic' => $semantic, 'lookalike' => $lookalike, 'expand' => $expand],
            $options,
        );
    }
}
