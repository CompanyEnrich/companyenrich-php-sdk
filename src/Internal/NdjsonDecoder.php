<?php

declare(strict_types=1);

namespace CompanyEnrich\Internal;

use CompanyEnrich\Exception\CompanyEnrichException;

/**
 * Splits a byte stream into JSON records, keeping partial lines between chunks.
 *
 * @internal
 */
final class NdjsonDecoder
{
    private string $buffer = '';

    /** @return list<mixed> The records completed by this chunk. */
    public function feed(string $chunk): array
    {
        $this->buffer .= $chunk;
        $lines = explode("\n", $this->buffer);
        $this->buffer = (string) array_pop($lines);

        return $this->parse($lines);
    }

    /** @return list<mixed> The final record, if the stream did not end with a newline. */
    public function flush(): array
    {
        $rest = $this->buffer;
        $this->buffer = '';

        return $this->parse([$rest]);
    }

    /**
     * @param list<string> $lines
     * @return list<mixed>
     */
    private function parse(array $lines): array
    {
        $records = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            try {
                $records[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new CompanyEnrichException('The API returned an invalid NDJSON record', 0, $error);
            }
        }

        return $records;
    }
}
