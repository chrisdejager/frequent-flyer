<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * A JSON response body, decoded once and read by path ('options.0.origin').
 *
 * Tests read through this instead of indexing the decoded `mixed`: a path that
 * does not exist fails the test with the path in the message, so a typo can
 * never quietly compare against null.
 */
final readonly class JsonBody
{
    /**
     * @param array<mixed> $data
     */
    private function __construct(private array $data)
    {
    }

    /** Fails the test if $content is not a JSON object or array. */
    public static function of(string|false $content): self
    {
        if (false === $content) {
            Assert::fail('The response has no content.');
        }

        try {
            $data = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Assert::fail('The response is not JSON: '.$e->getMessage());
        }

        if (!\is_array($data)) {
            Assert::fail('The response is not a JSON object or array.');
        }

        return new self($data);
    }

    /** 'options.0.origin'; fails the test if the path does not exist. */
    public function get(string $path): mixed
    {
        $value = $this->data;
        foreach (explode('.', $path) as $key) {
            if (!\is_array($value) || !\array_key_exists($key, $value)) {
                Assert::fail(\sprintf('The JSON body has no "%s" (no "%s" there).', $path, $key));
            }
            $value = $value[$key];
        }

        return $value;
    }

    /** Fails the test if the value at $path is not a list. */
    public function count(string $path): int
    {
        $value = $this->get($path);
        if (!\is_array($value) || !array_is_list($value)) {
            Assert::fail(\sprintf('The JSON body has no list at "%s".', $path));
        }

        return \count($value);
    }
}
