<?php

namespace PayPal\Test;

use PHPUnit\Framework\TestCase;

/**
 * No deprecation, notice or warning on any supported PHP, PHP 8.4 included.
 *
 * Runs tests/bin/strict-run.php in a new PHP process, so the error handler is in place before any
 * class of the SDK is compiled: PHPUnit's own handler only sees the class files that the test run
 * has not loaded yet, and `php -l` misses what only shows when the parent class is loaded.
 */
class NoDeprecationTest extends TestCase
{
    public function testTheSdkRunsWithoutAnyDeprecation()
    {
        $server = FakePayPal::start();
        try {
            $command = escapeshellarg(PHP_BINARY).' -d error_reporting=-1 -d display_errors=stderr '
                .escapeshellarg(__DIR__.'/bin/strict-run.php').' '.escapeshellarg($server->url());
            $process = proc_open($command, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
        } finally {
            $server->stop();
        }

        $this->assertSame('', $stderr, 'PHP '.PHP_VERSION.' printed: '.$stderr);
        $this->assertSame(0, $exit, $stdout);
        $this->assertMatchesRegularExpression('/^OK \d+$/', $stdout);
        $this->assertGreaterThanOrEqual(167, (int) substr($stdout, 3), 'classes loaded');
    }
}
