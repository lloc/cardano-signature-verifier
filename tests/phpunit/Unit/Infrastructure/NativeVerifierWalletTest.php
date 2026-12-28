<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Signatures from real wallets on preprod, as a browser sends them. Every test
 * runs once per wallet.
 */
class NativeVerifierWalletTest extends AbstractTestCase {

	/**
	 * One fixture file per wallet.
	 *
	 * @return array<string, array{string}>
	 */
	public static function wallet_provider(): array {
		return array(
			'Lace'   => array( 'lace-preprod.json' ),
			'Eternl' => array( 'eternl-preprod.json' ),
			'VESPR'  => array( 'vespr-preprod.json' ),
		);
	}

	/**
	 * A fixture file.
	 *
	 * @param string $file Fixture file name.
	 *
	 * @return array{message: string, network: int, stakeAddress: string, reward: array<string, string>, base: array<string, string>}
	 */
	private static function fixture( string $file ): array {
		$data      = self::json_fixture( $file );
		$signature = static function ( array $entry ): array {
			return array(
				'address'   => self::fixture_string( $entry, 'address' ),
				'signature' => self::fixture_string( $entry, 'signature' ),
				'key'       => self::fixture_string( $entry, 'key' ),
			);
		};

		return array(
			'message'      => self::fixture_string( $data, 'message' ),
			'network'      => 0 === ( $data['network'] ?? null ) ? 0 : 1,
			'stakeAddress' => self::fixture_string( $data, 'stakeAddress' ),
			'reward'       => $signature( self::fixture_array( $data, 'reward' ) ),
			'base'         => $signature( self::fixture_array( $data, 'base' ) ),
		);
	}

	/**
	 * Verifies one signature of a fixture.
	 *
	 * @param string      $file      Fixture file name.
	 * @param string      $kind      "reward" or "base".
	 * @param int         $network   Network the verifier accepts.
	 * @param string|null $message   Expected message, or null.
	 * @param string|null $signature Signature to use instead of the fixture's.
	 * @param string|null $key       Key to use instead of the fixture's.
	 */
	private static function verify(
		string $file,
		string $kind,
		int $network = 0,
		?string $message = null,
		?string $signature = null,
		?string $key = null
	): VerificationResult {
		$all     = self::fixture( $file );
		$fixture = 'base' === $kind ? $all['base'] : $all['reward'];

		return ( new NativeVerifier( $network ) )->verify(
			new VerifySignatureCommand(
				message: $message,
				signature: $signature ?? $fixture['signature'],
				public_key: $key ?? $fixture['key'],
				address: $fixture['address'],
			)
		);
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_reward_address_signature_proves_the_stake_key( string $file ): void {
		$fixture = self::fixture( $file );
		$result  = self::verify( $file, 'reward', message: $fixture['message'] );

		$this->assertTrue( $result->valid );
		$this->assertTrue( $result->stake_key_signed );
		$this->assertSame( $fixture['message'], $result->message );
		$this->assertSame( $fixture['stakeAddress'], $result->stake_key );
		$this->assertSame( $fixture['reward']['address'], $result->address );
		$this->assertSame( array(), $result->warnings );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_base_address_signature_points_to_the_same_stake_address( string $file ): void {
		$fixture = self::fixture( $file );
		$result  = self::verify( $file, 'base', message: $fixture['message'] );

		$this->assertTrue( $result->valid );
		$this->assertFalse( $result->stake_key_signed );
		$this->assertSame( $fixture['stakeAddress'], $result->stake_key );
		$this->assertSame( array( NativeVerifier::WARNING_STAKE_KEY_NOT_SIGNED ), $result->warnings );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_without_an_expected_message_the_payload_is_returned( string $file ): void {
		$result = self::verify( $file, 'reward' );

		$this->assertTrue( $result->valid );
		$this->assertSame( self::fixture( $file )['message'], $result->message );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_rejects_the_signature_on_mainnet( string $file ): void {
		$result = self::verify( $file, 'reward', network: 1 );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::NETWORK_MISMATCH, $result->error_code );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_rejects_another_expected_message( string $file ): void {
		$result = self::verify( $file, 'reward', message: 'cardano-signature-verifier fixturf' );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $result->error_code );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_rejects_a_changed_payload( string $file ): void {
		// "...fixture" becomes "...fixturf" inside the signed payload.
		$signature = str_replace( '6669787475726558', '6669787475726658', self::fixture( $file )['reward']['signature'] );

		$this->assertNotSame( self::fixture( $file )['reward']['signature'], $signature );
		$this->assertFalse( self::verify( $file, 'reward', signature: $signature )->valid );
	}

	#[DataProvider( 'wallet_provider' )]
	public function test_rejects_the_key_of_the_other_address( string $file ): void {
		$result = self::verify( $file, 'reward', key: self::fixture( $file )['base']['key'] );

		$this->assertFalse( $result->valid );
	}
}
