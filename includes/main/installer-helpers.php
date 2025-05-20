<?php
/*
 * Contains helper functions for the install/uninstall process
 */

// Exit if accessed directly
if (  ! defined( 'ABSPATH' ) ) {
	exit;
}

//create required database tables
function woo_pudo_create_required_tables() {
	global $wpdb;

	$charset_collate = $wpdb->get_charset_collate();
	$table_name      = $wpdb->prefix . 'woo_pudo_status_log';

	$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                order_id bigint(20) NOT NULL,
                status varchar(10) NOT NULL,
                timestamp datetime NOT NULL,
                PRIMARY KEY  (id),
                KEY order_id (order_id),
                KEY status (status),
                KEY timestamp (timestamp)
            ) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	if ( $wpdb->get_var( "SHOW TABLES LIKE '$table_name'" ) != $table_name ) {
		dbDelta( $sql );
	}
}

//create default options
function woo_pudo_create_default_options() {
	//API Settings
	add_option( 'woo_pudo_test_mode', 'yes' );
	add_option( 'woo_pudo_partner_code', 'VapeSocietyStg' );
	add_option( 'woo_pudo_partner_password', 'V4peS0c1ety2024*' );

	                                                     //Shipping Settings
	add_option( 'woo_pudo_notification_preference', '3' ); //Both SMS and Email
	add_option( 'woo_pudo_tracking_number_prefix', 'PUDO-VAPE-' );
	add_option( 'woo_pudo_default_weight', '5.0' );
	add_option( 'woo_pudo_weight_unit', 'KG' );    // || LB
	add_option( 'woo_pudo_dimension_unit', 'CM' ); // || IN
	add_option( 'woo_pudo_default_width', '10.0' );
	add_option( 'woo_pudo_default_height', '2.0' );
	add_option( 'woo_pudo_default_length', '10.0' );
	add_option( 'woo_pudo_max_points', '3' );
	add_option( 'woo_pudo_max_distance', '50' );
	
	// Logging settings
	add_option( 'woo_pudo_enable_logging', 'no' );
	add_option( 'woo_pudo_log_level', 'error' );
}

//activation function
function woo_pudo_activate() {
	if (  ! woo_pudo_has_woocommerce() ) {
		deactivate_plugins( basename( WOO_PUDO_PLUGIN_DIR ) );
		wp_die( 'Sorry, but this plugin requires WooCommerce to be installed and active.' );
	}

	// Create required tables
	woo_pudo_create_required_tables();

	// Create default options
	woo_pudo_create_default_options();

	// Flush rewrite rules to make sure changes take effect
	flush_rewrite_rules();

	// Set the activation timestamp
	update_option( 'woo_pudo_installed', time() );
	update_option( 'woo_pudo_version', WOO_PUDO_PLUGIN_VERSION );
}

//deactivation function
function woo_pudo_deactivate() {
	// Clear any scheduled events
	wp_clear_scheduled_hook( 'woo_pudo_daily_tasks' );

	// Flush rewrite rules to make sure changes take effect
	flush_rewrite_rules();
}

//delete options function
function woo_pudo_delete_options() {
	//API Settings
	delete_option( 'woo_pudo_test_mode' );
	delete_option( 'woo_pudo_partner_code' );
	delete_option( 'woo_pudo_partner_password' );

	//Shipping Settings
	delete_option( 'woo_pudo_notification_preference' );
	delete_option( 'woo_pudo_tracking_number_prefix' );
	delete_option( 'woo_pudo_default_weight' );
	delete_option( 'woo_pudo_weight_unit' );
	delete_option( 'woo_pudo_dimension_unit' );
	delete_option( 'woo_pudo_default_width' );
	delete_option( 'woo_pudo_default_height' );
	delete_option( 'woo_pudo_default_length' );
	delete_option( 'woo_pudo_max_points' );
	delete_option( 'woo_pudo_max_distance' );
	
	// Logging settings
	delete_option( 'woo_pudo_enable_logging' );
	delete_option( 'woo_pudo_log_level' );

	//Plugin Settings
	delete_option( 'woo_pudo_installed' );
	delete_option( 'woo_pudo_version' );
}

//check if WooCommerce is active
function woo_pudo_has_woocommerce() {
	return class_exists( 'WooCommerce' );
}
