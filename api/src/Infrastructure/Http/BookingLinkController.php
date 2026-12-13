<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Booking\BookingLinkUnavailable;
use App\Domain\Booking\BookingRef;
use App\Domain\Port\BookingLinkSource;
use App\Infrastructure\Observability\RequestRecord;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Only retrieves the link on a click on "Book": ignav charges one call per
 * request, not in advance for every option (docs/history/booking-link).
 */
#[AsController]
final readonly class BookingLinkController
{
    public function __construct(
        private BookingLinkSource $source,
        private RequestRecord $record,
    ) {
    }

    // The route's name is the closing line's useCase (docs/debugging.md).
    #[Route('/api/booking-link', name: 'booking-link', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        // all() instead of getString(): ?ref[]=… would throw an exception there.
        $ref = BookingRef::tryFrom($request->query->all()['ref'] ?? null);

        // Every request to ignav costs credits; a ref that is not a booking
        // reference doesn't get through.
        if (null === $ref) {
            return new JsonResponse(['error' => 'Invalid or missing ref.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $link = $this->source->linkFor($ref);
        } catch (BookingLinkUnavailable) {
            // The source failed, not the request: 502 so the tab shows a message.
            return new JsonResponse(['error' => 'The booking link could not be retrieved.'], Response::HTTP_BAD_GATEWAY);
        }

        $this->record->note('link', $link->isDirect() ? 'direct' : 'none');

        if (!$link->isDirect()) {
            return new JsonResponse(['status' => 'no_direct_link']);
        }

        return new JsonResponse([
            'status' => 'found',
            'url' => $link->url,
            'provider' => $link->provider,
        ]);
    }
}
