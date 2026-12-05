<?php

// Router for `php -S`: answers the few PayPal REST calls the tests make, with no network.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json');

if ($path === '/v1/oauth2/token' && $method === 'POST') {
    echo json_encode(array(
        'scope' => 'https://uri.paypal.com/services/payments/payment',
        'access_token' => 'A21-fake-token',
        'token_type' => 'Bearer',
        'app_id' => 'APP-FAKE',
        'expires_in' => 32400,
        'nonce' => 'fake-nonce',
    ));
    return;
}

if ($path === '/v1/payments/payment' && $method === 'POST') {
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer A21-fake-token') {
        http_response_code(401);
        echo json_encode(array('error' => 'invalid_token'));
        return;
    }
    $payment = json_decode(file_get_contents('php://input'), true);
    $payment['id'] = 'PAYID-FAKE1';
    $payment['state'] = 'created';
    $payment['create_time'] = '2026-12-05T10:00:00Z';
    $payment['links'] = array(
        array('href' => 'https://api.sandbox.paypal.com/v1/payments/payment/PAYID-FAKE1', 'rel' => 'self', 'method' => 'GET'),
        array('href' => 'https://www.sandbox.paypal.com/cgi-bin/webscr?cmd=_express-checkout&token=EC-FAKE1', 'rel' => 'approval_url', 'method' => 'REDIRECT'),
    );
    http_response_code(201);
    echo json_encode($payment);
    return;
}

if (preg_match('#^/v1/payments/payment/(PAYID-[A-Z0-9]+)$#', $path, $m) && $method === 'GET') {
    echo json_encode(array(
        'id' => $m[1],
        'intent' => 'sale',
        'state' => 'approved',
        'payer' => array('payment_method' => 'paypal', 'payer_info' => array('payer_id' => 'PAYER1')),
        'transactions' => array(array('amount' => array('total' => '10.00', 'currency' => 'USD'))),
    ));
    return;
}

http_response_code(404);
echo json_encode(array('name' => 'RESOURCE_NOT_FOUND', 'message' => "no fake for $method $path"));
