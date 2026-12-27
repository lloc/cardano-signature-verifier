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
   Bech32). Implemented (#16).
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

Next:

1. `cardano-wallet-login`, in the order of [decisions.md](decisions.md):
   settings screen, translations, block and WooCommerce login form (no build
   step, no shortcode) are done; the 2FA provider for Two Factor is built and
   needs a test with a real wallet. Self-registration only if there is a
   need.
2. More wallet fixtures (Eternl, a hardware wallet) when available.

Later:

4. Move `Address` into `lloc/cardano-address`.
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
