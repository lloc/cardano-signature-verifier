<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\Credential;
use lloc\CardanoSignatureVerifier\Address\KeyHash;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\Tests\CoseBuilder;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use PHPUnit\Framework\Attributes\DataProvider;

class NativeVerifierTest extends AbstractTestCase
{
    private const PAYLOAD = '{"action":"login","nonce":"test"}';

    /**
     * Real CIP-30 signatures from the Cardano Foundation's test suite.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function cardanoFoundationProvider(): array
    {
        $json = (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/cf-datasignature.json');
        $fixture = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $cases = [];

        foreach ($fixture['cases'] as $case) {
            $cases[$case['name']] = [$case];
        }

        return $cases;
    }

    /**
     * @param array<string, mixed> $case
     */
    #[DataProvider('cardanoFoundationProvider')]
    public function testCardanoFoundationVectors(array $case): void
    {
        $result = (new NativeVerifier())->verify(new VerifySignatureCommand(
            message: $case['message'],
            signature: $case['signature'],
            publicKey: $case['key'],
            address: $case['address'],
        ));

        $this->assertSame($case['valid'], $result->valid);
        $this->assertSame($case['errorCode'], $result->errorCode?->value);
    }

    public function testRewardAddressSignatureProvesTheStakeKey(): void
    {
        $result = $this->verifyBuilt(self::rewardAddress(), message: self::PAYLOAD);

        $this->assertTrue($result->valid);
        $this->assertTrue($result->stakeKeySigned);
        $this->assertSame(self::PAYLOAD, $result->message);
        $this->assertSame(self::rewardAddress()->toBech32(), $result->stakeKey);
        $this->assertSame(self::rewardAddress()->toBech32(), $result->address);
        $this->assertSame(bin2hex(CoseBuilder::publicKey(self::seed('a'))), $result->publicKey);
        $this->assertSame([], $result->warnings);
    }

    public function testBaseAddressSignatureDerivesTheStakeAddress(): void
    {
        $base = Address::fromBytes(
            "\x00" . self::keyHash('a') . self::keyHash('s')
        );
        $result = $this->verifyBuilt($base, message: self::PAYLOAD);

        $this->assertTrue($result->valid);
        $this->assertFalse($result->stakeKeySigned);
        $this->assertSame([NativeVerifier::WARNING_STAKE_KEY_NOT_SIGNED], $result->warnings);
        $this->assertSame(
            Address::fromBytes("\xe0" . self::keyHash('s'))->toBech32(),
            $result->stakeKey
        );
    }

    public function testNullMessageReturnsThePayloadWithAWarning(): void
    {
        $result = $this->verifyBuilt(self::rewardAddress(), message: null);

        $this->assertTrue($result->valid);
        $this->assertSame(self::PAYLOAD, $result->message);
        $this->assertSame([NativeVerifier::WARNING_PAYLOAD_NOT_CHECKED], $result->warnings);
    }

    public function testAcceptsTaggedCoseSign1(): void
    {
        $result = $this->verifyBuilt(self::rewardAddress(), tagged: true);

        $this->assertTrue($result->valid);
    }

    public function testRejectsSomeoneElsesAddressInTheHeader(): void
    {
        // Valid signature by key "x", but the header claims the address of key "a".
        $built = CoseBuilder::sign(self::seed('x'), self::rewardAddress()->bytes, self::PAYLOAD);

        $this->assertError(VerificationErrorCode::ADDRESS_KEY_MISMATCH, $built);
    }

    public function testRejectsScriptAddress(): void
    {
        $script = Address::fromBytes("\xf0" . str_repeat("\x01", Credential::HASH_LENGTH));
        $built = CoseBuilder::sign(self::seed('a'), $script->bytes, self::PAYLOAD);

        $this->assertError(VerificationErrorCode::SCRIPT_ADDRESS, $built);
    }

    public function testRejectsByronOrBrokenHeaderAddress(): void
    {
        $built = CoseBuilder::sign(self::seed('a'), "\x82" . self::keyHash('a'), self::PAYLOAD);

        $this->assertError(VerificationErrorCode::ADDRESS_INVALID, $built);
    }

    public function testRejectsOtherNetwork(): void
    {
        $built = CoseBuilder::sign(self::seed('a'), self::rewardAddress()->bytes, self::PAYLOAD);
        $verifier = new NativeVerifier(Address::NETWORK_MAINNET);

        $result = $verifier->verify(new VerifySignatureCommand(
            message: null,
            signature: $built['signature'],
            publicKey: $built['key'],
        ));

        $this->assertSame(VerificationErrorCode::NETWORK_MISMATCH, $result->errorCode);
    }

    public function testRejectsFlippedSignatureBit(): void
    {
        $built = CoseBuilder::sign(self::seed('a'), self::rewardAddress()->bytes, self::PAYLOAD);
        $bytes = (string) hex2bin($built['signature']);
        $last = strlen($bytes) - 1;
        $bytes[$last] = chr(ord($bytes[$last]) ^ 0x01);
        $built['signature'] = bin2hex($bytes);

        $this->assertError(VerificationErrorCode::INVALID_SIGNATURE, $built);
    }

    public function testRejectsReencodedProtectedHeader(): void
    {
        // Same header content, other key order: a different byte string, so
        // the signature over the original bytes must not verify.
        $address = self::rewardAddress()->bytes;
        $original = CoseBuilder::sign(self::seed('a'), $address, self::PAYLOAD);
        $reordered = CoseBuilder::sign(
            self::seed('a'),
            $address,
            self::PAYLOAD,
            ['address' => CoseBuilder::bytes($address), 1 => -8]
        );
        $mixed = [
            'signature' => self::swapSignature($reordered['signature'], $original['signature']),
            'key' => $original['key'],
        ];

        $this->assertError(VerificationErrorCode::INVALID_SIGNATURE, $mixed);
    }

    public function testRejectsHashedPayload(): void
    {
        $built = CoseBuilder::sign(
            self::seed('a'),
            self::rewardAddress()->bytes,
            self::PAYLOAD,
            unprotected: ['hashed' => true]
        );

        $this->assertError(VerificationErrorCode::HASHED_PAYLOAD, $built);
    }

    public function testRejectsOtherAlgorithm(): void
    {
        $built = CoseBuilder::sign(
            self::seed('a'),
            self::rewardAddress()->bytes,
            self::PAYLOAD,
            [1 => -7, 'address' => CoseBuilder::bytes(self::rewardAddress()->bytes)]
        );

        $this->assertError(VerificationErrorCode::UNSUPPORTED_ALGORITHM, $built);
    }

    public function testRejectsKidMismatch(): void
    {
        $address = self::rewardAddress()->bytes;
        $built = CoseBuilder::sign(
            self::seed('a'),
            $address,
            self::PAYLOAD,
            [1 => -8, 4 => CoseBuilder::bytes('one'), 'address' => CoseBuilder::bytes($address)]
        );
        $public = CoseBuilder::publicKey(self::seed('a'));
        $built['key'] = bin2hex(CoseBuilder::map([
            1 => 1,
            2 => CoseBuilder::bytes('two'),
            3 => -8,
            -1 => 6,
            -2 => CoseBuilder::bytes($public),
        ]));

        $this->assertError(VerificationErrorCode::UNSUPPORTED_KEY, $built);
    }

    /**
     * @return array<string, array{string, string, VerificationErrorCode}>
     */
    public static function malformedProvider(): array
    {
        $valid = CoseBuilder::sign(self::seed('a'), self::rewardAddress()->bytes, self::PAYLOAD);
        $wrongCurve = bin2hex(CoseBuilder::map([
            1 => 1,
            3 => -8,
            -1 => 7,
            -2 => CoseBuilder::bytes(CoseBuilder::publicKey(self::seed('a'))),
        ]));
        $malformed = VerificationErrorCode::MALFORMED_INPUT;
        $unsupported = VerificationErrorCode::UNSUPPORTED_KEY;

        return [
            'empty signature' => ['', $valid['key'], $malformed],
            'odd hex length' => ['abc', $valid['key'], $malformed],
            'not hex' => ['zz', $valid['key'], $malformed],
            'signature too long' => [str_repeat('00', 4097), $valid['key'], $malformed],
            'key too long' => [$valid['signature'], str_repeat('00', 257), $malformed],
            'trailing bytes' => [$valid['signature'] . '00', $valid['key'], $malformed],
            'not an array' => ['01', $valid['key'], $malformed],
            'key not a map' => [$valid['signature'], '01', $malformed],
            'wrong curve' => [$valid['signature'], $wrongCurve, $unsupported],
        ];
    }

    #[DataProvider('malformedProvider')]
    public function testRejectsMalformedInput(
        string $signature,
        string $key,
        VerificationErrorCode $expected
    ): void {

        $this->assertError($expected, ['signature' => $signature, 'key' => $key]);
    }

    public function testRejectsUnexpectedAddressAndMessage(): void
    {
        $built = CoseBuilder::sign(self::seed('a'), self::rewardAddress()->bytes, self::PAYLOAD);
        $verifier = new NativeVerifier();
        $other = Address::fromBytes("\xe0" . self::keyHash('x'))->toBech32();

        $wrongAddress = $verifier->verify(new VerifySignatureCommand(
            message: null,
            signature: $built['signature'],
            publicKey: $built['key'],
            address: $other,
        ));
        $wrongMessage = $verifier->verify(new VerifySignatureCommand(
            message: 'something else',
            signature: $built['signature'],
            publicKey: $built['key'],
        ));

        $this->assertSame(VerificationErrorCode::ADDRESS_MISMATCH, $wrongAddress->errorCode);
        $this->assertSame(VerificationErrorCode::MESSAGE_MISMATCH, $wrongMessage->errorCode);
    }

    /**
     * @return non-empty-string
     */
    private static function seed(string $char): string
    {
        $seed = str_repeat($char, SODIUM_CRYPTO_SIGN_SEEDBYTES);

        if ($seed === '') {
            throw new \LogicException('Empty seed.');
        }

        return $seed;
    }

    private static function keyHash(string $char): string
    {
        return KeyHash::fromPublicKey(CoseBuilder::publicKey(self::seed($char)));
    }

    private static function rewardAddress(): Address
    {
        return Address::fromBytes("\xe0" . self::keyHash('a'));
    }

    /**
     * Puts the signature bytes of $from into the structure of $into.
     */
    private static function swapSignature(string $into, string $from): string
    {
        return substr($into, 0, -128) . substr($from, -128);
    }

    private function verifyBuilt(
        Address $address,
        ?string $message = self::PAYLOAD,
        bool $tagged = false
    ): VerificationResult {

        $seed = self::seed('a');
        $built = CoseBuilder::sign($seed, $address->bytes, self::PAYLOAD, tagged: $tagged);

        return (new NativeVerifier())->verify(new VerifySignatureCommand(
            message: $message,
            signature: $built['signature'],
            publicKey: $built['key'],
        ));
    }

    /**
     * @param array{signature: string, key: string} $built
     */
    private function assertError(VerificationErrorCode $expected, array $built): void
    {
        $result = (new NativeVerifier())->verify(new VerifySignatureCommand(
            message: null,
            signature: $built['signature'],
            publicKey: $built['key'],
        ));

        $this->assertFalse($result->valid);
        $this->assertSame($expected, $result->errorCode);
    }
}
