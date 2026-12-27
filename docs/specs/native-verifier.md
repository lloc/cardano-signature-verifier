# Spec: Native verifier for CIP-30 signatures

Status: implemented on `feature/native-verifier`. Owner: @lloc. Depends on: [address.md](address.md).

## Goal

`NativeVerifier` implements `SignatureVerifierInterface` in pure PHP with
`ext-sodium`. No binary, no remote service, no chain access. It verifies the
`DataSignature` that a CIP-30 wallet returns from `api.signData()` and becomes
the recommended backend. The CLI and HTTP backends stay for cross-checks.

## Current behavior

Verified on `9d95d77`, fixed since:

- The CLI backend did not bind the payload. Fixed in #13: it compares
  `payloadDataHex` with the message and returns `message_mismatch`.
- `RemoteHttpVerifier` passed a string as enum. Fixed in #14 with `tryFrom()`.

- `VerifySignatureCommand::$format` and `$wallet_name` were not used. Removed
  before the first release.

Available from [address.md](address.md): `Address::from_bytes()`,
`Address::signing_credential()`, `Address::reward_address()`,
`KeyHash::from_public_key()`, and `ext-sodium` as a requirement.

## Input format (CIP-30, CIP-8)

`DataSignature = { signature, key }`, both hex-encoded CBOR.

- `signature`: `COSE_Sign1 = [ protected: bstr, unprotected: map, payload: bstr, signature: bstr ]`,
  optionally wrapped in CBOR tag 18.
  - protected header (a CBOR map inside the bstr): `1` (alg) = `-8` (EdDSA),
    `"address"` = raw address bytes, `4` (kid) optional.
  - unprotected header: `"hashed"` = `false`. CIP-30 never hashes the payload.
- `key`: `COSE_Key` map: `1` (kty) = `1` (OKP), `3` (alg) = `-8`,
  `-1` (crv) = `6` (Ed25519), `-2` (x) = 32-byte public key, `2` (kid) optional.
  If both carry a `kid`, they must be equal.
- Which key signs: the payment key for base, enterprise and pointer addresses,
  the stake key for reward addresses.

## Proposed solution

### A. Verification steps

`NativeVerifier::verify()` returns at the first failing step:

1. **Input limits.** Hex only, even length. `signature` at most 8192 hex chars,
   `key` at most 512. Otherwise `MALFORMED_INPUT`.
2. **Decode `COSE_Key`.** Check kty, alg, crv; `x` exactly 32 bytes. Otherwise
   `UNSUPPORTED_KEY`.
3. **Decode `COSE_Sign1`.** Exactly four elements, tag 18 optional. Payload must
   be a bstr: detached payloads (`nil`) are rejected (`MALFORMED_INPUT`). Signature
   exactly 64 bytes.
4. **Protected header.** Decode the bstr; alg must be `-8`
   (`UNSUPPORTED_ALGORITHM`); `"address"` required; `kid` equal to the key's
   `kid` if both exist.
5. **Unprotected header.** `"hashed": true` is rejected (`HASHED_PAYLOAD`).
6. **Signature.** Build
   `Sig_structure = [ "Signature1", protected, h'', payload ]` and encode it as
   CBOR. `protected` is the original bstr from step 3, byte for byte, never
   re-encoded. Then `sodium_crypto_sign_verify_detached( $sig, $tbs, $x )`.
   Otherwise `INVALID_SIGNATURE`.
7. **Key binds to address.** `Address::from_bytes()` on the header address
   (`InvalidAddress` maps to `ADDRESS_INVALID`). `KeyHash::from_public_key( $x )`
   must equal `$address->signing_credential()->hash`: the payment credential for
   base, enterprise and pointer, the stake credential for reward. A script
   credential cannot sign (`SCRIPT_ADDRESS`). Mismatch: `ADDRESS_KEY_MISMATCH`.
   **This is the check that prevents account takeover**: without it, anyone can
   sign with their own key and put a victim's address in the header.
8. **Expected address.** If `$command->address` is set, decode it and compare
   the raw bytes with the header address. Mismatch: `ADDRESS_MISMATCH`.
9. **Expected network.** Optional constructor argument `?int $network`. Mismatch:
   `NETWORK_MISMATCH`.
10. **Expected payload.** If `$command->message` is not null, it must equal the
    payload byte for byte (`MESSAGE_MISMATCH`). If it is null, the result carries
    the payload and the caller must check it (see wallet login: structured
    challenge). The null case adds the warning `payload_not_checked`.

### B. Result

`VerificationResult::valid()` with:

- `message`: the signed payload (raw bytes),
- `address`: Bech32 of the header address,
- `public_key`: hex of `x`,
- `stake_key`: Bech32 of `Address::reward_address()`, null if there is none,
- `algorithm`: `Ed25519`,
- `warnings`: for example `payload_not_checked`, `stake_key_not_signed` (a base
  address signed, so the stake address is derived, not proven).

New boolean field `stake_key_signed`: true only if a reward address signed. The
wallet login requires it.

### C. CBOR

Own strict, minimal decoder and encoder in `lloc\CardanoSignatureVerifier\Cbor`:

- Decoder: major types 0 to 5 and 7 (`false`, `true`, `null` only), tag 18 at the
  top level, definite lengths only, map keys int or text, nesting depth at most
  4, no trailing bytes. Everything else is rejected.
- Encoder: only what `Sig_structure` needs (array, text, bstr), canonical lengths.

Reason: the input is attacker-controlled, the needed subset is small, and a
strict decoder rejects what a general one would accept.

### D. API changes

- `VerifySignatureCommand::$message` becomes `?string` (null = do not check).
  All backends skip the payload check only for `null` and then warn
  `payload_not_checked`; an empty string is compared like any message
  (aligned 2026-12-27).
- `VerificationErrorCode` gains: `MALFORMED_INPUT`, `UNSUPPORTED_KEY`,
  `UNSUPPORTED_ALGORITHM`, `HASHED_PAYLOAD`, `ADDRESS_INVALID`,
  `ADDRESS_KEY_MISMATCH`, `SCRIPT_ADDRESS`, `ADDRESS_MISMATCH`,
  `NETWORK_MISMATCH`. `MESSAGE_MISMATCH` exists since #13.
- README: `NativeVerifier` becomes the first quickstart example.

## Tests

- Fixtures from real wallets (Lace, Eternl, Yoroi, Typhon, VESPR), each with a
  reward address and a base address, mainnet and preprod. Stored as JSON with
  payload, signature, key, expected address.
- Fixtures from `cardano-signer sign --cip30`.
- Cross-check: for every fixture, `NativeVerifier` and
  `CardanoSignerCliVerifier` agree (Functional suite, skipped without the binary
  locally; CI installs a pinned cardano-signer release, checked by SHA-256).
- One negative test per error code, plus: protected header re-encoded with a
  different key order, signature with a flipped bit, key from wallet A with
  address from wallet B, trailing bytes after the CBOR, nesting depth 5.

## Decisions

- 2026-12-19: The native verifier lives in `cardano-signature-verifier`: it is
  what the package is for. It is a third `SignatureVerifierInterface`
  implementation next to the CLI and HTTP backends, which stay.
- 2026-12-19: The CBOR code stays with the verifier. It is the only consumer;
  chain providers return JSON.
- 2026-12-19: WordPress appears only in adapters (`RemoteHttpVerifier`, the
  WP-CLI command). The native verifier, the CBOR code and `Address` stay free of
  WordPress.
- 2026-12-27: The verifier is now free of WordPress altogether.
  `RemoteHttpVerifier` uses PSR-18, the WP-CLI command lives in the plugin, and
  `Address` comes from `lloc/cardano-address`. See [decisions.md](decisions.md).

## Implementation notes (2026-12-19)

- Classes: `Cbor\CborDecoder`, `Cbor\CborEncoder`, `Cose\CoseKey`,
  `Cose\CoseSign1`, `Infrastructure\NativeVerifier`.
- An empty payload counts as detached and is rejected (`MALFORMED_INPUT`).
- An invalid expected address (`$command->address`) is reported as
  `ADDRESS_MISMATCH`.
- Tests use the 15 signatures from the Cardano Foundation's
  `cardano-verify-datasignature` test suite (Apache-2.0,
  `tests/phpunit/fixtures/cf-datasignature.json`), including the CIP-30
  example. Every valid signature verifies. Where the result differs, the
  native verifier is stricter by design: hashed and detached payloads, and an
  expected base address while the header holds the reward address.
- Fixtures from real wallets (Lace, Eternl) are still to add, from a fresh
  preprod test wallet.

## Out of scope

`COSE_Sign` with several signers, detached payloads, hashed payloads, CIP-36
vote signatures, transaction witnesses.

## Open questions

- Hashed payloads from hardware wallets: see the roadmap in
  [README.md](README.md). Ledger reportedly signs at most 31 bytes in clear.
- Do all target wallets sign with a reward address? Ledger and Trezor through
   a browser wallet need testing.

## Links

- CIP-8, message signing: <https://cips.cardano.org/cip/CIP-8>
- CIP-30, `api.signData()`: <https://cips.cardano.org/cip/CIP-30>
- RFC 9052, COSE structures (`Sig_structure`): <https://www.rfc-editor.org/rfc/rfc9052>
- cardano-signer: <https://github.com/gitmachtl/cardano-signer>
