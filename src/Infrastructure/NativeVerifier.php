<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\AddressType;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\KeyHash;
use lloc\CardanoSignatureVerifier\Cose\CoseException;
use lloc\CardanoSignatureVerifier\Cose\CoseKey;
use lloc\CardanoSignatureVerifier\Cose\CoseSign1;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

/**
 * Verifies a CIP-30 DataSignature (CIP-8 COSE_Sign1 and COSE_Key) in pure PHP.
 *
 * Needs no binary, no remote service and no chain access. See
 * docs/specs/native-verifier.md for the steps.
 */
final readonly class NativeVerifier implements SignatureVerifierInterface
{
    public const WARNING_PAYLOAD_NOT_CHECKED = 'payload_not_checked';
    public const WARNING_STAKE_KEY_NOT_SIGNED = 'stake_key_not_signed';

    private const MAX_SIGNATURE_HEX = 8192;
    private const MAX_KEY_HEX = 512;

    /**
     * @param int|null $network Address::NETWORK_MAINNET or NETWORK_TESTNET to
     *                          require, null to accept both.
     */
    public function __construct(private ?int $network = null)
    {
    }

    public function verify(VerifySignatureCommand $command): VerificationResult
    {
        try {
            return $this->check($command);
        } catch (CoseException $exception) {
            return VerificationResult::invalid($exception->errorCode);
        }
    }

    private function check(VerifySignatureCommand $command): VerificationResult
    {
        $key = CoseKey::fromBytes(self::hexToBytes($command->publicKey, self::MAX_KEY_HEX));
        $sign1 = CoseSign1::fromBytes(self::hexToBytes($command->signature, self::MAX_SIGNATURE_HEX));

        if ($key->kid !== null && $sign1->kid !== null && $key->kid !== $sign1->kid) {
            throw new CoseException(VerificationErrorCode::UNSUPPORTED_KEY);
        }

        if (!sodium_crypto_sign_verify_detached($sign1->signature, $sign1->signedData(), $key->publicKey)) {
            throw new CoseException(VerificationErrorCode::INVALID_SIGNATURE);
        }

        $address = self::signer($sign1->address, $key->publicKey);
        $this->assertExpectations($command, $address, $sign1->payload);

        return $this->result($command, $address, $sign1->payload, $key->publicKey);
    }

    /**
     * Decodes the header address and checks that the public key belongs to it.
     * Without this check anyone could sign with their own key and put another
     * person's address in the header.
     */
    private static function signer(string $addressBytes, string $publicKey): Address
    {
        try {
            $address = Address::fromBytes($addressBytes);
        } catch (InvalidAddress) {
            throw new CoseException(VerificationErrorCode::ADDRESS_INVALID);
        }

        $credential = $address->signingCredential();

        if (!$credential->isKey()) {
            throw new CoseException(VerificationErrorCode::SCRIPT_ADDRESS);
        }

        if (!hash_equals($credential->hash, KeyHash::fromPublicKey($publicKey))) {
            throw new CoseException(VerificationErrorCode::ADDRESS_KEY_MISMATCH);
        }

        return $address;
    }

    private function assertExpectations(
        VerifySignatureCommand $command,
        Address $address,
        string $payload
    ): void {

        if ($command->address !== null && $command->address !== '') {
            try {
                $expected = Address::fromBech32($command->address);
            } catch (InvalidAddress) {
                throw new CoseException(VerificationErrorCode::ADDRESS_MISMATCH);
            }

            if ($expected->bytes !== $address->bytes) {
                throw new CoseException(VerificationErrorCode::ADDRESS_MISMATCH);
            }
        }

        if ($this->network !== null && $this->network !== $address->network) {
            throw new CoseException(VerificationErrorCode::NETWORK_MISMATCH);
        }

        if ($command->message !== null && !hash_equals($command->message, $payload)) {
            throw new CoseException(VerificationErrorCode::MESSAGE_MISMATCH);
        }
    }

    private function result(
        VerifySignatureCommand $command,
        Address $address,
        string $payload,
        string $publicKey
    ): VerificationResult {

        $stakeKeySigned = $address->type === AddressType::REWARD;
        $reward = $address->rewardAddress();
        $warnings = [];

        if ($command->message === null) {
            $warnings[] = self::WARNING_PAYLOAD_NOT_CHECKED;
        }

        if (!$stakeKeySigned && $reward !== null) {
            $warnings[] = self::WARNING_STAKE_KEY_NOT_SIGNED;
        }

        return VerificationResult::valid(
            message: $payload,
            address: $address->toBech32(),
            publicKey: bin2hex($publicKey),
            stakeKey: $reward?->toBech32(),
            algorithm: 'Ed25519',
            warnings: $warnings,
            stakeKeySigned: $stakeKeySigned
        );
    }

    private static function hexToBytes(string $hex, int $maxLength): string
    {
        if (
            $hex === ''
            || strlen($hex) > $maxLength
            || strlen($hex) % 2 !== 0
            || !ctype_xdigit($hex)
        ) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        return (string) hex2bin($hex);
    }
}
