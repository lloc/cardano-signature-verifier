# Spec: Native verifier for CIP-30 signatures

Status: draft, not started. Owner: @lloc. Depends on: [address.md](address.md).

## Goal

`NativeVerifier` implements `SignatureVerifierInterface` in pure PHP with
`ext-sodium`. No binary, no remote service, no chain access. It verifies the
`DataSignature` that a CIP-30 wallet returns from `api.signData()` and becomes
the recommended backend. The CLI and HTTP backends stay for cross-checks.

## Current behavior (verified on `9d95d77`)

| Backend | Checks the message? | Binds key to address? | `stakeKey` |
| --- | --- | --- | --- |
| `CardanoSignerCliVerifier` | **no** | only if `address` is passed | never set |
| `RemoteHttpVerifier` | up to the remote service | up to the remote service | from response |

Findings:

1. **The CLI backend does not bind the payload.** `CardanoSignerCliVerifier::verify()`
   passes `--cose-sign1`, `--cose-key` and optionally `--address`, but never
   `$command->message`. Any valid signature over any payload passes. For a login
   this means a replayed signature from another site or another day is accepted.
   Fix: pass the expected payload as `--data-hex` (cardano-signer supports a
   payload check), or document the backend as "signature only, caller checks the
   payload" and make the caller do it.
2. **`RemoteHttpVerifier` passes a string as enum.** On an invalid response it
   calls `VerificationResult::invalid( $data['error_code'] ?? ... )`. A JSON
   `error_code` is a string, the parameter is `VerificationErrorCode`, so a
   remote error ends in a `TypeError`. Fix: `VerificationErrorCode::tryFrom()`
   with `INVALID_VERIFIER_RESPONSE` as fallback.
3. `VerifySignatureCommand::$format` and `$walletName` are not read anywhere.

Findings 1 and 2 are bugs in released code and get their own PRs before the
native verifier.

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
7. **Key binds to address.** `Address::fromBytes()` on the header address
   (`InvalidAddress` maps to `ADDRESS_INVALID`). `KeyHash::fromPublicKey( $x )`
   must equal the signing credential: the payment credential for base,
   enterprise and pointer, the stake credential for reward. A script credential
   cannot sign (`SCRIPT_ADDRESS`). Mismatch: `ADDRESS_KEY_MISMATCH`.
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
- `publicKey`: hex of `x`,
- `stakeKey`: Bech32 of `Address::rewardAddress()`, null if there is none,
- `algorithm`: `Ed25519`,
- `warnings`: for example `payload_not_checked`, `stake_key_not_signed` (a base
  address signed, so the stake address is derived, not proven).

New boolean field `stakeKeySigned`: true only if a reward address signed. The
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
  The CLI command and the CLI backend keep treating `''` as before.
- `VerificationErrorCode` gains: `MALFORMED_INPUT`, `UNSUPPORTED_KEY`,
  `UNSUPPORTED_ALGORITHM`, `HASHED_PAYLOAD`, `ADDRESS_INVALID`,
  `ADDRESS_KEY_MISMATCH`, `SCRIPT_ADDRESS`, `ADDRESS_MISMATCH`,
  `NETWORK_MISMATCH`, `MESSAGE_MISMATCH`.
- `composer.json`: `"ext-sodium": "*"` in `require`.
- README: `NativeVerifier` becomes the first quickstart example.

## Tests

- Fixtures from real wallets (Lace, Eternl, Yoroi, Typhon, VESPR), each with a
  reward address and a base address, mainnet and preprod. Stored as JSON with
  payload, signature, key, expected address.
- Fixtures from `cardano-signer sign --cip30`.
- Cross-check: for every fixture, `NativeVerifier` and
  `CardanoSignerCliVerifier` agree (Functional suite, skipped without the binary).
- One negative test per error code, plus: protected header re-encoded with a
  different key order, signature with a flipped bit, key from wallet A with
  address from wallet B, trailing bytes after the CBOR, nesting depth 5.

## Out of scope

`COSE_Sign` with several signers, detached payloads, hashed payloads, CIP-36
vote signatures, transaction witnesses.

## Open questions

1. Do all target wallets sign with a reward address? Ledger and Trezor through
   a browser wallet need testing.
2. Own CBOR code or `spomky-labs/cbor-php`? Proposal: own code, see C.
3. Keep `$walletName` and `$format`, or remove them in the next major?

## Links

- CIP-8, message signing: <https://cips.cardano.org/cip/CIP-8>
- CIP-30, `api.signData()`: <https://cips.cardano.org/cip/CIP-30>
- RFC 9052, COSE structures (`Sig_structure`): <https://www.rfc-editor.org/rfc/rfc9052>
- cardano-signer: <https://github.com/gitmachtl/cardano-signer>
