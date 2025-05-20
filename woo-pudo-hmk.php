<?php
/**
 * Plugin Name: PUDO For WooCommerce
 * Description: Integrates WooCommerce with PUDO services for convenient pickup/delivery options
 * Plugin URI: fiverr.com/abrar_h_
 * Version: 6.0.0
 * Author: Abrar H
 * Author URI: fiverr.com/abrar_h_
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 */

if (  ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

//comment out the following line, when you are rolling out to production
define( 'WOO_PUDO_TEST_MODE', true );

define( 'WOO_PUDO_PLUGIN_VERSION', '2.0.0' );
define( 'WOO_PUDO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WOO_PUDO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WOO_PUDO_API_PROD_URL', 'https://partnerapi.pudoinc.com/PUDOService.svc' );
define( 'WOO_PUDO_API_TEST_URL', 'https://testpartnerapi.pudoinc.com/PUDOService.svc' );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

require_once WOO_PUDO_PLUGIN_DIR . 'includes/helper-functions.php';

// Activation hook
register_activation_hook( __FILE__, function () {
	woo_pudo_activate();
} );

// Deactivation hook
register_deactivation_hook( __FILE__, function () {
	woo_pudo_deactivate();
} );
