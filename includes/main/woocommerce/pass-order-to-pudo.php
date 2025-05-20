<?php
/**
 * Pass order to PUDO
 */

// Exit if accessed directly
if (  ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'woocommerce_shipstation_shipnotify', 'woo_pudo_create_shipment', 10, 2 );

function woo_pudo_create_shipment(
	$order,
	$tracking_data
) {

	global $logger;
	$logger->hmk_ah_info( 'tracking_data - ' . print_r( $tracking_data, true ) );

	if ( $tracking_data ) {
		$tracking_number   = $tracking_data['tracking_number'];
		$tracking_provider = $tracking_data['carrier'];
	}

	$order_id = $order->get_id();

	// Verify payment status
	if (  ! $order->is_paid() ) {
		error_log( "PUDO Shipment Error: Order {$order_id} is not paid" );
		$logger->hmk_ah_error( "PUDO Shipment Error: Order {$order_id} is not paid" );

		return;
	}

	error_log( "PUDO Shipment: payment_complete for order {$order_id}" );
	$logger->hmk_ah_info( "PUDO Shipment: payment_complete for order {$order_id}" );

	// Verify if this is a PUDO shipping method
	$shipping_methods = $order->get_shipping_methods();
	$is_pudo          = false;
	foreach ( $shipping_methods as $shipping_method ) {
		if ( strpos( $shipping_method->get_method_id(), 'pudopoint' ) !== false ) {
			$is_pudo = true;
			break;
		}
	}

	if (  ! $is_pudo ) {
		return;
	}

	error_log( "PUDO Shipment: is_pudo = true" );
	$logger->hmk_ah_info( "PUDO Shipment: is_pudo = true" );

	try {
		// Get PUDO point details
		$pudo_details = unserialize( $order->get_meta( '_chosen_pudo_details' ) );

		$serial             = esc_html( $pudo_details['serial'] );
		$order_details_text = $order_id . ' - Via - ' . $tracking_provider;

		error_log( "PUDO Shipment: serial = $serial" );
		$logger->hmk_ah_info( "PUDO Shipment: serial = $serial" );
		error_log( "PUDO Shipment: tracking_number = $tracking_number" );
		$logger->hmk_ah_info( "PUDO Shipment: tracking_number = $tracking_number" );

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
			'orderDetails'           => $order_details_text,
			'trackingNumber'         => $tracking_number,
		);

		error_log( "PUDO Shipment: shipment_data = " . print_r( $shipment_data, true ) );
		$logger->hmk_ah_info( "PUDO Shipment: shipment_data = " . print_r( $shipment_data, true ) );

		// Create PUDO shipment
		$shipment_result = woo_pudo_place_shipment( $shipment_data );

		if ( empty( $shipment_result ) || is_wp_error( $shipment_result ) ) {
			wp_send_json_error( 'No PUDO points found for this postcode' );
		}

		$result_status = isset( $shipment_result['Result'] ) ? sanitize_text_field( $shipment_result['Result'] ) : 'ERROR';

		if ( $result_status === 'ERROR' ) {
			return;
		}

		$PUDONo         = isset( $shipment_result['shipment']['PUDONo'] ) ? sanitize_text_field( $shipment_result['shipment']['PUDONo'] ) : '';
		$trackingNumber = isset( $shipment_result['shipment']['trackingNumber'] ) ? sanitize_text_field( $shipment_result['shipment']['trackingNumber'] ) : '';

		$order->update_meta_data( '_pudo_tracking_number', $trackingNumber );
		$order->add_order_note(
			sprintf(
				'PUDO shipment created.<br>PUDO Member Number: %s <br> Tracking number: %s',
				$PUDONo,
				$trackingNumber
			),
			true
		);
		$order->save();

	} catch ( Exception $e ) {
		error_log( "PUDO Shipment Error for order {$order_id}: " . $e->getMessage() );
		$logger->hmk_ah_error( "PUDO Shipment Error for order {$order_id}: " . $e->getMessage() );

		$order->add_order_note(
			sprintf(
				'PUDO shipment creation failed: %s',
				$e->getMessage()
			)
		);

		// Notify admin
		wp_mail(
			get_option( 'admin_email' ),
			sprintf( 'PUDO Shipment Failed - Order #%s', $order_id ),
			$e->getMessage()
		);
	}
}
