<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use Brain\Monkey\Functions;
use lloc\CardanoSignatureVerifier\Infrastructure\RemoteHttpVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

class RemoteHttpVerifierTest extends AbstractTestCase {

	private function create_command(): VerifySignatureCommand {
		return new VerifySignatureCommand(
			message: 'hello',
			signature: 'sig123',
			public_key: 'pk456',
			address: 'addr789'
		);
	}

	public function test_verify_returns_unreachable_on_wp_error(): void {
		$wp_error = \Mockery::mock( 'WP_Error' );

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( $wp_error );
		Functions\expect( 'is_wp_error' )->once()->with( $wp_error )->andReturn( true );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::VERIFIER_UNREACHABLE, $result->error_code );
	}

	public function test_verify_returns_invalid_response_on_non200_status(): void {
		$response = array( 'response' => array( 'code' => 500 ) );

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( $response );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 500 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( '' );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::INVALID_VERIFIER_RESPONSE, $result->error_code );
	}

	public function test_verify_returns_invalid_response_on_non_json_body(): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( 'not json' );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::INVALID_VERIFIER_RESPONSE, $result->error_code );
	}

	public function test_verify_returns_invalid_signature_on_failed_validation(): void {
		$body = json_encode(
			array(
				'valid'    => false,
				'warnings' => array( 'bad sig' ),
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::INVALID_SIGNATURE, $result->error_code );
		$this->assertSame( array( 'bad sig' ), $result->warnings );
	}

	public function test_verify_returns_valid_on_success(): void {
		$body = json_encode(
			array(
				'valid'      => true,
				'message'    => 'hello',
				'address'    => 'addr789',
				'public_key' => 'pk456',
				'stake_key'  => 'sk1',
				'algorithm'  => 'Ed25519',
				'warnings'   => array(),
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'hello', $result->message );
		$this->assertSame( 'addr789', $result->address );
		$this->assertSame( 'pk456', $result->public_key );
		$this->assertSame( 'sk1', $result->stake_key );
		$this->assertSame( 'Ed25519', $result->algorithm );
		$this->assertSame( array(), $result->warnings );
		$this->assertNull( $result->error_code );
	}

	public function test_verify_includes_authorization_header_when_api_key_provided(): void {
		$body = json_encode(
			array(
				'valid'   => true,
				'message' => 'hello',
				'address' => 'addr789',
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )
			->once()
			->with(
				'https://example.com/verify',
				\Mockery::on(
					static function ( array $args ): bool {
						$headers = $args['headers'] ?? null;

						return is_array( $headers ) && 'Bearer secret-key' === ( $headers['Authorization'] ?? null );
					}
				)
			)
			->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify', api_key: 'secret-key' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
	}

	public function test_verify_uses_default_algorithm_when_not_in_response(): void {
		$body = json_encode(
			array(
				'valid'   => true,
				'message' => 'hello',
				'address' => 'addr789',
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'Ed25519', $result->algorithm );
	}

	/**
	 * @return array<string, array{mixed, VerificationErrorCode}>
	 */
	public static function error_code_provider(): array {
		return array(
			'known code'   => array( 'verifier_unreachable', VerificationErrorCode::VERIFIER_UNREACHABLE ),
			'unknown code' => array( 'something_else', VerificationErrorCode::INVALID_VERIFIER_RESPONSE ),
			'not a string' => array( 42, VerificationErrorCode::INVALID_VERIFIER_RESPONSE ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'error_code_provider' )]
	public function test_verify_maps_remote_error_code(
		mixed $code,
		VerificationErrorCode $expected
	): void {

		$body = json_encode(
			array(
				'valid'      => false,
				'error_code' => $code,
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( $expected, $result->error_code );
	}

	public function test_verify_drops_non_string_warnings(): void {
		$body = json_encode(
			array(
				'valid'    => true,
				'message'  => 'hello',
				'address'  => 'addr789',
				'warnings' => array( 'ok', 7, array( 'nested' ), 'fine' ),
			)
		);

		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertSame( array( 'ok', 'fine' ), $result->warnings );
	}

	public function test_verify_returns_malformed_input_when_the_payload_cannot_be_encoded(): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_post' )->never();

		$verifier = new RemoteHttpVerifier( 'https://example.com/verify' );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MALFORMED_INPUT, $result->error_code );
	}

	/**
	 * @return array<string, array{string, VerificationErrorCode}>
	 */
	public static function untrusted_response_provider(): array {
		$invalid  = VerificationErrorCode::INVALID_VERIFIER_RESPONSE;
		$mismatch = VerificationErrorCode::MESSAGE_MISMATCH;

		return array(
			'valid as string'   => array( '{"valid":"false","message":"hello"}', $invalid ),
			'message as number' => array( '{"valid":true,"message":5}', $invalid ),
			'address as list'   => array( '{"valid":true,"message":"hello","address":["x"]}', $invalid ),
			'other message'     => array( '{"valid":true,"message":"other"}', $mismatch ),
			'no message'        => array( '{"valid":true}', $mismatch ),
			'other address'     => array( '{"valid":true,"message":"hello","address":"addr1OTHER"}', VerificationErrorCode::ADDRESS_MISMATCH ),
			'no address'        => array( '{"valid":true,"message":"hello"}', VerificationErrorCode::ADDRESS_MISMATCH ),
		);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'untrusted_response_provider' )]
	public function test_verify_rejects_untrusted_response( string $body, VerificationErrorCode $expected ): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );

		$result = ( new RemoteHttpVerifier( 'https://example.com/verify' ) )->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( $expected, $result->error_code );
	}

	public function test_verify_warns_when_the_message_is_not_checked(): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( '{"valid":true,"address":"addr789","warnings":["payload_not_checked"]}' );

		$result = ( new RemoteHttpVerifier( 'https://example.com/verify' ) )->verify(
			new VerifySignatureCommand( message: null, signature: 'sig123', public_key: 'pk456', address: 'addr789' )
		);

		$this->assertTrue( $result->valid );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	public function test_verify_adds_the_warning_when_the_service_forgets_it(): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( '{"valid":true,"address":"addr1ANY"}' );

		$result = ( new RemoteHttpVerifier( 'https://example.com/verify' ) )->verify(
			new VerifySignatureCommand( message: null, signature: 'sig123', public_key: 'pk456' )
		);

		$this->assertTrue( $result->valid );
		$this->assertSame( 'addr1ANY', $result->address );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	public function test_verify_accepts_the_expected_address_in_another_case(): void {
		Functions\expect( 'wp_json_encode' )->once()->andReturnUsing( 'json_encode' );
		Functions\expect( 'wp_remote_post' )->once()->andReturn( array() );
		Functions\expect( 'is_wp_error' )->once()->andReturn( false );
		Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 200 );
		Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( '{"valid":true,"message":"hello","address":"stake_test1uz3s5e0mc3udfzujmn4294lt0e2jq5ttl0kmdmekk2su5sqeaa3wd"}' );

		$result = ( new RemoteHttpVerifier( 'https://example.com/verify' ) )->verify(
			new VerifySignatureCommand(
				message: 'hello',
				signature: 'sig123',
				public_key: 'pk456',
				address: 'STAKE_TEST1UZ3S5E0MC3UDFZUJMN4294LT0E2JQ5TTL0KMDMEKK2SU5SQEAA3WD'
			)
		);

		$this->assertTrue( $result->valid );
	}
}
