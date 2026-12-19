<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\KeyHash;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;

class KeyHashTest extends AbstractTestCase {

	public function test_payment_key_hash_matches_cip19_vector(): void {
		$key     = Bech32::decode( Cip19Vectors::PAYMENT_KEY )['data'];
		$address = Address::from_bech32( Cip19Vectors::MAINNET['type-06'] );

		$this->assertSame( $address->payment?->hash, KeyHash::from_public_key( $key ) );
	}

	public function test_stake_key_hash_matches_cip19_vector(): void {
		$key     = Bech32::decode( Cip19Vectors::STAKE_KEY )['data'];
		$address = Address::from_bech32( Cip19Vectors::MAINNET['type-14'] );

		$this->assertSame( $address->stake?->hash, KeyHash::from_public_key( $key ) );
	}

	public function test_rejects_wrong_key_length(): void {
		$this->expectException( \InvalidArgumentException::class );

		KeyHash::from_public_key( str_repeat( "\0", 31 ) );
	}
}
