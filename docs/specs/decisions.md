# Architecture decisions

Decisions that cover more than one spec. Decisions about a single building
block stay in its spec, under "Decisions".

## 2026-12-27: Review before the next wallet login features

Context: `cardano-signature-verifier` 0.1.0 is released, and the
`cardano-wallet-login` MVP works with Lace on preprod (login, linking,
privacy tools, excluded roles). Before block and shortcode, translations,
self-registration and 2FA, we checked whether the architecture carries them.

Result: the core stays as it is. The identity is the stake address from the
verified signature; the challenge is bound to browser, action and, where
needed, user. All four features build on that without changes to the core.

### 1. Build step with the block

Superseded on 2026-12-27, see "No build step: PHP-only block" below.

### 2. Settings screen with the Settings API

One network settings page (Network Admin, Settings; Settings on a single site)
built with the Settings API. Not DataForm for now: `/wp/v2/settings` does not
expose network options, so it would need its own endpoint. Holds the network
(mainnet or testnet), the excluded roles, and later the 2FA options.

### 3. Self-registration: not in v1

Wallets cost nothing, and the rate limit only bounds challenges per IP. Without
an anti-spam story, wallet sign-up invites mass accounts. Self-registration
stays out of v1. We find out first whether sites need it, and which special
cases (captcha, roles, email) matter.

### 4. Second factor as a Two Factor provider

No own 2FA system. The wallet becomes a provider for the Two Factor plugin
(`WordPress/two-factor`). Its login step renders a form and validates it on
submit, which fits better than REST: the challenge goes into the page, bound
to the user who just passed the password step; the script signs and fills
hidden fields; the provider calls `WalletAuthenticator` with the action `2fa`.
To be checked against the current provider API before building.

### 5. Composition root by hand, split into factory methods

No dependency injection container. `Plugin::create()` stays the composition
root, split into one small factory method per area (login, REST, UI, privacy)
as it grows.

### 6. WordPress adapters stay in the verifier for now

`RemoteHttpVerifier` (`wp_remote_post()`) and the WP-CLI command depend on
WordPress; the rest of the package does not. They stay for now and are
labelled as WordPress adapters. They move out when `Address` becomes
`lloc/cardano-address` and the packages are reorganised anyway.

Superseded on 2026-12-27: see "Split `Address` into `lloc/cardano-address`"
below.

### 7. No filters on the challenge payload and TTL

`cardano_wallet_login_challenge_payload` and `cardano_wallet_login_challenge_ttl`
are dropped from the spec. A filter on the signed payload is a source of
errors more than a feature, and the 5 minute TTL needs no tuning.

### 8. Translations with lloc/composer-i18n-scripts

`.pot`, `.po`, `.mo` and the JSON files for the script come from
`lloc/composer-i18n-scripts`. First languages: German and Italian.

### Order (as of the review)

1. Record these decisions (this file).
2. Settings screen, together with the factory methods (5).
3. Translations.
4. Block and shortcode, with the build step.
5. 2FA provider.
6. Self-registration, only if there is a need.

## 2026-12-27: No build step: PHP-only block

WordPress 7.0 registers blocks from PHP alone (`supports.autoRegister` with a
`render_callback`); the editor shows a server-side preview. The login block
has no settings, so it needs nothing more. `cardano-wallet-login` therefore
requires WordPress 7.0 and has no build step: no `package.json`, no npm in CI,
no `build/` folder. A build comes only when a block needs its own editor UI.

Links: [PHP-only block registration](https://make.wordpress.org/core/2026/03/03/php-only-block-registration/),
[Trac #64639](https://core.trac.wordpress.org/ticket/64639).

## 2026-12-27: No shortcode for now

A shortcode stays in post content and can never be removed without breaking
pages. The block covers block themes; hooks cover login forms:
`wp-login.php` (`login_form`) and WooCommerce (`woocommerce_login_form`, on My
Account and the checkout). A shortcode follows only if a page builder needs
one; since the block renders on the server, it would be a thin alias.


## 2026-12-27: Split `Address` into `lloc/cardano-address`

Context: decision 6 tied two steps together: moving `Address` into its own
package, and moving the WordPress adapters out of the verifier. We do both
now, before the chain provider, while the plugin is the only consumer.

### Three packages

```
lloc/cardano-address            pure PHP, no dependencies but ext-sodium
        ▲               ▲
        │               │
lloc/cardano-signature-verifier   (later) chain provider, payment verification
        ▲
        │
lloc/cardano-wallet-login       WordPress plugin, the only place with WordPress
```

- `lloc/cardano-address` 0.1.0: `Address`, `AddressType`, `Bech32`,
  `Credential`, `CredentialType`, `InvalidAddress`, `InvalidAddressReason`,
  `KeyHash`. Namespace `lloc\CardanoAddress`. Code and CIP-19 vectors move
  unchanged; only the namespace changes.
- `lloc/cardano-signature-verifier` 0.3.0 requires `lloc/cardano-address`
  `^0.1`. No `Address` classes of its own any more, no aliases for the old
  namespace (no external users yet).
- The plugin requires `lloc/cardano-address` directly too, because it uses
  `Address` itself (settings, composition root). It does not rely on the
  verifier pulling it in.

### `RemoteHttpVerifier` on PSR-18

- The constructor takes a PSR-18 `ClientInterface`, a PSR-17
  `RequestFactoryInterface` and `StreamFactoryInterface`, the endpoint, and an
  optional API key. JSON with `json_encode()`. A `ClientExceptionInterface`
  gives `VERIFIER_UNREACHABLE`; the response checks stay as they are.
- The timeout leaves the constructor: it belongs to the HTTP client.
- `psr/http-client` and `psr/http-factory` are in `suggest` and `require-dev`,
  not in `require`. Reason: they pull in `psr/http-message`, and WordPress
  plugins that ship different major versions of it (1.x and 2.x) break each
  other, because WordPress has one global class space. The plugin does not
  use the remote backend, so it must not carry these packages. Whoever uses
  `RemoteHttpVerifier` installs a PSR-18 client, for example Guzzle or
  `symfony/http-client`.
- Tests use `nyholm/psr7` and a small fake client.

### WP-CLI command into the plugin

- `lloc\CardanoSignatureVerifier\Cli\VerifyCommand` is removed. The plugin
  gets `lloc\CardanoWalletLogin\Cli\VerifyCommand`, registered as
  `wp cardano-wallet-login verify` when WP-CLI runs. It uses the same
  `NativeVerifier` as the login, with the network from the settings.
  `wp crypto verify` was too generic a name for a plugin.

### Consequences

- The verifier no longer needs WordPress for anything: `brain/monkey`,
  `mockery`, `phpstan-mockery` and `szepeviktor/phpstan-wordpress` leave its
  dev dependencies, `tests/phpstan/wp-cli.php` goes. WPCS stays as the coding
  standard.
- Both libraries are installed from GitHub (VCS repositories), not Packagist.
  Composer reads repositories only from the root package, so the verifier and
  the plugin each list `lloc/cardano-address` as a VCS repository. Publishing
  both libraries on Packagist would remove that, and is open.
- 2026-12-27, later: both libraries go on Packagist. The VCS repositories
  leave the `composer.json` of the verifier and the plugin; GitHub's Packagist
  integration updates the packages on every push and tag.
- Order of releases: `cardano-address` 0.1.0, then verifier 0.3.0, then the
  plugin. Decision 6 is superseded by this one.

## 2026-12-27: CLI backend removed

`CardanoSignerCliVerifier` is gone, with the error codes `cli_invalid_json` and
`cli_no_output` and the functional CI job. `cardano-signer` 1.35.0 accepts a key
whose hash appears anywhere in the address: a signature by an attacker's stake
key was valid for an address with a victim's payment credential, and for script
addresses. `NativeVerifier` rejects both. The backend needed a binary and shell
access, checked less, and had no user. Breaking change: release as 0.4.0.
