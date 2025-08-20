<?php
/**
 * PUDO API Deamon
 */

// Exit if accessed directly
if (  ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global configuration variables
 */
$GLOBALS['woo_pudo_config'] = array(
	'partner_code'     => get_option( 'woo_pudo_partner_code', '' ),
	'partner_password' => get_option( 'woo_pudo_partner_password', '' ),
	'api_url'          => get_option( 'woo_pudo_test_mode', 'yes' ) === 'yes' ? WOO_PUDO_API_TEST_URL : WOO_PUDO_API_PROD_URL,
);

/**
 * Make API request
 *
 * @param string $endpoint API endpoint
 * @param array  $params Request parameters
 * @return array|WP_Error
 */
function woo_pudo_make_request(
	$endpoint,
	$params
) {
	$url = trailingslashit( $GLOBALS['woo_pudo_config']['api_url'] ) . ltrim( $endpoint, '/' );

	// Add request signature
	$params['timestamp'] = time();

	$response = wp_remote_post(
		$url,
		array(
			'headers'   => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'      => wp_json_encode( $params ),
			'timeout'   => apply_filters('woo_pudo_api_timeout', 15),
			'sslverify' =>  ! get_option( 'woo_pudo_disable_ssl_verify', false ),
		)
	);

	if ( is_wp_error( $response ) ) {
		woo_pudo_log_error( $endpoint, $response->get_error_message(), $params );

		return $response;
	}

	$body        = wp_remote_retrieve_body( $response );
	$status_code = wp_remote_retrieve_response_code( $response );

	if ( $status_code !== 200 ) {
		$error_message = sprintf(
			'API request failed with status code: %d',
			$status_code
		);
		woo_pudo_log_error( $endpoint, $error_message, $params );

		return new \WP_Error( 'api_error', $error_message );
	}

	$data = json_decode( $body, true );

	if ( json_last_error() !== JSON_ERROR_NONE ) {
		$error_message = 'Invalid JSON response from API';
		woo_pudo_log_error( $endpoint, $error_message, $params );

		return new \WP_Error( 'invalid_json', $error_message );
	}

	error_log( print_r( $data, true ) );

	return $data;
}

/**
 * Search for nearby PUDO points with caching
 *
 * @param string $postal_code Postal code to search
 * @param array  $params Optional parameters
 * @return array|WP_Error
 */
function woo_pudo_search_dealers(
	$postal_code,
	$params = []
) {
	// Sanitize inputs
	$postal_code = sanitize_text_field( $postal_code );
	
	// Handle extended ZIP codes by extracting only the first part before the dash
	if (strpos($postal_code, '-') !== false) {
		$postal_parts = explode('-', $postal_code);
		$postal_code = trim($postal_parts[0]);
		error_log('PUDO: Extended ZIP code detected. Using first part: ' . $postal_code);
	}
	
	$params = array_map( 'sanitize_text_field', $params );

	// Generate cache key based on postal code and params
	$cache_key = 'woo_pudo_dealers_' . md5( $postal_code . serialize( $params ) );

	// Try to get cached results
	$cached_results = get_transient( $cache_key );
	if ( $cached_results !== false ) {
		return $cached_results;
	}

	// If no cache, make API request
	$default_params = array(
		'partnerCode'     => $GLOBALS['woo_pudo_config']['partner_code'],
		'partnerPassword' => $GLOBALS['woo_pudo_config']['partner_password'],
		'address'         => $postal_code,
		'weight'          => get_option( 'woo_pudo_default_weight', '5.0' ),
		'weightUnit'      => get_option( 'woo_pudo_weight_unit', 'KG' ),
		'dimensionUnit'   => get_option( 'woo_pudo_dimension_unit', 'CM' ),
		'width'           => get_option( 'woo_pudo_default_width', '10.0' ),
		'height'          => get_option( 'woo_pudo_default_height', '2.0' ),
		'length'          => get_option( 'woo_pudo_default_length', '10.0' ),
	);

	$params  = wp_parse_args( $params, $default_params );
	$results = woo_pudo_make_request( '/SearchDealers', $params );

	// Cache SearchDealers results (default 1 hour, filterable)
	$ttl = apply_filters('woo_pudo_dealer_cache_ttl', HOUR_IN_SECONDS);
	set_transient( $cache_key, $results, $ttl );

	return $results;
}

/**
 * Place a new shipment
 *
 * @param array $shipment_data Shipment details
 * @return array|WP_Error
 */
function woo_pudo_place_shipment( $shipment_data ) {
	$default_params = array(
		'partnerCode'     => $GLOBALS['woo_pudo_config']['partner_code'],
		'partnerPassword' => $GLOBALS['woo_pudo_config']['partner_password'],
	);

	$params = wp_parse_args( $shipment_data, $default_params );

	error_log( 'Shipment Deamon: ' . print_r( $params, true ) );

	return woo_pudo_make_request( '/PlaceShipment', $params );
}

/**
 * Get shipment status
 *
 * @param string $tracking_number Shipment tracking number
 * @return array|WP_Error
 */
function woo_pudo_get_shipment_status( $tracking_number ) {
	$tracking_number = sanitize_text_field( $tracking_number );

	$params = array(
		'partnerCode'     => $GLOBALS['woo_pudo_config']['partner_code'],
		'partnerPassword' => $GLOBALS['woo_pudo_config']['partner_password'],
		'trackingNumber'  => $tracking_number,
	);

	return woo_pudo_make_request( '/PlaceShipmentStatus', $params );
}

/**
 * Log API errors
 *
 * @param string $endpoint API endpoint
 * @param string $message Error message
 * @param array  $context Additional context
 */
function woo_pudo_log_error(
	$endpoint,
	$message,
	$context = array()
) {
	if (  ! class_exists( '\WC_Logger' ) ) {
		return;
	}

	$logger  = wc_get_logger();
	$context = array_merge( array( 'source' => 'pudo-api' ), $context );

	$logger->error(
		sprintf( '[%s] %s: %s', date( 'Y-m-d H:i:s' ), $endpoint, $message ),
		$context
	);
}

/**
 * Validate API credentials
 *
 * @return bool
 */
function woo_pudo_validate_credentials() {
	if ( empty( $GLOBALS['woo_pudo_config']['partner_code'] ) ||
		empty( $GLOBALS['woo_pudo_config']['partner_password'] ) ) {
		return false;
	}

	$result = woo_pudo_search_dealers( 'M5V 2T6' );

	return  ! is_wp_error( $result );
}
