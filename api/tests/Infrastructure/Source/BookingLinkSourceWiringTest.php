<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Source;

use App\Domain\Booking\BookingRef;
use App\Domain\Port\BookingLinkSource;
use App\Infrastructure\Source\IgnavBookingLinkSource;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Measure through the real container, not bypassing the configuration — see
 * FlightSourceWiringTest.
 */
final class BookingLinkSourceWiringTest extends KernelTestCase
{
    /** A fixed ref: the test cache (cache.app) forgets with its kernel, so no earlier run can hit. */
    private const REF = '0ea5aa41342f00000056346ef96d746d';

    public function test_the_container_wires_ignav_as_booking_link_source(): void
    {
        self::bootKernel();

        $source = self::getContainer()->get(BookingLinkSource::class);

        self::assertInstanceOf(IgnavBookingLinkSource::class, $source);
    }

    public function test_the_wired_source_caches_so_a_second_click_costs_no_call(): void
    {
        $calls = 0;
        $source = self::bootedSourceCounting($calls);

        $source->linkFor(self::ref());
        $second = $source->linkFor(self::ref());

        self::assertSame(1, $calls, 'The second request must come from cache.');
        self::assertSame('Finnair', $second->provider);
    }

    public function test_the_test_cache_does_not_outlive_the_kernel(): void
    {
        // A filesystem cache would survive the reboot (and every earlier run):
        // the second kernel would then answer from it without asking ignav.
        $calls = 0;
        self::bootedSourceCounting($calls)->linkFor(self::ref());

        self::ensureKernelShutdown();
        self::bootedSourceCounting($calls)->linkFor(self::ref());

        self::assertSame(2, $calls, 'A new kernel must ask ignav again.');
    }

    /**
     * The wired source of a freshly booted kernel, with ignav as a mock that
     * counts its calls and answers with the measured booking links.
     */
    private static function bootedSourceCounting(int &$calls): BookingLinkSource
    {
        self::bootKernel();

        $body = (string) file_get_contents(__DIR__.'/fixtures/ignav-booking-links.json');
        self::getContainer()->set('http_client', new MockHttpClient(function () use (&$calls, $body): MockResponse {
            ++$calls;

            return new MockResponse($body);
        }));

        $source = self::getContainer()->get(BookingLinkSource::class);
        self::assertInstanceOf(BookingLinkSource::class, $source);

        return $source;
    }

    private static function ref(): BookingRef
    {
        return BookingRef::tryFrom(self::REF) ?? self::fail('not a booking ref');
    }
}
