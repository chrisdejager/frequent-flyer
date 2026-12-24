<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Contracts\Service\ResetInterface;

/**
 * What the app knows about the request it is handling: its id, when it
 * started, how many calls it made to the flight source (ignav credits), and
 * the notes the controllers and adapters add for its closing line. One per
 * request; the container resets it between requests (kernel.reset).
 */
final class RequestRecord implements ResetInterface
{
    private ?RequestId $id = null;
    private float $startedAt = 0.0;
    private int $flightSourceCalls = 0;
    /** @var array<string, int|string> */
    private array $notes = [];

    /** $startedAt in seconds, as microtime(true) gives it. */
    public function start(RequestId $id, float $startedAt): void
    {
        $this->reset();
        $this->id = $id;
        $this->startedAt = $startedAt;
    }

    /** Null outside a request (a console command, or before the first listener). */
    public function id(): ?RequestId
    {
        return $this->id;
    }

    public function countFlightSourceCall(): void
    {
        ++$this->flightSourceCalls;
    }

    /** A fact for the closing line; a later note of the same name replaces it. */
    public function note(string $key, int|string $value): void
    {
        $this->notes[$key] = $value;
    }

    /**
     * The closing line's context: useCase, status, durationMs,
     * flightSourceCalls and input first, then the notes, which cannot replace
     * any of these.
     *
     * @param array<string, string|LongText> $input
     *
     * @return array<string, int|string|array<string, string|LongText>>
     */
    public function closingContext(string $useCase, int $status, array $input, float $endedAt): array
    {
        return [
            'useCase' => $useCase,
            'status' => $status,
            'durationMs' => (int) round(($endedAt - $this->startedAt) * 1000),
            'flightSourceCalls' => $this->flightSourceCalls,
            'input' => $input,
        ] + $this->notes;
    }

    /** The start time stays: only a new start() makes a closing line again. */
    public function reset(): void
    {
        $this->id = null;
        $this->flightSourceCalls = 0;
        $this->notes = [];
    }
}
