<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cli;

use lloc\CardanoSignatureVerifier\Cli\VerifyCommand;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;

/**
 * Mockery's alias mock defines the WP_CLI class, so every test runs in its own
 * process.
 */
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
class VerifyCommandTest extends AbstractTestCase {

	public function test_prints_warnings_and_the_signer_of_a_valid_result(): void {
		$verifier = \Mockery::mock( SignatureVerifierInterface::class );
		$verifier->shouldReceive( 'verify' )->once()->andReturn(
			VerificationResult::valid( address: 'stake_test1abc', warnings: array( 'payload_not_checked' ) )
		);

		$cli = \Mockery::mock( 'alias:WP_CLI' );
		$cli->shouldReceive( 'warning' )->once()->with( 'payload_not_checked' );
		$cli->shouldReceive( 'success' )->once()->with( 'Signature verified for stake_test1abc.' );
		$cli->shouldReceive( 'error' )->never();

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}

	public function test_says_when_the_signer_is_unknown(): void {
		$verifier = \Mockery::mock( SignatureVerifierInterface::class );
		$verifier->shouldReceive( 'verify' )->once()->andReturn( VerificationResult::valid() );

		$cli = \Mockery::mock( 'alias:WP_CLI' );
		$cli->shouldReceive( 'success' )->once()->with( 'Signature verified, signer address unknown.' );

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}

	public function test_fails_with_the_error_code_of_an_invalid_result(): void {
		$verifier = \Mockery::mock( SignatureVerifierInterface::class );
		$verifier->shouldReceive( 'verify' )->once()->andReturn( VerificationResult::invalid( VerificationErrorCode::INVALID_SIGNATURE ) );

		$cli = \Mockery::mock( 'alias:WP_CLI' );
		$cli->shouldReceive( 'error' )->once()->with( 'Verification failed: invalid_signature' );
		$cli->shouldReceive( 'success' )->never();

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}
}
