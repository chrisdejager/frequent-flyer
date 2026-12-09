<?php

declare(strict_types=1);

namespace App\Domain\Flight;

use App\Domain\Booking\BookingRef;

/**
 * One way to fly from origin to destination: one or two segments, as the
 * source offers it. It holds the facts; which airline you see and which
 * shape it has are derived, and the rules decide whether you see it at all.
 */
final readonly class Itinerary
{
    /**
     * @param list<Segment> $segments one or two
     */
    public function __construct(
        public array $segments,
        public Money $basePrice,
        /** Reference from the source to retrieve a booking link later; null = no Book button. */
        public ?BookingRef $bookingRef = null,
        /** When the source fetched this price; null = unknown. Not the airline's quote time. */
        public ?\DateTimeImmutable $observedAt = null,
        /** Separate tickets per segment: bags are not checked through. */
        public bool $selfTransfer = false,
    ) {
        if ([] === $segments) {
            throw new \InvalidArgumentException('An itinerary must have at least one segment.');
        }

        if (count($segments) > 2) {
            throw new \InvalidArgumentException('More than one connection is not supported.');
        }
    }

    /**
     * The airline you see: SAS only when it sells every segment (its own
     * booking link needs SAS flight numbers); otherwise KLM before Finnair.
     */
    public function airline(): Carrier
    {
        $airlines = array_map(static fn (Segment $segment): Carrier => $segment->airline, $this->segments);

        foreach ([Carrier::Klm, Carrier::Finnair] as $airline) {
            if (in_array($airline, $airlines, true)) {
                return $airline;
            }
        }

        return Carrier::Sas;
    }

    /**
     * Helsinki when Helsinki is the origin or the destination of this ticket;
     * a ticket that only connects in Helsinki is a through ticket.
     */
    public function pattern(): RoutePattern
    {
        return Airport::Hel === $this->origin() || Airport::Hel === $this->destination()
            ? RoutePattern::Helsinki
            : RoutePattern::ThroughTicket;
    }

    public function origin(): Airport
    {
        return $this->segments[0]->from;
    }

    public function destination(): Airport
    {
        return $this->segments[count($this->segments) - 1]->to;
    }

    public function departAt(): \DateTimeImmutable
    {
        return $this->segments[0]->departAt;
    }

    public function arriveAt(): \DateTimeImmutable
    {
        return $this->segments[count($this->segments) - 1]->arriveAt;
    }

    public function stopCount(): int
    {
        return count($this->segments) - 1;
    }

    public function connectionMinutes(): ?int
    {
        if (1 !== $this->stopCount()) {
            return null;
        }

        return intdiv(
            $this->segments[1]->departAt->getTimestamp() - $this->segments[0]->arriveAt->getTimestamp(),
            60,
        );
    }

    public function connectsVia(): ?Airport
    {
        return 1 === $this->stopCount() ? $this->segments[0]->to : null;
    }
}
