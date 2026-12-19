<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoSignatureVerifier\Infrastructure\CardanoSignerCliVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

class CardanoSignerCliVerifierTest extends AbstractTestCase
{
    private const HELLO_HEX = '68656c6c6f';

    private function createCommand(
        ?string $address = null,
        string $message = 'hello'
    ): VerifySignatureCommand {

        return new VerifySignatureCommand(
            message: $message,
            signature: 'sig123',
            publicKey: 'pk456',
            address: $address
        );
    }

    /**
     * Successful cardano-signer output with the given payload.
     */
    private static function okOutput(string $payloadHex = self::HELLO_HEX): string
    {
        return '{"result":true,"payloadDataHex":"' . $payloadHex . '"}';
    }

    public function testVerifyReturnsValidOnSuccess(): void
    {
        $executor = static fn (string $cmd): string => self::okOutput();

        $verifier = new CardanoSignerCliVerifier($executor, '/usr/bin/cardano-signer');
        $result = $verifier->verify($this->createCommand());

        $this->assertTrue($result->valid);
        $this->assertSame('pk456', $result->publicKey);
        $this->assertSame('Ed25519', $result->algorithm);
        $this->assertNull($result->errorCode);
    }

    public function testVerifyReturnsInvalidOnNoOutput(): void
    {
        $executor = static fn (string $cmd): ?string => null;

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::CLI_NO_OUTPUT, $result->errorCode);
    }

    public function testVerifyReturnsInvalidOnEmptyOutput(): void
    {
        $executor = static fn (string $cmd): string => '   ';

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::CLI_NO_OUTPUT, $result->errorCode);
    }

    public function testVerifyReturnsInvalidOnNonJsonOutput(): void
    {
        $executor = static fn (string $cmd): string => 'not json';

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::CLI_INVALID_JSON, $result->errorCode);
    }

    public function testVerifyReturnsInvalidOnFailedResult(): void
    {
        $executor = static fn (string $cmd): string => '{"result":false}';

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::INVALID_SIGNATURE, $result->errorCode);
    }

    public function testVerifyIncludesAddressWhenProvided(): void
    {
        $executedCmd = '';
        $executor = static function (string $cmd) use (&$executedCmd): string {
            $executedCmd = $cmd;

            return self::okOutput();
        };

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand('addr_test1'));

        $this->assertTrue($result->valid);
        $this->assertSame('addr_test1', $result->address);
        $this->assertStringContainsString('--address', $executedCmd);
    }

    public function testVerifyRequestsExtendedJson(): void
    {
        $executedCmd = '';
        $executor = static function (string $cmd) use (&$executedCmd): string {
            $executedCmd = $cmd;

            return self::okOutput();
        };

        (new CardanoSignerCliVerifier($executor))->verify($this->createCommand());

        $this->assertStringContainsString('--json-extended', $executedCmd);
    }

    public function testVerifyReturnsMessageMismatchForOtherPayload(): void
    {
        // Valid signature, but over "other" instead of the expected "hello".
        $executor = static fn (string $cmd): string => self::okOutput('6f74686572');

        $result = (new CardanoSignerCliVerifier($executor))->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::MESSAGE_MISMATCH, $result->errorCode);
    }

    public function testVerifyReturnsMessageMismatchWithoutPayloadInOutput(): void
    {
        $executor = static fn (string $cmd): string => '{"result":true}';

        $result = (new CardanoSignerCliVerifier($executor))->verify($this->createCommand());

        $this->assertFalse($result->valid);
        $this->assertSame(VerificationErrorCode::MESSAGE_MISMATCH, $result->errorCode);
    }

    public function testVerifyAcceptsUppercasePayloadHex(): void
    {
        $executor = static fn (string $cmd): string => self::okOutput('68656C6C6F');

        $result = (new CardanoSignerCliVerifier($executor))->verify($this->createCommand());

        $this->assertTrue($result->valid);
        $this->assertSame('hello', $result->message);
    }

    public function testVerifyWarnsWhenNoMessageGiven(): void
    {
        $executor = static fn (string $cmd): string => '{"result":true}';

        $verifier = new CardanoSignerCliVerifier($executor);
        $result = $verifier->verify($this->createCommand(message: ''));

        $this->assertTrue($result->valid);
        $this->assertNull($result->message);
        $this->assertSame(['payload_not_checked'], $result->warnings);
    }

    public function testVerifyTreatsNullMessageLikeEmpty(): void
    {
        $executor = static fn (string $cmd): string => '{"result":true}';
        $command = new VerifySignatureCommand(
            message: null,
            signature: 'sig123',
            publicKey: 'pk456'
        );

        $result = (new CardanoSignerCliVerifier($executor))->verify($command);

        $this->assertTrue($result->valid);
        $this->assertSame(['payload_not_checked'], $result->warnings);
    }
}
