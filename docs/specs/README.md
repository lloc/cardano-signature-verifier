# Specs

Building blocks for using Cardano wallets in WordPress without a third-party
chain API. Read and build in this order:

1. [address.md](address.md): parse and encode Cardano addresses (CIP-19, Bech32).
2. [native-verifier.md](native-verifier.md): verify CIP-30 `signData` signatures
   in pure PHP (CIP-8, COSE_Sign1, Ed25519).
3. [wallet-login.md](wallet-login.md): WordPress login with a Cardano wallet,
   built on 1 and 2. Moves to its own repository once work starts.

Out of scope for all three: chain queries, token gating, payments. Those need a
chain data provider and get their own spec when needed, behind an interface so
the provider stays replaceable.
