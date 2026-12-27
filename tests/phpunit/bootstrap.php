<?php

declare(strict_types=1);

$library_path = dirname( __DIR__, 2 );
$vendor_path  = "{$library_path}/vendor";
if ( ! realpath( $vendor_path ) ) {
	die( 'Please install via Composer before running tests.' );
}

if ( ! defined( 'PHPUNIT_COMPOSER_INSTALL' ) ) {
	define( 'PHPUNIT_COMPOSER_INSTALL', "{$vendor_path}/autoload.php" );
}

require_once "{$vendor_path}/antecedent/patchwork/Patchwork.php";
require_once "{$vendor_path}/autoload.php";

unset( $library_path, $vendor_path );
