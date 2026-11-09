<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Client;
use CompanyEnrich\Internal\TransportException;
use CompanyEnrich\Internal\TransportRequest;
use CompanyEnrich\Internal\TransportResponse;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected const UUID = '00000000-0000-4000-8000-000000000001';

    protected FakeTransport $transport;

    /**
     * @param list<TransportResponse|TransportException> $responses
     */
    protected function clientWith(array $responses, mixed ...$options): Client
    {
        $this->transport = new FakeTransport($responses);

        return new Client('test-key', ...$options, transport: $this->transport);
    }

    protected static function json(mixed $body, int $status = 200, array $headers = []): TransportResponse
    {
        return new TransportResponse($status, $headers, [json_encode($body, JSON_THROW_ON_ERROR)]);
    }

    protected static function problem(int $status, array $body = [], array $headers = []): TransportResponse
    {
        return self::json(['status' => $status] + $body, $status, $headers);
    }

    protected static function raw(string $body, int $status = 200): TransportResponse
    {
        return new TransportResponse($status, [], [$body]);
    }

    protected function request(int $index = 0): TransportRequest
    {
        return $this->transport->requests[$index];
    }

    protected function bodyOf(int $index = 0): array
    {
        return json_decode((string) $this->request($index)->body, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<array{0: string, 1: string}> */
    protected function queryOf(int $index = 0): array
    {
        $query = (string) parse_url($this->request($index)->url, PHP_URL_QUERY);
        $pairs = [];
        foreach ($query === '' ? [] : explode('&', $query) as $pair) {
            [$key, $value] = explode('=', $pair, 2);
            $pairs[] = [rawurldecode($key), rawurldecode($value)];
        }

        return $pairs;
    }

    protected function pathOf(int $index = 0): string
    {
        return (string) parse_url($this->request($index)->url, PHP_URL_PATH);
    }
}
