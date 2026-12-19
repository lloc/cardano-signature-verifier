<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

enum CredentialType
{
    case KEY;
    case SCRIPT;
}
