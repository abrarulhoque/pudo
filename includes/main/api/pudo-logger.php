<?php
/**
 * PUDO Logger Class
 * 
 * Handles detailed logging for PUDO functionality with the ability to
 * enable/disable logging and set log levels from the admin settings
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class PUDO_Logger {
    // Log levels
    const DEBUG = 'debug';
    const INFO = 'info';
    const WARNING = 'warning';
    const ERROR = 'error';
    
    // Default log file
    private $log_file;
    
    // Is logging enabled
    private $logging_enabled = false;
    
    // Current log level
    private $log_level = 'error';
    
    // Log levels hierarchy
    private $log_levels_hierarchy = [
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3
    ];
    
    // Max log file size in bytes (5MB)
    private $max_log_size = 5242880;
    
    /**
     * Constructor
     */
    public function __construct() {
        // Set up log file path
        $upload_dir = wp_upload_dir();
        $this->log_file = $upload_dir['basedir'] . '/pudo-logs/pudo-checkout-debug.log';
        
        // Create log directory if it doesn't exist
        $log_dir = dirname($this->log_file);
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }
        
        // Check if logging is enabled
        $this->logging_enabled = get_option('woo_pudo_enable_logging', 'no') === 'yes';
        
        // Get log level
        $this->log_level = get_option('woo_pudo_log_level', 'error');
    }
    
    /**
     * Log a message if logging is enabled and the level is sufficient
     *
     * @param string $message The message to log
     * @param string $level The log level
     * @param array $context Additional context data
     * @return bool Whether the message was logged
     */
    public function log($message, $level = self::INFO, $context = []) {
        if (!$this->should_log($level)) {
            return false;
        }
        
        // Check if log file needs rotation
        $this->maybe_rotate_logs();
        
        // Format the log entry
        $timestamp = current_time('mysql');
        $formatted_context = !empty($context) ? ' | ' . json_encode($context) : '';
        $log_entry = sprintf("[%s] [%s] %s%s\n", $timestamp, strtoupper($level), $message, $formatted_context);
        
        // Write to log file
        $result = file_put_contents($this->log_file, $log_entry, FILE_APPEND);
        
        return $result !== false;
    }
    
    /**
     * Log a debug message
     */
    public function debug($message, $context = []) {
        return $this->log($message, self::DEBUG, $context);
    }
    
    /**
     * Log an info message
     */
    public function info($message, $context = []) {
        return $this->log($message, self::INFO, $context);
    }
    
    /**
     * Log a warning message
     */
    public function warning($message, $context = []) {
        return $this->log($message, self::WARNING, $context);
    }
    
    /**
     * Log an error message
     */
    public function error($message, $context = []) {
        return $this->log($message, self::ERROR, $context);
    }
    
    /**
     * Check if we should log this message based on settings
     */
    private function should_log($level) {
        if (!$this->logging_enabled) {
            return false;
        }
        
        $level_value = isset($this->log_levels_hierarchy[$level]) ? $this->log_levels_hierarchy[$level] : 999;
        $min_level_value = isset($this->log_levels_hierarchy[$this->log_level]) ? $this->log_levels_hierarchy[$this->log_level] : 0;
        
        return $level_value >= $min_level_value;
    }
    
    /**
     * Rotate logs if they get too large
     */
    private function maybe_rotate_logs() {
        if (!file_exists($this->log_file)) {
            return;
        }
        
        $file_size = filesize($this->log_file);
        
        if ($file_size > $this->max_log_size) {
            $backup_file = $this->log_file . '.' . date('Y-m-d-H-i-s') . '.bak';
            rename($this->log_file, $backup_file);
            
            // Keep only the last 5 backup files
            $log_dir = dirname($this->log_file);
            $backup_files = glob($log_dir . '/*.bak');
            
            if (count($backup_files) > 5) {
                usort($backup_files, function($a, $b) {
                    return filemtime($a) - filemtime($b);
                });
                
                $files_to_delete = array_slice($backup_files, 0, count($backup_files) - 5);
                foreach ($files_to_delete as $file) {
                    unlink($file);
                }
            }
        }
    }
    
    /**
     * Clear all logs
     */
    public function clear_logs() {
        if (file_exists($this->log_file)) {
            unlink($this->log_file);
        }
        
        // Also remove backup files
        $log_dir = dirname($this->log_file);
        $backup_files = glob($log_dir . '/*.bak');
        foreach ($backup_files as $file) {
            unlink($file);
        }
        
        return true;
    }
    
    /**
     * Get log file path
     */
    public function get_log_file() {
        return $this->log_file;
    }
    
    /**
     * Get log file content
     */
    public function get_log_content($lines = 1000) {
        if (!file_exists($this->log_file)) {
            return '';
        }
        
        $content = file_get_contents($this->log_file);
        
        // Limit to the specified number of lines
        $log_lines = explode("\n", $content);
        if (count($log_lines) > $lines) {
            $log_lines = array_slice($log_lines, -$lines);
            $content = implode("\n", $log_lines);
        }
        
        return $content;
    }
}

// Initialize the global PUDO logger
global $pudo_logger;
$pudo_logger = new PUDO_Logger();

/**
 * Helper function to get the PUDO logger instance
 */
function pudo_get_logger() {
    global $pudo_logger;
    return $pudo_logger;
} 