<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Client;
use CompanyEnrich\Exception\ApiConnectionException;
use CompanyEnrich\Exception\ApiTimeoutException;

/** Exercises the real cURL transport against a raw socket server. */
final class RealServerTest extends \PHPUnit\Framework\TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000001';

    /** @var resource */
    private $process;

    private string $log;

    private int $port;

    protected function setUp(): void
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'ce-server');
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/server.php', $this->log],
            [1 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $this->process = $process;
        $this->port = (int) fgets($pipes[1]);
    }

    protected function tearDown(): void
    {
        proc_terminate($this->process, 9);
        proc_close($this->process);
        unlink($this->log);
    }

    private function client(string $scenario, mixed ...$options): Client
    {
        return new Client('test-key', ...['baseUrl' => "http://127.0.0.1:{$this->port}/{$scenario}", 'timeout' => 2.0, ...$options]);
    }

    /** @return list<array{line: string, headers: array<string, string>, body: string}> */
    private function requests(): array
    {
        $lines = array_filter(explode("\n", (string) file_get_contents($this->log)));

        return array_map(static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_values($lines));
    }

    public function testSendsACompleteJsonRequest(): void
    {
        self::assertSame(
            ['items' => [], 'userId' => 'u'],
            $this->client('ok')->companies->search(pageSize: 3, expand: ['keywords']),
        );
        $request = $this->requests()[0];
        self::assertSame('POST /ok/v2/companies/search HTTP/1.1', $request['line']);
        self::assertSame('Bearer test-key', $request['headers']['authorization']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('{"pageSize":3,"expand":["keywords"]}', $request['body']);
        self::assertArrayNotHasKey('expect', $request['headers']);
    }

    public function testRepeatsListParamsInTheQueryString(): void
    {
        $this->client('ok')->companies->enrich('stripe.com', expand: ['financial', 'workforce'], waitForEnrichment: false);
        self::assertSame(
            'GET /ok/v2/companies/enrich?domain=stripe.com&expand=financial&expand=workforce&waitForEnrichment=false HTTP/1.1',
            $this->requests()[0]['line'],
        );
    }

    public function testAPostWithoutABodyDeclaresZeroLength(): void
    {
        $this->client('ok')->batches->cancel('id');
        $request = $this->requests()[0];
        self::assertSame('0', $request['headers']['content-length']);
        self::assertSame('application/json', $request['headers']['content-type']);
        self::assertSame('', $request['body']);
    }

    public function testATruncatedJsonResponseIsAConnectionError(): void
    {
        try {
            $this->client('truncated')->companies->search();
            self::fail('Expected an exception');
        } catch (ApiConnectionException) {
            self::assertCount(1, $this->requests());
        }
    }

    public function testDoesNotRepeatAPaidPostWhenTheConnectionDrops(): void
    {
        try {
            $this->client('drop')->companies->search();
            self::fail('Expected an exception');
        } catch (ApiConnectionException) {
            self::assertCount(1, $this->requests());
        }
    }

    public function testRetriesAGetAfterARealServerError(): void
    {
        self::assertSame('u', $this->client('flaky')->me()['userId']);
        self::assertCount(2, $this->requests());
    }

    public function testReportsAReadTimeout(): void
    {
        $this->expectException(ApiTimeoutException::class);
        $this->client('stall', timeout: 0.1, maxRetries: 0)->me();
    }

    public function testReportsARefusedConnection(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($server, false);
        $port = substr($name, (int) strrpos($name, ':') + 1);
        fclose($server);
        $this->expectException(ApiConnectionException::class);
        (new Client('k', baseUrl: "http://127.0.0.1:{$port}", maxRetries: 0))->me();
    }

    public function testStreamsRecordsAcrossPackets(): void
    {
        $records = iterator_to_array($this->client('stream')->batches->rawResults(self::UUID), false);
        self::assertSame(['café.com', 'b.com'], array_column($records, 'domain'));
    }

    public function testDeliversRecordsThenRaisesWithoutRetryingWhenADownloadDrops(): void
    {
        $seen = [];
        try {
            foreach ($this->client('stream-drop')->batches->rawResults(self::UUID) as $record) {
                $seen[] = $record['index'];
            }
            self::fail('Expected an exception');
        } catch (ApiConnectionException) {
            self::assertSame([0], $seen);
            self::assertCount(1, $this->requests());
        }
    }

    public function testRaisesATimeoutWhenADownloadStalls(): void
    {
        $seen = [];
        try {
            foreach ($this->client('stream-stall', timeout: 0.1)->batches->rawResults(self::UUID) as $record) {
                $seen[] = $record['index'];
            }
            self::fail('Expected an exception');
        } catch (ApiTimeoutException) {
            self::assertSame([0], $seen);
            self::assertCount(1, $this->requests());
        }
    }

    public function testASlowCallerIsNotMistakenForAStalledDownload(): void
    {
        $count = 0;
        foreach ($this->client('stream', timeout: 0.1)->batches->rawResults(self::UUID) as $record) {
            usleep(200000);
            $count++;
        }
        self::assertSame(2, $count);
    }

    public function testADownloadThatKeepsMovingMayOutlastTheTimeout(): void
    {
        $count = 0;
        foreach ($this->client('stream-long', timeout: 0.1)->batches->rawResults(self::UUID) as $record) {
            $count++;
        }
        self::assertSame(2000, $count);
    }

    public function testExceptionsFromTheCallersLoopPassThroughUnchanged(): void
    {
        $failure = new \DomainException('my own error');
        try {
            foreach ($this->client('stream')->batches->rawResults(self::UUID) as $record) {
                throw $failure;
            }
            self::fail('Expected an exception');
        } catch (\DomainException $error) {
            self::assertSame($failure, $error);
            self::assertCount(1, $this->requests());
        }
    }

    public function testStopsADownloadWhenTheCallerStopsEarly(): void
    {
        foreach ($this->client('stream')->batches->rawResults(self::UUID) as $record) {
            self::assertSame('café.com', $record['domain']);
            break;
        }
        self::assertCount(1, $this->requests());
    }
}
