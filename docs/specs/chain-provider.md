# Spec: Chain provider (read access to Cardano)

Status: draft, not started. Owner: @lloc. Repository: open (working name
`lloc/cardano-chain`).

## Goal

One small PHP interface for the chain data a WordPress site needs, with
replaceable adapters. Consumers (payment verification, later token gating)
never talk to a provider API directly. When a provider shuts down, only an
adapter changes.

The interface is **read-only**. Transactions are submitted by the customer's
wallet (CIP-30 `submitTx`), so the server never needs to submit.

## Why

- Blockfrost, the most used provider, closes its mainnet API on 31 January
  2027 and recommends Demeter (TxPipe), which offers a Blockfrost-compatible
  API without webhooks.
- Koios is a distributed, open-source public query layer.
- An own node is too heavy for a small VPS: 24 GB RAM or more recommended,
  about 500 GB SSD, chain growth of roughly 8 to 12 GB per month.

So: start with hosted providers behind one interface, keep an own node
(Ogmios and Kupo) as a later adapter.

## Proposed solution

### A. Interface

```php
interface ChainProvider
{
    public function network(): int;                      // Address::NETWORK_*
    public function tip(): ChainTip;
    public function transaction(string $hash): ?Transaction;

    /**
     * Hashes of transactions that touch the address, oldest first,
     * starting after the given block height.
     *
     * @return list<string>
     */
    public function transactionsAt(Address $address, int $afterBlockHeight): array;
}
```

### B. Value objects

```php
final readonly class ChainTip {
    public int $blockHeight;
    public int $slot;
    public int $time;          // Unix seconds
}

final readonly class Transaction {
    public string $hash;
    public int $blockHeight;
    public int $time;
    public bool $valid;        // false: failed script validation, collateral spent
    /** @var list<TransactionOutput> */
    public array $outputs;
    /** @var array<int, mixed> label => decoded JSON metadata */
    public array $metadata;
}

final readonly class TransactionOutput {
    public Address $address;
    public int $lovelace;
    /** @var array<string, int> "policyIdHex.assetNameHex" => quantity */
    public array $assets;
}
```

Amounts are integers (lovelace, token units), never floats. Unconfirmed
transactions are not returned: `transaction()` returns null until the
transaction is in a block.

### C. Adapters

| Adapter | Calls (to verify against the current API docs) | Auth |
| --- | --- | --- |
| `KoiosProvider` | `GET /tip`, `POST /tx_info`, `POST /address_txs` | optional bearer token |
| `DemeterProvider` | Blockfrost-compatible: `/blocks/latest`, `/txs/{hash}`, `/txs/{hash}/utxos`, `/txs/{hash}/metadata`, `/addresses/{address}/transactions` | project key |
| later: `KupoProvider` | own Ogmios and Kupo | none (local) |

- Each adapter maps the provider's JSON to the value objects and nothing else.
- A shared contract test suite runs against every adapter with recorded
  fixtures, so all adapters behave the same.

### D. HTTP

The library does not depend on WordPress. Adapters take a small
`HttpClient` interface; the package ships `WpHttpClient` (WordPress HTTP API)
and the tests use a fake. Timeout default 10 seconds.

### E. Failover and consistency

- `FallbackProvider` wraps a list of providers and uses the next one on
  `ProviderUnavailable`.
- Confirmation depth is always computed with `tip()` and `transaction()` from
  the **same** provider, never mixed. `FallbackProvider` therefore switches
  per call sequence, not per call.
- Exceptions: `ProviderUnavailable` (network, 5xx, rate limit) and
  `ProviderResponseInvalid` (unexpected JSON). Not found is `null`, not an
  exception.

### F. Caching

- `tip()`: cache a few seconds.
- A transaction deeper than a configurable depth (default 100 blocks) is
  immutable: cache it permanently.
- The cache is injected (`CacheInterface`); the WordPress side uses
  transients or the object cache.

### G. Secrets

API keys come from configuration, are never logged and never sent to the
browser.

## Tests

- Contract suite per adapter on recorded preprod fixtures: tip, a payment
  transaction with metadata, a transaction with native assets, a failed
  script transaction, an unknown hash, paging on `transactionsAt()`.
- `FallbackProvider`: switch on `ProviderUnavailable`, no switch on `null`.

## Open questions

1. Koios free tier: rate limits and whether a token is needed for a shop.
2. Demeter pricing for small shops.
3. Should `transactionsAt()` take a stake address too (all addresses of a
   wallet)? Not needed for payments with one merchant address.

## Links

- Blockfrost shutdown and Demeter: <https://getblock.io/blog/blockfrost-shutdown-cardano-migration/>
- Koios: <https://www.koios.rest/>, API docs: <https://api.koios.rest/>
- Node hardware: <https://cherryservers.com/blog/cardano-node>,
  <https://yggdrasil-node.github.io/Cardano-node/manual/installation/>
