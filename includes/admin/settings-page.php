<?php
	/**
	 * PUDO Settings Page
	 */

	// Define global variables
	$settings_page = 'woo-pudo-settings';
	$option_group  = 'woo_pudo_options';

	// Hook into WordPress actions
	add_action( 'admin_menu', 'woo_pudo_add_admin_menu' );
	add_action( 'admin_init', 'woo_pudo_init_settings' );
	add_action( 'admin_notices', 'woo_pudo_show_api_status' );

	// Add admin menu
	function woo_pudo_add_admin_menu() {
		global $settings_page;
		add_menu_page(
			'PUDO Settings',
			'PUDO',
			'manage_options',
			$settings_page,
			'woo_pudo_render_settings_page',
			'dashicons-location',
			56
		);
	}

	// Initialize settings
	function woo_pudo_init_settings() {
		global $option_group, $settings_page;

		// Register settings
		$settings = array(
			'woo_pudo_partner_code',
			'woo_pudo_partner_password',
			'woo_pudo_test_mode',
			'woo_pudo_disable_ssl_verify',
			'woo_pudo_tracking_number_prefix',
			'woo_pudo_notification_preference',
			'woo_pudo_default_weight',
			'woo_pudo_weight_unit',
			'woo_pudo_dimension_unit',
			'woo_pudo_default_width',
			'woo_pudo_default_height',
			'woo_pudo_default_length',
			'woo_pudo_max_points',
			'woo_pudo_max_distance',
			'woo_pudo_enable_logging',
			'woo_pudo_log_level',
		);

		foreach ( $settings as $setting ) {
			register_setting( $option_group, $setting, 'woo_pudo_sanitize_option' );
		}

		// Add settings sections
		add_settings_section(
			'woo_pudo_api_settings',
			'API Settings',
			'woo_pudo_render_api_section',
			$settings_page
		);

		add_settings_section(
			'woo_pudo_shipping_settings',
			'Shipping Settings',
			'woo_pudo_render_shipping_section',
			$settings_page
		);

		add_settings_section(
			'woo_pudo_display_settings',
			'Display Settings',
			'woo_pudo_render_display_section',
			$settings_page
		);
		
		add_settings_section(
			'woo_pudo_logging_settings',
			'Debug Logging',
			'woo_pudo_render_logging_section',
			$settings_page
		);

		// Add API fields
		woo_pudo_add_api_fields();

		// Add shipping fields
		woo_pudo_add_shipping_fields();

		// Add display fields
		woo_pudo_add_display_fields();
		
		// Add logging fields
		woo_pudo_add_logging_fields();
	}

	//Add API related fields
	function woo_pudo_add_api_fields() {
		global $settings_page;

		add_settings_field(
			'woo_pudo_partner_code',
			'Partner Code',
			'woo_pudo_render_text_field',
			$settings_page,
			'woo_pudo_api_settings',
			['label_for' => 'woo_pudo_partner_code']
		);

		add_settings_field(
			'woo_pudo_partner_password',
			'Partner Password',
			'woo_pudo_render_password_field',
			$settings_page,
			'woo_pudo_api_settings',
			['label_for' => 'woo_pudo_partner_password']
		);

		add_settings_field(
			'woo_pudo_test_mode',
			'Test Mode',
			'woo_pudo_render_checkbox_field',
			$settings_page,
			'woo_pudo_api_settings',
			[
				'label_for'   => 'woo_pudo_test_mode',
				'description' => 'Enable test mode to use the PUDO test environment',
			]
		);

		add_settings_field(
			'woo_pudo_disable_ssl_verify',
			'Disable SSL Verification',
			'woo_pudo_render_checkbox_field',
			$settings_page,
			'woo_pudo_api_settings',
			[
				'label_for'   => 'woo_pudo_disable_ssl_verify',
				'description' => 'Enable this option if you are having SSL verification issues',
			]
		);
	}

	// Add shipping related fields
	function woo_pudo_add_shipping_fields() {
		global $settings_page;

		add_settings_field(
			'woo_pudo_tracking_number_prefix',
			'Tracking Number Prefix',
			'woo_pudo_render_text_field',
			$settings_page,
			'woo_pudo_shipping_settings',
			[
				'label_for'   => 'woo_pudo_tracking_number_prefix',
				'description' => 'Enter a prefix to be added to generated tracking numbers',
			]
		);

		add_settings_field(
			'woo_pudo_notification_preference',
			'Notification Preference',
			'woo_pudo_render_select_field',
			$settings_page,
			'woo_pudo_shipping_settings',
			[
				'label_for' => 'woo_pudo_notification_preference',
				'options'   => [
					'1' => 'SMS Only',
					'2' => 'Email Only',
					'3' => 'Both SMS and Email',
				],
			]
		);

		// Default Dimensions Fields
		$dimension_fields = [
			'weight' => ['label' => 'Default Weight', 'default' => '5.0'],
			'width'  => ['label' => 'Default Width', 'default' => '10.0'],
			'height' => ['label' => 'Default Height', 'default' => '2.0'],
			'length' => ['label' => 'Default Length', 'default' => '10.0'],
		];

		foreach ( $dimension_fields as $key => $field ) {
			add_settings_field(
				"woo_pudo_default_{$key}",
				$field['label'],
				'woo_pudo_render_number_field',
				$settings_page,
				'woo_pudo_shipping_settings',
				[
					'label_for' => "woo_pudo_default_{$key}",
					'default'   => $field['default'],
					'step'      => '0.1',
					'min'       => '0',
				]
			);
		}

		// Units Fields
		add_settings_field(
			'woo_pudo_weight_unit',
			'Weight Unit',
			'woo_pudo_render_select_field',
			$settings_page,
			'woo_pudo_shipping_settings',
			[
				'label_for' => 'woo_pudo_weight_unit',
				'options'   => [
					'KG'  => 'Kilograms (KG)',
					'LBS' => 'Pounds (LBS)',
				],
			]
		);

		add_settings_field(
			'woo_pudo_dimension_unit',
			'Dimension Unit',
			'woo_pudo_render_select_field',
			$settings_page,
			'woo_pudo_shipping_settings',
			[
				'label_for' => 'woo_pudo_dimension_unit',
				'options'   => [
					'CM' => 'Centimeters (CM)',
					'IN' => 'Inches (IN)',
				],
			]
		);
	}

	// Add display related fields
	function woo_pudo_add_display_fields() {
		global $settings_page;

		add_settings_field(
			'woo_pudo_max_points',
			'Maximum Pickup Points',
			'woo_pudo_render_number_field',
			$settings_page,
			'woo_pudo_display_settings',
			[
				'label_for'   => 'woo_pudo_max_points',
				'default'     => '3',
				'min'         => '1',
				'max'         => '10',
				'step'        => '1',
				'description' => 'Maximum number of pickup points to display (1-10)',
			]
		);

		add_settings_field(
			'woo_pudo_max_distance',
			'Maximum Distance (Miles)',
			'woo_pudo_render_number_field',
			$settings_page,
			'woo_pudo_display_settings',
			[
				'label_for'   => 'woo_pudo_max_distance',
				'default'     => '50',
				'min'         => '1',
				'max'         => '100',
				'step'        => '1',
				'description' => 'Maximum distance in Miles (1-100)',
			]
		);
	}
	
	// Add logging related fields
	function woo_pudo_add_logging_fields() {
		global $settings_page;
		
		add_settings_field(
			'woo_pudo_enable_logging',
			'Enable Debug Logging',
			'woo_pudo_render_checkbox_field',
			$settings_page,
			'woo_pudo_logging_settings',
			[
				'label_for'   => 'woo_pudo_enable_logging',
				'description' => 'Enable detailed logging to help troubleshoot checkout issues',
			]
		);
		
		add_settings_field(
			'woo_pudo_log_level',
			'Log Level',
			'woo_pudo_render_select_field',
			$settings_page,
			'woo_pudo_logging_settings',
			[
				'label_for' => 'woo_pudo_log_level',
				'options'   => [
					'debug' => 'Debug (Most Verbose)',
					'info' => 'Info',
					'warning' => 'Warning',
					'error' => 'Error (Least Verbose)',
				],
				'description' => 'Select the level of detail to include in logs',
			]
		);
		
		// Add view logs button
		add_settings_field(
			'woo_pudo_view_logs',
			'Log Management',
			'woo_pudo_render_log_actions',
			$settings_page,
			'woo_pudo_logging_settings',
			[]
		);
	}

	// Render settings page
	function woo_pudo_render_settings_page() {
		if (  ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $settings_page, $option_group;
		
		// Handle log viewing and clearing
		if (isset($_GET['pudo_action'])) {
			if ($_GET['pudo_action'] === 'view_logs' && check_admin_referer('pudo_view_logs')) {
				woo_pudo_display_logs();
				return;
			} elseif ($_GET['pudo_action'] === 'clear_logs' && check_admin_referer('pudo_clear_logs')) {
				if (function_exists('pudo_get_logger')) {
					pudo_get_logger()->clear_logs();
					add_settings_error('pudo_logs', 'logs_cleared', 'PUDO logs have been cleared successfully.', 'updated');
				}
			}
		}
	?>
      <div class="wrap">
          <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
          <?php settings_errors(); ?>
          <form action="options.php" method="post">
              <?php
              	settings_fields( $option_group );
              	do_settings_sections( $settings_page );
              	submit_button();
              ?>
          </form>
      </div>
<?php
	}
	
	// Function to render log action buttons
	function woo_pudo_render_log_actions() {
		$view_url = wp_nonce_url(add_query_arg(['pudo_action' => 'view_logs'], admin_url('admin.php?page=woo-pudo-settings')), 'pudo_view_logs');
		$clear_url = wp_nonce_url(add_query_arg(['pudo_action' => 'clear_logs'], admin_url('admin.php?page=woo-pudo-settings')), 'pudo_clear_logs');
		
		echo '<p>';
		echo '<a href="' . esc_url($view_url) . '" class="button button-secondary">View Logs</a> ';
		echo '<a href="' . esc_url($clear_url) . '" class="button button-secondary" onclick="return confirm(\'Are you sure you want to clear all logs?\');">Clear Logs</a>';
		echo '</p>';
		echo '<p class="description">These buttons allow you to view or clear the current log files.</p>';
	}
	
	// Function to display logs
	function woo_pudo_display_logs() {
		if (!function_exists('pudo_get_logger')) {
			echo '<div class="wrap"><h1>PUDO Logs</h1><p>Logger not available.</p></div>';
			return;
		}
		
		$logger = pudo_get_logger();
		$logs = $logger->get_log_content();
		$back_url = admin_url('admin.php?page=woo-pudo-settings');
		
		echo '<div class="wrap">';
		echo '<h1>PUDO Debug Logs</h1>';
		echo '<p><a href="' . esc_url($back_url) . '" class="button">&larr; Back to Settings</a></p>';
		
		if (empty($logs)) {
			echo '<p>No logs available.</p>';
		} else {
			echo '<div style="margin-top: 20px; margin-bottom: 20px;">';
			echo '<textarea readonly style="width: 100%; height: 600px; font-family: monospace; background: #f1f1f1; padding: 10px;">';
			echo esc_textarea($logs);
			echo '</textarea>';
			echo '</div>';
		}
		
		echo '</div>';
	}

	// Sanitize option values
	function woo_pudo_sanitize_option( $value ) {
		if ( is_string( $value ) || is_numeric( $value ) ) {
			return sanitize_text_field( $value );
		}

		return $value;
	}

	// Render API section
	function woo_pudo_render_api_section() {
		echo '<p>Configure your PUDO API credentials and settings.</p>';
	}

	// Render shipping section
	function woo_pudo_render_shipping_section() {
		echo '<p>Configure default shipping parameters and preferences.</p>';
	}

	function woo_pudo_render_display_section() {
		echo '<p>Configure how PUDO points are displayed to customers.</p>';
	}
	
	// Render logging section
	function woo_pudo_render_logging_section() {
		echo '<p>Configure debug logging options for checkout. Enable detailed logging to help troubleshoot issues with PUDO locations not showing during checkout.</p>';
	}

	// Text field rendering
	function woo_pudo_render_text_field( $args ) {
		$id    = $args['label_for'];
		$value = sanitize_text_field( get_option( $id, '' ) );
	?>
    <input type="text"
        id="<?php echo esc_attr( $id ); ?>"
        name="<?php echo esc_attr( $id ); ?>"
        value="<?php echo esc_attr( $value ); ?>"
        class="regular-text">
<?php
	if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	// Password field rendering
	function woo_pudo_render_password_field( $args ) {
		$id    = $args['label_for'];
		$value = sanitize_text_field( get_option( $id, '' ) );
	?>
    <input type="password"
        id="<?php echo esc_attr( $id ); ?>"
        name="<?php echo esc_attr( $id ); ?>"
        value="<?php echo esc_attr( $value ); ?>"
        class="regular-text">
<?php
	}

	// Checkbox field rendering
	function woo_pudo_render_checkbox_field( $args ) {
		$id    = $args['label_for'];
		$value = get_option( $id, 'no' );
	?>
    <input type="checkbox"
        id="<?php echo esc_attr( $id ); ?>"
        name="<?php echo esc_attr( $id ); ?>"
        value="yes"
        <?php checked( 'yes', $value ); ?>>
<?php
	if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	// Select field rendering
	function woo_pudo_render_select_field( $args ) {
		$id      = $args['label_for'];
		$value   = get_option( $id, '' );
		$options = $args['options'];
	?>
    <select id="<?php echo esc_attr( $id ); ?>"
            name="<?php echo esc_attr( $id ); ?>">
        <?php foreach ( $options as $key => $label ): ?>
            <option value="<?php echo esc_attr( $key ); ?>"
                    <?php selected( $key, $value ); ?>>
                <?php echo esc_html( $label ); ?>
            </option>
        <?php endforeach; ?>
    </select>
<?php
	if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	// Number field rendering
	function woo_pudo_render_number_field( $args ) {
		$id      = $args['label_for'];
		$default = isset( $args['default'] ) ? $args['default'] : '0';
		$value   = sanitize_text_field( get_option( $id, $default ) );
		$step    = isset( $args['step'] ) ? $args['step'] : '1';
		$min     = isset( $args['min'] ) ? $args['min'] : '0';
		$max     = isset( $args['max'] ) ? $args['max'] : '';
	?>
<input type="number"
        id="<?php echo esc_attr( $id ); ?>"
        name="<?php echo esc_attr( $id ); ?>"
        value="<?php echo esc_attr( $value ); ?>"
        step="<?php echo esc_attr( $step ); ?>"
        min="<?php echo esc_attr( $min ); ?>"
		<?php echo $max ? 'max="' . esc_attr( $max ) . '"' : ''; ?>
        class="regular-text">
<?php
	if ( isset( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	// Show API status notice
	function woo_pudo_show_api_status() {
		global $settings_page;
		$screen = get_current_screen();
		if ( $screen->id !== 'toplevel_page_' . $settings_page ) {
			return;
		}

		if (  ! woo_pudo_validate_credentials() ) {
			echo '<div class="notice notice-error"><p>PUDO API credentials are invalid or not configured.</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>PUDO API connection successful.</p></div>';
		}
}
