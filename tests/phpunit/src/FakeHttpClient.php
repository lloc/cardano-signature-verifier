<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 client that answers with a fixed response, or fails, and keeps the
 * last request.
 */
final class FakeHttpClient implements ClientInterface {

	/**
	 * The request sent last, or null.
	 *
	 * @var ?RequestInterface
	 */
	public ?RequestInterface $last_request = null;

	public function __construct( private readonly ?ResponseInterface $response ) {
	}

	/**
	 * A client that cannot reach the service.
	 */
	public static function failing(): self {
		return new self( null );
	}

	public function sendRequest( RequestInterface $request ): ResponseInterface {
		$this->last_request = $request;

		if ( null === $this->response ) {
			throw new class( 'Connection refused' ) extends \RuntimeException implements ClientExceptionInterface {
			};
		}

		return $this->response;
	}

	/**
	 * The request sent last.
	 *
	 * @throws \LogicException When no request was sent.
	 */
	public function last_request(): RequestInterface {
		if ( null === $this->last_request ) {
			throw new \LogicException( 'No request was sent.' );
		}

		return $this->last_request;
	}
}
