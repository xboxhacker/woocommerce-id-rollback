<?php
/**
 * Plugin Name: WooCommerce ID Rollback
 * Plugin URI: https://github.com/xboxhacker/woocommerce-id-rollback
 * Description: Safely roll back WooCommerce order numbers and WordPress post IDs with backup and restore functionality
 * Version: 1.0.2
 * Author: XboxHacker
 * Author URI: https://github.com/xboxhacker/woocommerce-id-rollback
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class WooCommerce_ID_Rollback {
    
    private $backup_dir;
    
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->backup_dir = $upload_dir['basedir'] . '/wc-id-rollback-backups/';
        
        // Create backup directory if it doesn't exist
        if (!file_exists($this->backup_dir)) {
            wp_mkdir_p($this->backup_dir);
            // Protect directory with .htaccess
            file_put_contents($this->backup_dir . '.htaccess', 'Deny from all');
        }
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_wc_id_rollback_analyze', array($this, 'ajax_analyze'));
        add_action('wp_ajax_wc_id_rollback_execute', array($this, 'ajax_execute'));
        add_action('wp_ajax_wc_id_rollback_backup', array($this, 'ajax_backup'));
        add_action('wp_ajax_wc_id_rollback_restore', array($this, 'ajax_restore'));
        add_action('wp_ajax_wc_id_rollback_download', array($this, 'ajax_download'));
        add_action('wp_ajax_wc_id_rollback_delete_backup', array($this, 'ajax_delete_backup'));
        add_action('wp_ajax_wc_id_rollback_check_next', array($this, 'ajax_check_next'));
    }
    
    public function add_admin_menu() {
        add_submenu_page(
            'woocommerce',
            'ID Rollback',
            'ID Rollback',
            'manage_woocommerce',
            'wc-id-rollback',
            array($this, 'render_admin_page')
        );
    }
    
    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'woocommerce_page_wc-id-rollback') {
            return;
        }
        
        wp_enqueue_style('wc-id-rollback-admin', plugin_dir_url(__FILE__) . 'assets/admin.css', array(), '1.0.2');
        wp_enqueue_script('wc-id-rollback-admin', plugin_dir_url(__FILE__) . 'assets/admin.js', array('jquery'), '1.0.2', true);
        
        wp_localize_script('wc-id-rollback-admin', 'wcIdRollback', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wc_id_rollback_nonce')
        ));
    }
    
    public function render_admin_page() {
        global $wpdb;
        
        // Get current max post ID
        $max_post_id = $wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}");
        
        // Get current max order ID
        $max_order_id = $wpdb->get_var("
            SELECT MAX(ID) FROM {$wpdb->posts} 
            WHERE post_type = 'shop_order'
        ");
        
        // Get list of backups
        $backups = $this->get_backups();
        
        ?>
        <div class="wrap wc-id-rollback-wrap">
            <h1>WooCommerce ID Rollback</h1>
            
            <div class="wc-id-rollback-notice notice notice-warning">
                <p><strong>⚠️ WARNING:</strong> This tool will permanently delete data from your database. Always create a backup before proceeding!</p>
            </div>
            
            <div class="wc-id-rollback-grid">
                
                <!-- Main Rollback Panel -->
                <div class="wc-id-rollback-card">
                    <h2>Rollback Configuration</h2>
                    
                    <div class="wc-id-rollback-stats">
                        <div class="stat-box">
                            <span class="stat-label">Current Max Post ID:</span>
                            <span class="stat-value"><?php echo esc_html($max_post_id); ?></span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-label">Current Max Order ID:</span>
                            <span class="stat-value"><?php echo esc_html($max_order_id); ?></span>
                        </div>
                    </div>
                    
                    <div class="next-number-check">
                        <h3>Check Next Number</h3>
                        <p>Click to see what the next order/post number will be if you create something now.</p>
                        <button type="button" id="check-next-btn" class="button button-secondary">
                            <span class="dashicons dashicons-visibility"></span> Check Next Available Number
                        </button>
                        <div id="next-number-results" style="display: none;"></div>
                    </div>
                    
                    <form id="rollback-form">
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="target_id">Target ID (Last Known Good Order)</label>
                                </th>
                                <td>
                                    <input type="number" id="target_id" name="target_id" class="regular-text" required min="1" />
                                    <p class="description">Enter the ID of your last legitimate order. The next sequential ID will be: <strong><span id="next_id">-</span></strong></p>
                                </td>
                            </tr>
                        </table>
                        
                        <div class="button-group">
                            <button type="button" id="analyze-btn" class="button button-secondary button-large">
                                <span class="dashicons dashicons-search"></span> Analyze Impact
                            </button>
                            <button type="button" id="execute-btn" class="button button-primary button-large" disabled>
                                <span class="dashicons dashicons-update"></span> Execute Rollback
                            </button>
                        </div>
                    </form>
                    
                    <div id="analysis-results" style="display: none;">
                        <h3>Analysis Results</h3>
                        <div id="analysis-content"></div>
                    </div>
                    
                    <div id="execution-results" style="display: none;">
                        <h3>Execution Results</h3>
                        <div id="execution-content"></div>
                    </div>
                </div>
                
                <!-- Backup Panel -->
                <div class="wc-id-rollback-card">
                    <h2>Database Backup & Restore</h2>
                    
                    <div class="backup-section">
                        <h3>Create Backup</h3>
                        <p>Create a full database backup before making changes.</p>
                        <button type="button" id="backup-btn" class="button button-secondary">
                            <span class="dashicons dashicons-database"></span> Create Backup Now
                        </button>
                        <div id="backup-progress" style="display: none;">
                            <div class="spinner is-active"></div>
                            <span>Creating backup...</span>
                        </div>
                    </div>
                    
                    <div class="backup-section">
                        <h3>Available Backups</h3>
                        <?php if (empty($backups)): ?>
                            <p class="no-backups">No backups found.</p>
                        <?php else: ?>
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Size</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="backups-list">
                                    <?php foreach ($backups as $backup): ?>
                                        <tr data-backup="<?php echo esc_attr($backup['filename']); ?>">
                                            <td><?php echo esc_html($backup['date']); ?></td>
                                            <td><?php echo esc_html($backup['size']); ?></td>
                                            <td>
                                                <button class="button button-small restore-backup" data-file="<?php echo esc_attr($backup['filename']); ?>">
                                                    <span class="dashicons dashicons-backup"></span> Restore
                                                </button>
                                                <button class="button button-small download-backup" data-file="<?php echo esc_attr($backup['filename']); ?>">
                                                    <span class="dashicons dashicons-download"></span> Download
                                                </button>
                                                <button class="button button-small button-link-delete delete-backup" data-file="<?php echo esc_attr($backup['filename']); ?>">
                                                    <span class="dashicons dashicons-trash"></span> Delete
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                    
                    <div class="backup-info">
                        <h4>Backup Storage</h4>
                        <p><strong>Location:</strong> Server-side (<?php echo esc_html($this->backup_dir); ?>)</p>
                        <p><strong>Recommendation:</strong> Backups are stored server-side for quick restore. Download to your PC for additional safety.</p>
                        <p><strong>Note:</strong> Large databases may take time to backup and restore.</p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    public function ajax_analyze() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $target_id = intval($_POST['target_id']);
        
        if ($target_id < 1) {
            wp_send_json_error('Invalid target ID');
        }
        
        global $wpdb;
        
        // Analyze what will be affected
        $analysis = array();
        
        // Posts to be deleted
        $posts_query = "
            SELECT post_type, COUNT(*) as count 
            FROM {$wpdb->posts} 
            WHERE ID > %d 
            GROUP BY post_type
        ";
        $posts_to_delete = $wpdb->get_results($wpdb->prepare($posts_query, $target_id));
        
        // Get specific order details
        $orders_query = "
            SELECT ID, post_status, post_date 
            FROM {$wpdb->posts} 
            WHERE post_type = 'shop_order' 
            AND ID > %d 
            ORDER BY ID ASC
        ";
        $orders_to_delete = $wpdb->get_results($wpdb->prepare($orders_query, $target_id));
        
        // Get postmeta count
        $postmeta_count = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) 
            FROM {$wpdb->postmeta} 
            WHERE post_id > %d
        ", $target_id));
        
        // Get term relationships count
        $term_relationships_count = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) 
            FROM {$wpdb->term_relationships} 
            WHERE object_id > %d
        ", $target_id));
        
        // Get comments count
        $comments_count = $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(*) 
            FROM {$wpdb->comments} 
            WHERE comment_post_ID > %d
        ", $target_id));
        
        // Calculate total posts to delete
        $total_posts = 0;
        $posts_breakdown = array();
        foreach ($posts_to_delete as $post_type_data) {
            $total_posts += $post_type_data->count;
            $posts_breakdown[$post_type_data->post_type] = $post_type_data->count;
        }
        
        wp_send_json_success(array(
            'target_id' => $target_id,
            'next_id' => $target_id + 1,
            'total_posts' => $total_posts,
            'posts_breakdown' => $posts_breakdown,
            'orders' => $orders_to_delete,
            'postmeta_count' => $postmeta_count,
            'term_relationships_count' => $term_relationships_count,
            'comments_count' => $comments_count
        ));
    }
    
    public function ajax_execute() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $target_id = intval($_POST['target_id']);
        
        if ($target_id < 1) {
            wp_send_json_error('Invalid target ID');
        }
        
        global $wpdb;
        
        // Start transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            // Delete comments
            $comments_deleted = $wpdb->query($wpdb->prepare("
                DELETE FROM {$wpdb->comments} 
                WHERE comment_post_ID > %d
            ", $target_id));
            
            // Delete postmeta
            $postmeta_deleted = $wpdb->query($wpdb->prepare("
                DELETE FROM {$wpdb->postmeta} 
                WHERE post_id > %d
            ", $target_id));
            
            // Delete term relationships
            $term_relationships_deleted = $wpdb->query($wpdb->prepare("
                DELETE FROM {$wpdb->term_relationships} 
                WHERE object_id > %d
            ", $target_id));
            
            // Delete posts
            $posts_deleted = $wpdb->query($wpdb->prepare("
                DELETE FROM {$wpdb->posts} 
                WHERE ID > %d
            ", $target_id));
            
            // Reset auto-increment
            $wpdb->query($wpdb->prepare("
                ALTER TABLE {$wpdb->posts} AUTO_INCREMENT = %d
            ", $target_id + 1));
            
            // Commit transaction
            $wpdb->query('COMMIT');
            
            // Clear caches
            wp_cache_flush();
            
            wp_send_json_success(array(
                'message' => 'Rollback completed successfully',
                'posts_deleted' => $posts_deleted,
                'postmeta_deleted' => $postmeta_deleted,
                'term_relationships_deleted' => $term_relationships_deleted,
                'comments_deleted' => $comments_deleted,
                'next_id' => $target_id + 1
            ));
            
        } catch (Exception $e) {
            // Rollback transaction
            $wpdb->query('ROLLBACK');
            wp_send_json_error('Database error: ' . $e->getMessage());
        }
    }
    
    public function ajax_backup() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        // Increase execution time and memory
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        
        global $wpdb;
        
        $timestamp = date('Y-m-d_H-i-s');
        $filename = "backup_{$timestamp}.sql";
        $filepath = $this->backup_dir . $filename;
        
        try {
            $handle = fopen($filepath, 'w');
            
            if (!$handle) {
                throw new Exception('Could not create backup file');
            }
            
            // Write header
            fwrite($handle, "-- WordPress Database Backup\n");
            fwrite($handle, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
            fwrite($handle, "-- Database: " . DB_NAME . "\n\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");
            
            // Get all tables
            $tables = $wpdb->get_col("SHOW TABLES");
            
            foreach ($tables as $table) {
                // Get CREATE TABLE statement
                $create_table = $wpdb->get_row("SHOW CREATE TABLE `{$table}`", ARRAY_N);
                fwrite($handle, "\n-- Table: {$table}\n");
                fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");
                fwrite($handle, $create_table[1] . ";\n\n");
                
                // Get table data
                $rows = $wpdb->get_results("SELECT * FROM `{$table}`", ARRAY_A);
                
                if (!empty($rows)) {
                    foreach ($rows as $row) {
                        $values = array();
                        foreach ($row as $value) {
                            if (is_null($value)) {
                                $values[] = 'NULL';
                            } else {
                                $values[] = "'" . $wpdb->_real_escape($value) . "'";
                            }
                        }
                        $columns = '`' . implode('`, `', array_keys($row)) . '`';
                        fwrite($handle, "INSERT INTO `{$table}` ({$columns}) VALUES (" . implode(', ', $values) . ");\n");
                    }
                }
            }
            
            fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
            fclose($handle);
            
            // Get file size
            $filesize = filesize($filepath);
            
            wp_send_json_success(array(
                'message' => 'Backup created successfully',
                'filename' => $filename,
                'size' => size_format($filesize),
                'date' => date('Y-m-d H:i:s')
            ));
            
        } catch (Exception $e) {
            wp_send_json_error('Backup failed: ' . $e->getMessage());
        }
    }
    
    public function ajax_restore() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $filename = sanitize_file_name($_POST['filename']);
        $filepath = $this->backup_dir . $filename;
        
        if (!file_exists($filepath)) {
            wp_send_json_error('Backup file not found');
        }
        
        // Increase execution time and memory
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        
        global $wpdb;
        
        try {
            $sql = file_get_contents($filepath);
            
            if ($sql === false) {
                throw new Exception('Could not read backup file');
            }
            
            // Split into individual queries
            $queries = array_filter(array_map('trim', explode(";\n", $sql)));
            
            $executed = 0;
            foreach ($queries as $query) {
                if (!empty($query) && substr($query, 0, 2) !== '--') {
                    $wpdb->query($query);
                    $executed++;
                }
            }
            
            // Clear caches
            wp_cache_flush();
            
            wp_send_json_success(array(
                'message' => 'Database restored successfully',
                'queries_executed' => $executed
            ));
            
        } catch (Exception $e) {
            wp_send_json_error('Restore failed: ' . $e->getMessage());
        }
    }
    
    public function ajax_download() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Insufficient permissions');
        }
        
        $filename = sanitize_file_name($_GET['filename']);
        $filepath = $this->backup_dir . $filename;
        
        if (!file_exists($filepath)) {
            wp_die('Backup file not found');
        }
        
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        header('Cache-Control: no-cache');
        
        readfile($filepath);
        exit;
    }
    
    public function ajax_delete_backup() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $filename = sanitize_file_name($_POST['filename']);
        $filepath = $this->backup_dir . $filename;
        
        if (!file_exists($filepath)) {
            wp_send_json_error('Backup file not found');
        }
        
        if (unlink($filepath)) {
            wp_send_json_success('Backup deleted successfully');
        } else {
            wp_send_json_error('Could not delete backup file');
        }
    }
    
    public function ajax_check_next() {
        check_ajax_referer('wc_id_rollback_nonce', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        global $wpdb;
        
        // Get the AUTO_INCREMENT value for posts table
        $table_status = $wpdb->get_row("SHOW TABLE STATUS LIKE '{$wpdb->posts}'");
        $next_auto_increment = $table_status->Auto_increment;
        
        // Get current max IDs for verification
        $max_post_id = $wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}");
        $max_order_id = $wpdb->get_var("
            SELECT MAX(ID) FROM {$wpdb->posts} 
            WHERE post_type = 'shop_order'
        ");
        
        // Check if there are any gaps in numbering
        $gap_check = $wpdb->get_results("
            SELECT t1.ID + 1 AS gap_start,
                   (SELECT MIN(t2.ID) - 1 FROM {$wpdb->posts} t2 WHERE t2.ID > t1.ID) AS gap_end
            FROM {$wpdb->posts} t1
            WHERE NOT EXISTS (SELECT 1 FROM {$wpdb->posts} t2 WHERE t2.ID = t1.ID + 1)
            AND t1.ID < (SELECT MAX(ID) FROM {$wpdb->posts})
            LIMIT 5
        ");
        
        wp_send_json_success(array(
            'next_auto_increment' => $next_auto_increment,
            'max_post_id' => $max_post_id,
            'max_order_id' => $max_order_id,
            'gaps' => $gap_check
        ));
    }
    
    private function get_backups() {
        $backups = array();
        
        if (!is_dir($this->backup_dir)) {
            return $backups;
        }
        
        $files = glob($this->backup_dir . 'backup_*.sql');
        
        foreach ($files as $file) {
            $backups[] = array(
                'filename' => basename($file),
                'date' => date('Y-m-d H:i:s', filemtime($file)),
                'size' => size_format(filesize($file))
            );
        }
        
        // Sort by date, newest first
        usort($backups, function($a, $b) {
            return strcmp($b['date'], $a['date']);
        });
        
        return $backups;
    }
}

// Initialize plugin
new WooCommerce_ID_Rollback();
