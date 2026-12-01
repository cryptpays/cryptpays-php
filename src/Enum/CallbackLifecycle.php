<?php

declare(strict_types=1);

namespace CryptPays\Enum;

enum CallbackLifecycle: string
{
    case Pending = 'pending';
    case Confirmed = 'sent';
}
