# Architecture decisions

Decisions that cover more than one spec, as they stand today. Decisions about
a single building block stay in its spec, under "Decisions".

## Packages

```
lloc/cardano-address            pure PHP, no dependencies but ext-sodium
        ▲               ▲
        │               │
lloc/cardano-signature-verifier   (later) chain provider, payment verification
        ▲
        │
lloc/cardano-wallet-login       WordPress plugin, the only place with WordPress
```

- `lloc/cardano-address`: `Address`, `AddressType`, `Bech32`, `Credential`,
  `CredentialType`, `InvalidAddress`, `InvalidAddressReason`, `KeyHash`, in
  `lloc\CardanoAddress`. Its own package, so that payment verification can use
  addresses without depending on the verifier.
- `lloc/cardano-signature-verifier` requires `lloc/cardano-address`. It has no
  WordPress code: no WordPress functions, no WP-CLI, no WordPress stubs or
  Brain Monkey in development. WPCS is only the coding standard.
- The plugin requires `lloc/cardano-address` directly, because it uses
  `Address` itself (settings, composition root). It does not rely on the
  verifier pulling it in.
- Both libraries are on Packagist. GitHub's Packagist integration updates them
  on every push and tag.

## Verifier backends

Two implementations of `SignatureVerifierInterface`:

- **`NativeVerifier`**, the one to use: pure PHP, no binary, no service, no
  chain access ([native-verifier.md](native-verifier.md)).
- **`RemoteHttpVerifier`** for an external verification service. It sends the
  request through a PSR-18 client with PSR-17 factories, and checks the answer
  again instead of trusting it. The timeout belongs to the client.
  `psr/http-client` and `psr/http-factory` are in `suggest` and `require-dev`,
  not in `require`: they pull in `psr/http-message`, and WordPress plugins that
  ship its 1.x and 2.x side by side break each other, because WordPress has one
  global class space. The plugin does not use this backend, so it must not
  carry these packages.

No backend around the `cardano-signer` binary. `cardano-signer` 1.35.0 accepts
a key whose hash appears anywhere in the address: a signature by an attacker's
stake key was valid for an address with a victim's payment credential, and for
script addresses. `NativeVerifier` rejects both, and a test covers the mixed
address. A binary backend also needs shell access and checks less.

Reference for the native verifier: the 15 signatures of the Cardano
Foundation's `cardano-verify-datasignature` test suite and the Lace fixtures
from preprod. There is no automatic comparison with a second implementation.

Breaking changes in 0.4.0: `CardanoSignerCliVerifier`, the error codes
`cli_invalid_json` and `cli_no_output`, the public constants
`NativeVerifier::MAX_SIGNATURE_HEX` and `NativeVerifier::MAX_KEY_HEX`, and the
public method `NativeVerifier::hex_to_bytes()` are gone.

## Wallet login

The core: the identity is the stake address from the verified signature; the
challenge is bound to browser, action and, where needed, user. The features
below build on that without changes to the core.

### Settings with the Settings API

One settings page (Network Admin, Settings; Settings on a single site) built
with the Settings API. Not DataForm: `/wp/v2/settings` does not expose network
options, so it would need its own endpoint. Holds the network (mainnet or
testnet) and the excluded roles.

### No self-registration

Wallets cost nothing, and the rate limit only bounds challenges per IP. Without
an anti-spam story, wallet sign-up invites mass accounts. Self-registration
comes only if sites need it, together with the special cases that matter
(captcha, roles, email).

### Second factor as a Two Factor provider

No own 2FA system. The wallet is a provider for the Two Factor plugin
(`WordPress/two-factor`). Its login step renders a form and validates it on
submit: the challenge goes into the page, bound to the user who just passed
the password step; the script signs and fills hidden fields; the provider
calls `WalletAuthenticator` with the action `2fa`. Details in
[wallet-login.md](wallet-login.md), F2.

### Composition root by hand

No dependency injection container. `Plugin::create()` is the composition root,
split into one small factory method per area.

### No filters on the challenge payload and TTL

A filter on the signed payload is a source of errors more than a feature, and
the 5 minute TTL needs no tuning.

### WP-CLI in the plugin

`wp cardano-wallet-login verify` checks a signature with the same
`NativeVerifier` and network as the login. It lives in the plugin because it
needs WordPress.

### Translations with lloc/composer-i18n-scripts

`.pot`, `.po`, `.mo` and the JSON files for the script come from
`lloc/composer-i18n-scripts`. Languages: German and Italian.

### No build step: PHP-only block

WordPress 7.0 registers blocks from PHP alone (`supports.autoRegister` with a
`render_callback`); the editor shows a server-side preview. The login block
has no settings, so it needs nothing more. The plugin therefore requires
WordPress 7.0 and has no build step: no `package.json`, no npm in CI, no
`build/` folder. A build comes only when a block needs its own editor UI.

Links: [PHP-only block registration](https://make.wordpress.org/core/2026/03/03/php-only-block-registration/),
[Trac #64639](https://core.trac.wordpress.org/ticket/64639).

### No shortcode

A shortcode stays in post content and can never be removed without breaking
pages. The block covers block themes; hooks cover login forms:
`wp-login.php` (`login_form`) and WooCommerce (`woocommerce_login_form`, on My
Account and the checkout). A shortcode follows only if a page builder needs
one; since the block renders on the server, it would be a thin alias.
