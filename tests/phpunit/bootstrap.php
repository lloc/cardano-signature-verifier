<?php

declare(strict_types=1);

$vendor_path = dirname( __DIR__, 2 ) . '/vendor';
if ( ! realpath( $vendor_path ) ) {
	die( 'Please install via Composer before running tests.' );
}

require_once "{$vendor_path}/autoload.php";

unset( $vendor_path );
