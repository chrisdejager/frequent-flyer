<?php

declare(strict_types=1);

namespace App\Domain\Route;

/** A time of day on the clock of one place, "HH:MM": as minutes since midnight. */
final readonly class LocalTime
{
    private function __construct(public int $minutesOfDay)
    {
    }

    /** @throws InvalidRoute unless "00:00" to "23:59", two digits each */
    public static function fromString(string $hhmm): self
    {
        if (1 !== preg_match('/^(?<hours>[01]\d|2[0-3]):(?<minutes>[0-5]\d)$/D', $hhmm, $parts)) {
            throw new InvalidRoute(\sprintf('"%s" is not a time: write HH:MM, from 00:00 to 23:59.', $hhmm));
        }

        return new self(\intval($parts['hours']) * 60 + \intval($parts['minutes']));
    }

    public function value(): string
    {
        return \sprintf('%02d:%02d', intdiv($this->minutesOfDay, 60), $this->minutesOfDay % 60);
    }
}
