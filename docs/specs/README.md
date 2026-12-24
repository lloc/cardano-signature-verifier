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

## Roadmap

Status 2026-12-24.

Done:

- Specs for all six building blocks.
- CLI backend checks the signed payload (#13); remote error codes map to the
  enum (#14).
- Address parsing (#16), native verifier (#18), switch to the WordPress Coding
  Standards with a snake_case API (#18).

Next:

1. Wallet fixtures from Lace or Eternl (reward and base address, fresh preprod
   test wallet) for the native verifier tests.
2. First release of this package. There is no tag yet, so the API change in #18
   needs no major bump: `1.0.0` once the wallet fixtures are in, `0.1.0` before.
3. `cardano-wallet-login`, own repository: the MVP, no chain access. The small
   CIP-30 script for `signData` lives in the plugin until the checkout needs a
   shared package.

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
