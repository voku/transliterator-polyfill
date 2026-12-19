<?php

declare(strict_types=1);

namespace Voku\Transliterator\Tests;

use PHPUnit\Framework\TestCase;

/**
 * bootstrap-global.php defines global names, so tests/tools/check-global-bootstrap.php checks it in a PHP process
 * of its own, with the same extensions as this one: without ext-intl (the CI's extension modes) the global API, with
 * ext-intl that it changes nothing.
 *
 * @internal
 */
final class GlobalBootstrapTest extends TestCase
{
    public function testGlobalBootstrap(): void
    {
        $command = \escapeshellarg(\PHP_BINARY) . ' ' . \escapeshellarg(__DIR__ . '/tools/check-global-bootstrap.php') . ' 2>&1';
        \exec($command, $output, $exitCode);

        $expected = \extension_loaded('intl')
            ? "OK: ext-intl's API is unchanged"
            : "OK: the global API is the polyfill's";
        static::assertSame([$expected], $output);
        static::assertSame(0, $exitCode);
    }
}
