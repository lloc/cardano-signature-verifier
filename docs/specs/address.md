# Spec: Cardano address parsing (CIP-19)

Status: implemented in `lloc/cardano-address`. Owner: @lloc.

## Goal

A small, dependency-free value object for Shelley-era Cardano addresses. It
decodes Bech32 and raw bytes, exposes the network and the payment and stake
credentials, and derives the reward (stake) address. The native verifier needs
it to bind a public key to the address in a signature; the wallet login needs
it to turn a signature into a stable user identifier.

Package `lloc/cardano-address`, namespace `lloc\CardanoAddress`.

## Address structure

Header byte: high nibble = address type, low nibble = network id
(`0` = any testnet, `1` = mainnet). Credentials are 28-byte Blake2b-224 hashes.

| Type (high nibble) | Kind | Payment | Stake | Length (bytes) |
| --- | --- | --- | --- | --- |
| `0` | base | key | key | 57 |
| `1` | base | script | key | 57 |
| `2` | base | key | script | 57 |
| `3` | base | script | script | 57 |
| `4` | pointer | key | pointer | variable |
| `5` | pointer | script | pointer | variable |
| `6` | enterprise | key | none | 29 |
| `7` | enterprise | script | none | 29 |
| `8` | Byron | | | variable |
| `14` (`0xe_`) | reward | | key | 29 |
| `15` (`0xf_`) | reward | | script | 29 |

Bech32 human-readable parts: `addr` / `addr_test` for payment addresses,
`stake` / `stake_test` for reward addresses. The HRP must agree with the
network nibble (`_test` exactly when the network id is `0`).

## Design

### A. Bech32

- Own implementation of BIP-173 Bech32 (not Bech32m), about 100 lines:
  `Bech32::decode(string): array{hrp: string, data: string}` and
  `Bech32::encode(string $hrp, string $data): string`.
- No 90-character limit: Cardano base addresses are longer. Cap input at
  128 characters instead, so a crafted string cannot cost much CPU.
- `decode()` rejects mixed case, an invalid checksum, and bad padding in the
  5-to-8-bit conversion (more than four bits, or bits that are not zero).
- `encode()` takes only a prefix that `decode()` reads back: printable ASCII,
  no uppercase letters, no trailing newline.

### B. Value objects

```php
enum AddressType { Base, Pointer, Enterprise, Reward }
enum CredentialType { Key, Script }

final readonly class Credential {
    public CredentialType $type;
    public string $hash;            // 28 raw bytes
}

final readonly class Address {
    public AddressType $type;
    public int $network;            // 0 or 1
    public ?Credential $payment;    // null for reward
    public ?Credential $stake;      // null for enterprise and pointer
    public string $bytes;           // raw address

    public static function from_bech32(string $bech32): self;
    public static function from_bytes(string $bytes): self;
    public function to_bech32(): string;
    public function reward_address(): ?self; // base: from stake part; reward: itself; else null
    public function is_mainnet(): bool;
}
```

- `from_bytes()` and `from_bech32()` throw `InvalidAddress` (one exception class
  with a reason enum) on: unknown type, Byron (type 8), wrong length, HRP
  and network disagree.
- Pointer addresses: parse the payment credential, keep `stake` null. The
  pointer must be exactly three variable-length numbers (seven bits per byte,
  high bit = more bytes), each at most ten bytes, which holds 64 bits.
  Resolving a pointer needs chain data, which is out of scope.
- `reward_address()` builds header `0xe0 | network` for a key stake credential,
  `0xf0 | network` for a script one.

### C. Key hash helper

`KeyHash::from_public_key(string $ed25519PublicKey): string` returns
`sodium_crypto_generichash($key, '', 28)`. Used by the native verifier to compare
a COSE_Key with a credential.

## Tests

- All test vectors from CIP-19 (base, pointer, enterprise, reward, mainnet and
  testnet), both directions.
- Negative cases: Byron address, Bech32m checksum, mixed case, bad padding,
  prefixes that disagree with network or address type (in both directions),
  truncated base address, 129-character input, pointers with two numbers, an
  open number or a number of eleven bytes, uppercase prefixes for `encode()`,
  public keys of 0, 31 and 33 bytes.

## Decisions

- 2026-12-19: Pointer addresses are parsed: payment credential, and the three
  variable-length numbers of the pointer are validated, not resolved. At most
  ten bytes per number, so a padded pointer cannot make the address long.
- 2026-12-19: No governance prefixes (`drep`, `cc_hot`). Not needed for login.
- 2026-12-19: `Address::signing_credential()` added: the credential whose key
  signs for the address (payment, or stake for a reward address). The native
  verifier compares it with `KeyHash::from_public_key()`.
- 2026-12-19: `WordPress.Security.EscapeOutput.ExceptionNotEscaped` is off in
  `phpcs.xml.dist`. Exception messages are not output.
- 2026-12-27: Own package, so that payment verification can use addresses
  without depending on the verifier ([decisions.md](decisions.md)).

## Links

- CIP-19, Cardano addresses: <https://cips.cardano.org/cip/CIP-19>
- BIP-173, Bech32: <https://github.com/bitcoin/bips/blob/master/bip-0173.mediawiki>
