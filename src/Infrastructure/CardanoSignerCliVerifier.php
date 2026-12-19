<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use Closure;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

final readonly class CardanoSignerCliVerifier implements SignatureVerifierInterface
{
    /**
     * @param Closure(string): (string|null) $executor
     */
    public function __construct(
        private Closure $executor,
        private string $binary = '/usr/local/bin/cardano-signer',
    ) {
    }

    public function verify(VerifySignatureCommand $command): VerificationResult
    {
        $parts = [
            escapeshellarg($this->binary),
            'verify',
            '--cip8',
            '--cose-sign1', escapeshellarg($command->signature),
            '--cose-key', escapeshellarg($command->publicKey),
        ];

        if ($command->address) {
            $parts[] = '--address';
            $parts[] = escapeshellarg($command->address);
        }

        // Extended output carries payloadDataHex, which the payload check needs.
        $parts[] = '--json-extended';

        $cmd = implode(' ', $parts) . ' 2>&1';
        $output = ($this->executor)($cmd);

        if (!is_string($output) || trim($output) === '') {
            return VerificationResult::invalid(VerificationErrorCode::CLI_NO_OUTPUT);
        }

        $data = json_decode($output, true);

        if (!is_array($data)) {
            return VerificationResult::invalid(VerificationErrorCode::CLI_INVALID_JSON);
        }

        if (!(bool) ($data['result'] ?? false)) {
            return VerificationResult::invalid(VerificationErrorCode::INVALID_SIGNATURE);
        }

        $warnings = [];

        if ($command->message === null || $command->message === '') {
            // Nothing to compare: the signature is valid, but over any payload.
            $warnings[] = 'payload_not_checked';
        } elseif (!$this->payloadMatches($data, $command->message)) {
            return VerificationResult::invalid(VerificationErrorCode::MESSAGE_MISMATCH);
        }

        return VerificationResult::valid(
            message: $command->message === '' ? null : $command->message,
            address: $command->address,
            publicKey: $command->publicKey,
            algorithm: 'Ed25519',
            warnings: $warnings
        );
    }

    /**
     * Compares the signed payload reported by cardano-signer with the expected message.
     *
     * A hashed payload reports the hash, so it never matches the plain message.
     *
     * @param array<mixed> $data
     */
    private function payloadMatches(array $data, string $message): bool
    {
        $payloadHex = $data['payloadDataHex'] ?? null;

        if (!is_string($payloadHex)) {
            return false;
        }

        return hash_equals(bin2hex($message), strtolower($payloadHex));
    }
}
