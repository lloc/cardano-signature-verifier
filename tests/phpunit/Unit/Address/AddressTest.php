<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\AddressType;
use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\CredentialType;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\InvalidAddressReason;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AddressTest extends AbstractTestCase {

	/**
	 * Expected type, payment and stake credential type per CIP-19 vector.
	 */
	private const EXPECTED = array(
		'type-00' => array( AddressType::BASE, CredentialType::KEY, CredentialType::KEY ),
		'type-01' => array( AddressType::BASE, CredentialType::SCRIPT, CredentialType::KEY ),
		'type-02' => array( AddressType::BASE, CredentialType::KEY, CredentialType::SCRIPT ),
		'type-03' => array( AddressType::BASE, CredentialType::SCRIPT, CredentialType::SCRIPT ),
		'type-04' => array( AddressType::POINTER, CredentialType::KEY, null ),
		'type-05' => array( AddressType::POINTER, CredentialType::SCRIPT, null ),
		'type-06' => array( AddressType::ENTERPRISE, CredentialType::KEY, null ),
		'type-07' => array( AddressType::ENTERPRISE, CredentialType::SCRIPT, null ),
		'type-14' => array( AddressType::REWARD, null, CredentialType::KEY ),
		'type-15' => array( AddressType::REWARD, null, CredentialType::SCRIPT ),
	);

	/**
	 * @return array<string, array{string, string, int}>
	 */
	public static function vector_provider(): array {
		$cases = array();

		foreach ( Cip19Vectors::MAINNET as $name => $bech32 ) {
			$cases[ "mainnet {$name}" ] = array( $name, $bech32, Address::NETWORK_MAINNET );
		}

		foreach ( Cip19Vectors::TESTNET as $name => $bech32 ) {
			$cases[ "testnet {$name}" ] = array( $name, $bech32, Address::NETWORK_TESTNET );
		}

		return $cases;
	}

	#[DataProvider( 'vector_provider' )]
	public function test_parses_cip19_vector( string $name, string $bech32, int $network ): void {
		[$type, $payment, $stake] = self::EXPECTED[ $name ];

		$address = Address::from_bech32( $bech32 );

		$this->assertSame( $type, $address->type );
		$this->assertSame( $network, $address->network );
		$this->assertSame( $payment, $address->payment?->type );
		$this->assertSame( $stake, $address->stake?->type );
		$this->assertSame( $bech32, $address->to_bech32() );
		$this->assertSame( $bech32, Address::from_bytes( $address->bytes )->to_bech32() );
	}

	public function test_credentials_match_cip19_inputs(): void {
		$script      = Bech32::decode( Cip19Vectors::SCRIPT )['data'];
		$base        = Address::from_bech32( Cip19Vectors::MAINNET['type-00'] );
		$script_base = Address::from_bech32( Cip19Vectors::MAINNET['type-03'] );

		$this->assertSame( $script, $script_base->payment?->hash );
		$this->assertSame( $script, $script_base->stake?->hash );
		$this->assertNotSame( $base->payment?->hash, $base->stake?->hash );
	}

	/**
	 * @return array<string, array{string, string|null}>
	 */
	public static function reward_provider(): array {
		$mainnet = Cip19Vectors::MAINNET;
		$testnet = Cip19Vectors::TESTNET;

		return array(
			'base, key stake'    => array( $mainnet['type-00'], $mainnet['type-14'] ),
			'base, script stake' => array( $mainnet['type-02'], $mainnet['type-15'] ),
			'base, testnet'      => array( $testnet['type-01'], $testnet['type-14'] ),
			'reward itself'      => array( $mainnet['type-14'], $mainnet['type-14'] ),
			'pointer'            => array( $mainnet['type-04'], null ),
			'enterprise'         => array( $mainnet['type-06'], null ),
		);
	}

	#[DataProvider( 'reward_provider' )]
	public function test_reward_address( string $bech32, ?string $expected ): void {
		$reward = Address::from_bech32( $bech32 )->reward_address();

		$this->assertSame( $expected, $reward?->to_bech32() );
	}

	public function test_signing_credential(): void {
		$enterprise = Address::from_bech32( Cip19Vectors::MAINNET['type-06'] );
		$reward     = Address::from_bech32( Cip19Vectors::MAINNET['type-14'] );

		$this->assertSame( $enterprise->payment, $enterprise->signing_credential() );
		$this->assertSame( $reward->stake, $reward->signing_credential() );
	}

	public function test_is_mainnet(): void {
		$this->assertTrue( Address::from_bech32( Cip19Vectors::MAINNET['type-06'] )->is_mainnet() );
		$this->assertFalse( Address::from_bech32( Cip19Vectors::TESTNET['type-06'] )->is_mainnet() );
	}

	/**
	 * @return array<string, array{string, InvalidAddressReason}>
	 */
	public static function invalid_bytes_provider(): array {
		$hash    = str_repeat( "\x11", 28 );
		$pointer = InvalidAddressReason::INVALID_POINTER;
		$length  = InvalidAddressReason::INVALID_LENGTH;

		return array(
			'empty'               => array( '', InvalidAddressReason::EMPTY ),
			'byron'               => array( "\x82" . $hash, InvalidAddressReason::BYRON ),
			'unknown type'        => array( "\x91" . $hash, InvalidAddressReason::UNKNOWN_TYPE ),
			'network 2'           => array( "\x62" . $hash, InvalidAddressReason::UNSUPPORTED_NETWORK ),
			'base too short'      => array( "\x01" . $hash, $length ),
			'enterprise too long' => array( "\x61" . $hash . "\x00", $length ),
			'reward too short'    => array( "\xe1" . substr( $hash, 1 ), $length ),
			'pointer missing'     => array( "\x41" . $hash, $pointer ),
			'pointer two numbers' => array( "\x41" . $hash . "\x01\x02", $pointer ),
			'pointer open number' => array( "\x41" . $hash . "\x01\x02\x83", $pointer ),
			'pointer too long'    => array( "\x41" . $hash . str_repeat( "\x80", 29 ) . "\x01\x02\x03", $pointer ),
		);
	}

	#[DataProvider( 'invalid_bytes_provider' )]
	public function test_from_bytes_rejects( string $bytes, InvalidAddressReason $reason ): void {
		$this->assert_rejected( static fn (): Address => Address::from_bytes( $bytes ), $reason );
	}

	public function test_pointer_of_thirty_bytes_is_accepted(): void {
		$number  = str_repeat( "\x80", 9 ) . "\x01";
		$address = Address::from_bytes( "\x41" . str_repeat( "\x11", 28 ) . $number . $number . $number );

		$this->assertSame( AddressType::POINTER, $address->type );
	}

	public function test_from_bech32_rejects_hrp_for_other_network(): void {
		$bytes  = Address::from_bech32( Cip19Vectors::TESTNET['type-06'] )->bytes;
		$bech32 = Bech32::encode( 'addr', $bytes );

		$this->assert_rejected(
			static fn (): Address => Address::from_bech32( $bech32 ),
			InvalidAddressReason::HRP_MISMATCH
		);
	}

	public function test_from_bech32_rejects_stake_hrp_for_payment_address(): void {
		$bytes  = Address::from_bech32( Cip19Vectors::MAINNET['type-06'] )->bytes;
		$bech32 = Bech32::encode( 'stake', $bytes );

		$this->assert_rejected(
			static fn (): Address => Address::from_bech32( $bech32 ),
			InvalidAddressReason::HRP_MISMATCH
		);
	}

	/**
	 * @param callable(): Address  $parse
	 * @param InvalidAddressReason $reason
	 */
	private function assert_rejected( callable $parse, InvalidAddressReason $reason ): void {
		try {
			$parse();
			$this->fail( 'Expected InvalidAddress.' );
		} catch ( InvalidAddress $exception ) {
			$this->assertSame( $reason, $exception->reason );
		}
	}
}
