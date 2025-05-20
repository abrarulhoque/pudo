<?php
/**
 * Manual PUDO Registration Admin Page
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Add submenu page to PUDO menu
add_action('admin_menu', 'woo_pudo_add_manual_register_page', 20);
function woo_pudo_add_manual_register_page() {
    add_submenu_page(
        'woo-pudo-settings',
        'Manual Tracking Registration',
        'Manual Registration',
        'manage_woocommerce',
        'woo-pudo-manual-register',
        'woo_pudo_render_manual_register_page'
    );
}

// Register admin scripts and styles
add_action('admin_enqueue_scripts', 'woo_pudo_register_admin_scripts');
function woo_pudo_register_admin_scripts($hook) {
    // Only load on our page
    if ($hook != 'pudo_page_woo-pudo-manual-register') {
        return;
    }

    // Register and enqueue our scripts and styles
    wp_enqueue_style('woo-pudo-admin-styles', WOO_PUDO_PLUGIN_URL . 'assets/css/admin-styles.css', array(), WOO_PUDO_PLUGIN_VERSION);
    wp_enqueue_script('woo-pudo-manual-register', WOO_PUDO_PLUGIN_URL . 'assets/js/manual-register.js', array('jquery'), WOO_PUDO_PLUGIN_VERSION, true);
    
    // Pass the admin ajax URL and nonce to our JS
    wp_localize_script('woo-pudo-manual-register', 'pudoManualRegister', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('woo_pudo_manual_register_nonce'),
        'partnerCode' => get_option('woo_pudo_partner_code', ''),
        'testMode' => get_option('woo_pudo_test_mode', 'yes'),
        'notificationPreference' => get_option('woo_pudo_notification_preference', '3')
    ));
}

// Render the manual registration page
function woo_pudo_render_manual_register_page() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__('Manual PUDO Tracking Registration', 'woo-pudo'); ?></h1>
        
        <div class="pudo-admin-card">
            <h2><?php echo esc_html__('Order Search', 'woo-pudo'); ?></h2>
            <p><?php echo esc_html__('Search for a WooCommerce order to automatically fill in customer and PUDO details:', 'woo-pudo'); ?></p>
            
            <div class="pudo-form-group">
                <label for="pudo-order-search"><?php echo esc_html__('Order ID or Email:', 'woo-pudo'); ?></label>
                <div class="pudo-input-group">
                    <input type="text" id="pudo-order-search" class="regular-text">
                    <button type="button" id="pudo-order-search-btn" class="button button-secondary"><?php echo esc_html__('Search', 'woo-pudo'); ?></button>
                </div>
                <p class="description"><?php echo esc_html__('Enter the order ID or customer email address', 'woo-pudo'); ?></p>
            </div>
            
            <div id="pudo-order-search-results"></div>
        </div>
        
        <div class="pudo-admin-card">
            <h2><?php echo esc_html__('PUDO Point Details', 'woo-pudo'); ?></h2>
            
            <div class="pudo-form-group">
                <label for="pudo-dealer-no"><?php echo esc_html__('PUDO Dealer Number (serial)*:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-dealer-no" class="regular-text" required>
                <p class="description"><?php echo esc_html__('Enter the PUDO point serial number', 'woo-pudo'); ?></p>
            </div>
        </div>
        
        <div class="pudo-admin-card">
            <h2><?php echo esc_html__('Order Information', 'woo-pudo'); ?></h2>
            
            <div class="pudo-form-group">
                <label for="pudo-order-id"><?php echo esc_html__('Order ID:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-order-id" class="regular-text">
                <p class="description"><?php echo esc_html__('WooCommerce order ID', 'woo-pudo'); ?></p>
            </div>
            
            <div class="pudo-form-group">
                <label for="pudo-tracking-number"><?php echo esc_html__('Tracking Number*:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-tracking-number" class="regular-text" required>
                <p class="description"><?php echo esc_html__('Shipment tracking number', 'woo-pudo'); ?></p>
            </div>
            
            <div class="pudo-form-group">
                <label for="pudo-carrier"><?php echo esc_html__('Carrier:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-carrier" class="regular-text">
                <p class="description"><?php echo esc_html__('Shipping carrier (e.g., UPS, FedEx)', 'woo-pudo'); ?></p>
            </div>
        </div>
        
        <div class="pudo-admin-card">
            <h2><?php echo esc_html__('Customer Information', 'woo-pudo'); ?></h2>
            
            <div class="pudo-form-group">
                <label for="pudo-member-name"><?php echo esc_html__('Customer Name*:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-member-name" class="regular-text" required>
                <p class="description"><?php echo esc_html__('Format: First Last', 'woo-pudo'); ?></p>
            </div>
            
            <div class="pudo-form-group">
                <label for="pudo-member-email"><?php echo esc_html__('Email*:', 'woo-pudo'); ?></label>
                <input type="email" id="pudo-member-email" class="regular-text" required>
            </div>
            
            <div class="pudo-form-group">
                <label for="pudo-member-mobile"><?php echo esc_html__('Phone*:', 'woo-pudo'); ?></label>
                <input type="tel" id="pudo-member-mobile" class="regular-text" required>
            </div>
            
            <div class="pudo-form-group">
                <label for="pudo-member-address"><?php echo esc_html__('Address*:', 'woo-pudo'); ?></label>
                <input type="text" id="pudo-member-address" class="regular-text" required>
            </div>
            
            <div class="pudo-form-row">
                <div class="pudo-form-group">
                    <label for="pudo-member-city"><?php echo esc_html__('City*:', 'woo-pudo'); ?></label>
                    <input type="text" id="pudo-member-city" required>
                </div>
                
                <div class="pudo-form-group">
                    <label for="pudo-member-province"><?php echo esc_html__('Province/State*:', 'woo-pudo'); ?></label>
                    <input type="text" id="pudo-member-province" required>
                </div>
                
                <div class="pudo-form-group">
                    <label for="pudo-member-postal"><?php echo esc_html__('Postal Code*:', 'woo-pudo'); ?></label>
                    <input type="text" id="pudo-member-postal" required>
                </div>
            </div>
        </div>
        
        <div class="pudo-admin-card">
            <button type="button" id="pudo-submit-registration" class="button button-primary button-large"><?php echo esc_html__('Register with PUDO', 'woo-pudo'); ?></button>
            <div id="pudo-result" class="pudo-result"></div>
        </div>
    </div>
    <?php
}

// Handle the AJAX request for manual registration
add_action('wp_ajax_woo_pudo_manual_register', 'woo_pudo_handle_manual_register');
function woo_pudo_handle_manual_register() {
    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'woo_pudo_manual_register_nonce')) {
        wp_send_json_error('Security check failed');
    }
    
    // Verify user permissions
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error('Permission denied');
    }
    
    // Get and sanitize form data
    $dealer_no = isset($_POST['dealerNo']) ? sanitize_text_field($_POST['dealerNo']) : '';
    $tracking_number = isset($_POST['trackingNumber']) ? sanitize_text_field($_POST['trackingNumber']) : '';
    $order_id = isset($_POST['orderId']) ? sanitize_text_field($_POST['orderId']) : '';
    $carrier = isset($_POST['carrier']) ? sanitize_text_field($_POST['carrier']) : '';
    
    $member_name = isset($_POST['memberName']) ? sanitize_text_field($_POST['memberName']) : '';
    $member_email = isset($_POST['memberEmail']) ? sanitize_email($_POST['memberEmail']) : '';
    $member_mobile = isset($_POST['memberMobile']) ? sanitize_text_field($_POST['memberMobile']) : '';
    $member_address = isset($_POST['memberAddress']) ? sanitize_text_field($_POST['memberAddress']) : '';
    $member_city = isset($_POST['memberCity']) ? sanitize_text_field($_POST['memberCity']) : '';
    $member_province = isset($_POST['memberProvince']) ? sanitize_text_field($_POST['memberProvince']) : '';
    $member_postal = isset($_POST['memberPostal']) ? sanitize_text_field($_POST['memberPostal']) : '';
    
    // Handle extended ZIP codes if present
    if (!empty($member_postal) && strpos($member_postal, '-') !== false) {
        $postal_parts = explode('-', $member_postal);
        $member_postal = trim($postal_parts[0]);
    }
    
    // Validate required fields
    if (empty($dealer_no) || empty($tracking_number) || empty($member_name) || 
        empty($member_email) || empty($member_mobile) || empty($member_address) || 
        empty($member_city) || empty($member_province) || empty($member_postal)) {
        wp_send_json_error('Please fill in all required fields');
    }
    
    // Prepare order details text
    $order_details_text = $order_id ? 
        "{$order_id} - Via - {$carrier}" : 
        "Manual Registration - " . current_time('Y-m-d');
    
    // Prepare shipment data
    $shipment_data = array(
        'dealerNo' => $dealer_no,
        'NotificationPreference' => intval(get_option('woo_pudo_notification_preference', 3)),
        'memberMobile' => $member_mobile,
        'memberEmail' => $member_email,
        'memberName' => $member_name,
        'memberAddress' => $member_address,
        'memberCity' => $member_city,
        'memberProvince' => $member_province,
        'memberPostal' => $member_postal,
        'orderDetails' => $order_details_text,
        'trackingNumber' => $tracking_number,
    );
    
    try {
        // Call the PUDO API through the existing function
        $shipment_result = woo_pudo_place_shipment($shipment_data);
        
        if (empty($shipment_result) || is_wp_error($shipment_result)) {
            wp_send_json_error('Failed to send notification to PUDO: ' . 
                (is_wp_error($shipment_result) ? $shipment_result->get_error_message() : 'Unknown error'));
        }
        
        $result_status = isset($shipment_result['Result']) ? sanitize_text_field($shipment_result['Result']) : 'ERROR';
        
        if ($result_status === 'ERROR') {
            $error_message = isset($shipment_result['Message']) ? 
                sanitize_text_field($shipment_result['Message']) : 'PUDO API returned an error';
            wp_send_json_error($error_message);
        }
        
        $pudo_no = isset($shipment_result['shipment']['PUDONo']) ? 
            sanitize_text_field($shipment_result['shipment']['PUDONo']) : '';
        $tracking_number_result = isset($shipment_result['shipment']['trackingNumber']) ? 
            sanitize_text_field($shipment_result['shipment']['trackingNumber']) : '';
        
        // If an order ID was provided, update the order with the tracking info
        if (!empty($order_id)) {
            $order = wc_get_order($order_id);
            if ($order) {
                $order->update_meta_data('_pudo_tracking_number', $tracking_number_result);
                $order->add_order_note(
                    sprintf(
                        'PUDO shipment manually created.<br>PUDO Member Number: %s <br> Tracking number: %s',
                        $pudo_no,
                        $tracking_number_result
                    ),
                    false // Don't notify customer
                );
                $order->save();
            }
        }
        
        // Return success response
        wp_send_json_success(array(
            'message' => 'Tracking number successfully registered with PUDO',
            'pudoNo' => $pudo_no,
            'trackingNumber' => $tracking_number_result
        ));
        
    } catch (Exception $e) {
        wp_send_json_error('Error: ' . $e->getMessage());
    }
}

// Handle AJAX request to search for an order
add_action('wp_ajax_woo_pudo_search_order', 'woo_pudo_handle_search_order');
function woo_pudo_handle_search_order() {
    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'woo_pudo_manual_register_nonce')) {
        wp_send_json_error('Security check failed');
    }
    
    // Verify user permissions
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error('Permission denied');
    }
    
    $search_term = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
    
    if (empty($search_term)) {
        wp_send_json_error('Please enter an order ID or customer email');
    }
    
    // Check if search term is numeric (order ID)
    if (is_numeric($search_term)) {
        $order = wc_get_order($search_term);
        if ($order) {
            $order_data = get_order_data_for_pudo($order);
            wp_send_json_success($order_data);
        } else {
            wp_send_json_error('Order not found');
        }
    } else {
        // Search by customer email
        $orders = wc_get_orders(array(
            'billing_email' => $search_term,
            'limit' => 10,
            'orderby' => 'date',
            'order' => 'DESC'
        ));
        
        if (!empty($orders)) {
            $results = array();
            foreach ($orders as $order) {
                $results[] = array(
                    'id' => $order->get_id(),
                    'number' => $order->get_order_number(),
                    'date' => $order->get_date_created()->date('Y-m-d H:i:s'),
                    'status' => $order->get_status(),
                    'total' => $order->get_formatted_order_total()
                );
            }
            wp_send_json_success(array(
                'type' => 'multiple',
                'orders' => $results
            ));
        } else {
            wp_send_json_error('No orders found for this email address');
        }
    }
}

// Helper function to get order data for PUDO
function get_order_data_for_pudo($order) {
    // Check if this is a PUDO order
    $is_pudo = false;
    $pudo_details = null;
    
    foreach ($order->get_shipping_methods() as $shipping_method) {
        if (strpos($shipping_method->get_method_id(), 'pudopoint') !== false) {
            $is_pudo = true;
            break;
        }
    }
    
    if ($is_pudo) {
        $pudo_details_raw = $order->get_meta('_chosen_pudo_details');
        if (!empty($pudo_details_raw)) {
            $pudo_details = unserialize($pudo_details_raw);
        }
    }
    
    // Get customer data
    $shipping_first_name = $order->get_shipping_first_name();
    $shipping_last_name = $order->get_shipping_last_name();
    
    return array(
        'type' => 'single',
        'order_id' => $order->get_id(),
        'is_pudo' => $is_pudo,
        'pudo_details' => $pudo_details,
        'customer' => array(
            'name' => $shipping_first_name . ' ' . $shipping_last_name,
            'email' => $order->get_billing_email(),
            'phone' => $order->get_shipping_phone() ?: $order->get_billing_phone(),
            'address' => $order->get_shipping_address_1() . ', ' . $order->get_shipping_address_2(),
            'city' => $order->get_shipping_city(),
            'province' => $order->get_shipping_state(),
            'postal' => $order->get_shipping_postcode()
        )
    );
} 