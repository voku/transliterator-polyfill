<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

/**
 * The README's table of test suites (see TestReport) has to show the counts of the fixtures and baselines as they
 * are; run tests/tools/update-test-report.php when this fails.
 *
 * @internal
 */
final class TestReportTest extends \PHPUnit\Framework\TestCase
{
    public function testTheReadmeShowsTheCurrentCounts(): void
    {
        // a checkout with Windows line endings is up to date as well
        $readme = \str_replace("\r\n", "\n", (string) \file_get_contents(TestReport::README));

        static::assertSame(\str_replace("\r\n", "\n", TestReport::readme()), $readme, 'run php tests/tools/update-test-report.php');
    }
}
