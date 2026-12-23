<?php

declare(strict_types=1);

namespace App\Domain\Flight;

/** One origin–destination combination of a route, e.g. AMS→HEL: one flight source call per search. */
final readonly class AirportPair
{
    public function __construct(
        public Airport $from,
        public Airport $to,
    ) {
    }

    /** "AMS→HEL", as reasons and the log write it. */
    public function name(): string
    {
        return $this->from->value.'→'.$this->to->value;
    }

    public function reversed(): self
    {
        return new self($this->to, $this->from);
    }

    /** The same two airports, either way round: AMS→HEL and HEL→AMS. */
    public function sameAirports(self $other): bool
    {
        return ($this->from === $other->from && $this->to === $other->to)
            || ($this->from === $other->to && $this->to === $other->from);
    }

    /** The itinerary flies from this pair's origin to its destination, this way round. */
    public function isServedBy(Itinerary $itinerary): bool
    {
        return $itinerary->origin() === $this->from && $itinerary->destination() === $this->to;
    }
}
