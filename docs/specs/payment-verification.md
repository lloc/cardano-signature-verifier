# Spec: Payment verification

Status: draft, not started. Owner: @lloc. Depends on:
[address.md](address.md), [chain-provider.md](chain-provider.md).
Repository: open.

## Goal

Decide from chain data whether an order is paid: right address, right amount,
right order, enough confirmations, in time. Pure logic on top of
`ChainProvider`, no WordPress, no keys. The WooCommerce gateway and any other
shop integration use it.

## Principles

- **The server holds no private key.** It only knows the merchant's receiving
  address. The customer's wallet builds, signs and submits the transaction.
- **The browser is never trusted.** A transaction hash reported by the browser
  is a hint where to look, nothing more. Every check runs on chain data.
- **Nothing personal goes on chain.** Metadata is public forever, so the order
  reference is a random token, never an order number, name or e-mail.

## Proposed solution

### A. Payment request

```php
final readonly class PaymentRequest {
    public string $reference;          // random, 16 bytes, base64url
    public Address $merchant;          // enterprise or base address
    public Amount $amount;             // lovelace or one native asset
    public int $expiresAt;             // Unix seconds, end of the price quote
    public int $createdAtBlockHeight;  // scan start
    public int $minConfirmations;      // default 10 (open question)
}

final readonly class Amount {
    public ?string $asset;             // null = ADA, else "policyIdHex.assetNameHex"
    public int $quantity;              // lovelace or token units
}
```

### B. Order reference in metadata (CIP-20)

The wallet transaction carries the reference under metadata label `674`
(CIP-20, message metadata):

```json
{ "674": { "msg": [ "pay:<reference>" ] } }
```

CIP-20 limits each string to 64 bytes; `pay:` plus a 22-character token fits.
The prefix lets one merchant address serve several integrations later.

### C. Matching

`PaymentVerifier::check( PaymentRequest $request, ?string $hintHash ): PaymentStatus`

1. **Candidates:** the hinted hash if given, otherwise
   `transactionsAt( merchant, createdAtBlockHeight )`, newest first, at most
   N (configurable) per run.
2. For each candidate, from the same provider:
   - `valid` is true (no failed script transaction).
   - Metadata `674.msg` contains `pay:<reference>`. Without it: not this order.
   - Sum of outputs **to the merchant address** in the requested asset.
   - Block time compared with `expiresAt`.
   - Confirmations = `tip.blockHeight - tx.blockHeight + 1`.
3. **Idempotency:** a transaction hash pays at most one request. The caller
   stores used hashes and passes a lookup (`isHashUsed`) to the verifier.

### D. Result

| Status | Meaning | Shop action |
| --- | --- | --- |
| `NOT_FOUND` | no transaction with the reference yet | keep waiting until timeout |
| `PENDING` | found, fewer confirmations than required | show "confirming" |
| `PAID` | found, amount ≥ requested, in time, confirmed | complete the order |
| `UNDERPAID` | confirmed, amount < requested | hold, manual review |
| `OVERPAID` | confirmed, amount > requested | complete, note the difference |
| `LATE` | confirmed, block time after `expiresAt` | hold, manual review (rate may have moved) |

Every status carries the transaction hash (if any), received quantity and
confirmations, so the shop can write a clear order note.

### E. Price quote

Fiat prices need a rate at checkout:

```php
interface QuoteProvider {
    /** Lovelace (or token units) for an amount in minor fiat units. */
    public function quote(int $fiatMinor, string $currency, ?string $asset): Quote;
}
```

- `Quote` holds quantity, rate, source and timestamp. The shop stores all of
  it on the order for bookkeeping (value in EUR at the time of payment).
- Round **up** to whole lovelace.
- Quote validity default 15 minutes (`expiresAt`).
- First adapter: one public price API, chosen when implementing; a second as
  fallback. Stablecoins (for example USDM or USDCx, both USD) need no quote
  against USD but still one against EUR.

## Out of scope (v1)

- Payments without a dApp wallet (manual transfer from an exchange or a wallet
  without CIP-30). Needs a unique address per order, derived from the
  merchant's account public key (BIP32-Ed25519 in PHP). Own spec later.
- Refunds on chain. The merchant refunds from their wallet.
- Partial payments in several transactions.

## Tests

- Fixtures (fake `ChainProvider`): exact payment, underpaid, overpaid, late,
  wrong asset, output to another address only, missing or foreign reference,
  failed script transaction, already used hash, hint pointing to an unrelated
  transaction.
- Confirmation counting at the boundary.
- Quote rounding.

## Open questions

1. Default confirmations: 10 blocks (about 3 to 4 minutes) as a starting value,
   configurable. To validate against current Cardano guidance.
2. Grace period after `expiresAt` for transactions submitted in time but
   included in a later block?
3. Which price APIs (terms of use for commercial shops)?

## Links

- CIP-20, transaction message metadata: <https://cips.cardano.org/cip/CIP-20>
- CIP-30, `signTx` and `submitTx`: <https://cips.cardano.org/cip/CIP-30>
- Stablecoins on Cardano: <https://defillama.com/stablecoins/cardano>
