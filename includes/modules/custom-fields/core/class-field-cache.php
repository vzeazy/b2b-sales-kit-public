<?php
/**
 * Field Cache Manager
 * 
 * Handles caching and cache invalidation for custom fields
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Cache Class
 * 
 * Manages transient caching for field data with intelligent invalidation
 */
class B2BSK_Field_Cache {

    /**
     * Cache key prefix
     * @var string
     */
    private $prefix = 'b2bsk_fields_';

    /**
     * Default cache expiration (1 hour)
     * @var int
     */
    private $default_expiration = HOUR_IN_SECONDS;

    /**
     * Get cached data
     * 
     * @param string $key Cache key
     * @return mixed Cached data or false if not found
     */
    public function get($key) {
        return get_transient($this->prefix . $key);
    }

    /**
     * Set cached data
     * 
     * @param string $key Cache key
     * @param mixed $data Data to cache
     * @param int|null $expiration Expiration time in seconds
     * @return bool Success status
     */
    public function set($key, $data, $expiration = null) {
        if ($expiration === null) {
            $expiration = $this->default_expiration;
        }
        
        return set_transient($this->prefix . $key, $data, $expiration);
    }

    /**
     * Delete cached data
     * 
     * @param string $key Cache key
     * @return bool Success status
     */
    public function delete($key) {
        return delete_transient($this->prefix . $key);
    }

    /**
     * Clear all field caches
     */
    public function clear_all() {
        global $wpdb;
        
        // Delete all transients starting with our prefix
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE %s 
             OR option_name LIKE %s",
            "_transient_{$this->prefix}%",
            "_transient_timeout_{$this->prefix}%"
        ));
    }

    /**
     * Clear caches for specific context
     * 
     * @param string $context Context identifier
     */
    public function clear_context($context) {
        global $wpdb;
        
        $pattern = $this->prefix . $context . '_';
        
        // Delete context-specific transients
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE %s 
             OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
        
        // Also clear user-specific caches for this context
        $pattern = $this->prefix . 'active_fields_' . $context . '_';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE %s 
             OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
    }

    /**
     * Clear caches for specific user
     * 
     * @param int $user_id User ID
     */
    public function clear_user($user_id) {
        $contexts = ['registration', 'checkout', 'quote'];
        
        foreach ($contexts as $context) {
            $this->delete("active_fields_{$context}_{$user_id}");
            $this->delete("user_field_visibility_{$context}_{$user_id}");
        }
    }

    /**
     * Get cache statistics
     * 
     * @return array Cache statistics
     */
    public function get_stats() {
        global $wpdb;
        
        // Count cached items
        $cache_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} 
             WHERE option_name LIKE %s",
            "_transient_{$this->prefix}%"
        ));
        
        // Get cache size (approximate)
        $cache_size = $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} 
             WHERE option_name LIKE %s",
            "_transient_{$this->prefix}%"
        ));
        
        // Get expired cache count
        $expired_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} t1
             LEFT JOIN {$wpdb->options} t2 ON t2.option_name = CONCAT('_transient_timeout_', SUBSTRING(t1.option_name, 12))
             WHERE t1.option_name LIKE %s
             AND (t2.option_value IS NULL OR t2.option_value < UNIX_TIMESTAMP())",
            "_transient_{$this->prefix}%"
        ));
        
        return [
            'total_items' => intval($cache_count),
            'total_size_bytes' => intval($cache_size),
            'expired_items' => intval($expired_count),
            'prefix' => $this->prefix,
        ];
    }

    /**
     * Clean up expired cache entries
     * 
     * @return int Number of entries cleaned
     */
    public function cleanup_expired() {
        global $wpdb;
        
        // Get expired transients
        $expired = $wpdb->get_col($wpdb->prepare(
            "SELECT t1.option_name FROM {$wpdb->options} t1
             LEFT JOIN {$wpdb->options} t2 ON t2.option_name = CONCAT('_transient_timeout_', SUBSTRING(t1.option_name, 12))
             WHERE t1.option_name LIKE %s
             AND t2.option_value IS NOT NULL 
             AND t2.option_value < UNIX_TIMESTAMP()",
            "_transient_{$this->prefix}%"
        ));
        
        $cleaned = 0;
        foreach ($expired as $transient_name) {
            $key = str_replace('_transient_', '', $transient_name);
            if (delete_transient($key)) {
                $cleaned++;
            }
        }
        
        return $cleaned;
    }

    /**
     * Warm up cache for active fields
     * 
     * @param array $contexts Contexts to warm up (default: all)
     */
    public function warmup($contexts = null) {
        if ($contexts === null) {
            $contexts = ['registration', 'checkout', 'quote'];
        }
        
        foreach ($contexts as $context) {
            // Warm up basic field queries
            $this->warmup_context($context);
        }
    }

    /**
     * Warm up cache for specific context
     * 
     * @param string $context Context identifier
     */
    private function warmup_context($context) {
        // Get field manager
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                
                // Warm up context fields
                $field_manager->get_fields_by_context($context);
                
                // Warm up active fields for guest user
                $field_manager->get_active_fields($context, null);
                
                // Warm up for common B2B scenarios
                $sample_users = get_users([
                    'meta_key' => '_b2bsk_is_b2b',
                    'meta_value' => 'yes',
                    'number' => 5,
                    'fields' => 'ID',
                ]);
                
                foreach ($sample_users as $user_id) {
                    $field_manager->get_active_fields($context, $user_id);
                }
            }
        }
    }

    /**
     * Get cache key for field data
     * 
     * @param string $base_key Base key
     * @param array $args Additional arguments for cache key uniqueness
     * @return string Complete cache key
     */
    public function get_cache_key($base_key, $args = []) {
        if (!empty($args)) {
            return $base_key . '_' . md5(serialize($args));
        }
        
        return $base_key;
    }

    /**
     * Cache field query results
     * 
     * @param string $query_type Type of query (fields, active_fields, etc.)
     * @param string $context Context identifier
     * @param array $args Query arguments
     * @param mixed $data Data to cache
     * @param int|null $expiration Cache expiration
     * @return bool Success status
     */
    public function cache_query($query_type, $context, $args, $data, $expiration = null) {
        $cache_key = $this->get_cache_key("{$query_type}_{$context}", $args);
        return $this->set($cache_key, $data, $expiration);
    }

    /**
     * Get cached query results
     * 
     * @param string $query_type Type of query
     * @param string $context Context identifier
     * @param array $args Query arguments
     * @return mixed Cached data or false if not found
     */
    public function get_cached_query($query_type, $context, $args) {
        $cache_key = $this->get_cache_key("{$query_type}_{$context}", $args);
        return $this->get($cache_key);
    }

    /**
     * Invalidate caches based on field changes
     * 
     * @param int $field_id Field ID that changed
     * @param string $change_type Type of change (create, update, delete)
     */
    public function invalidate_field_caches($field_id, $change_type = 'update') {
        // Get field context
        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        
        if ($context) {
            $this->clear_context($context);
        } else {
            // If context unknown, clear all contexts
            $this->clear_context('registration');
            $this->clear_context('checkout');  
            $this->clear_context('quote');
        }
        
        // For deletions, also clear any user-specific caches
        if ($change_type === 'delete') {
            $this->clear_user_caches_for_field($field_id);
        }
    }

    /**
     * Clear user-specific caches for a field
     * 
     * @param int $field_id Field ID
     */
    private function clear_user_caches_for_field($field_id) {
        global $wpdb;
        
        // Clear any caches that might contain this specific field
        $patterns = [
            "active_fields_%_{$field_id}",
            "user_field_visibility_%_{$field_id}",
            "field_data_%_{$field_id}",
        ];
        
        foreach ($patterns as $pattern) {
            $like_pattern = str_replace('%', '_', $pattern);
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 OR option_name LIKE %s",
                "_transient_{$this->prefix}{$like_pattern}%",
                "_transient_timeout_{$this->prefix}{$like_pattern}%"
            ));
        }
    }

    /**
     * Set cache expiration based on field type and context
     * 
     * @param string $context Context identifier
     * @param string $cache_type Type of cache
     * @return int Expiration time in seconds
     */
    public function get_context_expiration($context, $cache_type = 'default') {
        $expirations = [
            'registration' => [
                'fields' => DAY_IN_SECONDS, // Registration fields change less frequently
                'active_fields' => HOUR_IN_SECONDS * 6, // User-specific visibility
                'default' => HOUR_IN_SECONDS * 2,
            ],
            'checkout' => [
                'fields' => HOUR_IN_SECONDS * 12, // Moderate frequency
                'active_fields' => HOUR_IN_SECONDS * 3,
                'default' => HOUR_IN_SECONDS,
            ],
            'quote' => [
                'fields' => HOUR_IN_SECONDS * 6, // May change more often
                'active_fields' => HOUR_IN_SECONDS * 2,
                'default' => HOUR_IN_SECONDS,
            ],
        ];
        
        return $expirations[$context][$cache_type] ?? $this->default_expiration;
    }
}