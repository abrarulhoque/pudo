<?php
	if (  ! defined( 'ABSPATH' ) ) {
		exit;
	}
	
	// Add proper include for the logger if it wasn't loaded yet
	if (!function_exists('pudo_get_logger')) {
		require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
	}

	// Helper function to reliably check if on cart page
	if (!function_exists('pudo_is_cart_page')) {
		function pudo_is_cart_page() {
			// Standard WooCommerce check
			if (function_exists('is_cart') && is_cart()) {
				return true;
			}
			
			// Check URL path for cart endpoints
			if (isset($_SERVER['REQUEST_URI'])) {
				$request_uri = sanitize_text_field($_SERVER['REQUEST_URI']);
				if (strpos($request_uri, '/cart/') !== false || 
					strpos($request_uri, '/cart') !== false) {
					return true;
				}
			}
			
			// Check AJAX actions related to cart
			if (isset($_REQUEST['wc-ajax']) && 
				in_array($_REQUEST['wc-ajax'], ['update_shipping_method', 'update_order_review', 'get_refreshed_fragments'])) {
				return true;
			}
			
			return false;
		}
	}

	if (  ! class_exists( 'WC_PUDO_Shipping_Method' ) ) {
		class WC_PUDO_Shipping_Method extends \WC_Shipping_Method {
			public $min_amount = 0;
			public $cost       = 0;

			public function __construct( $instance_id = 0 ) {
				$this->id                 = 'pudopoint';
				$this->instance_id        = absint( $instance_id );
				$this->method_title       = 'Local Pickup Delivery';
				$this->title              = 'Pickup Locally';
				$this->method_description = 'Allow customers to pick up from PUDO points';
				$this->supports           = [
					'shipping-zones',
					'instance-settings',
					'instance-settings-modal',
				];
				$this->enabled = 'yes';

				$this->init();
			}

			public function init() {
				$this->init_form_fields();
				$this->init_settings();

				$this->title      = $this->get_option( 'title', $this->method_title );
				$this->enabled    = $this->get_option( 'enabled', 'yes' );
				$this->tax_status = $this->get_option( 'tax_status', 'taxable' );
				$this->cost       = $this->get_option( 'cost', '0' );
				$this->min_amount = $this->get_option( 'min_amount', '0' );

				add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
			}

			public function init_form_fields() {
				$this->instance_form_fields = [
					'enabled'    => [
						'title'   => 'Enable',
						'type'    => 'checkbox',
						'label'   => 'Enable PUDO shipping',
						'default' => 'yes',
					],
					'title'      => [
						'title'       => 'Title',
						'type'        => 'text',
						'description' => 'This controls the title which the user sees during checkout.',
						'default'     => 'Pickup Locally',
						'desc_tip'    => true,
					],
					'tax_status' => [
						'title'       => 'Tax Status',
						'type'        => 'select',
						'description' => 'Set the tax status for this shipping method.',
						'default'     => 'taxable',
						'options'     => [
							'taxable' => 'Taxable',
							'none'    => 'None',
						],
						'desc_tip'    => true,
					],
					'cost'       => [
						'title'             => 'Cost',
						'type'              => 'number',
						'description'       => 'Enter a cost (excl. tax) or leave blank to disable.',
						'default'           => '0',
						'custom_attributes' => [
							'step' => '0.01',
							'min'  => '0',
						],
						'desc_tip'          => true,
					],
					'min_amount' => [
						'title'             => 'Minimum Order Amount',
						'type'              => 'number',
						'description'       => 'Minimum order amount for this shipping method to be available.',
						'default'           => '0',
						'custom_attributes' => [
							'step' => '0.01',
							'min'  => '0',
						],
						'desc_tip'          => true,
					],
				];
			}

			public function calculate_shipping( $package = array() ) {

				if ( $this->min_amount > 0 && $package['contents_cost'] < $this->min_amount ) {
					return;
				}

				$calculated_cost = ( $package['contents_cost'] >= 99 ) ? 0 : $this->cost;

				$rate = array(
					'id'       => $this->id,
					'label'    => $this->title,
					'cost'     => $calculated_cost,
					'calc_tax' => 'per_order',
				);

				$this->add_rate( $rate );
			}

			public function is_available( $package ) {
				if ( $this->enabled === 'no' ) {
					return false;
				}

				// Get logger for debugging
				$logger = pudo_get_logger();

				// Check minimum order amount
				if ( $this->min_amount > 0 && $package['contents_cost'] < $this->min_amount ) {
					$logger->debug('PUDO: Shipping method not available - minimum amount not met', [
						'required' => $this->min_amount,
						'current' => $package['contents_cost']
					]);
					return false;
				}

				// Check if we have a valid postal code
				if ( empty( $package['destination']['postcode'] ) ) {
					$logger->debug('PUDO: Shipping method not available - no postcode');
					return false;
				}

				// Check if force refresh is set
				$force_refresh = WC()->session->get('pudo_force_refresh', false);
				if ($force_refresh) {
					$logger->debug('PUDO: Force refresh detected in is_available check');
					return true; // Always make available during forced refresh
				}

				// Get all available shipping rates for the package
				$available_rates = WC()->shipping()->get_packages()[0]['rates'] ?? array();
				
				// Check if either Free Shipping or Standard Shipping is available
				$has_eligible_shipping = false;
				foreach ($available_rates as $rate) {
					$rate_id = $rate->get_id();
					if (strpos($rate_id, 'tree_table_rate:7:6d23a8a0_free_shipping_5_12_business_days') !== false ||
						strpos($rate_id, 'tree_table_rate:7:6d81266f_standard_shipping_5_12_business_days') !== false) {
						$has_eligible_shipping = true;
						$logger->debug('PUDO: Found eligible shipping method', ['rate_id' => $rate_id]);
						break;
					}
				}

				if (!$has_eligible_shipping) {
					$logger->debug('PUDO: No eligible shipping methods found');
				}

				return $has_eligible_shipping;
			}

			public function admin_options() {
				// Check if API credentials are configured
				if (  ! woo_pudo_validate_credentials() ) {
					echo '<div class="notice notice-error"><p>PUDO API credentials are not configured. Please configure them in the PUDO settings page.</p></div>';
				}

				parent::admin_options();
			}
		}
	}

	// Register the shipping method to WooCommerce
	add_filter( 'woocommerce_shipping_methods', 'woo_pudo_add_shipping_method' );
	function woo_pudo_add_shipping_method( $methods ) {
		$methods['pudopoint'] = 'WC_PUDO_Shipping_Method';

		return $methods;
	}

	// Add JavaScript to handle dynamic updates
	add_action( 'wp_footer', 'woo_pudo_add_scripts' );
	function woo_pudo_add_scripts() {
		if (  ! is_checkout() ) {
			return;
		}

	?>
    <style>
		.pudo-point-details{
			display: flex;
			flex-direction: column;
			align-items: flex-start;
			font-size: 0.9em;
			word-break: break-all;
			text-align: left;
		}

		.pudo-point-address, .pudo-point-distance, .pudo-point-hours {
			font-weight: 700;
			font-size: 0.9em;
			text-align: left;
		}

		.pudo-point-hours {
			font-weight: normal;
		}
    </style>
    <script type="text/javascript">
		jQuery(function($) {
			let timer;
			let previousPostcode = '';
			let hasInitialUpdate = false;
			let forceUpdateRequired = true;

			// Log function for debugging
			function pudoLog(message, data) {
				if (typeof console !== 'undefined') {
					console.log('PUDO Debug: ' + message, data || '');
				}
			}
			
			// Handle postcode field changes
			$('#billing_postcode, #shipping_postcode').on('change keyup blur', function() {
				clearTimeout(timer);
				let currentPostcode = $('#shipping_postcode').val() || $('#billing_postcode').val();
				
				pudoLog('Postcode field changed', {
					'current': currentPostcode,
					'previous': previousPostcode
				});
				
				// Only update if postcode has changed
				if (currentPostcode !== previousPostcode) {
					previousPostcode = currentPostcode;
					timer = setTimeout(updatePUDOPoints, 100);
				}
			});

			function updatePUDOPoints() {
				const postcode = $('#shipping_postcode').val() || $('#billing_postcode').val();

				if (!postcode) {
					pudoLog('No postcode available');
					return;
				}
				
				pudoLog('Triggering update_checkout for postcode', postcode);
				// Set a flag to indicate we've initiated an update
				forceUpdateRequired = false;
				// Trigger update_checkout will call the server-side code which will process the ZIP code
				$('body').trigger('update_checkout');
			}
			
			// Function to force an initial update when page loads
			function forceInitialUpdate() {
				if (hasInitialUpdate) {
					return;
				}
				
				hasInitialUpdate = true;
				const postcode = $('#shipping_postcode').val() || $('#billing_postcode').val();
				
				if (postcode) {
					pudoLog('Initial page load - forcing update for postcode', postcode);
					previousPostcode = postcode;
					forceUpdateRequired = false;
					updatePUDOPoints();
				}
			}
			
			// Run initial update after a short delay to allow page to fully load
			$(window).on('load', function() {
				setTimeout(forceInitialUpdate, 1000);
			});
			
			// Also listen for country/state changes which might affect shipping
			$('#billing_country, #shipping_country, #billing_state, #shipping_state').on('change', function() {
				setTimeout(function() {
					const postcode = $('#shipping_postcode').val() || $('#billing_postcode').val();
					if (postcode) {
						pudoLog('Country/state changed - updating with postcode', postcode);
						updatePUDOPoints();
					}
				}, 500);
			});
			
			// Listen for when checkout is updated or after it's initialized
			$('body').on('updated_checkout init_checkout', function() {
				// Check if we need a forced update (for pre-filled addresses)
				if (forceUpdateRequired) {
					setTimeout(function() {
						const postcode = $('#shipping_postcode').val() || $('#billing_postcode').val();
						if (postcode && postcode !== previousPostcode) {
							pudoLog('Post-checkout update - forcing refresh for postcode', postcode);
							previousPostcode = postcode;
							updatePUDOPoints();
							forceUpdateRequired = false;
						}
					}, 500);
				}
			});
			
			// Special handler for logged-in users with pre-filled addresses
			if ($('#shipping_postcode').length > 0 || $('#billing_postcode').length > 0) {
				$(document).ready(function() {
					// Wait a moment for all scripts to initialize
					setTimeout(function() {
						const postcode = $('#shipping_postcode').val() || $('#billing_postcode').val();
						if (postcode && forceUpdateRequired) {
							pudoLog('Document ready - address already populated, forcing update', postcode);
							previousPostcode = postcode;
							updatePUDOPoints();
							forceUpdateRequired = false;
						}
					}, 1500);
				});
			}

			// Check for init field that indicates we should trigger an immediate update
			$(document).ready(function() {
				setTimeout(function() {
					if ($('#pudo-checkout-init').length > 0) {
						const initPostcode = $('#pudo-checkout-init').data('postcode');
						pudoLog('Found checkout init trigger with postcode', initPostcode);
						
						if (initPostcode && initPostcode !== previousPostcode) {
							pudoLog('Triggering immediate update from init field');
							previousPostcode = initPostcode;
							forceUpdateRequired = false;
							updatePUDOPoints();
						}
					}
				}, 500);
			});
		});
    </script>
    <?php
	}

	// Filter shipping rates to add dynamic PUDO points
	add_filter( 'woocommerce_package_rates', 'woo_pudo_modify_shipping_rates', 100, 2 );
	function woo_pudo_modify_shipping_rates( $rates, $package ) {
		$logger = pudo_get_logger();
		
		// Don't run in admin/editor unless this is a WooCommerce frontend AJAX request.
		$is_wc_ajax = (defined('DOING_AJAX') && DOING_AJAX && isset($_REQUEST['wc-ajax']));
		if (is_admin() && ! $is_wc_ajax) {
			return $rates;
		}
		
		$is_user_logged_in = is_user_logged_in();
		$user_id = get_current_user_id();
		$is_checkout = is_checkout();
		$is_cart = pudo_is_cart_page();
		
		// Get the current hook
		$current_hook = current_filter();
		
		// Log critical debugging information
		$logger->debug('PUDO: Starting modification of shipping rates', [
			'is_checkout' => $is_checkout,
			'is_cart' => $is_cart,
			'user_logged_in' => $is_user_logged_in,
			'user_id' => $user_id,
			'hook' => $current_hook,
			'request_uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'unknown',
			'action' => isset($_REQUEST['action']) ? $_REQUEST['action'] : 'unknown',
			'wc_ajax' => isset($_REQUEST['wc-ajax']) ? $_REQUEST['wc-ajax'] : 'unknown'
		]);
		
		if ( ! is_checkout() && ! $is_cart ) {
			$logger->debug('PUDO: Not on checkout or cart page, skipping');
			return $rates;
		}

		// First, remove any existing PUDO point rates
		foreach ( $rates as $rate_id => $rate ) {
			if ( strpos( $rate_id, 'pudopoint' ) !== false ) {
				unset( $rates[$rate_id] );
				$logger->debug('PUDO: Removed existing PUDO rate', ['rate_id' => $rate_id]);
			}
		}

		// Check if Free Shipping or Standard Shipping exists
		$has_eligible_shipping = false;
		foreach ( $rates as $rate ) {
			$rate_id = $rate->get_id();
			// Check for either Free Shipping or Standard Shipping
			if ( strpos( $rate_id, 'tree_table_rate:7:6d23a8a0_free_shipping_5_12_business_days' ) !== false ||
				strpos( $rate_id, 'tree_table_rate:7:6d81266f_standard_shipping_5_12_business_days' ) !== false ) {
				$has_eligible_shipping = true;
				$logger->debug('PUDO: Found eligible shipping method', ['rate_id' => $rate_id]);
				break;
			}
		}

		// If neither Free Shipping nor Standard Shipping is available, return rates without PUDO points
		if ( ! $has_eligible_shipping ) {
			$logger->debug('PUDO: No eligible shipping methods found, skipping');
			return $rates;
		}

		$postcode = WC()->customer->get_shipping_postcode();
		if ( empty( $postcode ) ) {
			$postcode = WC()->customer->get_billing_postcode();
			$logger->debug('PUDO: Using billing postcode as shipping postcode is empty', ['billing_postcode' => $postcode]);
		}
		
		if ( empty( $postcode ) ) {
			$logger->debug('PUDO: No postcode available, skipping');
			return $rates;
		}
		
		// Log customer data for debugging
		$logger->debug('PUDO: Customer data check', [
			'shipping_postcode' => WC()->customer->get_shipping_postcode(),
			'billing_postcode' => WC()->customer->get_billing_postcode(),
			'shipping_address_1' => WC()->customer->get_shipping_address_1(),
			'billing_address_1' => WC()->customer->get_billing_address_1()
		]);
		
		// Handle extended ZIP codes in the UI level (the API function also handles this now)
		if (strpos($postcode, '-') !== false) {
			$postal_parts = explode('-', $postcode);
			$postcode = trim($postal_parts[0]);
			$logger->debug('PUDO: Extended ZIP code detected in shipping. Using first part', ['original' => WC()->customer->get_shipping_postcode(), 'parsed' => $postcode]);
		}

		// Log action and postcode
		$logger->info('PUDO: Modifying shipping rates for postcode', ['postcode' => $postcode]);
		
		// Check session to see if we have any cached points for this postcode
		$session_data = WC()->session->get('pudo_session_data');
		$session_postcode = isset($session_data['postcode']) ? $session_data['postcode'] : '';
		
		$logger->debug('PUDO: Session check', [
			'session_postcode' => $session_postcode,
			'current_postcode' => $postcode,
			'session_exists' => !empty($session_data)
		]);
			
		// Search for dealers
		$points = woo_pudo_search_dealers( $postcode );
		
		if (!empty($points)) {
			$logger->info('PUDO: Found points for postcode', ['count' => count($points), 'postcode' => $postcode]);
			
			// Save this successful lookup in the session
			WC()->session->set('pudo_session_data', [
				'postcode' => $postcode,
				'timestamp' => time()
			]);
		} else {
			$logger->warning('PUDO: No points found or error occurred for postcode', ['postcode' => $postcode]);
			return $rates; // Return without adding PUDO points if none are found
		}

		if ( empty( $points ) || is_wp_error( $points ) ) {
			if (is_wp_error($points)) {
				$logger->error('PUDO: API error', ['error' => $points->get_error_message()]);
			} else {
				$logger->error('PUDO: Empty response from API');
			}
			return $rates;
		}

		$locations = pudo_format_points( $points );
		$dealers   = $locations['dealers'];

		// If no dealers found, return without PUDO points
		if ( empty( $dealers ) ) {
			$logger->warning('PUDO: No dealers found after formatting response');
			return $rates;
		}

		// Get settings
		$max_points   = intval( get_option( 'woo_pudo_max_points', 3 ) );
		$max_distance = intval( get_option( 'woo_pudo_max_distance', 50 ) );

		// Filter by distance
		$dealers = array_filter( $dealers, function ( $dealer ) use ( $max_distance ) {
			return isset( $dealer['distance'] ) && $dealer['distance'] <= $max_distance;
		} );

		// If no dealers within max distance, return without PUDO points
		if ( empty( $dealers ) ) {
			$logger->warning('PUDO: No dealers within max distance', ['max_distance' => $max_distance]);
			return $rates;
		}

		// Sort by distance
		usort( $dealers, function ( $a, $b ) {
			return $a['distance'] <=> $b['distance'];
		} );

		// Limit number of points
		$dealers = array_slice( $dealers, 0, $max_points );
		
		$logger->info('PUDO: Adding PUDO points to shipping options', [
			'dealer_count' => count($dealers),
			'max_points' => $max_points
		]);

		// Add individual PUDO points as shipping methods
		$rate_label = 'PUDO (3-5 Business Days)';
		$rate_cost  = ( isset($package['contents_cost']) && $package['contents_cost'] >= 99 ) ? 0 : 8.00;

		foreach ( $dealers as $index => $dealer ) {
			$dealer_name     = isset( $dealer['name'] ) ? 'PUDO (' . $dealer['serial'] . '-' . $dealer['name'] . ')' : 'PUDO Point' . $index;
			$dealer_address  = $dealer['address1'] . $dealer['address2'] . ',' . $dealer['city'] . ',' . $dealer['province'] . ',' . $dealer['postal_code'];
			$dealer_Phone    = $dealer['phone'];
			$dealer_serial   = $dealer['serial'];
			$dealer_hours    = $dealer['hours'];
			$dealer_open24S  = $dealer['open24S'];
			$dealer_distance = $dealer['distance'];

			$country_code = pudo_normalize_country_code( $dealer['country'] );
			$state_code   = pudo_normalize_state_code( $dealer['province'], $country_code );

			$dealer_meta = [
				"name"              => $dealer_name,
				"phone"             => $dealer_Phone,
				"address"           => $dealer_address,
				"shipping_address"  => $dealer['address1'] . ', ' . $dealer['address2'],
				"shipping_city"     => $dealer['city'],
				"shipping_state"    => $state_code,
				"shipping_postcode" => $dealer['postal_code'],
				"shipping_country"  => $country_code,
				"serial"            => $dealer_serial,
				"hours"             => $dealer_hours,
				"open24S"           => $dealer_open24S,
				"distance"          => $dealer_distance,
			];

			try {
				// Create a unique rate ID
				$rate_id  = 'pudopoint_' . $index;
				$rate_obj   = new WC_Shipping_Rate($rate_id, $rate_label, $rate_cost, array(), 'pudopoint');

				// Store the meta data in the same way as the primary function does
				$rate_obj->add_meta_data('description', serialize($dealer_meta));

				// Add the rate to the list
				$rates[$rate_id] = $rate_obj;
				
				$logger->debug('PUDO: Added shipping rate', [
					'rate_id' => $rate_id,
					'dealer_name' => $dealer_name,
					'distance' => $dealer_distance
				]);
			} catch ( Exception $e ) {
				$logger->error('PUDO: Rate creation error', [
					'error' => $e->getMessage(),
					'dealer' => $dealer_name
				]);
				continue;
			}
		}

		// Fast-path during final checkout submit to avoid network calls if we already have a selected point
		$doing_checkout_submit = (defined('DOING_AJAX') && DOING_AJAX && isset($_REQUEST['wc-ajax']) && $_REQUEST['wc-ajax'] === 'checkout');
		if ( $doing_checkout_submit && isset(WC()->session) ) {
			$selected_point = WC()->session->get('pudo_selected_point');
			$selected_rate  = WC()->session->get('pudo_selected_rate_id');

			if ( is_array($selected_point) && ! empty($selected_rate) ) {
				try {
					$country_code = pudo_normalize_country_code( $selected_point['shipping_country'] );
					$state_code   = pudo_normalize_state_code( $selected_point['shipping_state'], $country_code );

					$dealer_meta = $selected_point;
					$dealer_meta['shipping_country'] = $country_code;
					$dealer_meta['shipping_state']   = $state_code;

					$rate_cost  = ( isset($package['contents_cost']) && $package['contents_cost'] >= 99 ) ? 0 : 8.00;
					$rate_label = 'PUDO (3-5 Business Days)';
					$rate_obj   = new WC_Shipping_Rate( $selected_rate, $rate_label, $rate_cost, array(), 'pudopoint' );
					$rate_obj->add_meta_data( 'description', serialize( $dealer_meta ) );

					$rates[ $selected_rate ] = $rate_obj;
					return $rates; // skip any network calls
				} catch ( \Exception $e ) {
					// fall back to normal path
				}
			}
		}

		return $rates;
	}

	// Add a higher priority hook to catch any missed shipping rate modifications
	add_filter('woocommerce_package_rates', 'woo_pudo_ensure_shipping_rates', 100, 2);
	function woo_pudo_ensure_shipping_rates($rates, $package) {
		// Don't run in admin/editor unless this is a WooCommerce frontend AJAX request.
		$is_wc_ajax = (defined('DOING_AJAX') && DOING_AJAX && isset($_REQUEST['wc-ajax']));
		if (is_admin() && ! $is_wc_ajax) {
			return $rates;
		}
		
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Get useful context info for debugging
		$is_user_logged_in = is_user_logged_in();
		$user_id = get_current_user_id();
		$is_checkout = is_checkout();
		$is_cart = pudo_is_cart_page();
		$current_hook = current_filter();
		$session_exists = false;
		$session_postcode = '';
		
		// Get the current request details for logging
		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field($_SERVER['REQUEST_URI']) : '';
		$action = isset($_REQUEST['action']) ? sanitize_text_field($_REQUEST['action']) : 'unknown';
		$wc_ajax = isset($_REQUEST['wc-ajax']) ? sanitize_text_field($_REQUEST['wc-ajax']) : 'unknown';
		
		// Log critical debugging information
		$logger->debug('PUDO: Secondary check of shipping rates', [
			'is_checkout' => $is_checkout,
			'is_cart' => $is_cart,
			'user_logged_in' => $is_user_logged_in,
			'user_id' => $user_id,
			'hook' => $current_hook,
			'request_uri' => $request_uri,
			'action' => $action,
			'wc_ajax' => $wc_ajax
		]);
		
		// Check if a valid shipping method exists in the rates
		$found_eligible_method = false;
		foreach ($rates as $rate) {
			if (strpos($rate->id, 'pudopoint') === false) {
				$found_eligible_method = true;
				$logger->debug('PUDO: Found eligible shipping method in secondary check', [
					'rate_id' => $rate->id
				]);
				break;
			}
		}
		
		// If we're on checkout and have rates but no PUDO, check if we need to add PUDO points
		$has_pudo_points = false;
		foreach ($rates as $rate) {
			if (strpos($rate->id, 'pudopoint') !== false) {
				$has_pudo_points = true;
				break;
			}
		}
		
		// Need to add PUDO points if:
		// 1. We're on checkout or processing an AJAX update
		// 2. We found an eligible shipping method
		// 3. We don't already have PUDO points
		if ($found_eligible_method && !$has_pudo_points && 
			($is_checkout || $wc_ajax === 'update_order_review')) {
			
			$shipping_postcode = WC()->customer->get_shipping_postcode();
			$billing_postcode = WC()->customer->get_billing_postcode();
			
			// Log customer data details
			$logger->debug('PUDO: Secondary shipping rates - customer data check', [
				'shipping_postcode' => $shipping_postcode,
				'billing_postcode' => $billing_postcode,
				'shipping_address_1' => WC()->customer->get_shipping_address_1(),
				'billing_address_1' => WC()->customer->get_billing_address_1()
			]);
			
			// Get a valid postcode to use
			$postcode = !empty($shipping_postcode) ? $shipping_postcode : $billing_postcode;
			
			if (!empty($postcode)) {
				$logger->info('PUDO: Secondary check - modifying shipping rates for postcode', [
					'postcode' => $postcode
				]);
				
				// Check session to see if we've already processed this postcode
				if (isset(WC()->session)) {
					$session_postcode = WC()->session->get('pudo_postcode', '');
					$session_exists = !empty($session_postcode);
					
					$logger->debug('PUDO: Secondary session check', [
						'session_postcode' => $session_postcode,
						'current_postcode' => $postcode,
						'session_exists' => $session_exists
					]);
				}
				
				// Search for nearby dealers
				if (!empty($postcode)) {
					// Check the session cache first
					$pudo_cache = WC()->session->get('pudo_points_cache');
					$dealers = [];
					
					if (empty($pudo_cache) || $pudo_cache['postcode'] !== $postcode) {
						// Fetch raw points from API
						$points_response = woo_pudo_search_dealers($postcode);

						// Always format the response so we consistently work with dealer arrays
						$formatted      = pudo_format_points($points_response);
						$dealers        = isset($formatted['dealers']) ? $formatted['dealers'] : [];

						// Cache the FORMATTED dealers list only (avoid storing raw API response strings)
						WC()->session->set('pudo_points_cache', [
							'postcode' => $postcode,
							'dealers'  => $dealers
						]);
						
						// Remember the last used postcode
						WC()->session->set('pudo_postcode', $postcode);
						
						$logger->info('PUDO: Secondary check - found points for postcode', [
							'count'    => count($dealers),
							'postcode' => $postcode
						]);
					} else {
						// Use cached dealers
						$dealers = $pudo_cache['dealers'];
						$logger->debug('PUDO: Secondary check - using cached dealers', [
							'count' => count($dealers),
							'postcode' => $postcode
						]);
					}
					
					// Add PUDO shipping options
					if (!empty($dealers)) {
						$max_points = get_option('woo_pudo_max_points', 3);
						$max_distance = get_option('woo_pudo_max_distance', 50);
						
						// Filter dealers by distance and limit to max_points
						$filtered_dealers = [];
						foreach ($dealers as $dealer) {
							if ($dealer['distance'] <= $max_distance) {
								$filtered_dealers[] = $dealer;
								if (count($filtered_dealers) >= $max_points) {
									break;
								}
							}
						}
						
						if (!empty($filtered_dealers)) {
							$logger->info('PUDO: Secondary check - adding PUDO points to shipping options', [
								'dealer_count' => count($filtered_dealers),
								'max_points' => $max_points
							]);
							
							// Add PUDO shipping rates
							$count = 0;
							foreach ($filtered_dealers as $dealer) {
								$label = $dealer['name'] . ' - ' . sprintf(__('%.1f miles away', 'woo-pudo'), $dealer['distance']);

								// Build a user-friendly address string
								$dealer_address = trim($dealer['address1'] . ' ' . $dealer['address2']) . ', ' . $dealer['city'] . ', ' . $dealer['province'] . ', ' . $dealer['postal_code'];

								$country_code = pudo_normalize_country_code( $dealer['country'] );
								$state_code   = pudo_normalize_state_code( $dealer['province'], $country_code );

								$dealer_meta = [
									'name'               => $dealer['name'],
									'phone'              => isset($dealer['phone']) ? $dealer['phone'] : '',
									'address'            => $dealer_address,
									'distance'           => $dealer['distance'],
									'postcode'           => $dealer['postal_code'],
									'hours'              => isset($dealer['hours']) ? $dealer['hours'] : '',
									'open24S'            => isset($dealer['open24S']) ? $dealer['open24S'] : '',
									'serial'             => isset($dealer['serial']) ? $dealer['serial'] : '',
									'shipping_address'   => trim($dealer['address1'] . ', ' . $dealer['address2']),
									'shipping_city'      => $dealer['city'],
									'shipping_state'     => $state_code,
									'shipping_postcode'  => $dealer['postal_code'],
									'shipping_country'   => $country_code
								];
								
								// Create a unique rate ID
								$rate_id  = 'pudopoint_' . $count;
								$rate_label = 'PUDO (3-5 Business Days)';
								$rate_cost  = ( isset($package['contents_cost']) && $package['contents_cost'] >= 99 ) ? 0 : 8.00;
								$rate_obj   = new WC_Shipping_Rate($rate_id, $rate_label, $rate_cost, array(), 'pudopoint');

								// Store the meta data in the same way as the primary function does
								$rate_obj->add_meta_data('description', serialize($dealer_meta));

								// Add the rate to the list
								$rates[$rate_id] = $rate_obj;
								
								$logger->debug('PUDO: Secondary check - added shipping rate', [
									'rate_id' => $rate_id,
									'dealer_name' => $dealer['name'],
									'distance' => $dealer['distance']
								]);
								
								$count++;
							}
						} else {
							$logger->warning('PUDO: Secondary check - no dealers within max distance', [
								'max_distance' => $max_distance
							]);
						}
					}
				}
			}
		}
		
		return $rates;
	}

	// Override the shipping method label in cart and checkout
	add_filter( 'woocommerce_cart_shipping_method_full_label', 'woo_pudo_override_shipping_label', 10, 2 );
	function woo_pudo_override_shipping_label( $label, $method ) {
		if ( strpos( $method->get_id(), 'pudopoint' ) !== false ) {
			// Replace the label with our custom label
			$label = 'PUDO (3-5 Business Days)';
			
			// Add the cost if it's not free
			if ( $method->cost > 0 ) {
				$label .= ': ' . wc_price( $method->cost );
			}
		}
		return $label;
	}

	add_filter( 'custom_cart_shipping_html', 'woo_pudo_show_shipping_description', 10, 1 );
	function woo_pudo_show_shipping_description(
		$method
	) {
		// Handle both WC_Shipping_Rate objects and array formats
		$method_id = '';
		$html      = '';

		if ( is_object( $method ) && method_exists( $method, 'get_id' ) ) {
			$method_id = $method->get_id();
		} elseif ( is_array( $method ) && isset( $method['id'] ) ) {
			$method_id = $method['id'];
		} elseif ( is_numeric( $method ) ) {
			$method_id = strval( $method );
		}

		if ( empty( $method_id ) || strpos( $method_id, 'pudopoint' ) === false ) {
			return;
		}

		$meta_data = [];
		if ( is_object( $method ) && method_exists( $method, 'get_meta_data' ) ) {
			$meta_data = $method->get_meta_data();
		} elseif ( is_array( $method ) && isset( $method['meta_data'] ) ) {
			$meta_data = $method['meta_data'];
		}

		if (  ! empty( $meta_data['description'] ) ) {
			$meta     = unserialize( $meta_data['description'] );
			$display_name = isset($meta['display_name']) ? esc_html($meta['display_name']) : '';
			$name = esc_html( $meta['name'] );
			$address  = esc_html( $meta['address'] );
			$hours    = esc_html( $meta['hours'] );
			$open24S  = esc_html( $meta['open24S'] );
			$distance = esc_html( $meta['distance'] );
			$serial   = esc_html( $meta['serial'] );

			if ( $open24S === 'Open 24x7' ) {
				$hours = 'Open 24/7';
			} else {
				$hours = format_schedule( $hours );
			}

			$html .= '<div class="pudo-point-details">
                <div class="pudo-point-serial">' . $name . '</div>
                <div class="pudo-point-address">' . $address . '</div>
                <div class="pudo-point-distance">' . $distance . ' Miles Away</div>
                <div class="pudo-point-hours">' . $hours . '</div>
            </div>';
		}

		return $html;
	}

	// Store selected PUDO point details in order meta
	add_action( 'woocommerce_checkout_create_order', 'woo_pudo_save_shipping_point', 20, 2 );
	function woo_pudo_save_shipping_point(
		$order,
		$data
	) {
		// Get chosen shipping method
		$chosen_shipping_methods = WC()->session->get( 'chosen_shipping_methods' );
		if ( empty( $chosen_shipping_methods[0] ) || strpos( $chosen_shipping_methods[0], 'pudopoint' ) === false ) {
			return;
		}

		// Get shipping packages and rates
		$packages = WC()->shipping()->get_packages();
		if ( empty( $packages[0]['rates'] ) ) {
			return;
		}

		// Get selected rate
		$chosen_rate = $packages[0]['rates'][$chosen_shipping_methods[0]];
		if (  ! $chosen_rate ) {
			return;
		}

		// Get rate meta data
		$meta_data = $chosen_rate->get_meta_data();
		if (  ! empty( $meta_data['description'] ) ) {
			$point_details = $meta_data['description'];

			$order->update_meta_data( '_chosen_pudo_details', $point_details );

			$point_details = unserialize( $point_details );
			if (  ! empty( $point_details ) ) {
				$address  = $point_details['shipping_address'];
				$city     = $point_details['shipping_city'];
				$state    = pudo_normalize_state_code( $point_details['shipping_state'], $point_details['shipping_country'] );
				$postcode = $point_details['shipping_postcode'];
				$country  = pudo_normalize_country_code( $point_details['shipping_country'] );

				//now set the address as shipping address
				$order->set_shipping_company( $point_details['name'] );
				$order->set_shipping_address_1( $address );
				$order->set_shipping_city( $city );
				$order->set_shipping_state( $state );
				$order->set_shipping_postcode( $postcode );
				$order->set_shipping_country( $country );
			}
		}

	}

	add_action( 'woocommerce_checkout_create_order_shipping_item', 'woo_pudo_cleanup_temp_meta', 20, 4 );
	function woo_pudo_cleanup_temp_meta(
		$item,
		$package_key,
		$package,
		$order
	) {
		if ( strpos( $item->get_method_id(), 'pudopoint' ) !== false ) {
			// Remove temporary display-only meta
			$item->delete_meta_data( 'description' );
		}
	}

	//unserialize and show the _chosen_pudo_details in the order details after shipping address
	add_action( 'woocommerce_admin_order_data_after_shipping_address', 'woo_pudo_show_order_pudo_details', 10, 1 );
	function woo_pudo_show_order_pudo_details( $order ) {
		$point_details = $order->get_meta( '_chosen_pudo_details' );
		if ( empty( $point_details ) ) {
			return;
		}

		$point_details = unserialize( $point_details );
		if ( empty( $point_details ) ) {
			return;
		}

		error_log( "_chosen_pudo_details : " . print_r( $point_details, true ) );

		$name     = esc_html( $point_details['name'] );
		$phone    = esc_html( $point_details['phone'] );
		$address  = esc_html( $point_details['address'] );
		$serial   = esc_html( $point_details['serial'] );
		$hours    = esc_html( $point_details['hours'] );
		$open24S  = esc_html( $point_details['open24S'] );
		$distance = esc_html( $point_details['distance'] );

		if ( $open24S === 'Open 24x7' ) {
			$hours = 'Open 24/7';
		} else {
			$hours = format_schedule( $hours );
		}

		echo '
        <style>
          .pudo-point-details{
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            font-size: 0.9em;
            word-break: break-all;
            text-align: left;
          }

          .pudo-point-address, .pudo-point-distance, .pudo-point-hours, .pudo-point-serial {
            font-weight: 700;
            font-size: 0.9em;
            text-align: left;
          }

          .pudo-point-address, .pudo-point-hours {
            font-weight: normal;
          }
        </style>
        <h3>PUDO Point Details:</h3>
        <div class="pudo-point-details">
            <div class="pudo-point-serial">' . $name . '</div>
            <div class="pudo-point-address">' . $address . '</div>
            <div class="pudo-point-distance">' . $distance . ' Miles Away</div>
            <div class="pudo-point-hours">' . $hours . '</div>
            <div class="pudo-point-hours">' . $phone . '</div>
        </div>';
	}

	// add_action( 'woocommerce_before_calculate_totals', 'woo_pudo_validate_shipping', 10, 1 );
	function woo_pudo_validate_shipping( $cart ) {
		if (  ! is_admin() && is_checkout() ) {
			$chosen_methods = WC()->session->get( 'chosen_shipping_methods' );

			if (  ! empty( $chosen_methods ) ) {
				foreach ( $chosen_methods as $chosen_method ) {
					if ( strpos( $chosen_method, 'pudopoint' ) !== false ) {
						try {
							// Get current postcode
							$postcode = WC()->customer->get_shipping_postcode();
							if ( empty( $postcode ) ) {
								wc_add_notice( __( 'Please enter your shipping postcode.' ), 'error' );

								return;
							}
							
							// Handle extended ZIP codes
							if (strpos($postcode, '-') !== false) {
								$postal_parts = explode('-', $postcode);
								$postcode = trim($postal_parts[0]);
							}

							// Validate point exists
							$points   = woo_pudo_search_dealers( $postcode );
							$point_id = str_replace( 'pudopoint', '', $chosen_method );

							if ( empty( $points ) || ! isset( $points[$point_id] ) ) {
								// Remove invalid shipping choice
								WC()->session->set( 'chosen_shipping_methods', array() );

								wc_add_notice(
									__( 'Selected pickup point is no longer available. Please select another location.' ),
									'error'
								);

								// Log the error
								error_log( sprintf(
									'PUDO Point Validation Failed - Point: %s, Postcode: %s',
									$point_id,
									$postcode
								) );

								// Force checkout refresh
								add_action( 'wp_footer', function () {
									echo '<script>
										jQuery(function($) {
											$(document.body).trigger("update_checkout");
										});
									</script>';
								} );
							}
						} catch ( Exception $e ) {
							error_log( 'PUDO Validation Error: ' . $e->getMessage() );
							wc_add_notice(
								__( 'Unable to validate shipping method. Please try again or contact support.' ),
								'error'
							);
						}
					}
				}
			}
		}
	}

	/**
	 * Format PUDO points data
	 */
	function pudo_format_points( $points ) {

		if ( empty( $points ) || ! is_array( $points ) ) {
			return [];
		}

		$result_status = isset( $points['Result'] ) ? sanitize_text_field( $points['Result'] ) : 'ERROR';

		if ( $result_status === 'ERROR' ) {
			return [];
		}

		$dealers = isset( $points['dealers'] ) ? $points['dealers'] : [];

		$dealers_list = array_map( function ( $dealer ) {
			return [
				'id'          => sanitize_text_field( $dealer['dealerID'] ),
				'phone'       => sanitize_text_field( $dealer['dealerPhone'] ),
				'serial'      => sanitize_text_field( $dealer['dealerNo'] ),
				'name'        => sanitize_text_field( $dealer['dealerName'] ),
				'address1'    => sanitize_text_field( $dealer['dealerAddress1'] ),
				'address2'    => sanitize_text_field( $dealer['dealerAddress2'] ),
				'city'        => sanitize_text_field( $dealer['dealerCity'] ),
				'province'    => sanitize_text_field( $dealer['dealerProvince'] ),
				'postal_code' => sanitize_text_field( $dealer['dealerPostal'] ),
				'country'     => sanitize_text_field( $dealer['dealerCountry'] ),
				'hours'       => sanitize_text_field( $dealer['dealerHours'] ),
				'open24S'     => sanitize_text_field( $dealer['dealerOpen24S'] ),
				'distance'    => isset( $dealer['dealerDistance'] ) ? (float) $dealer['dealerDistance'] : 0,
			];
		}, $dealers );

		return array(
			'result'  => $result_status,
			'dealers' => $dealers_list,
		);
	}

	add_filter( 'woocommerce_cart_shipping_method_full_label', 'add_pudo_tooltip', 20, 2 );

	function add_pudo_tooltip(
		$label,
		$method
	) {
		if ( strpos( $method->get_id(), 'pudopoint' ) !== false ) {
			/*
			$tooltip_text = "We're proud to work with PUDOpoint to offer a convenient Pick-up counter at a local business near you! We will ship the package to the PUDO location you select. Once the order is delivered, you'll receive an email notification that it is ready for pick-up with the address location, Order Number, and business operation hours. Pick up the package at your own leisure with adult signature verification and never miss a delivery again!";

			$style = '
            <style>
            .pudo-tooltip {
                position: relative;
                display: inline-block;
                margin-left: 5px;
                cursor: help;
            }
            .pudo-tooltip .pudo-tooltip-text {
                visibility: hidden;
                width: 300px;
                background-color: #555;
                color: #fff;
                text-align: left;
                border-radius: 6px;
                padding: 10px;
                position: absolute;
                z-index: 1;
                bottom: 125%;
                left: 50%;
                transform: translateX(-50%);
                opacity: 0;
                transition: opacity 0.3s;
                font-size: 0.9em;
                line-height: 1.4;
            }
            .pudo-tooltip:hover .pudo-tooltip-text {
                visibility: visible;
                opacity: 1;
            }
            </style>
        ';

			return $label . ' <span class="pudo-tooltip">ⓘ<span class="pudo-tooltip-text">' . esc_html( $tooltip_text ) . '</span></span>' . $style;
			*/
			// Don't modify the label here, as we're handling it in woo_pudo_override_shipping_label
			return $label;
		}

		return $label;
	}

	// Hook into shipping calculator and checkout updates
	add_action('woocommerce_calculated_shipping', 'trigger_pudo_points_update');
	add_action('woocommerce_checkout_update_order_review', 'trigger_pudo_points_update');
	add_action('woocommerce_after_shipping_calculator', 'trigger_pudo_points_update');
	// Add action for cart fragments to ensure PUDO points are available
	add_action('woocommerce_cart_updated', 'trigger_pudo_points_update');
	add_action('woocommerce_cart_loaded_from_session', 'trigger_pudo_points_update');

	function trigger_pudo_points_update() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Get the current hook
		$current_hook = current_filter();
		
		// Log hook information
		$logger->debug('PUDO: trigger_pudo_points_update called', [
			'hook' => $current_hook,
			'action' => isset($_REQUEST['action']) ? $_REQUEST['action'] : 'unknown',
			'wc_ajax' => isset($_REQUEST['wc-ajax']) ? $_REQUEST['wc-ajax'] : 'unknown',
			'is_checkout' => is_checkout(),
			'is_cart' => pudo_is_cart_page()
		]);
		
		// Smarter cache clearing – only wipe if postcode actually changed
		if (isset(WC()->session)) {
			$ship_pc = WC()->customer ? WC()->customer->get_shipping_postcode() : '';
			$bill_pc = WC()->customer ? WC()->customer->get_billing_postcode() : '';
			$new_pc  = $ship_pc ?: $bill_pc;

			$current = WC()->session->get('pudo_points_cache');
			if (empty($current) || (isset($current['postcode']) && $current['postcode'] !== $new_pc)) {
				WC()->session->set('pudo_points_cache', null);
			}
		}

		$postcode = WC()->customer->get_shipping_postcode();
		if (empty($postcode)) {
			$postcode = WC()->customer->get_billing_postcode();
		}

		if (!empty($postcode)) {
			$logger->debug('PUDO: Triggered points update', [
				'postcode' => $postcode,
				'is_checkout' => is_checkout(),
				'is_cart' => pudo_is_cart_page()
			]);

			// Force shipping recalculation if cart exists
			if (isset(WC()->cart) && WC()->cart instanceof WC_Cart) {
				WC()->cart->calculate_shipping();
			}
		} else {
			$logger->debug('PUDO: No postcode available for update');
		}
	}

	// Add a new hook to guarantee PUDO points show for logged-in users
	add_action('woocommerce_before_checkout_form', 'pudo_ensure_checkout_points', 5);
	function pudo_ensure_checkout_points() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		if (is_user_logged_in()) {
			$logger->debug('PUDO: Before checkout form - ensuring points for logged in user');
			
			// Clear any cached points to force a fresh lookup
			if (isset(WC()->session)) {
				WC()->session->set('pudo_points_cache', null);
			}
			
			// Add a hidden field to help with the JavaScript detection
			echo '<div id="pudo-init-trigger" data-init="true" style="display:none;"></div>';
		}
	}

	// Add early checkout hook for logged-in users
	add_action('woocommerce_checkout_init', 'pudo_checkout_init_handler', 5);
	function pudo_checkout_init_handler($checkout) {
		// Bail early when running inside WP admin/editor (except legitimate WC AJAX requests)
		$is_wc_ajax = (defined('DOING_AJAX') && DOING_AJAX && isset($_REQUEST['wc-ajax']));
		if (is_admin() && ! $is_wc_ajax) {
			return;
		}

		// Must be on the actual checkout (frontend or wc-ajax context)
		if (! function_exists('is_checkout') || ! is_checkout()) {
			return;
		}

		// Require logged-in customer (matches previous behaviour)
		if (! is_user_logged_in()) {
			return;
		}

		// Guard cart access – it can be null in many contexts
		if (! isset(WC()->cart) || ! WC()->cart instanceof WC_Cart) {
			return;
		}

		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		$logger = pudo_get_logger();
		$logger->debug('PUDO: Checkout init for logged in user (frontend)');

		// Safe to recalc now
		WC()->cart->calculate_shipping();

		// Inject hidden element + JS to trigger refresh on initial page load (frontend only)
		add_action('woocommerce_checkout_before_customer_details', function() {
			echo '<div style="display:none;" id="pudo-refresh-trigger" data-refresh="true"></div>';
			echo '<script>
				jQuery(function($){
					$(window).on("load", function(){
						setTimeout(function(){
							try { $(document.body).trigger("update_checkout"); } catch(e){}
						}, 1500);
					});
				});
			</script>';
		});
	}

	// Remove checkout hook and add it with lower priority
	remove_action('woocommerce_checkout_update_order_review', 'trigger_pudo_points_update');
	add_action('woocommerce_checkout_update_order_review', 'trigger_pudo_points_update', 999);

	// Hook into cart updates to force shipping recalculation
	add_action('woocommerce_update_cart_action_cart_updated', 'woo_pudo_refresh_shipping_points', 10);
	function woo_pudo_refresh_shipping_points() {
		static $already_refreshed = false;
		
		// Prevent multiple refreshes in the same request
		if ($already_refreshed) {
			return;
		}
		
		$already_refreshed = true;
		
		// Force the shipping methods to be recalculated
		WC()->cart->calculate_shipping();
		WC()->cart->calculate_totals();
		
		if (function_exists('pudo_get_logger')) {
			$logger = pudo_get_logger();
			$logger->debug('PUDO: Refreshed shipping points after cart update', [
				'is_cart' => pudo_is_cart_page(),
				'request' => isset($_REQUEST['wc-ajax']) ? $_REQUEST['wc-ajax'] : 'unknown'
			]);
		}
	}

	// Add handler for fragments to ensure PUDO shipping points appear
	add_filter('woocommerce_update_order_review_fragments', 'pudo_ensure_shipping_fragments', 99);
	function pudo_ensure_shipping_fragments($fragments) {
		// Force shipping recalculation
		if (isset(WC()->cart) && WC()->cart !== null) {
			WC()->cart->calculate_shipping();
		}
		
		return $fragments;
	}

	// Handle session restoration after order completion
	add_action('woocommerce_thankyou', 'pudo_handle_order_completion', 10);
	add_action('woocommerce_order_status_changed', 'pudo_handle_order_completion', 10);
	function pudo_handle_order_completion($order_id) {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		$logger->debug('PUDO: Order completed, handling session restoration', [
			'order_id' => $order_id
		]);
		
		// Make sure we have a session
		if (!isset(WC()->session) || WC()->session === null) {
			return;
		}
		
		// Store the current postcode in a session variable that persists after order completion
		$postcode = WC()->customer->get_shipping_postcode();
		if (empty($postcode)) {
			$postcode = WC()->customer->get_billing_postcode();
		}
		
		if (!empty($postcode)) {
			WC()->session->set('pudo_last_postcode', $postcode);
			$logger->debug('PUDO: Saved postcode for session restoration', [
				'postcode' => $postcode
			]);
		}
	}

	// Improve the add to cart handler to ensure PUDO points show after adding products
	add_action('woocommerce_add_to_cart', 'pudo_handle_add_to_cart', 20);
	function pudo_handle_add_to_cart() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		$logger->debug('PUDO: Product added to cart - ensuring shipping points are updated');
		
		// Clear shipping cache to force refresh
		if (isset(WC()->session)) {
			WC()->session->set('pudo_points_cache', null);
		}
		
		// Set flag to indicate we need fresh PUDO points
		WC()->session->set('pudo_force_refresh', true);
		
		// Make sure we have the postcode
		$shipping_postcode = WC()->customer->get_shipping_postcode();
		$billing_postcode = WC()->customer->get_billing_postcode();
		
		if (!empty($shipping_postcode) || !empty($billing_postcode)) {
			$postcode = !empty($shipping_postcode) ? $shipping_postcode : $billing_postcode;
			$logger->debug('PUDO: Add to cart - forcing shipping update with postcode', ['postcode' => $postcode]);
			
			// Force shipping recalculation if cart exists
			if (isset(WC()->cart) && WC()->cart instanceof WC_Cart) {
				WC()->cart->calculate_shipping();
			}
		}
		
		// Add JavaScript to force update when returning to checkout
		add_action('wp_footer', function() {
			if (is_checkout()) {
				echo '<script>
					jQuery(function($) {
						// Force update after adding product to cart
						$(document).ready(function() {
							console.log("PUDO: Forcing checkout refresh after adding product");
							$(document.body).trigger("update_checkout");
						});
					});
				</script>';
			}
		});
	}

	// Fix the issue where eligible shipping methods aren't detected
	add_filter('woocommerce_package_rates', 'pudo_fix_shipping_rates_after_cart_update', 50, 2);
	function pudo_fix_shipping_rates_after_cart_update($rates, $package) {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Check if we're forcing a refresh after cart update
		$force_refresh = WC()->session->get('pudo_force_refresh', false);
		
		if ($force_refresh) {
			$logger->debug('PUDO: Processing forced refresh after cart update');
			WC()->session->set('pudo_force_refresh', false);
			
			// Check if PUDO shipping methods exist
			$has_pudo = false;
			foreach ($rates as $rate_id => $rate) {
				if (strpos($rate_id, 'pudopoint') !== false) {
					$has_pudo = true;
					break;
				}
			}
			
			if (!$has_pudo) {
				$logger->debug('PUDO: No PUDO points found during forced refresh, triggering woo_pudo_modify_shipping_rates');
				
				// Use the existing function to add PUDO rates
				$rates = woo_pudo_modify_shipping_rates($rates, $package);
			}
		}
		
		return $rates;
	}

	// Add more debugging to the main shipping rates function
	add_action('woocommerce_before_calculate_totals', 'pudo_check_shipping_methods', 10, 1);
	function pudo_check_shipping_methods($cart) {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Check if we're forcing a refresh after cart update
		$force_refresh = WC()->session->get('pudo_force_refresh', false);
		
		if ($force_refresh || is_checkout() || pudo_is_cart_page()) {
			$logger->debug('PUDO: Checking available shipping methods before calculate_totals', [
				'force_refresh' => $force_refresh,
				'is_checkout' => is_checkout(),
				'is_cart' => pudo_is_cart_page()
			]);
			
			// Force the shipping methods to be recalculated
			$cart->calculate_shipping();
		}
	}

	// Enhance the restore shipping function
	function pudo_restore_shipping_after_order() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Check if we have a session
		if (!isset(WC()->session) || WC()->session === null) {
			return;
		}
		
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		// Check if we have a stored postcode from a previous order
		$last_postcode = WC()->session->get('pudo_last_postcode');
		$current_postcode = WC()->customer->get_shipping_postcode();
		
		if (empty($current_postcode) && !empty($last_postcode)) {
			$logger->debug('PUDO: Restoring shipping from previous session', [
				'last_postcode' => $last_postcode,
				'current_postcode' => $current_postcode
			]);
			
			// Set the postcode if needed
			if (empty($current_postcode)) {
				WC()->customer->set_shipping_postcode($last_postcode);
			}
			
			// Force shipping recalculation
			WC()->cart->calculate_shipping();
			
			// Clear session cache to ensure fresh data
			WC()->session->set('pudo_points_cache', null);
			// Force refresh flag
			WC()->session->set('pudo_force_refresh', true);
		} else {
			// Even with current address, force a refresh
			WC()->session->set('pudo_force_refresh', true);
			$logger->debug('PUDO: Setting force refresh flag after add to cart');
		}
	}

	// Increase WooCommerce session duration to prevent premature expiration
	add_filter('wc_session_expiring', 'pudo_extend_session_expiring');
	add_filter('wc_session_expiration', 'pudo_extend_session_expiration');
	
	function pudo_extend_session_expiring($seconds) {
		return 60 * 60 * 47; // 47 hours (1 hour before expiration)
	}
	
	function pudo_extend_session_expiration($seconds) {
		return 60 * 60 * 48; // 48 hours
	}

	// Add an early hook to initialize shipping for users with saved addresses
	add_action('woocommerce_checkout_init', 'pudo_checkout_init_for_logged_in_users');
	function pudo_checkout_init_for_logged_in_users() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Only run this for logged-in users (who might have saved addresses)
		if (is_user_logged_in()) {
			$logger->debug('PUDO: Checkout init for logged in user');
			
			// Clear any existing cache to ensure fresh lookup
			if (isset(WC()->session)) {
				WC()->session->set('pudo_points_cache', null);
			}
			
			// Force shipping calculation one time during page load
			if (is_checkout() && isset(WC()->cart)) {
				// Get the current postcodes
				$shipping_postcode = WC()->customer->get_shipping_postcode();
				$billing_postcode = WC()->customer->get_billing_postcode();
				
				// Log what we found
				$logger->debug('PUDO: Checkout init - checking for address data', [
					'shipping_postcode' => $shipping_postcode,
					'billing_postcode' => $billing_postcode,
					'shipping_address' => WC()->customer->get_shipping_address(),
					'billing_address' => WC()->customer->get_billing_address()
				]);
				
				// If we have a valid postcode, ensure shipping gets updated
				if (!empty($shipping_postcode) || !empty($billing_postcode)) {
					WC()->session->set('pudo_checkout_init', true);
					
					// Add a hidden field for JS detection
					add_action('woocommerce_before_checkout_form', function() {
						echo '<input type="hidden" id="pudo-checkout-init" value="1" data-postcode="' . 
							esc_attr(WC()->customer->get_shipping_postcode() ?: WC()->customer->get_billing_postcode()) . '">';
					}, 5);
				}
			}
		}
	}

	// Also add a hook to trigger shipping calculation when initial checkout renders
	add_action('woocommerce_checkout_update_order_review', 'pudo_process_update_order_review');
	function pudo_process_update_order_review($posted_data) {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Check if this is the initial page load
		$is_initial = isset(WC()->session) && WC()->session->get('pudo_checkout_init', false);
		if ($is_initial) {
			$logger->debug('PUDO: Processing initial order review update');
			WC()->session->set('pudo_checkout_init', false);
			
			// Force recalculation of shipping
			WC()->cart->calculate_shipping();
		}
		
		return $posted_data;
	}

	// Restore shipping points when adding a product after order completion
	add_action('woocommerce_add_to_cart', 'pudo_restore_shipping_after_order', 10);

	// Add a hook to ensure PUDO shipping points show when returning to checkout after adding a product
	add_action('woocommerce_before_checkout_form', 'pudo_check_for_missing_shipping_options', 5);
	function pudo_check_for_missing_shipping_options() {
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Get all available shipping rates
		if (isset(WC()->cart) && WC()->cart !== null) {
			$packages = WC()->shipping()->get_packages();
			$has_pudo = false;
			
			if (!empty($packages[0]['rates'])) {
				foreach ($packages[0]['rates'] as $rate_id => $rate) {
					if (strpos($rate_id, 'pudopoint') !== false) {
						$has_pudo = true;
						break;
					}
				}
			}
			
			$logger->debug('PUDO: Before checkout - checking for PUDO shipping options', [
				'has_pudo' => $has_pudo,
				'package_count' => count($packages),
				'rates_count' => !empty($packages[0]['rates']) ? count($packages[0]['rates']) : 0
			]);
			
			if (!$has_pudo) {
				// Force a shipping calculation if PUDO points are missing
				$logger->debug('PUDO: No PUDO points found, forcing recalculation');
				WC()->session->set('pudo_force_refresh', true);
				WC()->cart->calculate_shipping();
				
				// Add JavaScript to force a checkout refresh
				add_action('wp_footer', function() {
					echo '<script>
						jQuery(function($) {
							console.log("PUDO: Missing shipping options, forcing checkout update");
							$(document).ready(function() {
								$(document.body).trigger("update_checkout");
							});
						});
					</script>';
				});
			}
		}
	}

	// Add hook to refresh shipping when returning to checkout
	add_action('template_redirect', 'pudo_handle_return_to_checkout');
	function pudo_handle_return_to_checkout() {
		if (!is_checkout()) {
			return;
		}
		
		if (!function_exists('pudo_get_logger')) {
			require_once(dirname(dirname(__FILE__)) . '/api/pudo-logger.php');
		}
		
		$logger = pudo_get_logger();
		
		// Check if we're coming back to checkout after adding a product
		$referrer = wp_get_referer();
		if ($referrer && (strpos($referrer, '/cart/') !== false || strpos($referrer, '/product/') !== false)) {
			$logger->debug('PUDO: Detected return to checkout from product/cart page, forcing shipping refresh');
			
			// Set the force refresh flag
			if (isset(WC()->session)) {
				WC()->session->set('pudo_force_refresh', true);
			}
			
			// Add JavaScript to ensure checkout is refreshed
			add_action('wp_footer', function() {
				echo '<script>
					jQuery(function($) {
						// Force refresh after returning to checkout
						$(document).ready(function() {
							console.log("PUDO: Returning to checkout, forcing refresh");
							setTimeout(function() {
								$(document.body).trigger("update_checkout");
							}, 1000);
						});
					});
				</script>';
			});
		}
	}

	// When checkout updates (customer chooses a shipping method), if a PUDO method is chosen,
	// move the WC()->customer shipping address to the selected PUDO point BEFORE taxes/totals are calculated.
	add_action( 'woocommerce_checkout_update_order_review', 'pudo_apply_tax_address_for_pudo', 20, 1 );
	function pudo_apply_tax_address_for_pudo( $posted_data ) {
		// Parse posted string into an array
		parse_str( $posted_data, $data );

		$chosen = isset( $data['shipping_method'][0] ) ? wc_clean( $data['shipping_method'][0] ) : '';
		if ( empty( $chosen ) ) {
			return;
		}

		// If user switched away from PUDO, restore original address (if we changed it)
		if ( strpos( $chosen, 'pudopoint' ) === false ) {
			if ( WC()->session && WC()->session->get( 'pudo_tax_based_on_point' ) ) {
				$orig = WC()->session->get( 'pudo_original_shipping' );
				if ( is_array( $orig ) ) {
					WC()->customer->set_shipping_address_1( $orig['address_1'] );
					WC()->customer->set_shipping_address_2( $orig['address_2'] );
					WC()->customer->set_shipping_city( $orig['city'] );
					WC()->customer->set_shipping_state( $orig['state'] );
					WC()->customer->set_shipping_postcode( $orig['postcode'] );
					WC()->customer->set_shipping_country( $orig['country'] );
					WC()->customer->save();
				}
				WC()->session->__unset( 'pudo_tax_based_on_point' );
				WC()->session->__unset( 'pudo_original_shipping' );
			}
			return;
		}

		// PUDO selected – get the chosen rate's meta to retrieve the PUDO address
		$packages = WC()->shipping()->get_packages();
		if ( empty( $packages[0]['rates'][ $chosen ] ) ) {
			return;
		}

		$rate      = $packages[0]['rates'][ $chosen ];
		$meta_data = $rate->get_meta_data();
		if ( empty( $meta_data['description'] ) ) {
			return;
		}

		$point = @unserialize( $meta_data['description'] );
		if ( ! is_array( $point ) ) {
			return;
		}

		// Remember chosen PUDO for final submit so we don't re-hit SearchDealers
		if ( WC()->session ) {
			WC()->session->set( 'pudo_selected_point', $point );
			WC()->session->set( 'pudo_selected_rate_id', $chosen );
		}

		// Save original shipping once
		if ( WC()->session && ! WC()->session->get( 'pudo_tax_based_on_point' ) ) {
			WC()->session->set( 'pudo_original_shipping', array(
				'address_1' => WC()->customer->get_shipping_address_1(),
				'address_2' => WC()->customer->get_shipping_address_2(),
				'city'      => WC()->customer->get_shipping_city(),
				'state'     => WC()->customer->get_shipping_state(),
				'postcode'  => WC()->customer->get_shipping_postcode(),
				'country'   => WC()->customer->get_shipping_country(),
			) );
		}

		// Normalize codes and move the session shipping address to the PUDO point
		$country = pudo_normalize_country_code( $point['shipping_country'] );
		$state   = pudo_normalize_state_code( $point['shipping_state'], $country );

		WC()->customer->set_shipping_address_1( $point['shipping_address'] );
		WC()->customer->set_shipping_address_2( '' );
		WC()->customer->set_shipping_city( $point['shipping_city'] );
		WC()->customer->set_shipping_state( $state );
		WC()->customer->set_shipping_postcode( $point['shipping_postcode'] );
		WC()->customer->set_shipping_country( $country );
		WC()->customer->save();

		if ( WC()->session ) {
			WC()->session->set( 'pudo_tax_based_on_point', true );
		}

		// Recalculate so totals/taxes refresh using the pickup point
		if ( WC()->cart ) {
			WC()->cart->calculate_shipping();
			WC()->cart->calculate_totals();
		}
	}
