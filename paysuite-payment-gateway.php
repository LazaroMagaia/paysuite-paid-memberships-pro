<?php
/*
Plugin Name: Paysuite Payment Gateway for Paid Memberships Pro
Plugin URI: https://wordpress.org/plugins/paysuite-payment-gateway-for-paid-memberships-pro/
Description: Receive payments directly to your memberships site through M-Pesa, Emola, Mkesh and Credit/Debit Card.
Version: 1.0.0
Requires at least: 5.0
Requires PHP: 7.4
Requires Plugins: paid-memberships-pro
Author: Paysuite <suporte@paysuite.co.mz>
Author URI: http://paysuite.co.mz

	Copyright: 2023-2026 PaySuite <suporte@paysuite.co.mz>.
	License: GNU General Public License v3.0
	License URI: https://www.gnu.org/licenses/gpl-3.0.html
*/

defined( 'ABSPATH' ) || exit;

define( 'PAYSUITE_PMPRO_DIR', plugin_dir_path( __FILE__ ) );

add_action( 'plugins_loaded', 'paysuite_pmpro_init', 0 );
function paysuite_pmpro_init() {
	if ( ! class_exists( 'PMProGateway' ) ) {
		paysuite_pmpro_log( 'PMProGateway not found, plugin not loaded.' );
		return;
	}

	/**
	 * Localisation
	 */
	load_plugin_textdomain( 'paysuite-payment-gateway', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	if ( file_exists( PAYSUITE_PMPRO_DIR . 'vendor/autoload.php' ) ) {
		require_once PAYSUITE_PMPRO_DIR . 'vendor/autoload.php';
	}
	require_once PAYSUITE_PMPRO_DIR . 'includes/class-pmprogateway-paysuite.php';
}

function paysuite_pmpro_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[paysuite] ' . $message );
	}
}
/**
 * Moeda MZN para o PMPro.
 * Registada no carregamento do plugin (e não no init) para entrar na lista de moedas.
 */
add_filter( 'pmpro_currencies', 'paysuite_pmpro_currencies' );
function paysuite_pmpro_currencies( $pmpro_currencies ) {
	$pmpro_currencies['MZN'] = array(
		'name'                => __( 'Mozambican Metical (MT)', 'paysuite-payment-gateway' ),
		'decimals'            => '2',
		'thousands_separator' => ',',
		'decimal_separator'   => '.',
		'symbol'              => 'MT&nbsp;',
		'position'            => 'left',
	);
	return $pmpro_currencies;
}
