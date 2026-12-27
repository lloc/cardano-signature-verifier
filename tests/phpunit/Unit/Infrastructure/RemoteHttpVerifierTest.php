<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\RemoteHttpVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\Tests\FakeHttpClient;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;

class RemoteHttpVerifierTest extends AbstractTestCase {

	private const ENDPOINT = 'https://example.com/verify';

	/**
	 * Builds a verifier whose client answers with the given body and status.
	 *
	 * @param string|false    $body    Response body, as json_encode() returns it.
	 * @param int             $status  HTTP status.
	 * @param ?FakeHttpClient $client  Client to use instead of one built from body and status.
	 * @param ?string         $api_key Bearer token.
	 */
	private static function verifier( string|false $body, int $status = 200, ?FakeHttpClient $client = null, ?string $api_key = null ): RemoteHttpVerifier {
		$factory  = new Psr17Factory();
		$client ??= new FakeHttpClient( new Response( $status, array(), (string) $body ) );

		return new RemoteHttpVerifier( $client, $factory, $factory, self::ENDPOINT, $api_key );
	}

	private function create_command(): VerifySignatureCommand {
		return new VerifySignatureCommand(
			message: 'hello',
			signature: 'sig123',
			public_key: 'pk456',
			address: 'addr789'
		);
	}

	public function test_verify_returns_unreachable_when_the_client_fails(): void {
		$result = self::verifier( '', client: FakeHttpClient::failing() )->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::VERIFIER_UNREACHABLE, $result->error_code );
	}

	public function test_verify_returns_invalid_response_on_non200_status(): void {
		$verifier = self::verifier( '{"valid":true,"message":"hello","address":"addr789"}', 500 );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::INVALID_VERIFIER_RESPONSE, $result->error_code );
	}

	public function test_verify_returns_invalid_response_on_non_json_body(): void {
		$verifier = self::verifier( 'not json' );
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

		$verifier = self::verifier( $body );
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

		$verifier = self::verifier( $body );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'hello', $result->message );
		$this->assertSame( 'addr789', $result->address );
		$this->assertSame( 'pk456', $result->public_key );
		$this->assertSame( 'sk1', $result->stake_key );
		$this->assertSame( 'Ed25519', $result->algorithm );
		$this->assertSame( array(), $result->warnings );
		$this->assertNull( $result->error_code );
		$this->assertFalse( $result->stake_key_signed );
	}

	public function test_verify_reports_a_proven_stake_key(): void {
		$body = '{"valid":true,"message":"hello","address":"addr789","stake_key":"addr789","stake_key_signed":true}';

		$result = self::verifier( $body )->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertTrue( $result->stake_key_signed );
	}

	public function test_verify_includes_authorization_header_when_api_key_provided(): void {
		$body = json_encode(
			array(
				'valid'   => true,
				'message' => 'hello',
				'address' => 'addr789',
			)
		);

		$client = new FakeHttpClient( new Response( 200, array(), (string) $body ) );
		$result = self::verifier( '', client: $client, api_key: 'secret-key' )->verify( $this->create_command() );

		$this->assertTrue( $result->valid );
		$this->assertSame( 'Bearer secret-key', $client->last_request()->getHeaderLine( 'Authorization' ) );
	}

	public function test_verify_uses_default_algorithm_when_not_in_response(): void {
		$body = json_encode(
			array(
				'valid'   => true,
				'message' => 'hello',
				'address' => 'addr789',
			)
		);

		$verifier = self::verifier( $body );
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

		$verifier = self::verifier( $body );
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

		$verifier = self::verifier( $body );
		$result   = $verifier->verify( $this->create_command() );

		$this->assertSame( array( 'ok', 'fine' ), $result->warnings );
	}

	public function test_verify_returns_malformed_input_when_the_payload_cannot_be_encoded(): void {
		$client = new FakeHttpClient( new Response( 200 ) );
		$result = self::verifier( '', client: $client )->verify(
			new VerifySignatureCommand( message: "\xff", signature: 'sig123', public_key: 'pk456' )
		);

		$this->assertNull( $client->last_request );

		$this->assertFalse( $result->valid );
		$this->assertSame( VerificationErrorCode::MALFORMED_INPUT, $result->error_code );
	}

	public function test_verify_posts_json_to_the_endpoint(): void {
		$client = new FakeHttpClient( new Response( 200, array(), '{"valid":true,"message":"hello","address":"addr789"}' ) );
		$result = self::verifier( '', client: $client )->verify( $this->create_command() );

		$this->assertTrue( $result->valid );

		$request = $client->last_request();

		$this->assertSame( 'POST', $request->getMethod() );
		$this->assertSame( self::ENDPOINT, (string) $request->getUri() );
		$this->assertSame( 'application/json', $request->getHeaderLine( 'Content-Type' ) );
		$this->assertFalse( $request->hasHeader( 'Authorization' ) );
		$this->assertSame(
			array(
				'message'   => 'hello',
				'signature' => 'sig123',
				'key'       => 'pk456',
				'address'   => 'addr789',
				'format'    => 'cip30',
			),
			json_decode( (string) $request->getBody(), true )
		);
	}

	/**
	 * @return array<string, array{string, VerificationErrorCode}>
	 */
	public static function untrusted_response_provider(): array {
		$invalid  = VerificationErrorCode::INVALID_VERIFIER_RESPONSE;
		$mismatch = VerificationErrorCode::MESSAGE_MISMATCH;

		return array(
			'valid missing'     => array( '{"error":"rate limit"}', $invalid ),
			'signed as string'  => array( '{"valid":true,"message":"hello","address":"addr789","stake_key":"addr789","stake_key_signed":"true"}', $invalid ),
			'signed, no stake'  => array( '{"valid":true,"message":"hello","address":"addr789","stake_key_signed":true}', $invalid ),
			'signed by other'   => array( '{"valid":true,"message":"hello","address":"addr789","stake_key":"stake1","stake_key_signed":true}', $invalid ),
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

		$result = self::verifier( $body )->verify( $this->create_command() );

		$this->assertFalse( $result->valid );
		$this->assertSame( $expected, $result->error_code );
	}

	public function test_verify_warns_when_the_message_is_not_checked(): void {

		$result = self::verifier( '{"valid":true,"address":"addr789","warnings":["payload_not_checked"]}' )->verify(
			new VerifySignatureCommand( message: null, signature: 'sig123', public_key: 'pk456', address: 'addr789' )
		);

		$this->assertTrue( $result->valid );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	public function test_verify_adds_the_warning_when_the_service_forgets_it(): void {

		$result = self::verifier( '{"valid":true,"address":"addr1ANY"}' )->verify(
			new VerifySignatureCommand( message: null, signature: 'sig123', public_key: 'pk456' )
		);

		$this->assertTrue( $result->valid );
		$this->assertSame( 'addr1ANY', $result->address );
		$this->assertSame( array( 'payload_not_checked' ), $result->warnings );
	}

	public function test_verify_accepts_the_expected_address_in_another_case(): void {

		$result = self::verifier( '{"valid":true,"message":"hello","address":"stake_test1uz3s5e0mc3udfzujmn4294lt0e2jq5ttl0kmdmekk2su5sqeaa3wd"}' )->verify(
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
