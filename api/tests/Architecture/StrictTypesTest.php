<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Every file in src declares strict_types=1 (AGENTS.md, Constraints). The
 * layer rules themselves are PHPat's, in LayerRules (docs/architecture.md, Layers).
 */
final class StrictTypesTest extends TestCase
{
    private const SOURCE_DIRECTORY = __DIR__.'/../../src';

    public function test_every_source_file_declares_strict_types(): void
    {
        $offenders = [];

        foreach (self::sourceFiles() as $file) {
            if (!str_contains(self::read($file), 'declare(strict_types=1);')) {
                $offenders[] = $file;
            }
        }

        self::assertSame([], $offenders, 'missing declare(strict_types=1): '.implode(', ', $offenders));
    }

    public function test_the_source_directory_is_not_empty(): void
    {
        self::assertNotEmpty(self::sourceFiles(), 'otherwise the test above would always pass');
    }

    /**
     * @return list<string> paths relative to api/
     */
    private static function sourceFiles(): array
    {
        $root = realpath(self::SOURCE_DIRECTORY);
        self::assertIsString($root, 'the source directory does not exist');

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && 'php' === $file->getExtension()) {
                $files[] = 'src'.substr($file->getPathname(), \strlen($root));
            }
        }

        sort($files);

        return $files;
    }

    private static function read(string $file): string
    {
        $source = file_get_contents(\dirname(self::SOURCE_DIRECTORY).'/'.$file);
        self::assertIsString($source, sprintf('%s could not be read', $file));

        return $source;
    }
}
