<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier;

enum VerificationErrorCode: string {

	case CLI_INVALID_JSON          = 'cli_invalid_json';
	case CLI_NO_OUTPUT             = 'cli_no_output';
	case INVALID_SIGNATURE         = 'invalid_signature';
	case INVALID_VERIFIER_RESPONSE = 'invalid_verifier_response';
	case MESSAGE_MISMATCH          = 'message_mismatch';
	case MALFORMED_INPUT           = 'malformed_input';
	case UNSUPPORTED_KEY           = 'unsupported_key';
	case UNSUPPORTED_ALGORITHM     = 'unsupported_algorithm';
	case HASHED_PAYLOAD            = 'hashed_payload';
	case ADDRESS_INVALID           = 'address_invalid';
	case ADDRESS_KEY_MISMATCH      = 'address_key_mismatch';
	case SCRIPT_ADDRESS            = 'script_address';
	case ADDRESS_MISMATCH          = 'address_mismatch';
	case NETWORK_MISMATCH          = 'network_mismatch';
	case VERIFIER_UNREACHABLE      = 'verifier_unreachable';
}
