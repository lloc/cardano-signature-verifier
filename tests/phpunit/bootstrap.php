<?php

declare(strict_types=1);

//phpcs:disable PSR1.Files.SideEffects
//phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv
//phpcs:disable Inpsyde.CodeQuality.NoTopLevelDefine.Found
//phpcs:disable Syde.PHP.DisallowTopLevelDefine.Found

$library_path = dirname( __DIR__, 2 );
$vendor_path  = "{$library_path}/vendor";
if ( ! realpath( $vendor_path ) ) {
	die( 'Please install via Composer before running tests.' );
}

putenv( 'LIBRARY_PATH=' . $library_path );

if ( ! defined( 'PHPUNIT_COMPOSER_INSTALL' ) ) {
	define( 'PHPUNIT_COMPOSER_INSTALL', "{$vendor_path}/autoload.php" );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', "{$vendor_path}/wordpress/wordpress/" );
}

require_once "{$vendor_path}/antecedent/patchwork/Patchwork.php";
require_once "{$vendor_path}/autoload.php";

unset( $library_path, $vendor_path );

//phpcs:enable
