<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

enum AddressType
{
    case BASE;
    case POINTER;
    case ENTERPRISE;
    case REWARD;
}
