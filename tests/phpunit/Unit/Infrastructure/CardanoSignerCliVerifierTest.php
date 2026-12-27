<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\CardanoSignerCliVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use PHPUnit\Framework\Attributes\DataProvider;

class CardanoSignerCliVerifierTest extends AbstractTestCase {

	/**
	 * CIP-19 test vector: enterprise address (type 6) on testnet.
	 */
	private const ENTERPRISE_TESTNET = 'addr_test1vz2fxv2umyhttkxyxp8x0dlpdt3k6cwng5pxj3jhsydzerspjrlsz';

	private const HELLO_HEX = '68656c6c6f';

	private function create_command(
		?string $address = null,
		string $message = 'hello'
	): VerifySignatureCommand {

		return new VerifySignatureCommand(
			message: $message,
			signature: '84aa',
			public_key: 'a401',
			address: $address
		);
	}

	/**
	 * Successful cardano-signer output with the given payload.
	 *
	 * @param string $payload_hex
	 */
	private static function ok_output( string $payload_hex = self::HELLO_HEX ): string {
		return '{"result":"true","payloadDataHex":"' . $payload_hex . '"}';
	}

	public function test_verify_returns_valid_on_success(): void {
		$executor = static fn ( string $cmd ): string => self::ok_output();

		$verifier = new CardanoSignerCliVerifier( $executor, '/usr/bin/cardano-signer' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'a401', $result->public_key );
		$this->assertSame( 'Ed25519', $result->algorithm );
		$this->assertNull( $result->error_code );
	}

	public function test_verify_returns_invalid_on_no_output(): void {
		$executor = static fn ( string $cmd ): ?string => null;

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::CLI_NO_OUTPUT, $result->error_code );
	}

	public function test_verify_returns_invalid_on_empty_output(): void {
		$executor = static fn ( string $cmd ): string => '   ';

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::CLI_NO_OUTPUT, $result->error_code );
	}

	public function test_verify_returns_invalid_on_non_json_output(): void {
		$executor = static fn ( string $cmd ): string => 'not json';

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::CLI_INVALID_JSON, $result->error_code );
	}

	public function test_verify_returns_invalid_on_failed_result(): void {
		$executor = static fn ( string $cmd ): string => '{"result":"false"}';

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::INVALID_SIGNATURE, $result->error_code );
	}

	public function test_verify_includes_address_when_provided(): void {
		$executed_cmd = '';
		$executor     = static function ( string $cmd ) use ( &$executed_cmd ): string {
			$executed_cmd = $cmd;

			return self::ok_output();
		};

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command( self::ENTERPRISE_TESTNET ) );

		$this->assertTrue( $result->valid );
		$this->assertSame( self::ENTERPRISE_TESTNET, $result->address );
		$this->assertStringContainsString( '--address', $executed_cmd );
	}

	public function test_verify_requests_extended_json(): void {
		$executed_cmd = '';
		$executor     = static function ( string $cmd ) use ( &$executed_cmd ): string {
			$executed_cmd = $cmd;

			return self::ok_output();
		};

		( new CardanoSignerCliVerifier( $executor ) )->verify( $this->create_command() );

		$this->assertStringContainsString( '--json-extended', $executed_cmd );
	}

	public function test_verify_returns_message_mismatch_for_other_payload(): void {
		// Valid signature, but over "other" instead of the expected "hello".
		$executor = static fn ( string $cmd ): string => self::ok_output( '6f74686572' );

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $result->error_code );
	}

	public function test_verify_returns_message_mismatch_without_payload_in_output(): void {
		$executor = static fn ( string $cmd ): string => '{"result":"true"}';

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $result->error_code );
	}

	public function test_verify_accepts_uppercase_payload_hex(): void {
		$executor = static fn ( string $cmd ): string => self::ok_output( '68656C6C6F' );

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'hello', $result->message );
	}

	public function test_verify_compares_an_empty_message_like_any_other(): void {
		$executor = static fn ( string $cmd ): string => self::ok_output();

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $this->create_command( message: '' ) );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $result->error_code );
	}

	public function test_verify_skips_the_payload_check_only_for_null(): void {
		$executor = static fn ( string $cmd ): string => '{"result":"true"}';
		$command  = new VerifySignatureCommand(
			message: null,
			signature: '84aa',
			public_key: 'a401'
		);

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $command );

		$this->assertTrue( $result->valid );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	/**
	 * @return array<string, array{string, string, string|null, VerificationErrorCode}>
	 */
	public static function bad_input_provider(): array {
		$malformed = VerificationErrorCode::MALFORMED_INPUT;

		return array(
			'null byte in signature' => array( "84\0a", 'a401', null, $malformed ),
			'signature too long'     => array( str_repeat( 'a', 3000000 ), 'a401', null, $malformed ),
			'option as key'          => array( '84aa', '--nohashcheck', null, $malformed ),
			'invalid address'        => array( '84aa', 'a401', '/etc/hosts', VerificationErrorCode::ADDRESS_MISMATCH ),
			'zero as address'        => array( '84aa', 'a401', '0', VerificationErrorCode::ADDRESS_MISMATCH ),
		);
	}

	#[DataProvider( 'bad_input_provider' )]
	public function test_verify_rejects_bad_input_without_running_the_binary(
		string $signature,
		string $key,
		?string $address,
		VerificationErrorCode $expected
	): void {

		$executor = static fn ( string $cmd ): string => throw new \LogicException( 'Must not run.' );
		$command  = new VerifySignatureCommand( null, $signature, $key, $address );

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $command );

		$this->assertFalse( $result->valid );
		$this->assertSame( $expected, $result->error_code );
	}

	public function test_verify_reports_the_signer_address_from_address_hex(): void {
		// Reward address of the Lace preprod fixture.
		$executor = static fn ( string $cmd ): string => '{"result":"true","addressHex":"e0a30a65fbc478d48b92dceaa2d7eb7e5520516bfbedb6ef36b2a1ca40"}';
		$command  = new VerifySignatureCommand( message: null, signature: '84aa', public_key: 'a401' );

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $command );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'stake_test1uz3s5e0mc3udfzujmn4294lt0e2jq5ttl0kmdmekk2su5sqeaa3wd', $result->address );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function bad_address_hex_provider(): array {
		return array(
			'missing'     => array( '{"result":"true"}' ),
			'not hex'     => array( '{"result":"true","addressHex":"zz"}' ),
			'odd length'  => array( '{"result":"true","addressHex":"e0a"}' ),
			'not a list'  => array( '{"result":"true","addressHex":["e0"]}' ),
			'bad address' => array( '{"result":"true","addressHex":"e0a30a"}' ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'bad_address_hex_provider' )]
	public function test_verify_leaves_the_address_empty_for_bad_address_hex( string $output ): void {
		$executor = static fn ( string $cmd ): string => $output;
		$command  = new VerifySignatureCommand( message: null, signature: '84aa', public_key: 'a401' );

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $command );

		$this->assertTrue( $result->valid );
		$this->assertNull( $result->address );
	}
}
