<?php

declare(strict_types=1);

namespace DreamFactory\Core\AIChat\Tests\Unit\Statistics;

use DreamFactory\Core\AIChat\Services\RequestStatistics;
use PHPUnit\Framework\TestCase;

/**
 * With a df-core that has no request statistics no headers are added.
 */
class InternalCallHeadersWithoutCoreTest extends TestCase
{
    protected function setUp(): void
    {
        if (class_exists('DreamFactory\Core\Statistics\InternalHop')) {
            $this->markTestSkipped('The installed df-core has request statistics.');
        }
    }

    public function testNoHeaders(): void
    {
        $this->assertSame([], RequestStatistics::internalCallHeaders('http://localhost/api/v2/db/_schema', 9));
    }
}
