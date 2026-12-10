<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Contracts\Service\ResetInterface;

/**
 * What the app knows about the request it is handling: its id. One per
 * request; the container resets it between requests (kernel.reset).
 */
final class RequestRecord implements ResetInterface
{
    private ?RequestId $id = null;

    public function start(RequestId $id): void
    {
        $this->id = $id;
    }

    /** Null outside a request (a console command, or before the first listener). */
    public function id(): ?RequestId
    {
        return $this->id;
    }

    public function reset(): void
    {
        $this->id = null;
    }
}
