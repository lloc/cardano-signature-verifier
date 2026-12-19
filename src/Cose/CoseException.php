<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cose;

use lloc\CardanoSignatureVerifier\VerificationErrorCode;

/**
 * A COSE structure that cannot be verified, with the error code to report.
 */
final class CoseException extends \InvalidArgumentException
{
    public function __construct(public readonly VerificationErrorCode $errorCode)
    {
        parent::__construct(sprintf('COSE verification failed: %s', $errorCode->value));
    }
}
