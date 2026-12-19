<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

/**
 * A Shelley-era Cardano address as defined in CIP-19.
 *
 * Byron addresses are rejected. Pointer addresses keep their payment
 * credential; resolving the pointer needs chain data and is out of scope.
 */
final readonly class Address
{
    public const NETWORK_TESTNET = 0;
    public const NETWORK_MAINNET = 1;

    private const HEADER_REWARD_KEY = 0xe0;
    private const HEADER_REWARD_SCRIPT = 0xf0;
    private const SHORT_LENGTH = 29;
    private const BASE_LENGTH = 57;

    private function __construct(
        public AddressType $type,
        public int $network,
        public ?Credential $payment,
        public ?Credential $stake,
        public string $bytes
    ) {
    }

    public static function fromBech32(string $bech32): self
    {
        $decoded = Bech32::decode($bech32);
        $address = self::fromBytes($decoded['data']);

        if ($decoded['hrp'] !== $address->hrp()) {
            throw new InvalidAddress(InvalidAddressReason::HRP_MISMATCH);
        }

        return $address;
    }

    public static function fromBytes(string $bytes): self
    {
        if ($bytes === '') {
            throw new InvalidAddress(InvalidAddressReason::EMPTY);
        }

        $header = ord($bytes[0]);
        $kind = $header >> 4;
        $network = $header & 0x0f;

        if ($kind === 8) {
            throw new InvalidAddress(InvalidAddressReason::BYRON);
        }

        if ($network !== self::NETWORK_TESTNET && $network !== self::NETWORK_MAINNET) {
            throw new InvalidAddress(InvalidAddressReason::UNSUPPORTED_NETWORK);
        }

        return match (true) {
            $kind <= 3 => self::base($kind, $network, $bytes),
            $kind <= 5 => self::pointer($kind, $network, $bytes),
            $kind <= 7 => self::enterprise($kind, $network, $bytes),
            $kind >= 14 => self::reward($kind, $network, $bytes),
            default => throw new InvalidAddress(InvalidAddressReason::UNKNOWN_TYPE),
        };
    }

    public function toBech32(): string
    {
        return Bech32::encode($this->hrp(), $this->bytes);
    }

    /**
     * The reward (stake) address: derived from a base address, the address
     * itself for a reward address, null for all other types.
     */
    public function rewardAddress(): ?self
    {
        if ($this->type === AddressType::REWARD) {
            return $this;
        }

        if ($this->type !== AddressType::BASE || $this->stake === null) {
            return null;
        }

        $header = $this->stake->isKey() ? self::HEADER_REWARD_KEY : self::HEADER_REWARD_SCRIPT;
        $header = ($header | $this->network) & 0xff;

        return self::fromBytes(chr($header) . $this->stake->hash);
    }

    /**
     * The credential whose key signs for this address: the payment credential,
     * or the stake credential for a reward address.
     */
    public function signingCredential(): Credential
    {
        return $this->payment ?? $this->stake ?? throw new \LogicException('No credential.');
    }

    public function isMainnet(): bool
    {
        return $this->network === self::NETWORK_MAINNET;
    }

    private function hrp(): string
    {
        $prefix = $this->type === AddressType::REWARD ? 'stake' : 'addr';

        return $this->isMainnet() ? $prefix : $prefix . '_test';
    }

    private static function base(int $kind, int $network, string $bytes): self
    {
        self::assertLength($bytes, self::BASE_LENGTH);

        return new self(
            AddressType::BASE,
            $network,
            self::credential($kind & 1, substr($bytes, 1, Credential::HASH_LENGTH)),
            self::credential($kind & 2, substr($bytes, 1 + Credential::HASH_LENGTH)),
            $bytes
        );
    }

    private static function pointer(int $kind, int $network, string $bytes): self
    {
        $pointer = substr($bytes, self::SHORT_LENGTH);

        if (strlen($bytes) <= self::SHORT_LENGTH || !self::isPointer($pointer)) {
            throw new InvalidAddress(InvalidAddressReason::INVALID_POINTER);
        }

        return new self(
            AddressType::POINTER,
            $network,
            self::credential($kind & 1, substr($bytes, 1, Credential::HASH_LENGTH)),
            null,
            $bytes
        );
    }

    private static function enterprise(int $kind, int $network, string $bytes): self
    {
        self::assertLength($bytes, self::SHORT_LENGTH);

        return new self(
            AddressType::ENTERPRISE,
            $network,
            self::credential($kind & 1, substr($bytes, 1)),
            null,
            $bytes
        );
    }

    private static function reward(int $kind, int $network, string $bytes): self
    {
        self::assertLength($bytes, self::SHORT_LENGTH);

        return new self(
            AddressType::REWARD,
            $network,
            null,
            self::credential($kind & 1, substr($bytes, 1)),
            $bytes
        );
    }

    private static function credential(int $scriptBit, string $hash): Credential
    {
        $type = $scriptBit === 0 ? CredentialType::KEY : CredentialType::SCRIPT;

        return new Credential($type, $hash);
    }

    private static function assertLength(string $bytes, int $length): void
    {
        if (strlen($bytes) !== $length) {
            throw new InvalidAddress(InvalidAddressReason::INVALID_LENGTH);
        }
    }

    /**
     * A pointer is three variable-length natural numbers (slot, transaction
     * index, certificate index), seven bits per byte, high bit = more bytes.
     */
    private static function isPointer(string $pointer): bool
    {
        $numbers = 0;
        $open = false;

        foreach (str_split($pointer) as $char) {
            $open = (ord($char) & 0x80) !== 0;
            $numbers += $open ? 0 : 1;
        }

        return $numbers === 3 && !$open;
    }
}
