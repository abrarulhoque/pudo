<?php

if (  ! defined( 'ABSPATH' ) ) {
	exit;
}

//detetmain the type of request
function woo_pudo_is_request( $type ) {
	switch ( $type ) {
		case 'admin':
			return is_admin();
		case 'ajax':
			return defined( 'DOING_AJAX' );
		case 'cron':
			return defined( 'DOING_CRON' );
		case 'frontend':
			return (  ! is_admin() || defined( 'DOING_AJAX' ) ) && ! defined( 'DOING_CRON' );
	}
}

//check if woocommerce is active
function woo_pudo_woocommerce_is_active( $check_version = true ) {
	if (  ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="error"><p>PUDO API Client requires WooCommerce to be installed and active.</p></div>';
		} );

		return;
	} else {
		if ( $check_version ) {
			if ( version_compare( WC()->version, '8.0', '<' ) ) {
				add_action( 'admin_notices', function () {
					echo '<div class="error"><p>PUDO API Client requires WooCommerce version 8.0 or higher. Your current version is ' . WC()->version . '.</p></div>';
				} );

				return;
			}
		}
	}
}

function format_schedule( $schedule_text ) {
	// Split the text using regex: space after am/pm not followed by 'to'
	$lines = preg_split( '/(?<=(am|pm))\s+(?!to)/i', $schedule_text );
	// Concatenate each part with a <br> for HTML output
	$formatted_lines = '';
	foreach ( $lines as $line ) {
		$formatted_lines .= htmlspecialchars( $line ) . '<br>' . PHP_EOL;
	}

	return $formatted_lines;
}

// Initialize plugin components
require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/api/deamon.php';

// Load the PUDO logger
require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/api/pudo-logger.php';

require_once WOO_PUDO_PLUGIN_DIR . 'includes/error-logging.php';

if ( woo_pudo_is_request( 'admin' ) ) {
	require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/installer-helpers.php';
	require_once WOO_PUDO_PLUGIN_DIR . 'includes/admin/settings-page.php';
	require_once WOO_PUDO_PLUGIN_DIR . 'includes/admin/manual-register-page.php';
}

add_action( 'woocommerce_shipping_init', 'woo_pudo_shipping_method_init' );
function woo_pudo_shipping_method_init() {
	require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/woocommerce/dynamic-shipping-points.php';
}

require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/woocommerce/pass-order-to-pudo.php';

if ( defined( 'WOO_PUDO_TEST_MODE' ) && WOO_PUDO_TEST_MODE && woo_pudo_is_request( 'admin' ) ) {
	require_once WOO_PUDO_PLUGIN_DIR . 'includes/main/woocommerce/test-tracking-metabox.php';
}

add_filter( 'woocommerce_cart_shipping_method_full_label', 'change_cart_shipping_method_full_label', 10, 2 );
function change_cart_shipping_method_full_label(
	$label,
	$method
) {
	$has_cost = 0 < $method->cost;

	if (  ! $has_cost && strpos( $method->id, 'pudopoint' ) !== false ) {
		$label = $method->get_label() . ' : <b>Free Shipping</b>';
	}

	return $label;
}

// Add a hook to handle AJAX requests for viewing logs from frontend
add_action('wp_ajax_pudo_fetch_logs', 'pudo_fetch_logs_ajax_handler');
function pudo_fetch_logs_ajax_handler() {
    // Check permissions
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Permission denied');
    }
    
    // Verify nonce
    if (!isset($_REQUEST['nonce']) || !wp_verify_nonce($_REQUEST['nonce'], 'pudo_view_logs')) {
        wp_send_json_error('Security check failed');
    }
    
    if (!function_exists('pudo_get_logger')) {
        wp_send_json_error('Logger not available');
    }
    
    $logger = pudo_get_logger();
    $logs = $logger->get_log_content();
    
    wp_send_json_success([
        'logs' => $logs
    ]);
}

// --- Normalize country/state to WooCommerce ISO codes ---

if ( ! function_exists( 'pudo_normalize_country_code' ) ) {
	function pudo_normalize_country_code( $country ) {
		$country = trim( (string) $country );
		if ( $country === '' ) {
			return '';
		}
		// already a 2-letter code
		if ( strlen( $country ) === 2 ) {
			return strtoupper( $country );
		}
		if ( class_exists( 'WC_Countries' ) ) {
			$wc = new WC_Countries();
			// flip to name=>code (case-insensitive)
			$map = array_change_key_case( array_flip( $wc->get_countries() ), CASE_LOWER );
			$k   = strtolower( $country );
			if ( isset( $map[ $k ] ) ) {
				return $map[ $k ];
			}
		}
		// common fallbacks
		$aliases = array(
			'usa' => 'US',
			'united states' => 'US',
			'united states of america' => 'US',
			'canada' => 'CA',
		);
		$k = strtolower( $country );
		return isset( $aliases[ $k ] ) ? $aliases[ $k ] : strtoupper( substr( $country, 0, 2 ) );
	}
}

if ( ! function_exists( 'pudo_normalize_state_code' ) ) {
	function pudo_normalize_state_code( $state, $country ) {
		$state   = trim( (string) $state );
		if ( $state === '' ) {
			return '';
		}
		$country = pudo_normalize_country_code( $country );
		// looks like a short code already
		if ( preg_match( '/^[A-Za-z]{2,3}$/', $state ) ) {
			return strtoupper( $state );
		}
		if ( class_exists( 'WC_Countries' ) ) {
			$wc     = new WC_Countries();
			$states = $wc->get_states( $country );
			if ( ! empty( $states ) ) {
				// flip to name=>code (case-insensitive)
				$map = array_change_key_case( array_flip( $states ), CASE_LOWER );
				$k   = strtolower( $state );
				if ( isset( $map[ $k ] ) ) {
					return $map[ $k ];
				}
			}
		}
		// minimal fallbacks for common cases
		$fallback = array(
			'missouri' => 'MO', 'california' => 'CA', 'new york' => 'NY', 'texas' => 'TX',
			'ontario' => 'ON', 'quebec' => 'QC',
		);
		$k = strtolower( $state );
		return isset( $fallback[ $k ] ) ? $fallback[ $k ] : strtoupper( substr( $state, 0, 3 ) );
	}
}
