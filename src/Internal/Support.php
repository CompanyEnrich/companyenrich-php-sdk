<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

/** @internal */
final class Support
{
    /** Drops unset arguments so they are not sent to the API. */
    public static function compact(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * Lazily yields every item across pages, requesting a page only when it is needed.
     *
     * @param callable(?string): array $fetchPage
     */
    public static function paginate(callable $fetchPage, ?string $firstCursor): \Generator
    {
        $cursor = $firstCursor;
        do {
            $page = $fetchPage($cursor);
            foreach ($page['items'] as $item) {
                yield $item;
            }
            $cursor = $page['nextCursor'] ?? null;
        } while ($cursor !== null && $cursor !== '');
    }
}
