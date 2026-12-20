<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit;

use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;

class VerificationResultTest extends AbstractTestCase {

	public function test_valid_factory_returns_valid_result(): void {
		$result = VerificationResult::valid(
			message: 'hello',
			address: 'addr1',
			public_key: 'pk1',
			stake_key: 'sk1',
			algorithm: 'Ed25519',
			warnings: array( 'warn1' )
		);

		$this->assertTrue( $result->valid );
		$this->assertSame( 'hello', $result->message );
		$this->assertSame( 'addr1', $result->address );
		$this->assertSame( 'pk1', $result->public_key );
		$this->assertSame( 'sk1', $result->stake_key );
		$this->assertSame( 'Ed25519', $result->algorithm );
		$this->assertSame( array( 'warn1' ), $result->warnings );
		$this->assertNull( $result->error_code );
	}

	public function test_valid_factory_with_defaults(): void {
		$result = VerificationResult::valid();

		$this->assertTrue( $result->valid );
		$this->assertNull( $result->message );
		$this->assertNull( $result->address );
		$this->assertNull( $result->public_key );
		$this->assertNull( $result->stake_key );
		$this->assertNull( $result->algorithm );
		$this->assertSame( array(), $result->warnings );
		$this->assertNull( $result->error_code );
	}

	public function test_invalid_factory_returns_invalid_result(): void {
		$result = VerificationResult::invalid(
			VerificationErrorCode::INVALID_SIGNATURE,
			array( 'something went wrong' )
		);

		$this->assertFalse( $result->valid );
		$this->assertNull( $result->message );
		$this->assertNull( $result->address );
		$this->assertNull( $result->public_key );
		$this->assertNull( $result->stake_key );
		$this->assertNull( $result->algorithm );
		$this->assertSame( array( 'something went wrong' ), $result->warnings );
		$this->assertSame( VerificationErrorCode::INVALID_SIGNATURE, $result->error_code );
	}

	public function test_invalid_factory_with_default_warnings(): void {
		$result = VerificationResult::invalid( VerificationErrorCode::VERIFIER_UNREACHABLE );

		$this->assertFalse( $result->valid );
		$this->assertSame( array(), $result->warnings );
		$this->assertSame( VerificationErrorCode::VERIFIER_UNREACHABLE, $result->error_code );
	}
}
