# Spec: WooCommerce payment gateway

Status: draft, not started. Owner: @lloc. Depends on:
[payment-verification.md](payment-verification.md),
[chain-provider.md](chain-provider.md), the shared wallet JS package (see
README). Working name: `cardano-woocommerce` (own repository).

## Goal

Customers pay a WooCommerce order with ADA (later: selected native assets)
from a CIP-30 browser wallet. The shop receives the payment directly to the
merchant's own address. No payment processor, no custody, no private key on
the server.

## Flow

```
Checkout     Order "pending" -> PaymentRequest + Quote stored on the order
Pay page     connect wallet -> build tx (outputs + CIP-20 reference)
             -> signTx -> submitTx -> POST tx hash (hint)
Order        "on-hold: awaiting confirmation"
Scheduler    PaymentVerifier::check() every minute
             PAID -> payment_complete( txHash )   UNDERPAID/LATE -> hold + note
             still NOT_FOUND at timeout -> cancel (configurable)
```

## Prior art (checked 2026-12-19)

| Plugin | Approach | State |
| --- | --- | --- |
| CardanoPress | toolbox: wallet login, token gating, ADA payments, delegation | active; built on Blockfrost |
| Ada Payments for WooCommerce | CIP-30 wallet builds and signs the transaction, funds go to the merchant address | 1.1.1, fewer than 10 active installs; needs Blockfrost, CoinAPI and CoinMarketCap keys |
| Sargapay | one payment address per order, derived from the wallet's xpub | 2.2.2, last update about a year ago, fewer than 10 installs; needs Blockfrost |
| Spoddano | customer sends ADA and enters the transaction ID, the merchant checks and completes by hand | classic checkout only |

What follows:

- Every automated plugin depends on Blockfrost, whose mainnet API closes on
  31 January 2027. A replaceable `ChainProvider` is the main difference.
- Usage is tiny everywhere, so there is no established standard to replace.
- Worth reading before implementing (both GPL): Sargapay for per-order
  addresses from an xpub, Ada Payments for building the transaction in the
  browser. Their plugin pages do not say whether payments are verified on chain
  automatically; that needs a look at the code.
- Lido Nation's original proposal for Ada Payments describes the same idea as
  [payment-verification.md](payment-verification.md): watch the address for
  the ADA amount plus metadata that identifies the order, then complete it.

Source code:

| Plugin | Repository |
| --- | --- |
| CardanoPress | <https://github.com/CardanoPress/cardanopress> |
| Ada Payments | <https://gitlab.lidonation.com/lidonation/adapayments> (own GitLab); Composer package `lido-nation/adapayments`, built on Laravel components (`illuminate/config`, `saloonphp/saloon`) |
| Sargapay | no public repository found; <https://plugins.svn.wordpress.org/sargapay/> |
| Spoddano | no public repository found; <https://plugins.svn.wordpress.org/wc-spoddano/> |

## Proposed solution

### A. Gateway

- `WC_Payment_Gateway` subclass, gateway ID `cardano`.
- Block checkout: `AbstractPaymentMethodType` integration plus a registered
  payment method in JS. Classic checkout supported as well.
- Declares HPOS compatibility; order data only through `WC_Order` methods.
- `process_payment()` creates the `PaymentRequest` and the quote, stores them
  as order meta, and redirects to the order-pay page with the wallet UI.

### B. Pay page

- Uses the shared wallet JS package: list CIP-30 wallets, `enable()`, check
  the network, build the transaction with a maintained transaction builder
  (candidate: Evolution SDK), `signTx()`, `submitTx()`.
- Shows amount, rate, quote countdown, and a link to the transaction on an
  explorer once submitted.
- Quote expired before signing: get a new quote on the same order.
- `POST /wp-json/cardano-woocommerce/v1/orders/{id}/tx` with the hash and the
  order key. The hash is only a hint (see payment verification principles).

### C. Confirmation

- Action Scheduler job per order, every minute while the order waits.
- Polling continues if the customer closes the tab: without a hint, the
  verifier scans the merchant address for the reference.
- `PAID` and `OVERPAID`: `$order->payment_complete( $txHash )`, transaction ID
  stored, order note with quantity, rate and confirmations.
- `UNDERPAID` and `LATE`: stay on hold with a clear note for the merchant.
- Timeout (default 60 minutes without a transaction): cancel, configurable.
- A transaction hash can complete only one order (unique check before
  completion, also inside the job, against races).

### D. Settings (per site)

| Setting | Notes |
| --- | --- |
| Network | mainnet or preprod |
| Receiving address | Bech32, validated with `Address`; must match the network |
| Accepted assets | ADA; optional native assets by policy ID and asset name |
| Minimum confirmations | default from payment verification |
| Quote validity | default 15 minutes |
| Price source | `QuoteProvider` adapter |
| Chain providers | order and API keys for the `FallbackProvider` |
| Order timeout | default 60 minutes |

The plugin never asks for a seed phrase or a private key, and says so in the
settings.

### E. Refunds

`process_refund()` is not supported. The merchant refunds from their wallet
and records it on the order with a refund in WooCommerce marked as manual.

### F. Bookkeeping

Each paid order keeps: transaction hash, received quantity, rate, rate source,
quote time, block time, and the fiat amount. This is the data an accountant
needs. How crypto receipts are booked and taxed (Italy, VAT, MiCA scope for
selling own goods) is to be clarified with the tax adviser before going live.

### G. Privacy

- Transaction hashes and addresses link the order to a public wallet history.
  Register a personal data exporter and eraser, add privacy policy text.
- The chain only sees the random reference, never order data.
- Chain provider calls contain addresses and hashes, nothing about the
  customer.

### H. Multisite

Settings per site: every shop has its own address and network. Network-wide
defaults for chain providers are optional.

## Out of scope (v1)

Customers without a dApp wallet, subscriptions, on-chain refunds, partial
payments, fiat-pegged pricing in a stablecoin other than the listed assets.

## Tests

- Unit: settings validation, status mapping, idempotency, timeout.
- Integration (wp-env with WooCommerce): full flow with a fake
  `ChainProvider`, HPOS on and off, block and classic checkout.
- E2E on preprod with a mocked or test wallet.

## Open questions

1. Plugin name and slug.
2. Minimum WooCommerce version (block checkout API).
3. Show the payment option only when a CIP-30 wallet is present in the
   browser, or always with a hint?
4. Native assets in v1, or ADA only?

## Links

- CardanoPress: <https://wordpress.org/plugins/cardanopress/>
- Ada Payments for WooCommerce: <https://wordpress.org/plugins/adapayments-for-woocommerce/>
- Sargapay: <https://wordpress.org/plugins/sargapay/>
- Spoddano: <https://wordpress.org/plugins/wc-spoddano/>
- Lido Nation proposal: <https://www.lidonation.com/ja/proposals/woocommerce-payments-plugin>
- `lido-nation/adapayments` on Packagist: <https://packagist.org/packages/lido-nation/adapayments>

- CIP-20: <https://cips.cardano.org/cip/CIP-20>
- CIP-30: <https://cips.cardano.org/cip/CIP-30>
- Evolution SDK: <https://intersectmbo.github.io/evolution-sdk/>
