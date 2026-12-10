<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;
use App\Infrastructure\Observability\RequestId;
use App\Tests\Support\JsonBody;
use App\Tests\Support\LogLines;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * An error Symfony answers itself, under /api, through the real container:
 * the app's own error form {"error", "requestId"}, not Symfony's error page.
 * The test env runs with debug on, where Symfony's page would show the
 * exception and its trace; the app's form never does, in any env.
 */
final class ApiErrorTest extends WebTestCase
{
    private const SEARCH = '/api/search?date=2026-10-29&direction=nl-fi&traveller=default';

    public function test_an_unknown_api_path_answers_json_404_with_request_id(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/nope/secret-path');

        self::assertResponseStatusCodeSame(404);
        self::assertErrorBody($client, 'Not Found');
    }

    public function test_a_wrong_method_answers_json_405(): void
    {
        $client = static::createClient();

        $client->request('POST', self::SEARCH);

        self::assertResponseStatusCodeSame(405);
        self::assertResponseHeaderSame('Allow', 'GET');
        self::assertErrorBody($client, 'Method Not Allowed');
    }

    public function test_a_query_value_that_is_not_a_string_answers_json_400(): void
    {
        // ?date[]=… makes the request's getString() throw a BadRequestException,
        // which HttpKernel turns into a BadRequestHttpException: still a 400.
        $client = static::createClient();

        $client->request('GET', '/api/search?date[]=2026-10-29&direction=nl-fi&traveller=default');

        self::assertResponseStatusCodeSame(400);
        self::assertErrorBody($client, 'Bad Request');
    }

    #[DataProvider('bugs')]
    public function test_an_uncaught_exception_answers_json_500_and_is_logged_with_the_id(\Throwable $bug): void
    {
        $client = static::createClient();
        static::getContainer()->set(FlightPriceSource::class, new class($bug) implements FlightPriceSource {
            public function __construct(private readonly \Throwable $bug)
            {
            }

            public function search(array $routes, TravelDate $date): array
            {
                throw $this->bug;
            }
        });
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', self::SEARCH);

        self::assertResponseStatusCodeSame(500);
        $id = self::assertErrorBody($client, 'Something went wrong on our side.');
        $body = (string) $client->getResponse()->getContent();
        foreach (['ignav', 'no such fare', $bug::class, '/app/', 'trace', '.php'] as $leak) {
            self::assertStringNotContainsStringIgnoringCase($leak, $body, 'a 500 body shows nothing of the exception');
        }

        $logged = $lines->forRequest($id);
        $exceptions = array_values(array_filter(
            $logged,
            static fn (JsonBody $line): bool => 'critical' === $line->get('level'),
        ));
        self::assertCount(1, $exceptions, 'the exception is logged once, under the request id');
        self::assertSame($bug::class, $exceptions[0]->get('context.exception.class'));
        self::assertSame($bug->getMessage(), $exceptions[0]->get('context.exception.message'));
        self::assertSame(
            \sprintf('Uncaught PHP Exception %s: "%s" at ApiErrorTest.php line %d', $bug::class, $bug->getMessage(), $bug->getLine()),
            $exceptions[0]->get('message'),
        );
        self::assertCount(1, self::closingLinesIn($logged), 'one closing line, also for a 500');
    }

    /**
     * @return iterable<string, array{\Throwable}>
     */
    public static function bugs(): iterable
    {
        // What a 500 body must not show: an ignav answer, a path.
        $message = 'ignav answered {"detail":"no such fare"} at /app/src/Fares.php';

        yield 'an exception' => [new \LogicException($message)];
        yield 'a PHP error' => [new \TypeError($message)];
    }

    #[DataProvider('symfonysOwnErrors')]
    public function test_symfonys_error_page_is_rendered_no_more_under_api(string $method, string $url): void
    {
        // Symfony renders its page in a sub-request; under /api none is made,
        // so the request writes exactly one closing line.
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request($method, $url);

        $logged = $lines->forRequest(self::requestIdOf($client));
        self::assertCount(1, self::closingLinesIn($logged));
        self::assertStringNotContainsString('<html', (string) $client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function symfonysOwnErrors(): iterable
    {
        yield 'an unknown api path' => ['GET', '/api/nope'];
        yield 'a wrong method' => ['POST', self::SEARCH];
    }

    public function test_an_error_outside_api_keeps_symfonys_page(): void
    {
        $client = static::createClient();

        $client->request('GET', '/nope');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * The body is exactly the app's error form, its requestId the header's.
     *
     * @return string the request id
     */
    private static function assertErrorBody(KernelBrowser $client, string $error): string
    {
        $id = self::requestIdOf($client);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        $body = JsonBody::of($client->getResponse()->getContent());
        self::assertSame($error, $body->get('error'));
        self::assertSame($id, $body->get('requestId'));
        self::assertSame(
            json_encode(['error' => $error, 'requestId' => $id]),
            $client->getResponse()->getContent(),
            'nothing else in the body: no exception, no path, no trace',
        );

        return $id;
    }

    /**
     * @param list<JsonBody> $lines
     *
     * @return list<JsonBody>
     */
    private static function closingLinesIn(array $lines): array
    {
        return array_values(array_filter($lines, static function (JsonBody $line): bool {
            $message = $line->get('message');

            return \is_string($message) && str_contains($message, ' ended: ');
        }));
    }

    private static function requestIdOf(KernelBrowser $client): string
    {
        $id = $client->getResponse()->headers->get(RequestId::HEADER);
        self::assertIsString($id);

        return $id;
    }
}
