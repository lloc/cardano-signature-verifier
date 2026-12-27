# Cardano Signature Verifier

Cardano Signature Verifier in PHP/WordPress for the Cardano Blockchain.

## Table of Contents

* [Installation](#installation)
* [Quickstart](#quickstart)
* [Addresses](#addresses)
* [WP-CLI](#wp-cli)
* [Copyright and License](#copyright-and-license)
* [Contributing](#contributing)

## Installation

The best way to use this package is:

```shell
composer require lloc/cardano-signature-verifier
```

Requires PHP 8.3 or later with the `sodium` extension (bundled with PHP).

## Quickstart

### Verify a signature in pure PHP

`NativeVerifier` checks the `DataSignature` that a CIP-30 wallet returns from
`api.signData()` (CIP-8 COSE_Sign1 and COSE_Key). It needs no binary, no remote
service and no chain access:

```php
use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

$verifier = new NativeVerifier(network: Address::NETWORK_MAINNET);

$result = $verifier->verify(new VerifySignatureCommand(
    message: $expected_payload,     // null: do not compare, read $result->message
    signature: $data_signature['signature'],
    public_key: $data_signature['key'],
));

if ($result->valid && $result->stake_key_signed) {
    // $result->stake_key is the proven stake address, e.g. for a login
}
```

It checks the COSE structures, the Ed25519 signature, that the public key
belongs to the address in the signature (a key cannot claim someone else's
address), and optionally the expected address, network and payload.
`stake_key_signed` is true only when the wallet signed with its reward address.
Hashed and detached payloads are rejected.


### Verify a signature with the local CLI

The `CardanoSignerCliVerifier` wraps the
[cardano-signer](https://github.com/gitmachtl/cardano-signer) binary:

```php
use lloc\CardanoSignatureVerifier\Infrastructure\CardanoSignerCliVerifier;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

$verifier = new CardanoSignerCliVerifier(
    executor: static fn (string $cmd): ?string => shell_exec($cmd),
    binary: '/usr/local/bin/cardano-signer',   // default path
);

$command = new VerifySignatureCommand(
    message: 'Hello, Cardano!',
    signature: '<COSE-Sign1 hex>',
    public_key: '<COSE key hex>',
    address: 'addr1...',                        // optional
);

$result = $verifier->verify($command);

if ($result->valid) {
    echo "Valid — algorithm: {$result->algorithm}";
} else {
    echo "Invalid — error: {$result->error_code->value}";
}
```

The CLI backend compares the signed payload with `message`, an empty string
included. Only `null` skips that check and adds the warning
`payload_not_checked`: the signature is then valid for any payload, so never use
it for a login. Without an expected `address`, the result carries the signing
address that cardano-signer reports.

### Verify a signature via a remote HTTP service

The `RemoteHttpVerifier` delegates verification to an external API. It uses the WordPress HTTP API internally and is designed for use within WordPress:

```php
use lloc\CardanoSignatureVerifier\Infrastructure\RemoteHttpVerifier;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

$verifier = new RemoteHttpVerifier(
    endpoint: 'https://verify.example.com/api/verify',
    timeout: 10,                                // seconds, default
    api_key: 'your-api-key',                     // optional Bearer token
);

$result = $verifier->verify(new VerifySignatureCommand(
    message: 'Hello, Cardano!',
    signature: '<COSE-Sign1 hex>',
    public_key: '<COSE key hex>',
));

if ($result->valid) {
    echo "Address: {$result->address}, Stake key: {$result->stake_key}";
}
```

The service must answer with a JSON boolean in `valid`. The backend does not
trust it to apply your expectations and checks them again:

- If you pass a `message`, the service must return the signed message in
  `message`: a missing or different one gives `message_mismatch`.
- If you pass an `address`, the service must return the signing address in
  `address`: a missing or different one gives `address_mismatch`.
- A `null` message adds the warning `payload_not_checked`.

### Use your own verifier

Implement `SignatureVerifierInterface` to plug in any verification backend:

```php
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

final readonly class MyCustomVerifier implements SignatureVerifierInterface
{
    public function verify(VerifySignatureCommand $command): VerificationResult
    {
        // your verification logic here
    }
}
```

### Handle errors

Every call to `verify()` returns a `VerificationResult`. Check `$result->valid`
and inspect `$result->error_code` on failure:

| Error code                   | Meaning                                      |
|------------------------------|----------------------------------------------|
| `cli_invalid_json`           | CLI returned non-JSON output                 |
| `cli_no_output`              | CLI produced no output                       |
| `invalid_signature`          | Signature did not pass verification          |
| `invalid_verifier_response`  | Remote service returned an unexpected response |
| `message_mismatch`           | Signature is valid, but over another payload |
| `malformed_input`            | Not valid hex (native, CLI), CBOR or COSE (native) |
| `unsupported_key`            | Key is not an Ed25519 COSE_Key, or `kid` differs (native) |
| `unsupported_algorithm`      | Protected header does not use EdDSA (native) |
| `hashed_payload`             | Payload is hashed, which CIP-30 never does (native) |
| `address_invalid`            | Header address is not a Shelley address (native), or the expected address is not valid Bech32 (CLI) |
| `address_key_mismatch`       | Public key does not belong to the header address (native) |
| `script_address`             | Header address has a script credential (native) |
| `address_mismatch`           | Signing address differs from the expected one, or is missing in a remote response |
| `network_mismatch`           | Address is on another network (native) |
| `verifier_unreachable`       | Remote service could not be reached          |

```php
use lloc\CardanoSignatureVerifier\VerificationErrorCode;

if (!$result->valid) {
    // $result->error_code is a VerificationErrorCode enum
    match ($result->error_code) {
        VerificationErrorCode::VERIFIER_UNREACHABLE => retry(),
        default => error_log($result->error_code->value),
    };

    foreach ($result->warnings as $warning) {
        echo "Warning: {$warning}";
    }
}
```

## Addresses

`Address` parses Shelley-era Cardano addresses (CIP-19) from Bech32 or raw bytes,
without any dependency:

```php
use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;

try {
    $address = Address::from_bech32('addr1qx2fxv2umy...');
} catch (InvalidAddress $exception) {
    // $exception->reason is an InvalidAddressReason enum
}

$address->type;                          // AddressType::BASE
$address->is_mainnet();                   // true
$address->payment?->hash;                // 28 raw bytes
$address->reward_address()?->to_bech32();  // stake1u...
```

- Types: base, pointer, enterprise and reward addresses, mainnet and testnet.
  Byron addresses are rejected.
- `reward_address()` derives the stake address of a base address. Pointer and
  enterprise addresses have none.
- `KeyHash::from_public_key()` returns the Blake2b-224 hash of an Ed25519 key,
  to compare a public key with a credential.

## WP-CLI

Register the command in your plugin with the verifier of your choice:

```php
use lloc\CardanoSignatureVerifier\Cli\VerifyCommand;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('crypto verify', new VerifyCommand(new NativeVerifier()));
}
```

```shell
wp crypto verify <signature> <public-key> [--address=<address>] [--message=<message>]
```

## Copyright and License

This package is [free software](https://www.gnu.org/philosophy/free-sw.en.html) distributed under
the terms of the GNU General Public License version 2 or (at your option) any later version. For the
full license, see [LICENSE](./LICENSE).

## Contributing

All feedback, bug reports and pull requests are welcome.
