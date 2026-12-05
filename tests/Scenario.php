<?php

namespace PayPal\Test;

use PayPal\Api\Amount;
use PayPal\Api\Details;
use PayPal\Api\Item;
use PayPal\Api\ItemList;
use PayPal\Api\Payer;
use PayPal\Api\Payment;
use PayPal\Api\RedirectUrls;
use PayPal\Api\Transaction;
use PayPal\Auth\OAuthTokenCredential;
use PayPal\Rest\ApiContext;

/**
 * The calls an app makes: an ApiContext with logging and the token cache on, a Payment with a
 * transaction created and read back over HTTP, and the JSON round trip.
 */
final class Scenario
{
    public static function run($endpoint, $dir)
    {
        $config = array(
            'mode' => 'sandbox',
            'service.EndPoint' => $endpoint,
            'log.LogEnabled' => true,
            'log.FileName' => $dir.'/PayPal.log',
            'log.LogLevel' => 'DEBUG',
            'cache.enabled' => true,
            'cache.FileName' => $dir.'/auth.cache',
            'http.ConnectionTimeOut' => 5,
        );
        $context = new ApiContext(new OAuthTokenCredential('client-id', 'client-secret'));
        $context->setConfig($config);
        // A second context, as a new request would build: its token comes from the cache file.
        $second = new ApiContext(new OAuthTokenCredential('client-id', 'client-secret'));
        $second->setConfig($config);

        $item = (new Item())->setName('Camiseta')->setCurrency('USD')->setQuantity(1)->setSku('SKU1')->setPrice(7.5);
        $amount = (new Amount())->setCurrency('USD')->setTotal(10)
            ->setDetails((new Details())->setShipping(2.5)->setSubtotal('7.50'));
        $transaction = (new Transaction())->setAmount($amount)->setItemList((new ItemList())->setItems(array($item)))
            ->setDescription('Pedido #1')->setInvoiceNumber('INV-1');
        $payment = (new Payment())->setIntent('sale')
            ->setPayer((new Payer())->setPaymentMethod('paypal'))
            ->setRedirectUrls((new RedirectUrls())->setReturnUrl('https://shop.test/ok')->setCancelUrl('https://shop.test/cancel'))
            ->setTransactions(array($transaction));

        $payment->create($context);
        $read = Payment::get($payment->getId(), $context);
        $again = Payment::get($payment->getId(), $second);
        $copy = new Payment($payment->toJSON());

        return array(
            'id' => $payment->getId(),
            'state' => $payment->getState(),
            'approval' => $payment->getApprovalLink(),
            'token' => $payment->getToken(),
            'read_state' => $read->getState(),
            'read_payer' => $read->getPayer()->getPayerInfo()->getPayerId(),
            'second_context_state' => $again->getState(),
            'copy_total' => $copy->getTransactions()[0]->getAmount()->getTotal(),
            'copy_item_price' => $copy->getTransactions()[0]->getItemList()->getItems()[0]->getPrice(),
            'sent_total' => $payment->getTransactions()[0]->getAmount()->getTotal(),
        );
    }
}
