<?php

declare(strict_types=1);

use CryptPays\CryptPaysClient;
use CryptPays\Enum\CallbackTransport;
use CryptPays\Request\CreatePaymentRequest;

require dirname(__DIR__).'/vendor/autoload.php';

$client = CryptPaysClient::create();
$ticker = 'bep20_usdt';
$currency = $client->listCurrencies()->get($ticker);

if ($currency === null) {
    throw new RuntimeException('The selected currency is not currently available.');
}

$payment = $client->createPayment(new CreatePaymentRequest(
    ticker: $currency->ticker,
    callbackUrl: 'https://merchant.example/cryptpays/callback?order_id=opaque-random-reference',
    addressOut: '0x1111111111111111111111111111111111111111',
    callbackTransport: CallbackTransport::JsonPost,
));

printf(
    "Display this %s payment address to the customer: %s\n",
    $currency->name,
    $payment->addressIn,
);
