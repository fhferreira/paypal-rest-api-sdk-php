<?php

namespace PayPal\Test;

use PHPUnit\Framework\TestCase;

/**
 * A payment created and read back through the SDK's real HTTP path (cURL, OAuth token, REST call)
 * against a local fake of the PayPal API.
 */
class PaymentFlowTest extends TestCase
{
    private static $server;
    private static $dir;
    private static $result;

    /**
     * The SDK keeps its loggers per class for the whole process, so the scenario runs once, with
     * one log and cache folder, and each test reads what it left.
     */
    public static function setUpBeforeClass(): void
    {
        self::$server = FakePayPal::start();
        self::$dir = sys_get_temp_dir().'/paypal-flow-'.getmypid();
        mkdir(self::$dir);
        self::$result = Scenario::run(self::$server->url(), self::$dir);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
        array_map('unlink', glob(self::$dir.'/*'));
        rmdir(self::$dir);
    }

    public function testCreateAndGetAPayment()
    {
        $result = self::$result;

        $this->assertSame(array(
            'id' => 'PAYID-FAKE1',
            'state' => 'created',
            'approval' => 'https://www.sandbox.paypal.com/cgi-bin/webscr?cmd=_express-checkout&token=EC-FAKE1',
            'token' => 'EC-FAKE1',
            'read_state' => 'approved',
            'read_payer' => 'PAYER1',
            'second_context_state' => 'approved',
            'copy_total' => '10',
            'copy_item_price' => '7.50',
            'sent_total' => '10',
        ), $result);
    }

    public function testTheTokenIsCachedEncryptedAndTheLogHasNoSecret()
    {
        $cache = json_decode(file_get_contents(self::$dir.'/auth.cache'), true);
        $this->assertArrayHasKey('client-id', $cache);
        $this->assertArrayHasKey('accessTokenEncrypted', $cache['client-id']);
        $this->assertSame(32400, $cache['client-id']['tokenExpiresIn']);
        $this->assertStringNotContainsString('A21-fake-token', file_get_contents(self::$dir.'/auth.cache'));

        $log = file_get_contents(self::$dir.'/PayPal.log');
        $this->assertStringContainsString('POST '.self::$server->url().'/v1/payments/payment', $log);
        $this->assertStringNotContainsString('client-secret', $log);
    }
}
