<?php
/**
 * Custom Error Logger for WordPress plugins
 *
 * @package HMK_AH_Logger
 * @since 1.0.0
 */
class HMK_AH_Error_Logger {

	/**
	 * Log file path
	 *
	 * @var string
	 */
	private $log_file;

	/**
	 * Maximum log file size in bytes (5MB)
	 *
	 * @var integer
	 */
	private $max_file_size = 5242880;

	/**
	 * Initialize the logger
	 */
	public function __construct() {
		$upload_dir     = wp_upload_dir();
		$this->log_file = trailingslashit( $upload_dir['basedir'] ) . 'hmk-ah-error-log.txt';

		// Create log file if it doesn't exist
		if (  ! file_exists( $this->log_file ) ) {
			$this->create_log_file();
		}
	}

	/**
	 * Create log file with proper permissions
	 *
	 * @return void
	 */
	private function create_log_file() {
		$handle = @fopen( $this->log_file, 'a' );
		if ( $handle ) {
			fclose( $handle );
			chmod( $this->log_file, 0644 );
		}
	}

	/**
	 * Log message with severity level
	 *
	 * @param string $message The message to log
	 * @param string $level Error level (ERROR, WARNING, INFO)
	 * @return bool
	 */
	public function hmk_ah_log(
		$message,
		$level = 'ERROR'
	) {
		if (  ! is_writable( $this->log_file ) ) {
			return false;
		}

		// Rotate log if file is too large
		$this->maybe_rotate_logs();

		// Format the log entry
		$timestamp = current_time( 'mysql' );
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 );
		$caller    = isset( $backtrace[1]['function'] ) ? $backtrace[1]['function'] : '';
		$file      = isset( $backtrace[0]['file'] ) ? basename( $backtrace[0]['file'] ) : '';
		$line      = isset( $backtrace[0]['line'] ) ? $backtrace[0]['line'] : '';

		$log_entry = sprintf(
			"[%s] [%s] %s | File: %s | Line: %s | Caller: %s\n",
			$timestamp,
			strtoupper( $level ),
			sanitize_text_field( $message ),
			$file,
			$line,
			$caller
		);

		return error_log( $log_entry, 3, $this->log_file );
	}

	/**
	 * Rotate logs if file size exceeds limit
	 *
	 * @return void
	 */
	private function maybe_rotate_logs() {
		if ( file_exists( $this->log_file ) && filesize( $this->log_file ) > $this->max_file_size ) {
			$backup_file = $this->log_file . '.' . date( 'Y-m-d-H-i-s' ) . '.backup';
			rename( $this->log_file, $backup_file );
			$this->create_log_file();
		}
	}

	/**
	 * Log error message
	 *
	 * @param string $message Error message
	 * @return bool
	 */
	public function hmk_ah_error( $message ) {
		return $this->hmk_ah_log( $message, 'ERROR' );
	}

	/**
	 * Log warning message
	 *
	 * @param string $message Warning message
	 * @return bool
	 */
	public function hmk_ah_warning( $message ) {
		return $this->hmk_ah_log( $message, 'WARNING' );
	}

	/**
	 * Log info message
	 *
	 * @param string $message Info message
	 * @return bool
	 */
	public function hmk_ah_info( $message ) {
		return $this->hmk_ah_log( $message, 'INFO' );
	}
}

// Initialize logger
$logger = new HMK_AH_Error_Logger();
