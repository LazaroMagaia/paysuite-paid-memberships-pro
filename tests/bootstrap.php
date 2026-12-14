<?php
/**
 * Bootstrap dos testes unitários.
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Os ficheiros do plugin saem se ABSPATH não existir.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', sys_get_temp_dir() . '/wp/' );
}

require_once __DIR__ . '/stubs.php';
require_once __DIR__ . '/PluginTestCase.php';