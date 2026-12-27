<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Functional;

use lloc\CardanoSignatureVerifier\Infrastructure\CardanoSignerCliVerifier;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs the real cardano-signer and the native verifier on the Lace fixture.
 * The CLI unit tests use hand-written output; this one notices when a new
 * cardano-signer changes its JSON. Skipped when cardano-signer is not on PATH.
 */
class CliMatchesNativeTest extends AbstractTestCase {

	private static function execute( string $cmd ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- The backend under test runs a command.
		$output = shell_exec( $cmd );

		return is_string( $output ) ? $output : null;
	}

	private static function binary(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- Locates the test dependency.
		$path = shell_exec( 'command -v cardano-signer 2>/dev/null' );

		return is_string( $path ) ? trim( $path ) : '';
	}

	/**
	 * @param string $kind "reward" or "base".
	 * @return array{address: string, signature: string, key: string}
	 */
	private static function signature( string $kind ): array {
		$entry = self::fixture_array( self::json_fixture( 'lace-preprod.json' ), $kind );

		return array(
			'address'   => self::fixture_string( $entry, 'address' ),
			'signature' => self::fixture_string( $entry, 'signature' ),
			'key'       => self::fixture_string( $entry, 'key' ),
		);
	}

	/**
	 * Kind, message, whether the address is expected, and the outcome.
	 *
	 * @return array<string, array{string, string|null, bool, bool}>
	 */
	public static function case_provider(): array {
		$message = 'cardano-signature-verifier fixture';

		return array(
			'reward, right message'    => array( 'reward', $message, true, true ),
			'base, right message'      => array( 'base', $message, true, true ),
			'reward, other message'    => array( 'reward', 'something else', true, false ),
			'reward, no message'       => array( 'reward', null, true, true ),
			'reward, no address given' => array( 'reward', $message, false, true ),
		);
	}

	#[DataProvider( 'case_provider' )]
	public function test_both_backends_agree( string $kind, ?string $message, bool $with_address, bool $valid ): void {
		$binary = self::binary();

		if ( '' === $binary ) {
			$this->markTestSkipped( 'cardano-signer is not installed.' );
		}

		$fixture = self::signature( $kind );
		$command = new VerifySignatureCommand(
			message: $message,
			signature: $fixture['signature'],
			public_key: $fixture['key'],
			address: $with_address ? $fixture['address'] : null,
		);

		$cli    = ( new CardanoSignerCliVerifier( static fn ( string $cmd ): ?string => self::execute( $cmd ), $binary ) )->verify( $command );
		$native = ( new NativeVerifier( 0 ) )->verify( $command );

		$this->assertSame( $valid, $native->valid, 'native' );
		$this->assertSame( $valid, $cli->valid, 'cli' );
		$this->assertSame( self::summary( $native ), self::summary( $cli ) );
	}

	/**
	 * The parts both backends report.
	 *
	 * @param VerificationResult $result A result.
	 * @return array{valid: bool, error_code: VerificationErrorCode|null, address: string|null}
	 */
	private static function summary( VerificationResult $result ): array {
		return array(
			'valid'      => $result->valid,
			'error_code' => $result->error_code,
			'address'    => $result->valid ? $result->address : null,
		);
	}
}
