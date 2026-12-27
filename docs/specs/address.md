# Spec: Cardano address parsing (CIP-19)

Status: implemented (#16), moved to `lloc/cardano-address` on 2026-12-27.
Owner: @lloc.

## Goal

A small, dependency-free value object for Shelley-era Cardano addresses. It
decodes Bech32 and raw bytes, exposes the network and the payment and stake
credentials, and derives the reward (stake) address. The native verifier needs
it to bind a public key to the address in a signature; the wallet login needs
it to turn a signature into a stable user identifier.

Package `lloc/cardano-address`, namespace `lloc\CardanoAddress`. Until
2026-12-27 it lived in this package as `lloc\CardanoSignatureVerifier\Address`.

## Current behavior (verified on `9d95d77`)

The package has no address handling. `VerifySignatureCommand::$address` is an
opaque string that `CardanoSignerCliVerifier` (since removed) passes to the binary.
`VerificationResult::$stake_key` is only filled by `RemoteHttpVerifier`, from the
remote response.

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

## Proposed solution

### A. Bech32

- Own implementation of BIP-173 Bech32 (not Bech32m), about 100 lines:
  `Bech32::decode(string): array{hrp: string, data: string}` and
  `Bech32::encode(string $hrp, string $data): string`.
- No 90-character limit: Cardano base addresses are longer. Cap input at
  128 characters instead, so a crafted string cannot cost much CPU.
- Reject mixed case, invalid checksum, bad padding in the 5-to-8-bit
  conversion.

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
- Pointer addresses: parse the payment credential, keep `stake` null. Resolving
  a pointer needs chain data, which is out of scope.
- `reward_address()` builds header `0xe0 | network` for a key stake credential,
  `0xf0 | network` for a script one.

### C. Key hash helper

`KeyHash::from_public_key(string $ed25519PublicKey): string` returns
`sodium_crypto_generichash($key, '', 28)`. Used by the native verifier to compare
a COSE_Key with a credential.

## Tests

- All test vectors from CIP-19 (base, pointer, enterprise, reward, mainnet and
  testnet), both directions.
- Negative cases: Byron address, Bech32m checksum, mixed case, `addr` HRP with
  network 0, truncated base address, 129-character input.

## Decisions

- 2026-12-19: Pointer addresses are parsed: payment credential, and the three
  variable-length numbers of the pointer are validated, not resolved.
- 2026-12-19: No governance prefixes (`drep`, `cc_hot`). Not needed for login.
- 2026-12-19: `Address::signing_credential()` added: the credential whose key
  signs for the address (payment, or stake for a reward address). The native
  verifier compares it with `KeyHash::from_public_key()`.
- 2026-12-19: `WordPress.Security.EscapeOutput.ExceptionNotEscaped` is off in
  `phpcs.xml.dist`. Exception messages are not output.
- 2026-12-19: `Address` stays in this package for now. It moves to its own
  package (working name `lloc/cardano-address`, namespace `lloc\CardanoAddress`)
  when work on the chain provider starts: payment verification needs addresses
  but not signatures, and must not depend on the verifier. The namespace changes
  in that step, while there are no external users yet.
- 2026-12-27: Split done before the chain provider, together with moving the
  WordPress adapters out of the verifier. See [decisions.md](decisions.md).
  `lloc/cardano-address` 0.1.0 has the classes unchanged, under
  `lloc\CardanoAddress`.

## Links

- CIP-19, Cardano addresses: <https://cips.cardano.org/cip/CIP-19>
- BIP-173, Bech32: <https://github.com/bitcoin/bips/blob/master/bip-0173.mediawiki>
