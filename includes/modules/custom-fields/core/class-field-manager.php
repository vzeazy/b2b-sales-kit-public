<?php
/**
 * Field Manager
 * 
 * Central manager for unified custom field operations
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Manager Class
 * 
 * Handles CRUD operations and caching for custom fields
 */
class B2BSK_Field_Manager {

    /**
     * Cache instance
     * @var B2BSK_Field_Cache
     */
    private $cache;

    /**
     * Constructor
     *
     * Ensure cache is available even if init() hasn't been called yet.
     */
    public function __construct() {
        $this->cache = new B2BSK_Field_Cache();
    }

    /**
     * Initialize the field manager
     */
    public function init() {
        $this->cache = new B2BSK_Field_Cache();
        
        // Register hooks
        add_action('save_post_b2bsk_custom_field', [$this, 'clear_field_caches'], 10, 3);
        add_action('delete_post', [$this, 'clear_field_caches'], 10, 1);
        add_action('wp_trash_post', [$this, 'clear_field_caches'], 10, 1);
        add_action('untrash_post', [$this, 'clear_field_caches'], 10, 1);
    }

    /**
     * Get fields for a specific context
     * 
     * @param string $context Context identifier
     * @param array $args Additional query arguments
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_fields_by_context($context, $args = []) {
        $cache_key = 'b2bsk_fields_' . $context . '_' . md5(serialize($args));
        $fields = $this->cache->get($cache_key);
        
        if (false === $fields) {
            $default_args = [
                'post_type' => 'b2bsk_custom_field',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'meta_key' => '_b2bsk_field_sort_order',
                'orderby' => 'meta_value_num',
                'order' => 'ASC',
                'meta_query' => [
                    [
                        'key' => '_b2bsk_field_context',
                        'value' => $context,
                        'compare' => '='
                    ]
                ]
            ];
            
            $query_args = wp_parse_args($args, $default_args);
            $posts = get_posts($query_args);
            
            $fields = [];
            foreach ($posts as $post) {
                $fields[] = new B2BSK_Custom_Field($post->ID);
            }
            
            $this->cache->set($cache_key, $fields, HOUR_IN_SECONDS);
        }
        
        return $fields;
    }

    /**
     * Get active fields for a context
     * 
     * @param string $context Context identifier
     * @param int|null $user_id User ID for visibility checks
     * @param int|null $role_id Registration role ID for role-specific filtering
     * @return array Array of active B2BSK_Custom_Field objects
     */
    public function get_active_fields($context, $user_id = null, $role_id = null) {
        $cache_key = 'b2bsk_active_fields_' . $context . '_' . ($user_id ?? 'guest') . '_' . ($role_id ?? 'no_role');
        $fields = $this->cache->get($cache_key);
        
        if (false === $fields) {
            $all_fields = $this->get_fields_by_context($context, [
                'meta_query' => [
                    [
                        'key' => '_b2bsk_field_context',
                        'value' => $context,
                        'compare' => '='
                    ],
                    [
                        'key' => '_b2bsk_field_enabled',
                        'value' => 'yes',
                        'compare' => '='
                    ]
                ]
            ]);
            
            $fields = [];
            foreach ($all_fields as $field) {
                // Check visibility rules
                if ($this->is_field_visible($field, $user_id, $role_id)) {
                    $fields[] = $field;
                }
            }
            
            $this->cache->set($cache_key, $fields, HOUR_IN_SECONDS);
        }
        
        return $fields;
    }

    /**
     * Create a new custom field
     * 
     * @param array $field_data Field configuration data
     * @return int|WP_Error Field ID on success, WP_Error on failure
     */
    public function create_field($field_data) {
        // Validate required data
        $required_fields = ['title', 'context', 'type', 'label'];
        foreach ($required_fields as $field) {
            if (empty($field_data[$field])) {
                return new \WP_Error('missing_field', sprintf(__('Missing required field: %s', 'b2b-sales-kit'), $field));
            }
        }
        
        // Validate context
        $valid_contexts = ['registration', 'checkout', 'quote'];
        if (!in_array($field_data['context'], $valid_contexts)) {
            return new \WP_Error('invalid_context', __('Invalid field context', 'b2b-sales-kit'));
        }
        
        // Create post
        $post_data = [
            'post_title' => sanitize_text_field($field_data['title']),
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'menu_order' => isset($field_data['sort_order']) ? intval($field_data['sort_order']) : 0,
        ];
        
        $field_id = wp_insert_post($post_data);
        
        if (is_wp_error($field_id)) {
            return $field_id;
        }
        
        // Set field meta
        $this->update_field_meta($field_id, $field_data);
        
        // Clear caches
        $this->clear_context_caches($field_data['context']);
        
        return $field_id;
    }

    /**
     * Update field meta data
     * 
     * @param int $field_id Field ID
     * @param array $field_data Field data
     */
    private function update_field_meta($field_id, $field_data) {
        // Core meta
        update_post_meta($field_id, '_b2bsk_field_context', sanitize_text_field($field_data['context']));
        update_post_meta($field_id, '_b2bsk_field_type', sanitize_text_field($field_data['type']));
        update_post_meta($field_id, '_b2bsk_field_label', sanitize_text_field($field_data['label']));
        update_post_meta($field_id, '_b2bsk_field_required', isset($field_data['required']) ? sanitize_text_field($field_data['required']) : 'no');
        update_post_meta($field_id, '_b2bsk_field_enabled', isset($field_data['enabled']) ? sanitize_text_field($field_data['enabled']) : 'yes');
        
        // Settings JSON
        $default_settings = [
            'placeholder' => '',
            'choices' => [],
            'validation' => [],
            'visibility' => ['user_types' => ['all']],
            'styling' => [],
        ];
        
        $settings = wp_parse_args($field_data['settings'] ?? [], $default_settings);
        update_post_meta($field_id, '_b2bsk_field_settings', json_encode($settings));
    }

    /**
     * Update an existing field
     * 
     * @param int $field_id Field ID
     * @param array $field_data Updated field data
     * @return bool Success status
     */
    public function update_field($field_id, $field_data) {
        // Update post data if provided
        if (isset($field_data['title']) || isset($field_data['sort_order'])) {
            $post_data = ['ID' => $field_id];
            
            if (isset($field_data['title'])) {
                $post_data['post_title'] = sanitize_text_field($field_data['title']);
            }
            
            if (isset($field_data['sort_order'])) {
                $post_data['menu_order'] = intval($field_data['sort_order']);
            }
            
            $result = wp_update_post($post_data);
            if (is_wp_error($result)) {
                return false;
            }
        }
        
        // Update meta data
        $this->update_field_meta($field_id, $field_data);
        
        // Get context for cache clearing
        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        $this->clear_context_caches($context);
        
        return true;
    }

    /**
     * Delete a field
     * 
     * @param int $field_id Field ID
     * @return bool Success status
     */
    public function delete_field($field_id) {
        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        
        $result = wp_delete_post($field_id, true);
        
        if ($result) {
            $this->clear_context_caches($context);
            return true;
        }
        
        return false;
    }

    /**
     * Check if field is visible to user
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int|null $user_id User ID
     * @param int|null $role_id Registration role ID
     * @return bool
     */
    public function is_field_visible($field, $user_id = null, $role_id = null) {
        // Check role-specific visibility first
        if ($role_id && method_exists($field, 'is_visible_for_role')) {
            if (!$field->is_visible_for_role($role_id)) {
                return false;
            }
        }
        
        $settings = $field->get_settings();
        $visibility = $settings['visibility'] ?? ['user_types' => ['all']];
        
        // Check user type restrictions
        $user_types = $visibility['user_types'] ?? ['all'];
        
        if (in_array('all', $user_types)) {
            return true;
        }
        
        if (!$user_id) {
            return in_array('guest', $user_types);
        }
        
        // Check B2B user status
        if (in_array('b2b', $user_types)) {
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $helper = b2bsk()->get_core()->get_helper();
                if ($helper && $helper->is_b2b_user($user_id)) {
                    return true;
                }
            }
        }
        
        // Check registered users
        if (in_array('registered', $user_types)) {
            return true; // User ID exists, so they're registered
        }
        
        // Check specific groups
        if (isset($visibility['groups']) && !empty($visibility['groups'])) {
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $helper = b2bsk()->get_core()->get_helper();
                if ($helper) {
                    $user_group = $helper->get_user_group($user_id);
                    return in_array($user_group, $visibility['groups']);
                }
            }
        }
        
        return false;
    }

    /**
     * Get fields for specific registration role
     * 
     * @param string $context Context identifier  
     * @param int $role_id Registration role ID
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_fields_for_role($context, $role_id) {
        $cache_key = 'b2bsk_role_fields_' . $context . '_' . $role_id;
        $fields = $this->cache->get($cache_key);
        
        if (false === $fields) {
            // Get all active fields for context
            $all_fields = $this->get_active_fields($context, null, null);
            
            // Filter by role visibility
            $fields = [];
            foreach ($all_fields as $field) {
                if (method_exists($field, 'is_visible_for_role') && $field->is_visible_for_role($role_id)) {
                    $fields[] = $field;
                }
            }
            
            $this->cache->set($cache_key, $fields, HOUR_IN_SECONDS);
        }
        
        return $fields;
    }

    /**
     * Get required fields for specific registration role
     * 
     * @param int $role_id Registration role ID
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_required_fields_for_role($role_id) {
        $cache_key = 'b2bsk_required_role_fields_' . $role_id;
        $fields = $this->cache->get($cache_key);
        
        if (false === $fields) {
            // Get registration fields for role
            $role_fields = $this->get_fields_for_role('registration', $role_id);
            
            // Filter by role-specific requirements
            $fields = [];
            foreach ($role_fields as $field) {
                if (method_exists($field, 'is_required_for_role') && $field->is_required_for_role($role_id)) {
                    $fields[] = $field;
                }
            }
            
            $this->cache->set($cache_key, $fields, HOUR_IN_SECONDS);
        }
        
        return $fields;
    }

    /**
     * Validate fields for specific registration role
     * 
     * @param int $role_id Registration role ID
     * @param array $data Form data to validate
     * @return array Validation result with 'valid' boolean and 'errors' array
     */
    public function validate_fields_for_role($role_id, $data) {
        $result = [
            'valid' => true,
            'errors' => []
        ];
        
        $required_fields = $this->get_required_fields_for_role($role_id);
        
        foreach ($required_fields as $field) {
            $field_name = $field->get_html_name();
            $value = $data[$field_name] ?? '';
            
            if (empty($value)) {
                $result['valid'] = false;
                $result['errors'][$field_name] = sprintf(
                    __('%s is required.', 'b2b-sales-kit'),
                    $field->get_label()
                );
            }
        }
        
        return $result;
    }

    /**
     * Get field visibility statistics for role
     * 
     * @param int $role_id Registration role ID
     * @return array Statistics array
     */
    public function get_role_field_statistics($role_id) {
        $cache_key = 'b2bsk_role_field_stats_' . $role_id;
        $stats = $this->cache->get($cache_key);
        
        if (false === $stats) {
            $all_registration_fields = $this->get_active_fields('registration');
            $role_fields = $this->get_fields_for_role('registration', $role_id);
            $required_fields = $this->get_required_fields_for_role($role_id);
            
            $stats = [
                'total_fields' => count($all_registration_fields),
                'visible_fields' => count($role_fields),
                'required_fields' => count($required_fields),
                'optional_fields' => count($role_fields) - count($required_fields),
                'hidden_fields' => count($all_registration_fields) - count($role_fields)
            ];
            
            $this->cache->set($cache_key, $stats, HOUR_IN_SECONDS);
        }
        
        return $stats;
    }

    /**
     * Clear field caches
     * 
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     * @param bool $update Whether this is an update
     */
    public function clear_field_caches($post_id, $post = null, $update = false) {
        if (get_post_type($post_id) !== 'b2bsk_custom_field') {
            return;
        }
        
        $context = get_post_meta($post_id, '_b2bsk_field_context', true);
        if ($context) {
            $this->clear_context_caches($context);
        } else {
            // Clear all context caches if context unknown
            $this->clear_context_caches('registration');
            $this->clear_context_caches('checkout');
            $this->clear_context_caches('quote');
        }
    }

    /**
     * Clear caches for a specific context
     * 
     * @param string $context Context identifier
     */
    private function clear_context_caches($context) {
        global $wpdb;
        
        // Clear transients
        delete_transient("b2bsk_active_{$context}_fields");
        
        // Clear cache keys that start with the context pattern
        $pattern = "b2bsk_fields_{$context}_";
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
        
        // Clear user-specific caches
        $pattern = "b2bsk_active_fields_{$context}_";
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
        
		// Clear List View specific caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2bsk_field_list_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_field_list_' ) . '%'
			)
		);
        
        // Clear grouped fields caches
        $pattern = "b2bsk_grouped_fields_{$context}_";
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
        
        // Clear group-related caches
        $this->cache->delete("b2bsk_context_structure_{$context}");
        $this->cache->delete("b2bsk_ungrouped_fields_{$context}");
        $this->cache->delete('b2bsk_field_statistics');
        
        // Clear general plugin transients
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $helper = b2bsk()->get_core()->get_helper();
            if ($helper && method_exists($helper, 'clear_plugin_transients')) {
                $helper->clear_plugin_transients();
            }
        }
    }

    /**
     * Get field counts by context
     * 
     * @return array Context counts
     */
    public function get_field_counts() {
        global $wpdb;
        
        $counts = $wpdb->get_results( $wpdb->prepare( "
            SELECT pm.meta_value as context, COUNT(*) as count
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = %s
            AND p.post_status = %s
            AND pm.meta_key = %s
            GROUP BY pm.meta_value
        ", 'b2bsk_custom_field', 'publish', '_b2bsk_field_context' ), ARRAY_A );
        
        $result = [
            'registration' => 0,
            'checkout' => 0,
            'quote' => 0,
            'all' => 0,
        ];
        
        foreach ($counts as $count) {
            $result[$count['context']] = intval($count['count']);
            $result['all'] += intval($count['count']);
        }
        
        return $result;
    }

    /**
     * Get fields by group
     * 
     * @param int $group_id Group term ID
     * @param array $args Additional query arguments
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_fields_by_group($group_id, $args = []) {
        $cache_key = 'b2bsk_fields_group_' . $group_id . '_' . md5(serialize($args));
        $fields = $this->cache->get($cache_key);
        
        if (false === $fields) {
            $default_args = [
                'post_type' => 'b2bsk_custom_field',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'meta_key' => '_b2bsk_field_sort_order',
                'orderby' => 'meta_value_num',
                'order' => 'ASC',
                'tax_query' => [
                    [
                        'taxonomy' => 'b2bsk_field_group',
                        'field' => 'term_id',
                        'terms' => $group_id,
                    ]
                ]
            ];
            
            $query_args = wp_parse_args($args, $default_args);
            $posts = get_posts($query_args);
            
            $fields = [];
            foreach ($posts as $post) {
                try {
                    $fields[] = new B2BSK_Custom_Field($post->ID);
                } catch (\Exception $e) {
                    // Skip invalid fields
                    continue;
                }
            }
            
            $this->cache->set($cache_key, $fields, HOUR_IN_SECONDS);
        }
        
        return $fields;
    }

    /**
     * Get grouped fields for context with enhanced structure
     * 
     * @param string $context Context identifier
     * @param int|null $user_id User ID for visibility checks
     * @return array Structured array with grouped and ungrouped fields
     */
    public function get_grouped_fields_by_context($context, $user_id = null) {
        $cache_key = 'b2bsk_grouped_fields_' . $context . '_' . ($user_id ?? 'guest');
        $grouped_fields = $this->cache->get($cache_key);
        
        if (false === $grouped_fields) {
            $grouped_fields = [
                'groups' => [],
                'ungrouped' => [],
                'total_count' => 0,
            ];

            // Get group manager
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
                if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                    $group_manager = $custom_fields_module->get_group_manager();
                    
                    // Get context structure
                    $structure = $group_manager->get_context_structure($context);
                    
                    // Process groups
                    foreach ($structure['groups'] as $group_id => $group_data) {
                        $visible_fields = [];
                        
                        foreach ($group_data['fields'] as $field) {
                            if ($field->is_enabled() && $this->is_field_visible($field, $user_id)) {
                                $visible_fields[] = $field;
                            }
                        }
                        
                        if (!empty($visible_fields)) {
                            $grouped_fields['groups'][$group_id] = [
                                'group' => $group_data['group'],
                                'meta' => $group_data['meta'],
                                'fields' => $visible_fields,
                                'field_count' => count($visible_fields),
                            ];
                            
                            $grouped_fields['total_count'] += count($visible_fields);
                        }
                    }
                    
                    // Process ungrouped fields
                    $visible_ungrouped = [];
                    foreach ($structure['ungrouped_fields'] as $field) {
                        if ($field->is_enabled() && $this->is_field_visible($field, $user_id)) {
                            $visible_ungrouped[] = $field;
                        }
                    }
                    
                    if (!empty($visible_ungrouped)) {
                        $grouped_fields['ungrouped'] = $visible_ungrouped;
                        $grouped_fields['total_count'] += count($visible_ungrouped);
                    }
                }
            }
            
            $this->cache->set($cache_key, $grouped_fields, HOUR_IN_SECONDS);
        }
        
        return $grouped_fields;
    }

    /**
     * Bulk update field order
     * 
     * @param array $field_order Array of field IDs in order
     * @param string $context Optional context filter
     * @return int Number of fields updated
     */
    public function bulk_update_order($field_order, $context = null) {
        $updated_count = 0;
        
        foreach ($field_order as $index => $field_id) {
            $field_id = intval($field_id);
            $new_order = $index + 1;
            
            // Verify context if specified
            if ($context) {
                $field_context = get_post_meta($field_id, '_b2bsk_field_context', true);
                if ($field_context !== $context) {
                    continue;
                }
            }
            
            // Update sort order using the same meta field as Field Groups system
            $old_order = get_post_meta($field_id, '_b2bsk_field_sort_order', true);
            
            // Force update even if value is same by deleting first, then adding (same approach as Field Groups)
            delete_post_meta($field_id, '_b2bsk_field_sort_order');
            $result = add_post_meta($field_id, '_b2bsk_field_sort_order', $new_order * 10, true); // Multiply by 10 for spacing
            
            if ($result && !is_wp_error($result)) {
                $updated_count++;
            }
        }
        
        // Clear caches
        if ($context) {
            $this->clear_context_caches($context);
        } else {
            $this->clear_context_caches('registration');
            $this->clear_context_caches('checkout');
            $this->clear_context_caches('quote');
        }
        
        return $updated_count;
    }

    /**
     * Bulk assign fields to group
     * 
     * @param array $field_ids Array of field IDs
     * @param int $group_id Group term ID
     * @return int Number of fields assigned
     */
    public function bulk_assign_to_group($field_ids, $group_id) {
        $assigned_count = 0;
        
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                $group_manager = $custom_fields_module->get_group_manager();
                
                foreach ($field_ids as $field_id) {
                    $result = $group_manager->assign_field_to_group($field_id, $group_id);
                    if ($result === true) {
                        $assigned_count++;
                    }
                }
            }
        }
        
        return $assigned_count;
    }

    /**
     * Get field statistics including group information
     * 
     * @return array Comprehensive field statistics
     */
    public function get_field_statistics() {
        $cache_key = 'b2bsk_field_statistics';
        $stats = $this->cache->get($cache_key);
        
        if (false === $stats) {
            $basic_counts = $this->get_field_counts();
            
            $stats = $basic_counts;
            $stats['grouped'] = 0;
            $stats['ungrouped'] = 0;
            $stats['groups_by_context'] = [];
            
            // Add group statistics if group manager available
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
                if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                    $group_manager = $custom_fields_module->get_group_manager();
                    
                    foreach (['registration', 'checkout', 'quote'] as $context) {
                        $groups = $group_manager->get_groups_by_context($context);
                        $stats['groups_by_context'][$context] = count($groups);
                        
                        // Count grouped vs ungrouped fields
                        $ungrouped = $group_manager->get_ungrouped_fields($context);
                        $total_context = $basic_counts[$context] ?? 0;
                        $ungrouped_count = count($ungrouped);
                        
                        $stats['ungrouped'] += $ungrouped_count;
                        $stats['grouped'] += $total_context - $ungrouped_count;
                    }
                }
            }
            
            $this->cache->set($cache_key, $stats, HOUR_IN_SECONDS);
        }
        
        return $stats;
    }
}
