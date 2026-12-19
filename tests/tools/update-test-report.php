<?php

declare(strict_types=1);

/*
 * Rewrites the table between <!-- test-report:start --> and <!-- test-report:end --> in README.md from the fixtures
 * and baselines (see tests/TestReport.php). TestReportTest fails until the README is up to date.
 *
 *   php tests/tools/update-test-report.php
 */

require __DIR__ . '/../../vendor/autoload.php';

use Voku\Transliterator\Tests\TestReport;

$readme = TestReport::readme();
if ($readme === (string) \file_get_contents(TestReport::README)) {
    echo "README.md is up to date\n";
    exit(0);
}

\file_put_contents(TestReport::README, $readme);
echo "README.md updated\n";
