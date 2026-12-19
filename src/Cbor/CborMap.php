<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cbor;

/**
 * A CBOR map with integer or text keys.
 *
 * A PHP array would merge the integer key 1 and the text key "1", so the
 * entries are kept as pairs.
 */
final readonly class CborMap
{
    /**
     * @param list<array{int|string, mixed}> $entries
     */
    public function __construct(private array $entries)
    {
        $seen = [];

        foreach ($entries as [$key]) {
            $id = (is_int($key) ? 'i:' : 's:') . $key;

            if (isset($seen[$id])) {
                throw new CborException('Duplicate map key.');
            }

            $seen[$id] = true;
        }
    }

    public function has(int|string $key): bool
    {
        foreach ($this->entries as [$entryKey]) {
            if ($entryKey === $key) {
                return true;
            }
        }

        return false;
    }

    public function get(int|string $key): mixed
    {
        foreach ($this->entries as [$entryKey, $value]) {
            if ($entryKey === $key) {
                return $value;
            }
        }

        return null;
    }
}
