<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\SearchFlights\SearchFlightsHandler;
use App\Application\SearchFlights\SearchFlightsQuery;
use App\Domain\Flight\Direction;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\InvalidTravelDate;
use App\Domain\Flight\TravelDate;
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
            return new JsonResponse(['error' => 'Direction must be "nl-fi" or "fi-nl".'], 400);
        }

        try {
            $result = ($this->handler)(new SearchFlightsQuery(
                $date,
                $direction,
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
}
