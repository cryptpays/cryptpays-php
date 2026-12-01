<?php

declare(strict_types=1);

namespace CryptPays\ValueObject;

use CryptPays\Exception\MalformedResponseException;
use OpenSSLAsymmetricKey;
use Stringable;

final readonly class CallbackPublicKey implements Stringable
{
    public function __construct(public string $pem)
    {
        if (preg_match(
            '/\A-----BEGIN (PUBLIC KEY|RSA PUBLIC KEY)-----\r?\n(?:[A-Za-z0-9+\/=]+\r?\n)+-----END \1-----\r?\n?\z/D',
            $pem,
        ) !== 1) {
            throw new MalformedResponseException('CryptPays returned an invalid callback public key.');
        }

        $key = openssl_pkey_get_public($pem);

        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new MalformedResponseException('CryptPays returned an invalid callback public key.');
        }

        $details = openssl_pkey_get_details($key);

        if (! is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new MalformedResponseException('The callback public key is not RSA.');
        }
    }

    public function __toString(): string
    {
        return $this->pem;
    }
}
