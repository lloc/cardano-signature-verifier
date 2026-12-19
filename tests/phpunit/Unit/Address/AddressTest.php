<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\AddressType;
use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\CredentialType;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\InvalidAddressReason;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AddressTest extends AbstractTestCase
{
    /**
     * Expected type, payment and stake credential type per CIP-19 vector.
     */
    private const EXPECTED = [
        'type-00' => [AddressType::BASE, CredentialType::KEY, CredentialType::KEY],
        'type-01' => [AddressType::BASE, CredentialType::SCRIPT, CredentialType::KEY],
        'type-02' => [AddressType::BASE, CredentialType::KEY, CredentialType::SCRIPT],
        'type-03' => [AddressType::BASE, CredentialType::SCRIPT, CredentialType::SCRIPT],
        'type-04' => [AddressType::POINTER, CredentialType::KEY, null],
        'type-05' => [AddressType::POINTER, CredentialType::SCRIPT, null],
        'type-06' => [AddressType::ENTERPRISE, CredentialType::KEY, null],
        'type-07' => [AddressType::ENTERPRISE, CredentialType::SCRIPT, null],
        'type-14' => [AddressType::REWARD, null, CredentialType::KEY],
        'type-15' => [AddressType::REWARD, null, CredentialType::SCRIPT],
    ];

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function vectorProvider(): array
    {
        $cases = [];

        foreach (Cip19Vectors::MAINNET as $name => $bech32) {
            $cases["mainnet {$name}"] = [$name, $bech32, Address::NETWORK_MAINNET];
        }

        foreach (Cip19Vectors::TESTNET as $name => $bech32) {
            $cases["testnet {$name}"] = [$name, $bech32, Address::NETWORK_TESTNET];
        }

        return $cases;
    }

    #[DataProvider('vectorProvider')]
    public function testParsesCip19Vector(string $name, string $bech32, int $network): void
    {
        [$type, $payment, $stake] = self::EXPECTED[$name];

        $address = Address::fromBech32($bech32);

        $this->assertSame($type, $address->type);
        $this->assertSame($network, $address->network);
        $this->assertSame($payment, $address->payment?->type);
        $this->assertSame($stake, $address->stake?->type);
        $this->assertSame($bech32, $address->toBech32());
        $this->assertSame($bech32, Address::fromBytes($address->bytes)->toBech32());
    }

    public function testCredentialsMatchCip19Inputs(): void
    {
        $script = Bech32::decode(Cip19Vectors::SCRIPT)['data'];
        $base = Address::fromBech32(Cip19Vectors::MAINNET['type-00']);
        $scriptBase = Address::fromBech32(Cip19Vectors::MAINNET['type-03']);

        $this->assertSame($script, $scriptBase->payment?->hash);
        $this->assertSame($script, $scriptBase->stake?->hash);
        $this->assertNotSame($base->payment?->hash, $base->stake?->hash);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function rewardProvider(): array
    {
        $mainnet = Cip19Vectors::MAINNET;
        $testnet = Cip19Vectors::TESTNET;

        return [
            'base, key stake' => [$mainnet['type-00'], $mainnet['type-14']],
            'base, script stake' => [$mainnet['type-02'], $mainnet['type-15']],
            'base, testnet' => [$testnet['type-01'], $testnet['type-14']],
            'reward itself' => [$mainnet['type-14'], $mainnet['type-14']],
            'pointer' => [$mainnet['type-04'], null],
            'enterprise' => [$mainnet['type-06'], null],
        ];
    }

    #[DataProvider('rewardProvider')]
    public function testRewardAddress(string $bech32, ?string $expected): void
    {
        $reward = Address::fromBech32($bech32)->rewardAddress();

        $this->assertSame($expected, $reward?->toBech32());
    }

    public function testSigningCredential(): void
    {
        $enterprise = Address::fromBech32(Cip19Vectors::MAINNET['type-06']);
        $reward = Address::fromBech32(Cip19Vectors::MAINNET['type-14']);

        $this->assertSame($enterprise->payment, $enterprise->signingCredential());
        $this->assertSame($reward->stake, $reward->signingCredential());
    }

    public function testIsMainnet(): void
    {
        $this->assertTrue(Address::fromBech32(Cip19Vectors::MAINNET['type-06'])->isMainnet());
        $this->assertFalse(Address::fromBech32(Cip19Vectors::TESTNET['type-06'])->isMainnet());
    }

    /**
     * @return array<string, array{string, InvalidAddressReason}>
     */
    public static function invalidBytesProvider(): array
    {
        $hash = str_repeat("\x11", 28);
        $pointer = InvalidAddressReason::INVALID_POINTER;
        $length = InvalidAddressReason::INVALID_LENGTH;

        return [
            'empty' => ['', InvalidAddressReason::EMPTY],
            'byron' => ["\x82" . $hash, InvalidAddressReason::BYRON],
            'unknown type' => ["\x91" . $hash, InvalidAddressReason::UNKNOWN_TYPE],
            'network 2' => ["\x62" . $hash, InvalidAddressReason::UNSUPPORTED_NETWORK],
            'base too short' => ["\x01" . $hash, $length],
            'enterprise too long' => ["\x61" . $hash . "\x00", $length],
            'reward too short' => ["\xe1" . substr($hash, 1), $length],
            'pointer missing' => ["\x41" . $hash, $pointer],
            'pointer two numbers' => ["\x41" . $hash . "\x01\x02", $pointer],
            'pointer open number' => ["\x41" . $hash . "\x01\x02\x83", $pointer],
        ];
    }

    #[DataProvider('invalidBytesProvider')]
    public function testFromBytesRejects(string $bytes, InvalidAddressReason $reason): void
    {
        $this->assertRejected(static fn (): Address => Address::fromBytes($bytes), $reason);
    }

    public function testFromBech32RejectsHrpForOtherNetwork(): void
    {
        $bytes = Address::fromBech32(Cip19Vectors::TESTNET['type-06'])->bytes;
        $bech32 = Bech32::encode('addr', $bytes);

        $this->assertRejected(
            static fn (): Address => Address::fromBech32($bech32),
            InvalidAddressReason::HRP_MISMATCH
        );
    }

    public function testFromBech32RejectsStakeHrpForPaymentAddress(): void
    {
        $bytes = Address::fromBech32(Cip19Vectors::MAINNET['type-06'])->bytes;
        $bech32 = Bech32::encode('stake', $bytes);

        $this->assertRejected(
            static fn (): Address => Address::fromBech32($bech32),
            InvalidAddressReason::HRP_MISMATCH
        );
    }

    /**
     * @param callable(): Address $parse
     */
    private function assertRejected(callable $parse, InvalidAddressReason $reason): void
    {
        try {
            $parse();
            $this->fail('Expected InvalidAddress.');
        } catch (InvalidAddress $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }
}
