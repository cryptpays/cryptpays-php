# QR code investigation

The SDK does not currently install or wrap a QR library. A payment QR should encode the exact `Payment::$addressIn` string only. CryptPays does not currently define a network-specific payment URI or an amount-bearing URI contract, so the SDK must not invent either.

## Requirements

- Generate locally inside the merchant application.
- Never send a payment address to an external QR service.
- Encode the exact address without prefixes, amount parameters, labels, or metadata.
- Keep QR rendering optional so API-only and CLI users do not inherit image dependencies.
- Display the address as text beside the QR and test that scanning reproduces the exact address.

## Evaluated libraries

### `chillerlan/php-qrcode` 6.x

- PHP 8.2+, matching the SDK matrix.
- MIT and Apache-2.0 licensing.
- Requires `ext-mbstring` and `chillerlan/php-settings-container`.
- Supports SVG output without a mandatory GD or Imagick runtime; raster reading/rendering capabilities can add optional extensions.
- Actively maintained, with a documented 6.x line for PHP 8.2.

This is the selected option for the application-side SVG recipe below. Its API and PHP 8.2 execution were validated against version 6.0.1; merchants should still perform their own dependency review when adopting it.

### `bacon/bacon-qr-code` 3.x

- PHP 8.1+, BSD-2-Clause licensing.
- Requires `ext-iconv` and `dasprid/enum`.
- Lower-level renderer API with SVG/EPS support; raster output can require GD or Imagick depending on the backend.
- A reasonable choice when an application already uses it, but less concise for a CryptPays quick-start recipe.

### `endroid/qr-code`

- MIT licensed and provides a convenient higher-level API over BaconQrCode.
- The 5.x line supports PHP 8.1+, while the current 6.x development line requires PHP 8.4.
- Adding it directly to a PHP 8.2 SDK would either pin an older major line or narrow the supported runtime matrix.

It is not recommended as a CryptPays SDK dependency while PHP 8.2 support is required.

## Recommendation

Keep QR rendering outside `cryptpays/sdk-php`. A separate CryptPays QR package is unnecessary unless future verified gateway contracts add payment URI semantics or multiple rendering policies.

## Optional application-side recipe

Install the optional renderer in the merchant application, not in the CryptPays SDK:

```bash
composer require chillerlan/php-qrcode:^6.0
```

The 6.x package declares PHP 8.2 support. Its default renderer returns an SVG data URI, so this recipe does not require GD, Imagick, an external QR service, or a writable image directory:

```php
<?php

use chillerlan\QRCode\QRCode;

// These typed values come from the payment and live currency selected earlier.
$address = $payment->addressIn;
$network = $currency->networkName;

// The QR payload is exactly the address: no URI prefix, amount, label or metadata.
$qrDataUri = (new QRCode())->render($address);

if (! is_string($qrDataUri)
    || ! str_starts_with($qrDataUri, 'data:image/svg+xml;base64,')) {
    throw new RuntimeException('The local QR renderer returned an unexpected output type.');
}

$escape = static fn (string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8',
);

printf('<p>Network: <strong>%s</strong></p>', $escape($network));
printf('<img src="%s" alt="Payment address QR code">', $escape($qrDataUri));
printf('<p>Address: <code>%s</code></p>', $escape($address));
```

The merchant must independently validate and visibly display the selected blockchain network. An address-only QR code does not identify the network, prevent a customer from choosing the wrong chain, or replace displaying the address as text. Test the rendered QR with the application's supported scanners and confirm that scanning returns the exact address byte-for-byte before deployment.
