<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

enum InvalidAddressReason: string {

	case TOO_LONG            = 'too_long';
	case BECH32_FORMAT       = 'bech32_format';
	case BECH32_CHECKSUM     = 'bech32_checksum';
	case EMPTY               = 'empty';
	case UNKNOWN_TYPE        = 'unknown_type';
	case BYRON               = 'byron';
	case UNSUPPORTED_NETWORK = 'unsupported_network';
	case INVALID_LENGTH      = 'invalid_length';
	case INVALID_POINTER     = 'invalid_pointer';
	case HRP_MISMATCH        = 'hrp_mismatch';
}
