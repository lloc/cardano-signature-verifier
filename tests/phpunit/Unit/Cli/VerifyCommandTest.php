<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cli;

use lloc\CardanoSignatureVerifier\Cli\VerifyCommand;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationResult;

class VerifyCommandTest extends AbstractTestCase {

	public function test_prints_warnings_of_a_valid_result(): void {
		$verifier = \Mockery::mock( SignatureVerifierInterface::class );
		$verifier->shouldReceive( 'verify' )->once()->andReturn(
			VerificationResult::valid( warnings: array( 'payload_not_checked' ) )
		);

		$cli = \Mockery::mock( 'alias:WP_CLI' );
		$cli->shouldReceive( 'warning' )->once()->with( 'payload_not_checked' );
		$cli->shouldReceive( 'success' )->once();

		( new VerifyCommand( $verifier ) )( array( 'sig', 'key' ), array() );
	}
}
