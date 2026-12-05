<?php

namespace PayPal\Test;

use PayPal\Api\Links;
use PayPal\Api\Payment;
use PayPal\Cache\AuthorizationCache;
use PayPal\Common\ReflectionUtil;
use PayPal\Converter\FormatConverter;
use PayPal\Core\PayPalHttpConfig;
use PayPal\Log\PayPalLogger;
use PayPal\Validation\NumericValidator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The helpers changed for PHP 8.4 keep their results, null included.
 */
class HelpersTest extends TestCase
{
    public function testFormatToNumber()
    {
        $this->assertSame('12.50', FormatConverter::formatToNumber('12.5'));
        $this->assertSame('3', FormatConverter::formatToNumber(3, 0));
        $this->assertNull(FormatConverter::formatToNumber(null));
        $this->assertNull(FormatConverter::formatToNumber(''));
        $this->assertNull(FormatConverter::formatToNumber('  '));
    }

    public function testFormatToPrice()
    {
        $this->assertSame('10', FormatConverter::formatToPrice(10, 'USD'));
        $this->assertSame('10.00', FormatConverter::formatToPrice('10.0', 'USD'));
        $this->assertSame('1235', FormatConverter::formatToPrice('1235.00', 'JPY'));
        $this->assertNull(FormatConverter::formatToPrice(null));
        $this->assertNull(FormatConverter::formatToPrice(null, 'HUF'));
    }

    public function testFormatToPriceRefusesDecimalsInZeroDecimalCurrencies()
    {
        $this->expectException(\InvalidArgumentException::class);
        FormatConverter::formatToPrice('10.5', 'JPY');
    }

    public function testNumericValidator()
    {
        $this->assertTrue(NumericValidator::validate('12.50', 'Total'));
        $this->assertTrue(NumericValidator::validate(12, 'Total'));
        $this->assertTrue(NumericValidator::validate(null, 'Total'));
        $this->assertTrue(NumericValidator::validate('', 'Total'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Total is not a valid numeric value');
        NumericValidator::validate('abc', 'Total');
    }

    public function testReflectionUtilGetterNames()
    {
        $this->assertSame('getId', ReflectionUtil::getter(Payment::class, 'id'));
        $this->assertSame('getRedirectUrls', ReflectionUtil::getter(Payment::class, 'redirect_urls'));
        $this->assertSame('getNoSuchField', ReflectionUtil::getter(Payment::class, 'no_such-field'));
    }

    public function testPaymentTokenFromTheApprovalLink()
    {
        $payment = new Payment();
        $this->assertNull($payment->getApprovalLink());
        $this->assertNull($payment->getToken());

        $payment->addLink((new Links())->setRel('approval_url')->setHref('https://www.paypal.com/checkoutnow'));
        $this->assertNull($payment->getToken());

        $payment->setLinks(array((new Links())->setRel('approval_url')->setHref('https://www.paypal.com/x?token=EC-1&a=b')));
        $this->assertSame('EC-1', $payment->getToken());
    }

    public function testAuthorizationCachePushAndPull()
    {
        $file = tempnam(sys_get_temp_dir(), 'paypal-cache');
        $config = array('cache.enabled' => true, 'cache.FileName' => $file);
        try {
            AuthorizationCache::push($config, 'client-a', 'encrypted-a', 100, 3600);

            $this->assertSame(
                array('clientId' => 'client-a', 'accessTokenEncrypted' => 'encrypted-a', 'tokenCreateTime' => 100, 'tokenExpiresIn' => 3600),
                AuthorizationCache::pull($config, 'client-a')
            );
            $this->assertNull(AuthorizationCache::pull($config, 'client-c'));
            $this->assertSame(array('client-a'), array_keys(AuthorizationCache::pull($config)));
            $this->assertNull(AuthorizationCache::pull(array('cache.enabled' => false, 'cache.FileName' => $file), 'client-a'));
        } finally {
            unlink($file);
        }
    }

    public function testAuthorizationCacheSettings()
    {
        $this->assertTrue(AuthorizationCache::isEnabled(array('cache.enabled' => true)));
        $this->assertTrue(AuthorizationCache::isEnabled(array('cache.enabled' => 'true')));
        $this->assertFalse(AuthorizationCache::isEnabled(array('cache.enabled' => null)));
        $this->assertFalse(AuthorizationCache::isEnabled(array('cache.enabled' => false)));
        $this->assertSame('/tmp/x.cache', AuthorizationCache::cachePath(array('cache.FileName' => ' /tmp/x.cache ')));
        $this->assertStringEndsWith('auth.cache', AuthorizationCache::cachePath(array('cache.FileName' => null)));
    }

    public function testHttpConstantsFromConfigs()
    {
        $http = new PayPalHttpConfig('https://example.test');
        $this->assertSame(
            array(CURLOPT_CONNECTTIMEOUT => 7),
            $http->getHttpConstantsFromConfigs(array('http.CURLOPT_CONNECTTIMEOUT' => 7, 'mode' => 'sandbox'), 'http.')
        );
        $this->assertSame(array(), $http->getHttpConstantsFromConfigs(null, 'http.'));
        $this->assertSame(array(), $http->getHttpConstantsFromConfigs(array('http.CURLOPT_TIMEOUT' => 1), null));
    }

    public function testLoggerIsAPsrLoggerAndWritesItsLevel()
    {
        $file = tempnam(sys_get_temp_dir(), 'paypal-log');
        \PayPal\Core\PayPalConfigManager::getInstance()->addConfigs(
            array('log.LogEnabled' => true, 'log.FileName' => $file, 'log.LogLevel' => 'INFO')
        );
        try {
            $logger = new PayPalLogger('HelpersTest');
            $this->assertInstanceOf(LoggerInterface::class, $logger);

            $this->assertNull($logger->info('shown'));
            $logger->debug('hidden');
            $logger->error('also shown');

            $log = file_get_contents($file);
            $this->assertStringContainsString('HelpersTest : INFO: shown', $log);
            $this->assertStringContainsString('HelpersTest : ERROR: also shown', $log);
            $this->assertStringNotContainsString('hidden', $log);
        } finally {
            \PayPal\Core\PayPalConfigManager::getInstance()->addConfigs(array('log.LogEnabled' => false));
            unlink($file);
        }
    }
}
