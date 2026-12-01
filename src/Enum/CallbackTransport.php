<?php

declare(strict_types=1);

namespace CryptPays\Enum;

enum CallbackTransport: string
{
    case Get = 'get';
    case FormPost = 'form_post';
    case JsonPost = 'json_post';
}
