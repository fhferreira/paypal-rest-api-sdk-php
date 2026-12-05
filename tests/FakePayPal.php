<?php

namespace PayPal\Test;

/**
 * A local `php -S` server with tests/fixtures/fake-paypal.php, so the SDK runs its real HTTP path
 * (cURL, OAuth, the REST call) without reaching PayPal.
 */
final class FakePayPal
{
    private $process;
    private $address;

    public static function start()
    {
        $server = new self();
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $server->address = stream_socket_get_name($probe, false);
        fclose($probe);

        $command = 'exec '.escapeshellarg(PHP_BINARY).' -S '.escapeshellarg($server->address).' '
            .escapeshellarg(__DIR__.'/fixtures/fake-paypal.php');
        $server->process = proc_open($command, array(1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);

        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', (int) substr(strrchr($server->address, ':'), 1));
            if ($socket) {
                fclose($socket);
                return $server;
            }
            usleep(50000);
        }
        $server->stop();
        throw new \RuntimeException('fake PayPal server did not start on '.$server->address);
    }

    public function url()
    {
        return 'http://'.$this->address;
    }

    public function stop()
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }
}
