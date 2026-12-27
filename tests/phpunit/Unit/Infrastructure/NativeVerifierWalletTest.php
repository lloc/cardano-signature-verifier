<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

/**
 * Signatures from a real wallet (Lace on preprod), as a browser sends them.
 */
class NativeVerifierWalletTest extends AbstractTestCase {

	/**
	 * The fixture file.
	 *
	 * @return array{message: string, network: int, stakeAddress: string, reward: array<string, string>, base: array<string, string>}
	 */
	private static function fixture(): array {
		$data      = self::json_fixture( 'lace-preprod.json' );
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
	 * Verifies one signature of the fixture.
	 *
	 * @param string      $kind      "reward" or "base".
	 * @param int         $network   Network the verifier accepts.
	 * @param string|null $message   Expected message, or null.
	 * @param string|null $signature Signature to use instead of the fixture's.
	 * @param string|null $key       Key to use instead of the fixture's.
	 */
	private static function verify(
		string $kind,
		int $network = 0,
		?string $message = null,
		?string $signature = null,
		?string $key = null
	): VerificationResult {
		$all     = self::fixture();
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

	public function test_reward_address_signature_proves_the_stake_key(): void {
		$fixture = self::fixture();
		$result  = self::verify( 'reward', message: $fixture['message'] );

		$this->assertTrue( $result->valid );
		$this->assertTrue( $result->stake_key_signed );
		$this->assertSame( $fixture['message'], $result->message );
		$this->assertSame( $fixture['stakeAddress'], $result->stake_key );
		$this->assertSame( $fixture['reward']['address'], $result->address );
		$this->assertSame( array(), $result->warnings );
	}

	public function test_base_address_signature_points_to_the_same_stake_address(): void {
		$fixture = self::fixture();
		$result  = self::verify( 'base', message: $fixture['message'] );

		$this->assertTrue( $result->valid );
		$this->assertFalse( $result->stake_key_signed );
		$this->assertSame( $fixture['stakeAddress'], $result->stake_key );
		$this->assertSame( array( NativeVerifier::WARNING_STAKE_KEY_NOT_SIGNED ), $result->warnings );
	}

	public function test_without_an_expected_message_the_payload_is_returned(): void {
		$result = self::verify( 'reward' );

		$this->assertTrue( $result->valid );
		$this->assertSame( self::fixture()['message'], $result->message );
	}

	public function test_rejects_the_signature_on_mainnet(): void {
		$result = self::verify( 'reward', network: 1 );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::NETWORK_MISMATCH, $result->error_code );
	}

	public function test_rejects_another_expected_message(): void {
		$result = self::verify( 'reward', message: 'cardano-signature-verifier fixturf' );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $result->error_code );
	}

	public function test_rejects_a_changed_payload(): void {
		// "...fixture" becomes "...fixturf" inside the signed payload.
		$signature = str_replace( '6669787475726558', '6669787475726658', self::fixture()['reward']['signature'] );

		$this->assertNotSame( self::fixture()['reward']['signature'], $signature );
		$this->assertFalse( self::verify( 'reward', signature: $signature )->valid );
	}

	public function test_rejects_the_key_of_the_other_address(): void {
		$result = self::verify( 'reward', key: self::fixture()['base']['key'] );

		$this->assertFalse( $result->valid );
	}
}
