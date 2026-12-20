<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\CardanoSignerCliVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

class CardanoSignerCliVerifierTest extends AbstractTestCase {

	private const HELLO_HEX = '68656c6c6f';

	private function create_command(
		?string $address = null,
		string $message = 'hello'
	): VerifySignatureCommand {

		return new VerifySignatureCommand(
			message: $message,
			signature: 'sig123',
			public_key: 'pk456',
			address: $address
		);
	}

	/**
	 * Successful cardano-signer output with the given payload.
	 *
	 * @param string $payload_hex
	 */
	private static function ok_output( string $payload_hex = self::HELLO_HEX ): string {
		return '{"result":true,"payloadDataHex":"' . $payload_hex . '"}';
	}

	public function test_verify_returns_valid_on_success(): void {
		$executor = static fn ( string $cmd ): string => self::ok_output();

		$verifier = new CardanoSignerCliVerifier( $executor, '/usr/bin/cardano-signer' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'pk456', $result->public_key );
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
		$executor = static fn ( string $cmd ): string => '{"result":false}';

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
		$result   = $verifier->verify( $this->create_command( 'addr_test1' ) );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'addr_test1', $result->address );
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
		$executor = static fn ( string $cmd ): string => '{"result":true}';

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

	public function test_verify_warns_when_no_message_given(): void {
		$executor = static fn ( string $cmd ): string => '{"result":true}';

		$verifier = new CardanoSignerCliVerifier( $executor );
		$result   = $verifier->verify( $this->create_command( message: '' ) );

		$this->assertTrue( $result->valid );
		$this->assertNull( $result->message );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	public function test_verify_treats_null_message_like_empty(): void {
		$executor = static fn ( string $cmd ): string => '{"result":true}';
		$command  = new VerifySignatureCommand(
			message: null,
			signature: 'sig123',
			public_key: 'pk456'
		);

		$result = ( new CardanoSignerCliVerifier( $executor ) )->verify( $command );

		$this->assertTrue( $result->valid );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}
}
