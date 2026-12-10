<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The log lines written since this was made, read from the file the test
 * env's logger writes to (`app.log_output`: var/log/test.log). Real lines
 * through the real formatter, so a test sees what production writes to
 * stderr. Make it before the request whose lines you want.
 */
final readonly class LogLines
{
    private function __construct(
        private string $file,
        private int $offset,
    ) {
    }

    public static function from(ContainerInterface $container): self
    {
        $file = $container->getParameter('app.log_output');
        if (!\is_string($file)) {
            Assert::fail('The parameter app.log_output is not a file name.');
        }

        clearstatcache(true, $file);

        return new self($file, is_file($file) ? (int) filesize($file) : 0);
    }

    /**
     * The lines of the request with this id, each one JSON object; fails the
     * test if one of them is not.
     *
     * @return list<JsonBody>
     */
    public function forRequest(string $id): array
    {
        $lines = array_filter(
            explode("\n", $this->text()),
            static fn (string $line): bool => str_contains($line, '"requestId":'.json_encode($id)),
        );

        return array_values(array_map(JsonBody::of(...), $lines));
    }

    /** Everything written since this was made, as it is in the file. */
    public function text(): string
    {
        $text = file_get_contents($this->file, false, null, $this->offset);
        if (false === $text) {
            Assert::fail(\sprintf('No log at %s.', $this->file));
        }

        return $text;
    }
}
