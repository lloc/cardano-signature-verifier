# Spec: WordPress login with a Cardano wallet

Status: implemented in `lloc/cardano-wallet-login` (v0.1.0). Owner: @lloc.
Depends on: [native-verifier.md](native-verifier.md), [address.md](address.md).

## Goal

Users log in to WordPress by signing a challenge with a CIP-30 browser wallet.
No password, no transaction, no chain access, no third-party API. The identity
is the user's **reward (stake) address**, which stays the same across all
payment addresses of a wallet account.

A wallet can hold several accounts. CIP-1852 derives one stake key per account
(`m/1852'/1815'/account'/2/0`), so every account has its own stake address and
is its own identity. Whoever switches to another account in the wallet logs in
as another user, or not at all, unless they linked both stake addresses.

## Non-goals (v1)

Token gating, payments, delegation, NFT checks. Acting as an OpenID Connect
provider for other sites (see "Later: SSO adapter").

## Flow

```
Browser                        WordPress                         Wallet
  | POST /challenge  ------------>|                                 |
  |<----- payload, nonce ---------|  store nonce (5 min, single use)|
  | enable(), getRewardAddresses() ------------------------------->|
  | signData(rewardAddr, payload) -------------------------------->|
  |<---------------------------------------- { signature, key } ---|
  | POST /login {signature, key} >|  NativeVerifier + checks        |
  |<----- auth cookie / error ----|                                 |
```

## Design

### A. Challenge (structured payload, based on CIP-93)

`POST /wp-json/cardano-wallet-login/v1/challenge` with `action` = `login` or
`link`. The server answers with a JSON payload, which the wallet signs as UTF-8
bytes:

```json
{
  "uri": "https://example.com/wp-json/cardano-wallet-login/v1/login",
  "action": "login",
  "actionText": "Log in to example.com",
  "domain": "example.com",
  "network": 1,
  "timestamp": 1797700000,
  "nonce": "b64url, 16 random bytes"
}
```

- Fields `uri`, `action`, `actionText`, `timestamp` follow CIP-93; `domain`,
  `network` and `nonce` are additions that CIP-93 allows.
- `actionText` is translated (`__()`), so the wallet shows a readable text.
- The nonce is stored server-side for 5 minutes with: action, creation time,
  and a hash of a random **pre-session cookie** (`HttpOnly`, `Secure`,
  `SameSite=Lax`) set with the challenge. This binds the challenge to the
  browser that asked for it and blocks login CSRF.
- Storage: a transient per nonce is enough for one server. With a persistent
  object cache, use `wp_cache_add()` for the single-use check (atomic); without
  one, only the request whose delete removes the row may continue.

### B. Login

`POST /wp-json/cardano-wallet-login/v1/login` with `signature` and `key` (hex).

1. `NativeVerifier` with `message: null` and the site's network. Any error:
   generic "login failed" to the client, the error code to the log.
2. `stake_key_signed` must be true. A base or enterprise address signature is
   rejected in v1 (see Decisions).
3. Decode the payload as JSON (max 1 KiB). Check: `uri` equals this endpoint,
   `action` equals `login`, `domain` equals `wp_parse_url( home_url(), PHP_URL_HOST )`,
   `network` equals the site's setting, `timestamp` not older than 5 minutes and
   not more than 60 seconds in the future.
4. Consume the nonce: it must exist, match the action and the pre-session
   cookie, and is deleted in the same step. A second use fails.
5. Find the user by user meta `cardano_wallet_login_stake` (Bech32). Exactly one
   match, otherwise fail.
6. Respect existing blocks: run the `wp_authenticate_user` filter with the
   user, so plugins that lock accounts still apply. The `authenticate` filter
   expects a password and is not run, so its core check is repeated: on a
   multisite, refuse users flagged as spam (`is_user_spammy()`).
7. `wp_set_auth_cookie()`, `do_action( 'wp_login', ... )`, delete the
   pre-session cookie.

### C. Linking and unlinking

- Profile screen: "Connect Cardano wallet". Same flow with `action` = `link`,
  only for a logged-in user, nonce bound to the user ID as well.
- One stake address belongs to at most one user (checked before and after
  saving, so two links at the same time cannot both succeed).
- A user can link several stake addresses (multiple meta values).
- Unlinking: `DELETE /link` with `user_id` and `stake_address`, from the
  profile screen. REST cookie auth requires the `wp_rest` nonce, and the
  current user needs `edit_user` on that user, so administrators can unlink
  for others. Only the owner can link, because linking needs their signature.
- No self-registration: an unknown stake address logs in no one. It comes only
  if sites need it ([decisions.md](decisions.md)).

### D. Front end

- Plain script, no framework and no build step (decided 2026-12-25): uses
  `wp.apiFetch` and `wp.i18n`, tested with `node --test` without npm packages.
  The block is PHP-only (WordPress 7.0), so it needs no build either.
- Detect wallets via `window.cardano.*` (CIP-30), list those present, call
  `enable()`, `getRewardAddresses()`, `signData()`.
- Check `getNetworkId()` against the site's network before asking for a
  challenge; use the first entry of `getRewardAddresses()`.
- Buttons on `wp-login.php` (`login_form`), in a block, and in the WooCommerce
  login form (`woocommerce_login_form`). No shortcode for now
  ([decisions.md](decisions.md)). The login
  page passes `redirect_to`; the server accepts it only on the site and runs
  the `login_redirect` filter, as `wp-login.php` does.
- Login requests go through plain `fetch()` without the `wp_rest` nonce: in a
  cached page the nonce may have expired. Linking uses `wp.apiFetch`.
- Wallets can be injected late, so the script keeps looking for a few seconds
  and adds a button for each new one.
- Wallet icons only as inline `data:image/...`, so a wallet cannot make the
  page load a remote image.
- Handle `DataSignError` codes: `UserDeclined` (3) quietly, others with a
  message.

### E. Multisite

- Network-activated. User meta is network-wide, so a linked wallet works on
  every site the user belongs to; site membership is checked by core as usual.
- Settings (network, excluded roles) live in network options. `domain` in the challenge is the current site's host.

### F. Security

- Rate limit `/challenge` per IP (10 per minute, filter
  `cardano_wallet_login_rate_limit`, `0` turns it off), answering `429`. Each
  challenge is a stored row, so this bounds anonymous writes. `/login` stores
  nothing and needs a challenge, so the limit on `/challenge` covers it.
- Network option `cardano_wallet_login_excluded_roles` (filter of the same
  name): roles that may not log in with a wallet alone (default: none). On a
  multisite a role on any site of the user counts, because the login cookie is
  valid on all of them. Sites with 2FA plugins can exclude `administrator`, which
  also excludes super admins. Without Two Factor they cannot link a wallet
  either; with it they can, for the second factor (F2). Settings screen under
  Network Admin, Settings (Settings on a single site).
- Never trust an address sent by the client. The only identity is the stake
  address derived from the verified signature (native verifier step 7).
- Log failed attempts with the error code, without the signature.

### F2. Second factor (option)

For roles where a wallet should not replace the password (default suggestion:
`administrator`), the wallet can act as a **second factor**: password first,
then a challenge with `action` = `2fa`, bound to the user who just passed the
password step. Built as a provider for the Two Factor plugin
(`WordPress/two-factor`), so sites keep one 2FA setup:

- Registered through `two_factor_providers` under the key
  `Cardano_Wallet_Login_Two_Factor` (no namespace: Two Factor sends the key
  through forms and user meta), mapped to the class with
  `two_factor_provider_classname_{key}`. Loaded only by Two Factor.
- `authentication_page()` issues the challenge and puts its payload into the
  form; the script signs it with the reward address, fills two hidden fields
  and submits. The `uri` in the payload is
  `site_url( 'wp-login.php?action=validate_2fa', 'login_post' )`.
- No pre-session cookie: Two Factor's own login nonce (hashed, 10 minutes)
  binds the form to the browser and is checked before the provider runs,
  together with its rate limit.
- `validate_authentication()` verifies signature, payload and challenge and
  requires a stake address linked to that user. Excluded roles do not apply
  here: the second factor is meant for them.
- `is_available_for_user()`: at least one linked wallet.
- Excluded roles block only the wallet-only login. While Two Factor is
  active they can still link a wallet, and the profile says it works as a
  second factor.

### G. Privacy

- A stake address is public on chain. Linking it to an account links the
  account to the wallet's holdings and history, so it is personal data.
- Personal data exporter and eraser (`wp_privacy_personal_data_*`), one page
  each: the exporter lists the stake addresses, the eraser unlinks them.
- Deleting the plugin removes all linked stake addresses and the settings.
- Suggested text for the privacy policy (`wp_add_privacy_policy_content()`).
- The plugin sends no data to third parties.

### H. Extension points

Filters: `cardano_wallet_login_allowed_user`, `..._rate_limit`,
`..._excluded_roles`. Actions: `..._linked`, `..._unlinked`, `..._failed`. No
filters on the challenge payload or its TTL ([decisions.md](decisions.md)).

## Later: SSO adapter

The plugin can become an identity source for other sites: either as an
OpenID Connect provider (the wallet login as the authentication step), or via an
interface that other SSO plugins call. Own code only; employer code such as
an existing SSO core is not reused.

## Tests

- PHP unit tests (PHPUnit, Brain Monkey): payload checks (every field, every
  boundary), nonce single use, cookie binding, user lookup, linking conflicts,
  roles, the Two Factor provider, the WP-CLI command.
- Script tests with `node --test`, without npm packages.
- By hand in wp-env with Lace on preprod: login, linking, removal, settings,
  second factor.
- Not yet: an automated end-to-end test with a mocked `window.cardano`.

## Decisions

- 2026-12-19: v1 accepts only signatures made with the reward address
  (`stake_key_signed`). A base address signature proves the payment key, not the
  stake key. Revisit a fallback only if the wallet test matrix shows that a
  target wallet cannot sign with the reward address.
- 2026-12-27: Self-registration is not in v1; 2FA is a provider for the Two
  Factor plugin; settings use the Settings API. See [decisions.md](decisions.md).

## Open questions

1. Show which wallets display `actionText` (CIP-93 adoption)?
2. Plugin name and slug on WordPress.org.
3. Should the challenge also work for other actions later (for example "publish
   as verified author" for Publika)?

## Links

- CIP-30, wallet bridge: <https://cips.cardano.org/cip/CIP-30>
- CIP-93, authenticated web3 HTTP requests: <https://cips.cardano.org/cips/cip93/>
- Cardano developer guide, wallet authentication:
  <https://developers.cardano.org/docs/developers/curriculum/dapps/wallet-authentication/>
- CardanoPress changelog (account takeover fix in 1.36.1):
  <https://wordpress.org/plugins/cardanopress/#developers>
