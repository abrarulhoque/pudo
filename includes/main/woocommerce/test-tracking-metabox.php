<?php
	/* Test Tracking Metabox */

	if (  ! defined( 'ABSPATH' ) ) {
		exit;
	}

	// Add metabox to order page
	add_action( 'woocommerce_admin_order_data_after_order_details', 'add_woo_pudo_test_notification_metabox' );
	add_action( 'add_meta_boxes', 'add_woo_pudo_test_notification_metabox' );
	function add_woo_pudo_test_notification_metabox() {

		$screen = isset( $_GET['page'] ) && $_GET['page'] === 'wc-orders' ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';

		add_meta_box(
			'woo_pudo_test_notification',
			'Send PUDO Test Notification',
			'render_woo_pudo_test_notification_metabox',
			$screen,
			'side',
			'default'
		);
	}

	// Render metabox content
	function render_woo_pudo_test_notification_metabox( $post_or_order_object ) {

		$order = ( $post_or_order_object instanceof WC_Order )
			? $post_or_order_object
			: wc_get_order( $post_or_order_object->ID );

		if (  ! $order ) {
			return;
		}

		$order_id = $order->get_id();

		// Check if this is a PUDO shipping order
		$is_pudo = false;
		foreach ( $order->get_shipping_methods() as $shipping_method ) {
			if ( strpos( $shipping_method->get_method_id(), 'pudopoint' ) !== false ) {
				$is_pudo = true;
				break;
			}
		}

		if (  ! $is_pudo ) {
			echo '<p>This order does not use PUDO shipping.</p>';

			return;
		}

		// Get PUDO details
		$pudo_details = $order->get_meta( '_chosen_pudo_details' );
		if ( empty( $pudo_details ) ) {
			echo '<p>No PUDO point details found for this order.</p>';

			return;
		}

		wp_nonce_field( 'pudo_test_notification', 'pudo_test_notification_nonce' );
	?>
    <div class="pudo-test-notification-wrapper">
        <p>
            <label for="test_tracking_number">Test Tracking Number:</label>
            <input type="text" id="test_tracking_number" name="test_tracking_number" value="" style="width: 100%;" />
        </p>
        <p>
            <button type="button" class="button button-primary" id="send_pudo_test_notification">Send Test Notification</button>
            <span class="spinner" style="float:none;"></span>
        </p>
    </div>

    <script type="text/javascript">
      jQuery(document).ready(function($) {
          $('#send_pudo_test_notification').on('click', function() {
              var $button = $(this);
              var $spinner = $button.next('.spinner');
              var trackingNumber = $('#test_tracking_number').val();

              if (!trackingNumber) {
                  alert('Please enter a tracking number');
                  return;
              }

              $button.prop('disabled', true);
              $spinner.addClass('is-active');

              $.ajax({
                  url: ajaxurl,
                  type: 'POST',
                  data: {
                      action: 'pudo_send_test_notification',
                      order_id: '<?php echo $order_id; ?>',
                      tracking_number: trackingNumber,
                      nonce: $('#pudo_test_notification_nonce').val()
                  },
                  success: function(response) {
                      if (response.success) {
                          alert('Test notification sent successfully!');
                      } else {
                          alert('Error: ' + (response.data || 'Unknown error occurred'));
                      }
                  },
                  error: function() {
                      alert('Error sending test notification');
                  },
                  complete: function() {
                      $button.prop('disabled', false);
                      $spinner.removeClass('is-active');
                  }
              });
          });
      });
    </script>
    <?php
    	}

    	// Handle AJAX request
    	add_action( 'wp_ajax_pudo_send_test_notification', 'handle_pudo_test_notification' );
    	function handle_pudo_test_notification() {
    		check_ajax_referer( 'pudo_test_notification', 'nonce' );

    		if (  ! current_user_can( 'edit_shop_orders' ) ) {
    			wp_send_json_error( 'Permission denied' );
    		}

    		$order_id        = isset( $_POST['order_id'] ) ? intval( $_POST['order_id'] ) : 0;
    		$tracking_number = isset( $_POST['tracking_number'] ) ? sanitize_text_field( $_POST['tracking_number'] ) : '';

    		if (  ! $order_id || ! $tracking_number ) {
    			wp_send_json_error( 'Invalid parameters' );
    		}

    		$order = wc_get_order( $order_id );
    		if (  ! $order ) {
    			wp_send_json_error( 'Order not found' );
    		}

    		try {
    			// Get PUDO point details
    			$pudo_details = unserialize( $order->get_meta( '_chosen_pudo_details' ) );
    			if ( empty( $pudo_details ) ) {
    				wp_send_json_error( 'No PUDO details found for this order' );
    			}

    			$serial = esc_html( $pudo_details['serial'] );

    			// Prepare shipment data
    			$shipment_data = array(
    				'dealerNo'               => $serial,
    				'NotificationPreference' => intval( get_option( 'woo_pudo_notification_preference', 3 ) ),
    				'memberMobile'           => $order->get_shipping_phone() ?: $order->get_billing_phone(),
    				'memberEmail'            => $order->get_billing_email(),
    				'memberName'             => $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name(),
    				'memberAddress'          => $order->get_shipping_address_1() . ', ' . $order->get_shipping_address_2(),
    				'memberCity'             => $order->get_shipping_city(),
    				'memberProvince'         => $order->get_shipping_state(),
    				'memberPostal'           => $order->get_shipping_postcode(),
    				'orderDetails'           => "Test Notification - Order #{$order_id}",
    				'trackingNumber'         => $tracking_number,
    			);

    			// Create PUDO shipment
    			$shipment_result = woo_pudo_place_shipment( $shipment_data );

    			if ( empty( $shipment_result ) || is_wp_error( $shipment_result ) ) {
    				wp_send_json_error( 'Failed to send notification to PUDO' );
    			}

    			$result_status = isset( $shipment_result['Result'] ) ? sanitize_text_field( $shipment_result['Result'] ) : 'ERROR';

    			if ( $result_status === 'ERROR' ) {
    				wp_send_json_error( 'PUDO API returned an error' );
    			}

    			// Add order note about the test
    			$order->add_order_note(
    				sprintf(
    					'PUDO test notification sent with tracking number: %s',
    					$tracking_number
    				),
    				false// Don't notify customer
    			);

    			wp_send_json_success();

    		} catch ( Exception $e ) {
    			wp_send_json_error( $e->getMessage() );
    		}
    }
