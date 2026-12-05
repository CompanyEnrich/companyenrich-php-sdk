<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Client;
use CompanyEnrich\Exception\ApiConnectionException;
use CompanyEnrich\Exception\ApiTimeoutException;
use CompanyEnrich\Exception\NotFoundException;
use CompanyEnrich\Internal\TransportException;
use CompanyEnrich\Internal\TransportResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class ResourcesTest extends TestCase
{
    /** Every operation in the OpenAPI spec and the SDK call that reaches it. */
    private static function operations(): array
    {
        $id = self::UUID;

        return [
            'GET /v2/companies/{companyId}' => static fn (Client $c) => $c->companies->get($id, expand: ['keywords']),
            'GET /v2/companies/enrich' => static fn (Client $c) => $c->companies->enrich('stripe.com'),
            'POST /v2/companies/enrich' => static fn (Client $c) => $c->companies->enrichByProperties(name: 'Stripe'),
            'POST /v2/companies/enrich/batch' => static fn (Client $c) => $c->companies->enrichBatch(['stripe.com']),
            'GET /v2/companies/autocomplete' => static fn (Client $c) => $c->companies->autocomplete('stri'),
            'POST /v2/companies/enrich/bulk' => static fn (Client $c) => $c->companies->bulkEnrichment->create(['a.com']),
            'POST /v2/companies/search/export' => static fn (Client $c) => $c->companies->searchExport->create(10),
            'POST /v2/people/search/export' => static fn (Client $c) => $c->people->searchExport->create(10),
            'GET /v2/companies/enrich/bulk/{id}/results' => static fn (Client $c) => $c->companies->bulkEnrichment->results($id),
            'GET /v2/companies/search/export/{id}/results' => static fn (Client $c) => $c->companies->searchExport->results($id),
            'GET /v2/people/search/export/{id}/results' => static fn (Client $c) => $c->people->searchExport->results($id),
            'GET /v2/companies/workforce' => static fn (Client $c) => $c->companies->workforce(domain: 'stripe.com'),
            'POST /v2/companies/search' => static fn (Client $c) => $c->companies->search(pageSize: 1),
            'POST /v2/companies/search/count' => static fn (Client $c) => $c->companies->count(),
            'POST /v2/companies/search/preview' => static fn (Client $c) => $c->companies->preview(),
            'POST /v2/people/search' => static fn (Client $c) => $c->people->search(pageSize: 1),
            'POST /v2/people/search/count' => static fn (Client $c) => $c->people->count(),
            'POST /v2/people/search/preview' => static fn (Client $c) => $c->people->preview(),
            'GET /v2/industries' => static fn (Client $c) => $c->industries->list(),
            'GET /v2/keywords/autocomplete' => static fn (Client $c) => $c->keywords->autocomplete('saas'),
            'GET /v2/technologies/autocomplete' => static fn (Client $c) => $c->technologies->autocomplete('react'),
            'GET /v2/positions/autocomplete' => static fn (Client $c) => $c->positions->autocomplete('cto'),
            'GET /v2/me' => static fn (Client $c) => $c->me(),
            'GET /v2/batches' => static fn (Client $c) => $c->batches->list(pageSize: 5),
            'GET /v2/batches/{id}' => static fn (Client $c) => $c->batches->get($id),
            'POST /v2/batches/{id}/cancel' => static fn (Client $c) => $c->batches->cancel($id),
            'GET /v2/batches/{id}/results' => static fn (Client $c) => iterator_to_array($c->batches->rawResults($id), false),
            'GET /v2/people/{personId}' => static fn (Client $c) => $c->people->get(42),
            'POST /v2/people/enrich' => static fn (Client $c) => $c->people->enrich('a@b.co'),
            'GET /v2/people/{personId}/email' => static fn (Client $c) => $c->people->findEmail(42),
            'GET /v2/geo/regions' => static fn (Client $c) => $c->geo->regions(),
            'GET /v2/geo/countries/{countryCode}' => static fn (Client $c) => $c->geo->country('US'),
            'POST /v2/geo/countries' => static fn (Client $c) => $c->geo->searchCountries(query: 'uni'),
            'POST /v2/geo/states' => static fn (Client $c) => $c->geo->searchStates(query: 'cal'),
            'POST /v2/geo/cities' => static fn (Client $c) => $c->geo->searchCities(query: 'par'),
        ];
    }

    public function testEverySpecOperationIsMapped(): void
    {
        $spec = json_decode((string) file_get_contents(__DIR__ . '/../openapi/v2.json'), true, 512, JSON_THROW_ON_ERROR);
        $operations = [];
        foreach ($spec['paths'] as $path => $item) {
            foreach (array_keys($item) as $method) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations[] = strtoupper($method) . ' ' . $path;
                }
            }
        }
        $mapped = array_keys(self::operations());
        sort($operations);
        sort($mapped);
        self::assertSame($operations, $mapped);
    }

    public static function operationNames(): array
    {
        return array_map(static fn (string $name): array => [$name], array_combine(array_keys(self::operations()), array_keys(self::operations())));
    }

    #[DataProvider('operationNames')]
    public function testOperationReachesItsEndpoint(string $operation): void
    {
        [$method, $template] = explode(' ', $operation);
        $client = $this->clientWith([self::json(['items' => []])]);
        self::operations()[$operation]($client);
        self::assertSame($method, $this->request()->method);
        self::assertMatchesRegularExpression('#^' . preg_replace('/\{[^}]+\}/', '[^/]+', $template) . '$#', $this->pathOf());
    }

    public function testCurrentV2LocationFiltersAndResponseFields(): void
    {
        $filter = ['state' => ['in' => [1], 'notIn' => [2]], 'city' => [3, 4]];
        $person = [
            'id' => 42,
            'location' => [
                'state' => ['id' => 1, 'name' => 'California', 'code' => 'US-CA'],
                'city' => ['id' => 3, 'name' => 'San Francisco'],
            ],
        ];
        $company = ['reportedIndustry' => 'Software Development', 'reportedEmployees' => '51-200'];
        $client = $this->clientWith([
            self::json(['items' => [$person]]), self::json(['count' => 1]),
            self::json(['items' => []]), self::json(['id' => self::UUID]), self::json($company),
        ]);
        $page = $client->people->search(filter: $filter);
        $client->people->count(filter: $filter);
        $client->people->preview(filter: $filter);
        $client->people->searchExport->create(10, filter: $filter);
        self::assertSame([$person], $page['items']);
        self::assertSame($company, $client->companies->enrich('example.com'));
        for ($index = 0; $index < 4; $index++) {
            self::assertSame($filter, $this->bodyOf($index)['filter']);
        }
    }

    public function testWalksEveryPageForwardingTheCursorAndParams(): void
    {
        $client = $this->clientWith([
            self::json(['items' => [['id' => '1'], ['id' => '2']], 'nextCursor' => 'c2']),
            self::json(['items' => [['id' => '3']], 'nextCursor' => 'c3']),
            self::json(['items' => [['id' => '4']]]),
        ]);
        $companies = iterator_to_array($client->companies->searchAll(pageSize: 2), false);
        self::assertSame(['1', '2', '3', '4'], array_column($companies, 'id'));
        self::assertSame(['pageSize' => 2], $this->bodyOf(0));
        self::assertSame(['pageSize' => 2, 'cursor' => 'c2'], $this->bodyOf(1));
        self::assertSame(['pageSize' => 2, 'cursor' => 'c3'], $this->bodyOf(2));
    }

    public function testDoesNotFetchAnotherPageAfterTheCallerStops(): void
    {
        $client = $this->clientWith([self::json(['items' => [['id' => 1], ['id' => 2]], 'nextCursor' => 'c2'])]);
        foreach ($client->people->searchAll(pageSize: 2) as $person) {
            self::assertSame(1, $person['id']);
            break;
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testMakesNoRequestUntilIterationStarts(): void
    {
        $client = $this->clientWith([]);
        $client->companies->searchAll();
        self::assertSame([], $this->transport->requests);
    }

    public function testStartsFromACallerSuppliedCursor(): void
    {
        $client = $this->clientWith([self::json(['items' => []])]);
        iterator_to_array($client->geo->searchCitiesAll(cursor: 'resume'), false);
        self::assertSame(['cursor' => 'resume'], $this->bodyOf());
    }

    public function testPaginatesBatchesThroughTheQueryString(): void
    {
        $client = $this->clientWith([
            self::json(['items' => [['id' => 'a']], 'nextCursor' => 'next']),
            self::json(['items' => [['id' => 'b']]]),
        ]);
        $batches = iterator_to_array($client->batches->listAll(kind: 'company-enrichment'), false);
        self::assertSame(['a', 'b'], array_column($batches, 'id'));
        self::assertContains(['cursor', 'next'], $this->queryOf(1));
        self::assertContains(['kind', 'company-enrichment'], $this->queryOf(1));
    }

    public function testSurfacesAFailureOnALaterPage(): void
    {
        $client = $this->clientWith([self::json(['items' => [['id' => '1']], 'nextCursor' => 'c2']), self::problem(404)]);
        $this->expectException(NotFoundException::class);
        iterator_to_array($client->companies->searchAll(), false);
    }

    public function testSelectsTheDownloadFormatAndForwardsTheSignature(): void
    {
        $this->clientWith([self::json(['results' => []])])->companies->searchExport->results(self::UUID, sig: 'abc');
        self::assertSame('/v2/companies/search/export/' . self::UUID . '/results', $this->pathOf());
        self::assertSame([['format', 'json'], ['sig', 'abc']], $this->queryOf());
    }

    public function testStreamsNdjsonAcrossChunkBoundaries(): void
    {
        $encoded = "{\"index\":0,\"domain\":\"café.com\"}\n{\"index\":1";
        $split = strpos($encoded, "\xC3") + 1;
        $client = $this->clientWith([new TransportResponse(200, [], [
            substr($encoded, 0, $split),
            substr($encoded, $split),
            ",\"domain\":\"b.com\"}\r\n\n{\"index\":2,\"domain\":\"c.com\"}",
        ])]);
        $records = iterator_to_array($client->companies->bulkEnrichment->stream(self::UUID), false);
        self::assertSame(['café.com', 'b.com', 'c.com'], array_column($records, 'domain'));
        self::assertSame([['format', 'ndjson']], $this->queryOf());
        self::assertSame('*/*', $this->request()->headers['accept']);
        self::assertTrue($this->request()->stream);
    }

    public function testRaisesSdkExceptionsWhenADownloadIsInterrupted(): void
    {
        $interrupted = new TransportResponse(200, [], (static function (): \Generator {
            yield "{\"index\":0}\n";
            throw new TransportException('reset');
        })());
        $client = $this->clientWith([$interrupted]);
        $seen = [];
        try {
            foreach ($client->batches->rawResults(self::UUID) as $record) {
                $seen[] = $record['index'];
            }
            self::fail('Expected an exception');
        } catch (ApiConnectionException) {
            self::assertSame([0], $seen);
            self::assertCount(1, $this->transport->requests);
        }

        $stalled = new TransportResponse(200, [], (static function (): \Generator {
            throw new TransportException('slow', true);
            yield '';
        })());
        $this->expectException(ApiTimeoutException::class);
        iterator_to_array($this->clientWith([$stalled])->batches->rawResults(self::UUID), false);
    }

    public function testThrowsTheApiErrorInsteadOfStreamingAFailedResponse(): void
    {
        $client = $this->clientWith([self::problem(404, ['title' => 'Not Found'])]);
        $this->expectException(NotFoundException::class);
        iterator_to_array($client->batches->rawResults(self::UUID), false);
    }

    public function testReturnsCsvTextAndStripsAByteOrderMark(): void
    {
        $client = $this->clientWith([self::raw("\xEF\xBB\xBFindex,domain\n0,a.com\n")]);
        self::assertSame("index,domain\n0,a.com\n", $client->companies->bulkEnrichment->csv(self::UUID));
        self::assertSame([['format', 'csv']], $this->queryOf());
    }

    public function testYieldsRawCsvChunks(): void
    {
        $client = $this->clientWith([new TransportResponse(200, [], ['index,', "domain\n"])]);
        self::assertSame(['index,', "domain\n"], iterator_to_array($client->people->searchExport->csvChunks(self::UUID), false));
    }

    private static function batchStatus(string $value): TransportResponse
    {
        return self::json(['id' => self::UUID, 'status' => $value]);
    }

    public function testPollsUntilTheBatchIsFinished(): void
    {
        $client = $this->clientWith([self::batchStatus('pending'), self::batchStatus('running'), self::batchStatus('completed')]);
        $seen = [];
        $batch = $client->batches->waitForCompletion(self::UUID, pollInterval: 7.0, onProgress: static function (array $update) use (&$seen): void {
            $seen[] = $update['status'];
        });
        self::assertSame('completed', $batch['status']);
        self::assertSame(['pending', 'running', 'completed'], $seen);
        self::assertSame([7.0, 7.0], $this->transport->pauses);
    }

    public function testTreatsCancellingAsUnfinishedAndCancelledAsFinished(): void
    {
        $client = $this->clientWith([self::batchStatus('cancelling'), self::batchStatus('cancelled')]);
        self::assertSame('cancelled', $client->batches->waitForCompletion(self::UUID)['status']);
    }

    public function testRaisesWhenTheBatchDeadlinePasses(): void
    {
        $client = $this->clientWith([self::batchStatus('running')]);
        $this->expectException(ApiTimeoutException::class);
        $this->expectExceptionMessage('did not finish');
        $client->batches->waitForCompletion(self::UUID, timeout: 0.0);
    }

    public function testWorkforceRequiresExactlyOneLookup(): void
    {
        $client = $this->clientWith([]);
        foreach ([[], ['companyId' => self::UUID, 'domain' => 'a.com']] as $arguments) {
            try {
                $client->companies->workforce(...$arguments);
                self::fail('Expected an exception');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('exactly one', $error->getMessage());
            }
        }
        self::assertSame([], $this->transport->requests);
    }

    public function testWorkforceSendsTheCompanyIdAsId(): void
    {
        $this->clientWith([self::json([])])->companies->workforce(companyId: self::UUID, cursor: 'older');
        self::assertSame([['id', self::UUID], ['cursor', 'older']], $this->queryOf());
    }
}
