<?php

declare(strict_types=1);

use CryptPays\Config\ClientConfig;
use CryptPays\CryptPaysClient;
use CryptPays\Request\CreatePaymentRequest;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

$autoload = $argv[1] ?? null;
if (! is_string($autoload) || ! is_file($autoload)) {
    throw new RuntimeException('Pass the isolated consumer vendor/autoload.php path.');
}

require $autoload;

$json = static fn (array $payload): Response => new Response(
    200,
    ['Content-Type' => 'application/json'],
    json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
);

$callbackUrl = 'https://merchant.example/callback?order=synthetic-consumer';
$addressOut = '0x1111111111111111111111111111111111111111';
$responses = [
    $json([
        'bep20_usdt' => [
            'name' => 'Synthetic Tether USD',
            'ticker' => 'bep20_usdt',
            'minimum' => '1.000000000000000001',
            'decimals' => 18,
            'type' => 'token',
            'asset_name' => 'Synthetic Tether USD',
            'symbol' => 'USDT',
            'network_key' => 'synthetic-bsc',
            'network_name' => 'Synthetic Network',
            'network_standard' => 'BEP-20',
            'network_family' => 'evm',
            'is_mainnet' => false,
            'confirmations_required' => 12,
        ],
    ]),
    $json([
        'address_in' => '0x2222222222222222222222222222222222222222',
        'address_out' => $addressOut,
        'callback_url' => $callbackUrl,
        'priority' => 'default',
        'minimum_transaction_coin' => '1.000000000000000001',
        'status' => 'success',
    ]),
];

$transport = new class ($responses) implements ClientInterface {
    /** @param list<ResponseInterface> $responses */
    public function __construct(private array $responses)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return array_shift($this->responses)
            ?? throw new RuntimeException('The isolated consumer made an unexpected HTTP request.');
    }
};

$factory = new HttpFactory();
$client = new CryptPaysClient(
    $transport,
    $factory,
    $factory,
    new ClientConfig('https://api.example.test/api'),
);

$currency = $client->listCurrencies()->get('bep20_usdt');
if ($currency === null || (string) $currency->minimum !== '1.000000000000000001') {
    throw new RuntimeException('The isolated consumer could not parse currency discovery.');
}

$payment = $client->createPayment(new CreatePaymentRequest(
    'bep20_usdt',
    $callbackUrl,
    $addressOut,
));

if ($payment->addressIn !== '0x2222222222222222222222222222222222222222') {
    throw new RuntimeException('The isolated consumer could not create a mocked payment.');
}

echo "isolated consumer smoke passed\n";
