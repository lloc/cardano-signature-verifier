# Specs

Building blocks for using Cardano wallets in WordPress without a single
third-party provider. Where each spec lives is decided when the repositories
are built; for now they are collected here.

## Two halves

- **Login** needs no chain access: a signature is verified offline.
- **Payments** need chain data: the shop has to see a confirmed transaction.
  That data comes through a replaceable `ChainProvider`.

```
                 address ──┬── native-verifier ── wallet-login (WordPress)
                           │
 chain-provider ───────────┴── payment-verification ── woocommerce-gateway

 shared wallet JS package ──── wallet-login, woocommerce-gateway
```

## Specs, in build order

1. [address.md](address.md): parse and encode Cardano addresses (CIP-19,
   Bech32). Implemented (#16), now its own package `lloc/cardano-address`.
2. [native-verifier.md](native-verifier.md): verify CIP-30 `signData`
   signatures in pure PHP (CIP-8, COSE_Sign1, Ed25519). Implemented (#18).
3. [wallet-login.md](wallet-login.md): WordPress login with a Cardano wallet,
   optionally as a second factor.
4. [chain-provider.md](chain-provider.md): read-only chain access behind one
   interface (Koios, Demeter, later an own node).
5. [payment-verification.md](payment-verification.md): decide whether an
   order is paid; price quotes.
6. [woocommerce-gateway.md](woocommerce-gateway.md): WooCommerce payment
   gateway on top of 4 and 5.

Decisions across specs: [decisions.md](decisions.md).

## Roadmap

Status 2026-12-27.

Done:

- Specs for all six building blocks.
- CLI backend checks the signed payload (#13); remote error codes map to the
  enum (#14).
- Address parsing (#16), native verifier (#18), switch to the WordPress Coding
  Standards with a snake_case API (#18).
- Wallet fixtures from Lace on preprod (reward and base address): the native
  verifier accepts both and finds the same stake address.
- `cardano-wallet-login` MVP: login buttons and profile screen, tested by hand
  with Lace on preprod.
- First release `v0.1.0`: PHP 8.3 to 8.6, PHPStan level 10.
- `cardano-wallet-login`: rate limit, privacy exporter and eraser, privacy
  policy text, excluded roles; CI builds `main` from `dev`.
- Architecture review: [decisions.md](decisions.md).
- `cardano-wallet-login` v0.1.0 (2026-12-27): wallet login, profile,
  settings, block, WooCommerce login form, second factor for Two Factor,
  German and Italian. Verifier v0.2.0.
- `Address` moved to `lloc/cardano-address`, verifier free of WordPress, v0.3.0
  (#37).
- CLI backend removed ([decisions.md](decisions.md)).

Next:

1. **Hardware wallets (Ledger).** Reports say the Ledger Cardano app signs
   CIP-8 messages only up to 31 bytes; the login challenge is a JSON payload
   of about 250 bytes. If Ledger signs a hash instead (`hashed: true`), the
   native verifier rejects it with `hashed_payload` by design, so a Ledger
   login fails today. First test with a Ledger through Lace or Eternl on
   preprod: a short and a long message, and what the device displays. Then
   decide between a challenge of at most 31 bytes (nonce only, the rest kept
   on the server) and accepting a hashed payload (the browser sends the
   nonce, the server rebuilds and hashes the expected payload, the verifier
   gets a mode with an expected payload).
2. More wallet fixtures: Eternl first (the most used alternative to Lace),
   then Yoroi and Vespr; check that the same seed gives the same stake
   address across wallets, also with Eternl's multiple accounts.
3. Mobile wallets on desktop sites (CIP-45 or WalletConnect): today the
   plugin finds only browser extensions through `window.cardano`.
4. Self-registration, only if there is a need ([decisions.md](decisions.md), 3).

Later:

5. Chain provider (Koios, Demeter).
6. Payment verification and price quotes.
7. WooCommerce gateway.

Before a payment goes live: bookkeeping and tax treatment of crypto receipts
(and whether MiCA applies) checked with the tax adviser; price API chosen by its
terms of use.

## Not specified yet

- **Shared wallet JS package:** CIP-30 discovery and `enable()`, `signData`
  for login, transaction building (with a maintained builder such as the
  Evolution SDK), `signTx`, `submitTx`.
- **Per-order addresses** for customers without a dApp wallet (BIP32-Ed25519
  public derivation in PHP).
- **Token gating** (access by native asset), on top of the chain provider.
