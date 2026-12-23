<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\SearchFlights\SearchFlightsHandler;
use App\Application\SearchFlights\SearchFlightsQuery;
use App\Domain\Flight\Direction;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\InvalidTravelDate;
use App\Domain\Flight\TravelDate;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\Route as TravelRoute;
use App\Domain\Traveller\UnknownTraveller;
use App\Infrastructure\Observability\RequestRecord;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final readonly class SearchController
{
    public function __construct(
        private SearchFlightsHandler $handler,
        private SearchResultPresenter $presenter,
        private RouteParser $parser,
        private RequestRecord $record,
    ) {
    }

    // The route's name is the closing line's useCase (docs/debugging.md).
    #[Route('/api/search', name: 'search', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $date = TravelDate::fromString($request->query->getString('date'));
        } catch (InvalidTravelDate $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        $direction = Direction::tryFrom($request->query->getString('direction'));

        if (null === $direction) {
            return new JsonResponse(['error' => 'Direction must be "ab" or "ba".'], 400);
        }

        try {
            $route = $this->route($request->query->getString('route'));
        } catch (InvalidRoute $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        // Next to flightSourceCalls: one call per airport pair is expected.
        $this->record->note('pairs', \count($route->pairs($direction)));

        try {
            $result = ($this->handler)(new SearchFlightsQuery(
                $date,
                $direction,
                $route,
                $request->query->getString('traveller'),
            ));
        } catch (UnknownTraveller $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (FlightSourceUnavailable $e) {
            // Our side is broken, not the request: 503, and the message names the cause.
            return new JsonResponse(['error' => $e->getMessage()], 503);
        }

        $this->record->note('options', \count($result->options));

        return new JsonResponse($this->presenter->present($result));
    }

    /**
     * The route the search is for: the frontend always sends one (ADR-0009).
     *
     * @throws InvalidRoute with the reason
     */
    private function route(string $raw): TravelRoute
    {
        if ('' === $raw) {
            throw new InvalidRoute('Provide a route.');
        }

        return $this->parser->parse($raw);
    }
}
