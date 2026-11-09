<?php

declare(strict_types=1);

namespace CompanyEnrich\Tests;

use CompanyEnrich\Client;
use CompanyEnrich\Exception\ApiConnectionException;
use CompanyEnrich\Exception\ApiException;
use CompanyEnrich\Exception\ApiTimeoutException;
use CompanyEnrich\Exception\AuthenticationException;
use CompanyEnrich\Exception\BadRequestException;
use CompanyEnrich\Exception\CompanyEnrichException;
use CompanyEnrich\Exception\NotFoundException;
use CompanyEnrich\Exception\PaymentRequiredException;
use CompanyEnrich\Exception\PermissionDeniedException;
use CompanyEnrich\Exception\RateLimitException;
use CompanyEnrich\Exception\ServerException;
use CompanyEnrich\Exception\ValidationException;
use CompanyEnrich\Internal\TransportException;
use CompanyEnrich\Version;
use PHPUnit\Framework\Attributes\DataProvider;

final class HttpClientTest extends TestCase
{
    public function testSendsTheBearerTokenToTheProductionApi(): void
    {
        $this->clientWith([self::json(['userId' => 'u'])])->me();
        $request = $this->request();
        self::assertSame('https://api.companyenrich.com/v2/me', $request->url);
        self::assertSame('GET', $request->method);
        self::assertSame('Bearer test-key', $request->headers['authorization']);
        self::assertSame('companyenrich-php/' . Version::VERSION, $request->headers['user-agent']);
        self::assertArrayNotHasKey('content-type', $request->headers);
        self::assertNull($request->body);
    }

    public function testReadsTheApiKeyFromTheEnvironment(): void
    {
        putenv('COMPANYENRICH_API_KEY=env-key');
        try {
            $transport = new FakeTransport([self::json([])]);
            (new Client(transport: $transport))->me();
            self::assertSame('Bearer env-key', $transport->requests[0]->headers['authorization']);
        } finally {
            putenv('COMPANYENRICH_API_KEY');
        }
    }

    public function testRequiresAnApiKey(): void
    {
        putenv('COMPANYENRICH_API_KEY');
        $this->expectException(CompanyEnrichException::class);
        $this->expectExceptionMessage('Missing API key');
        new Client();
    }

    public function testKeepsTheApiKeyOutOfDumps(): void
    {
        self::assertStringNotContainsString('super-secret', print_r(new Client('super-secret'), true));
    }

    public function testRepeatsListParamsAndOmitsUnsetOnes(): void
    {
        $this->clientWith([self::json([])])->companies->enrich('stripe.com', expand: ['financial', 'workforce'], waitForEnrichment: false);
        self::assertSame(
            [['domain', 'stripe.com'], ['expand', 'financial'], ['expand', 'workforce'], ['waitForEnrichment', 'false']],
            $this->queryOf(),
        );
    }

    public function testSendsAnEmptyObjectForAnUnfilteredSearch(): void
    {
        $this->clientWith([self::json(['items' => []])])->companies->search();
        self::assertSame('POST', $this->request()->method);
        self::assertSame('{}', $this->request()->body);
        self::assertSame('application/json', $this->request()->headers['content-type']);
    }

    public function testEncodesEmptyObjectFieldsAsObjects(): void
    {
        $this->clientWith([self::json(['items' => []])])->people->search(filter: [], company: ['filter' => []]);
        self::assertSame('{"filter":{},"company":{"filter":{}}}', $this->request()->body);
    }

    public function testKeepsWholeNumberFloatsAsFloats(): void
    {
        $this->clientWith([self::json(['items' => []])])->companies->search(semantic: ['query' => 'x', 'weight' => 1.0]);
        self::assertSame('{"semantic":{"query":"x","weight":1.0}}', $this->request()->body);
    }

    public function testEncodesPathParams(): void
    {
        $this->clientWith([self::json([])])->geo->country('a/b');
        self::assertSame('/v2/geo/countries/a%2Fb', $this->pathOf());
    }

    public function testKeepsLargePersonIdsExact(): void
    {
        $large = 9007199254740993;
        $person = $this->clientWith([self::raw('{"id":9007199254740993}')])->people->get($large);
        self::assertSame("/v2/people/{$large}", $this->pathOf());
        self::assertSame($large, $person['id']);
    }

    public function testMergesHeadersAndKeepsABaseUrlPath(): void
    {
        $client = $this->clientWith([self::json([])], baseUrl: 'https://proxy.example.com/ce/', defaultHeaders: ['X-Team' => 'growth', 'X-Override' => 'default']);
        $client->me(['headers' => ['x-override' => 'request']]);
        self::assertSame('https://proxy.example.com/ce/v2/me', $this->request()->url);
        self::assertSame('growth', $this->request()->headers['x-team']);
        self::assertSame('request', $this->request()->headers['x-override']);
    }

    public function testAppliesTimeoutsPerClientAndPerRequest(): void
    {
        $client = $this->clientWith([self::json([]), self::json([]), self::json([])], timeout: 30.0);
        $client->me();
        $client->me(['timeout' => 5]);
        $client->me(['timeout' => null]);
        self::assertSame(30.0, $this->request(0)->timeout);
        self::assertSame(5.0, $this->request(1)->timeout);
        self::assertNull($this->request(2)->timeout);
    }

    public static function statuses(): array
    {
        return [
            [400, BadRequestException::class],
            [401, AuthenticationException::class],
            [402, PaymentRequiredException::class],
            [403, PermissionDeniedException::class],
            [404, NotFoundException::class],
            [422, ValidationException::class],
            [429, RateLimitException::class],
            [500, ServerException::class],
            [503, ServerException::class],
            [413, ApiException::class],
        ];
    }

    #[DataProvider('statuses')]
    public function testMapsStatusesToExceptionClasses(int $status, string $class): void
    {
        try {
            $this->clientWith([self::problem($status)], maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (ApiException $error) {
            self::assertSame($class, $error::class);
            self::assertInstanceOf(CompanyEnrichException::class, $error);
            self::assertSame($status, $error->status);
            self::assertSame($status, $error->getCode());
        }
    }

    public function testExposesProblemDetailsAndTheTraceId(): void
    {
        $body = ['title' => 'Unauthorized', 'detail' => 'Invalid token.', 'type' => 'about:blank'];
        try {
            $this->clientWith([self::problem(401, $body, ['x-trace-id' => 'trace-123'])])->me();
            self::fail('Expected an exception');
        } catch (AuthenticationException $error) {
            self::assertSame('401 Unauthorized: Invalid token.', $error->getMessage());
            self::assertSame('Unauthorized', $error->title);
            self::assertSame('Invalid token.', $error->detail);
            self::assertSame('about:blank', $error->type);
            self::assertSame('trace-123', $error->traceId);
        }
    }

    public function testIncludesFieldLevelValidationMessages(): void
    {
        $errors = ['domain' => ['Required', 'Too short']];
        try {
            $this->clientWith([self::problem(422, ['title' => 'Validation', 'errors' => $errors])])->me();
            self::fail('Expected an exception');
        } catch (ValidationException $error) {
            self::assertSame($errors, $error->errors);
            self::assertStringContainsString('domain: Required, Too short', $error->getMessage());
        }
    }

    public function testKeepsNonJsonErrorBodies(): void
    {
        try {
            $this->clientWith([self::raw('<html>Bad</html>', 502)], maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (ServerException $error) {
            self::assertSame('<html>Bad</html>', $error->body);
            self::assertSame('502', $error->getMessage());
        }
    }

    public function testReportsAMalformedSuccessBodyWithoutRetrying(): void
    {
        $client = $this->clientWith([self::raw('not json')]);
        try {
            $client->me();
            self::fail('Expected an exception');
        } catch (CompanyEnrichException $error) {
            self::assertStringContainsString('invalid JSON', $error->getMessage());
        }
        self::assertCount(1, $this->transport->requests);
    }

    public function testRetriesA429OnAPaidPostHonoringRetryAfter(): void
    {
        $client = $this->clientWith([self::problem(429, [], ['retry-after' => '3']), self::json(['items' => []])]);
        self::assertSame(['items' => []], $client->companies->search(pageSize: 1));
        self::assertCount(2, $this->transport->requests);
        self::assertSame([3.0], $this->transport->pauses);
    }

    public function testHonorsARetryAfterDate(): void
    {
        $when = gmdate('D, d M Y H:i:s', time() + 30) . ' GMT';
        $this->clientWith([self::problem(503, [], ['retry-after' => $when]), self::json([])])->me();
        self::assertEqualsWithDelta(30, $this->transport->pauses[0], 3);
    }

    public function testFallsBackToBackoffOnABadRetryAfter(): void
    {
        $this->clientWith([self::problem(429, [], ['retry-after' => 'soon']), self::json([])])->me();
        self::assertGreaterThanOrEqual(0.375, $this->transport->pauses[0]);
        self::assertLessThanOrEqual(0.5, $this->transport->pauses[0]);
    }

    public function testWaitsForTheRateLimitWindowWhenRateLimited(): void
    {
        $this->clientWith([self::problem(429, [], ['x-ratelimit-window' => '00:00:35.5000000']), self::json([])])->me();
        self::assertSame([35.5], $this->transport->pauses);
    }

    public function testIgnoresTheRateLimitWindowOnOtherStatuses(): void
    {
        $this->clientWith([self::problem(503, [], ['x-ratelimit-window' => '00:00:35.5000000']), self::json([])])->me();
        self::assertLessThanOrEqual(0.5, $this->transport->pauses[0]);
    }

    public function testStopsWhenTheServerAsksForAnUnreasonableWait(): void
    {
        $client = $this->clientWith([self::problem(429, [], ['retry-after' => '3600'])]);
        try {
            $client->me();
            self::fail('Expected an exception');
        } catch (RateLimitException) {
            self::assertCount(1, $this->transport->requests);
        }
    }

    public static function retryableStatuses(): array
    {
        return [[408], [500], [502], [503], [504]];
    }

    #[DataProvider('retryableStatuses')]
    public function testRetriesAGetOnServerErrors(int $status): void
    {
        $client = $this->clientWith([self::problem($status), self::json(['userId' => 'u'])]);
        self::assertSame('u', $client->me()['userId']);
        self::assertCount(2, $this->transport->requests);
        self::assertGreaterThanOrEqual(0.375, $this->transport->pauses[0]);
        self::assertLessThanOrEqual(0.5, $this->transport->pauses[0]);
    }

    public function testRetriesAGetAfterATransportFailure(): void
    {
        foreach ([new TransportException('reset'), new TransportException('slow', true)] as $failure) {
            $client = $this->clientWith([$failure, self::json(['userId' => 'u'])]);
            self::assertSame('u', $client->me()['userId']);
            self::assertCount(2, $this->transport->requests);
        }
    }

    public function testRetriesAGetWhenTheBodyFailsPartway(): void
    {
        $broken = new \CompanyEnrich\Internal\TransportResponse(200, [], (static function (): \Generator {
            yield '{"user';
            throw new TransportException('reset');
        })());
        $client = $this->clientWith([$broken, self::json(['userId' => 'u'])]);
        self::assertSame('u', $client->me()['userId']);
        self::assertCount(2, $this->transport->requests);
    }

    public static function paidPosts(): array
    {
        return [
            'company search' => [static fn (Client $c) => $c->companies->search()],
            'people search' => [static fn (Client $c) => $c->people->search()],
            'enrich by properties' => [static fn (Client $c) => $c->companies->enrichByProperties(name: 'x')],
            'batch enrich' => [static fn (Client $c) => $c->companies->enrichBatch(['a.com'])],
            'bulk enrichment' => [static fn (Client $c) => $c->companies->bulkEnrichment->create(['a.com'])],
            'company export' => [static fn (Client $c) => $c->companies->searchExport->create(1)],
            'people export' => [static fn (Client $c) => $c->people->searchExport->create(1)],
            'person enrich' => [static fn (Client $c) => $c->people->enrich('a@b.co')],
        ];
    }

    #[DataProvider('paidPosts')]
    public function testNeverRepeatsAPaidPostAfterAnAmbiguousFailure(callable $call): void
    {
        $cases = [
            [self::problem(503), ServerException::class],
            [new TransportException('reset'), ApiConnectionException::class],
            [new TransportException('slow', true), ApiTimeoutException::class],
        ];
        foreach ($cases as [$failure, $class]) {
            $client = $this->clientWith([$failure]);
            try {
                $call($client);
                self::fail('Expected an exception');
            } catch (CompanyEnrichException $error) {
                self::assertSame($class, $error::class);
            }
            self::assertCount(1, $this->transport->requests);
        }
    }

    public static function freePosts(): array
    {
        return [
            'company count' => [static fn (Client $c) => $c->companies->count()],
            'company preview' => [static fn (Client $c) => $c->companies->preview()],
            'people count' => [static fn (Client $c) => $c->people->count()],
            'people preview' => [static fn (Client $c) => $c->people->preview()],
            'country search' => [static fn (Client $c) => $c->geo->searchCountries()],
            'state search' => [static fn (Client $c) => $c->geo->searchStates()],
            'city search' => [static fn (Client $c) => $c->geo->searchCities()],
            'batch cancel' => [static fn (Client $c) => $c->batches->cancel('id')],
        ];
    }

    #[DataProvider('freePosts')]
    public function testRetriesFreePostEndpoints(callable $call): void
    {
        $call($this->clientWith([self::problem(500), self::json([])]));
        self::assertCount(2, $this->transport->requests);
    }

    public function testDoesNotRetryClientErrors(): void
    {
        $client = $this->clientWith([self::problem(404)]);
        try {
            $client->me();
            self::fail('Expected an exception');
        } catch (NotFoundException) {
            self::assertCount(1, $this->transport->requests);
        }
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $client = $this->clientWith([self::problem(503), self::problem(503), self::problem(503)], maxRetries: 2);
        try {
            $client->me();
            self::fail('Expected an exception');
        } catch (ServerException) {
            self::assertCount(3, $this->transport->requests);
        }
    }

    public function testARequestCanOverrideMaxRetries(): void
    {
        $client = $this->clientWith([self::problem(503)]);
        try {
            $client->me(['maxRetries' => 0]);
            self::fail('Expected an exception');
        } catch (ServerException) {
            self::assertCount(1, $this->transport->requests);
        }
    }

    public function testChainsTheOriginalTransportError(): void
    {
        $original = new TransportException('refused');
        try {
            $this->clientWith([$original], maxRetries: 0)->me();
            self::fail('Expected an exception');
        } catch (ApiConnectionException $error) {
            self::assertSame($original, $error->getPrevious());
        }
    }
}
