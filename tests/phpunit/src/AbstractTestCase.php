<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests;

use Brain\Monkey;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

abstract class AbstractTestCase extends TestCase {

	use MockeryPHPUnitIntegration;

	/**
	 * Sets up the environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Decodes a JSON file from tests/phpunit/fixtures.
	 *
	 * @param string $name File name.
	 * @return array<mixed>
	 * @throws \UnexpectedValueException When the fixture does not match.
	 */
	protected static function json_fixture( string $name ): array {
		$json = (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/' . $name );
		$data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );

		if ( ! is_array( $data ) ) {
			throw new \UnexpectedValueException( "Fixture {$name} is not a JSON object." );
		}

		return $data;
	}

	/**
	 * A string field of a fixture.
	 *
	 * @param array<mixed> $data Fixture data.
	 * @param string       $key  Field.
	 * @throws \UnexpectedValueException When the fixture does not match.
	 */
	protected static function fixture_string( array $data, string $key ): string {
		$value = $data[ $key ] ?? null;

		if ( ! is_string( $value ) ) {
			throw new \UnexpectedValueException( "Fixture field {$key} is not a string." );
		}

		return $value;
	}

	/**
	 * A string or null field of a fixture.
	 *
	 * @param array<mixed> $data Fixture data.
	 * @param string       $key  Field.
	 */
	protected static function fixture_nullable_string( array $data, string $key ): ?string {
		return null === ( $data[ $key ] ?? null ) ? null : self::fixture_string( $data, $key );
	}

	/**
	 * An object or list field of a fixture.
	 *
	 * @param array<mixed> $data Fixture data.
	 * @param string       $key  Field.
	 * @return array<mixed>
	 * @throws \UnexpectedValueException When the fixture does not match.
	 */
	protected static function fixture_array( array $data, string $key ): array {
		$value = $data[ $key ] ?? null;

		if ( ! is_array( $value ) ) {
			throw new \UnexpectedValueException( "Fixture field {$key} is not an array." );
		}

		return $value;
	}

	/**
	 * Tears down the environment.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}
