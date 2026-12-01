<?php

declare(strict_types=1);

namespace CryptPays\Enum;

enum PaymentPriority: string
{
    case Slow = 'slow';
    case Default = 'default';
    case Fast = 'fast';
}
