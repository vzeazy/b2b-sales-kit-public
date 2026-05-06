<?php
/**
 * Field Group Manager
 * 
 * Manages field groups using WordPress taxonomy system with enhanced features
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Group Manager Class
 * 
 * Handles CRUD operations for field groups using WordPress taxonomy system
 */
class B2BSK_Field_Group_Manager {

    /**
     * Taxonomy name for field groups
     */
    const TAXONOMY = 'b2bsk_field_group';

    /**
     * Capability required for field group management
     */
    const CAPABILITY = 'manage_b2bsk_field_groups';

    /**
     * Cache instance
     * @var B2BSK_Field_Cache
     */
    private $cache;

    /**
     * Initialize the field group manager
     */
    public function __construct() {
        $this->cache = new B2BSK_Field_Cache();
    }

    /**
     * Initialize hooks and register taxonomy
     */
    public function init() {
        add_action('init', [$this, 'register_taxonomy']);
        add_action('init', [$this, 'add_custom_capability']);
        
        // Cache invalidation hooks
        add_action('created_term', [$this, 'clear_group_caches'], 10, 3);
        add_action('edited_term', [$this, 'clear_group_caches'], 10, 3);
        add_action('delete_term', [$this, 'clear_group_caches'], 10, 4);
        add_action('added_term_meta', [$this, 'clear_group_caches_by_term'], 10, 4);
        add_action('updated_term_meta', [$this, 'clear_group_caches_by_term'], 10, 4);
        add_action('deleted_term_meta', [$this, 'clear_group_caches_by_term'], 10, 4);
    }

    /**
     * Register the field group taxonomy
     */
    public function register_taxonomy() {
        $labels = [
            'name'          => __('Field Groups', 'b2b-sales-kit'),
            'singular_name' => __('Field Group', 'b2b-sales-kit'),
            'search_items'  => __('Search Field Groups', 'b2b-sales-kit'),
            'all_items'     => __('All Field Groups', 'b2b-sales-kit'),
            'parent_item'   => __('Parent Field Group', 'b2b-sales-kit'),
            'parent_item_colon' => __('Parent Field Group:', 'b2b-sales-kit'),
            'edit_item'     => __('Edit Field Group', 'b2b-sales-kit'),
            'update_item'   => __('Update Field Group', 'b2b-sales-kit'),
            'add_new_item'  => __('Add New Field Group', 'b2b-sales-kit'),
            'new_item_name' => __('New Field Group Name', 'b2b-sales-kit'),
            'menu_name'     => __('Field Groups', 'b2b-sales-kit'),
        ];

        $args = [
            'hierarchical'      => true, // Allow nested groups
            'labels'            => $labels,
            'public'            => false,
            'show_ui'           => false, // We'll create custom UI
            'show_admin_column' => false, // Custom column in field list
            'query_var'         => false,
            'rewrite'           => false,
            'show_in_rest'      => true, // For REST API support
            'rest_base'         => 'field-groups',
            'capabilities'      => [
                'manage_terms' => self::CAPABILITY,
                'edit_terms'   => self::CAPABILITY,
                'delete_terms' => self::CAPABILITY,
                'assign_terms' => self::CAPABILITY,
            ],
            'meta_box_cb'       => false, // Custom metabox
        ];

        register_taxonomy(self::TAXONOMY, 'b2bsk_custom_field', $args);
    }

    /**
     * Add custom capability to administrator role
     */
    public function add_custom_capability() {
        $role = get_role('administrator');
        if ($role && !$role->has_cap(self::CAPABILITY)) {
            $role->add_cap(self::CAPABILITY);
        }
    }

    /**
     * Create a new field group
     * 
     * @param string $name Group name
     * @param string $context Context (registration/checkout/quote)
     * @param array $args Additional arguments
     * @return int|WP_Error Term ID on success, WP_Error on failure
     */
    public function create_group($name, $context, $args = []) {
        // Check permissions
        if (!current_user_can(self::CAPABILITY)) {
            return new \WP_Error('insufficient_permissions', __('Insufficient permissions to create field groups', 'b2b-sales-kit'));
        }

        // Validate context
        $valid_contexts = ['registration', 'checkout', 'quote'];
        if (!in_array($context, $valid_contexts)) {
            return new \WP_Error('invalid_context', __('Invalid field group context', 'b2b-sales-kit'));
        }

        // Create term
        $term_args = [
            'description' => $args['description'] ?? '',
            'parent' => $args['parent'] ?? 0,
            'slug' => $args['slug'] ?? '',
        ];

        $term = wp_insert_term($name, self::TAXONOMY, $term_args);

        if (is_wp_error($term)) {
            return $term;
        }

        $term_id = $term['term_id'];

        // Add group metadata
        $this->update_group_meta($term_id, [
            'context' => $context,
            'color' => $args['color'] ?? '#3498db',
            'icon' => $args['icon'] ?? 'dashicons-groups',
            'sort_order' => $args['sort_order'] ?? $this->get_next_sort_order($context),
            'collapsible' => $args['collapsible'] ?? 'yes',
            'visibility' => $args['visibility'] ?? 'always',
            'created_by' => get_current_user_id(),
            'created_date' => current_time('mysql'),
        ]);

        // Clear caches
        $this->clear_context_caches($context);

        return $term_id;
    }

    /**
     * Update group metadata
     * 
     * @param int $term_id Term ID
     * @param array $meta_data Meta data array
     */
    private function update_group_meta($term_id, $meta_data) {
        foreach ($meta_data as $key => $value) {
            $meta_key = '_b2bsk_group_' . $key;
            update_term_meta($term_id, $meta_key, $value);
        }
    }

    /**
     * Get groups by context with improved query
     * 
     * @param string $context Context identifier
     * @param array $args Additional query arguments
     * @return array Array of WP_Term objects
     */
    public function get_groups_by_context($context, $args = []) {
        $cache_key = 'b2bsk_groups_' . $context . '_' . md5(serialize($args));
        $groups = $this->cache->get($cache_key);

        if (false === $groups) {
            $default_args = [
                'taxonomy' => self::TAXONOMY,
                'hide_empty' => false,
                'orderby' => 'group_order',
                'meta_query' => [
                    'relation' => 'AND',
                    'context_clause' => [
                        'key' => '_b2bsk_group_context',
                        'value' => $context,
                        'compare' => '='
                    ],
                    'group_order' => [
                        'key' => '_b2bsk_group_sort_order',
                        'type' => 'NUMERIC',
                        'compare' => 'EXISTS'
                    ],
                ],
            ];

            $query_args = wp_parse_args($args, $default_args);
            $groups = get_terms($query_args);

            if (is_wp_error($groups)) {
                $groups = [];
            }

            // Cache for 1 hour
            $this->cache->set($cache_key, $groups, HOUR_IN_SECONDS);
        }

        return $groups;
    }

    /**
     * Get groups for specific registration role
     * 
     * @param string $context Context identifier
     * @param int $role_id Registration role ID
     * @return array Array of WP_Term objects
     */
    public function get_groups_for_role($context, $role_id) {
        $cache_key = 'b2bsk_role_groups_' . $context . '_' . $role_id;
        $groups = $this->cache->get($cache_key);

        if (false === $groups) {
            // Get all groups for context
            $all_groups = $this->get_groups_by_context($context);
            
            // Filter by role visibility
            $groups = [];
            foreach ($all_groups as $group) {
                if ($this->is_group_visible_for_role($group->term_id, $role_id)) {
                    $groups[] = $group;
                }
            }

            $this->cache->set($cache_key, $groups, HOUR_IN_SECONDS);
        }

        return $groups;
    }

    /**
     * Check if group is visible for specific registration role
     * 
     * @param int $group_id Group term ID
     * @param int $role_id Registration role ID
     * @return bool
     */
    public function is_group_visible_for_role($group_id, $role_id) {
        // Get group role visibility settings
        $visibility_mode = get_term_meta($group_id, '_b2bsk_group_role_visibility_mode', true);
        
        // Default to visible if no mode set
        if (empty($visibility_mode) || $visibility_mode === 'all') {
            return true;
        }
        
        // Check specific mode
        if ($visibility_mode === 'specific') {
            $allowed_roles = get_term_meta($group_id, '_b2bsk_group_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
            return in_array($role_id, $allowed_roles);
        }
        
        // Default to visible
        return true;
    }

    /**
     * Get complete group structure with fields for a context
     * 
     * @param string $context Context identifier
     * @return array Structured array of groups with their fields
     */
    public function get_context_structure($context) {
        $cache_key = 'b2bsk_context_structure_' . $context;
        $structure = $this->cache->get($cache_key);

        if (false === $structure) { // Cache enabled - filters are included in cache key
            $structure = [
                'groups' => [],
                'ungrouped_fields' => [],
            ];

            // Get groups
            $groups = $this->get_groups_by_context($context);
            
            // Get field manager
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
                if ($custom_fields_module) {
                    $field_manager = $custom_fields_module->get_field_manager();
                    
                    // Build structure
                    foreach ($groups as $group) {
                        $group_fields = $this->get_group_fields($group->term_id);
                        
                        $structure['groups'][$group->term_id] = [
                            'group' => $group,
                            'meta' => $this->get_group_meta($group->term_id),
                            'fields' => $group_fields,
                        ];
                    }

                    // Get ungrouped fields
                    $structure['ungrouped_fields'] = $this->get_ungrouped_fields($context);
                }
            }

            // Cache for 1 hour
            $this->cache->set($cache_key, $structure, HOUR_IN_SECONDS);
        }

        return $structure;
    }

    /**
     * Get fields assigned to a specific group
     * 
     * @param int $group_id Group term ID
     * @param array $filters Optional filters to apply (search, field_type, required, status)
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_group_fields($group_id, $filters = []) {
        $cache_key = 'b2bsk_group_fields_' . $group_id . '_' . md5(serialize($filters));
        $fields = $this->cache->get($cache_key);

        if (false === $fields) { // Cache enabled - filters are included in cache key via md5(serialize($filters))
            $args = [
                'post_type' => 'b2bsk_custom_field',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'meta_value_num',
                'meta_key' => '_b2bsk_field_sort_order',
                'order' => 'ASC',
                'tax_query' => [
                    [
                        'taxonomy' => self::TAXONOMY,
                        'field' => 'term_id',
                        'terms' => $group_id,
                    ]
                ]
            ];

            // Initialize meta_query if filters are present
            if (!empty($filters)) {
                $args['meta_query'] = ['relation' => 'AND'];
            }

            // Apply filters
            if (!empty($filters['search'])) {
                $args['s'] = $filters['search'];
            }

            if (!empty($filters['field_type']) && $filters['field_type'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_type',
                    'value' => $filters['field_type'],
                    'compare' => '='
                ];
            }

            if (!empty($filters['required']) && $filters['required'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_required',
                    'value' => $filters['required'],
                    'compare' => '='
                ];
            }

            if (!empty($filters['status']) && $filters['status'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_enabled',
                    'value' => $filters['status'],
                    'compare' => '='
                ];
            }

            $posts = get_posts($args);

            $fields = [];
            foreach ($posts as $post) {
                try {
                    $fields[] = new B2BSK_Custom_Field($post->ID);
                } catch (\Exception $e) {
                    // Skip invalid fields
                    continue;
                }
            }

            // Cache for a shorter time when filters are applied
            $cache_time = !empty($filters) ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS;
            $this->cache->set($cache_key, $fields, $cache_time);
        }

        return $fields;
    }

    /**
     * Get fields not assigned to any group in a context
     * 
     * @param string $context Context identifier
     * @param array $filters Optional filters to apply (search, field_type, required, status)
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_ungrouped_fields($context, $filters = []) {
        $cache_key = 'b2bsk_ungrouped_fields_' . $context . '_' . md5(serialize($filters));
        $fields = $this->cache->get($cache_key);

        if (false === $fields) { // Cache enabled - filters are included in cache key via md5(serialize($filters))
            $args = [
                'post_type' => 'b2bsk_custom_field',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'orderby' => 'meta_value_num',
                'meta_key' => '_b2bsk_field_sort_order',
                'order' => 'ASC',
                'meta_query' => [
                    'relation' => 'AND',
                    [
                        'key' => '_b2bsk_field_context',
                        'value' => $context,
                        'compare' => '='
                    ]
                ],
                'tax_query' => [
                    [
                        'taxonomy' => self::TAXONOMY,
                        'operator' => 'NOT EXISTS'
                    ]
                ]
            ];

            // Apply filters
            if (!empty($filters['search'])) {
                $args['s'] = $filters['search'];
            }

            if (!empty($filters['field_type']) && $filters['field_type'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_type',
                    'value' => $filters['field_type'],
                    'compare' => '='
                ];
            }

            if (!empty($filters['required']) && $filters['required'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_required',
                    'value' => $filters['required'],
                    'compare' => '='
                ];
            }

            if (!empty($filters['status']) && $filters['status'] !== 'all') {
                $args['meta_query'][] = [
                    'key' => '_b2bsk_field_enabled',
                    'value' => $filters['status'],
                    'compare' => '='
                ];
            }

            $posts = get_posts($args);

            $fields = [];
            foreach ($posts as $post) {
                try {
                    $fields[] = new B2BSK_Custom_Field($post->ID);
                } catch (\Exception $e) {
                    // Skip invalid fields
                    continue;
                }
            }

            // Cache for a shorter time when filters are applied
            $cache_time = !empty($filters) ? 15 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS;
            $this->cache->set($cache_key, $fields, $cache_time);
        }

        return $fields;
    }

    /**
     * Assign field to group
     * 
     * @param int $field_id Field post ID
     * @param int $group_id Group term ID
     * @return bool|WP_Error Success status
     */
    public function assign_field_to_group($field_id, $group_id) {
        // Check permissions
        if (!current_user_can(self::CAPABILITY)) {
            return new \WP_Error('insufficient_permissions', __('Insufficient permissions to assign fields to groups', 'b2b-sales-kit'));
        }

        // Verify field exists and is correct type
        if (get_post_type($field_id) !== 'b2bsk_custom_field') {
            return new \WP_Error('invalid_field', __('Invalid field ID', 'b2b-sales-kit'));
        }

        // Verify group exists
        $group = get_term($group_id, self::TAXONOMY);
        if (is_wp_error($group) || !$group) {
            return new \WP_Error('invalid_group', __('Invalid group ID', 'b2b-sales-kit'));
        }

        // Assign field to group
        $result = wp_set_object_terms($field_id, [$group_id], self::TAXONOMY, false);

        if (is_wp_error($result)) {
            return $result;
        }

        // Clear relevant caches
        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        $this->clear_context_caches($context);
        $this->clear_group_field_cache($group_id);

        return true;
    }

    /**
     * Remove field from all groups
     * 
     * @param int $field_id Field post ID
     * @return bool Success status
     */
    public function remove_field_from_groups($field_id) {
        // Check permissions
        if (!current_user_can(self::CAPABILITY)) {
            return false;
        }

        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        $current_groups = wp_get_object_terms($field_id, self::TAXONOMY, ['fields' => 'ids']);

        $result = wp_remove_object_terms($field_id, $current_groups, self::TAXONOMY);

        if (!is_wp_error($result)) {
            $this->clear_context_caches($context);
            foreach ($current_groups as $group_id) {
                $this->clear_group_field_cache($group_id);
            }
            return true;
        }

        return false;
    }

    /**
     * Get group metadata
     * 
     * @param int $group_id Group term ID
     * @return array Group metadata
     */
    public function get_group_meta($group_id) {
        $cache_key = 'b2bsk_group_meta_' . $group_id;
        $meta = $this->cache->get($cache_key);

        if (false === $meta) {
            $meta = [
                'context' => get_term_meta($group_id, '_b2bsk_group_context', true),
                'color' => get_term_meta($group_id, '_b2bsk_group_color', true) ?: '#3498db',
                'icon' => get_term_meta($group_id, '_b2bsk_group_icon', true) ?: 'dashicons-groups',
                'sort_order' => get_term_meta($group_id, '_b2bsk_group_sort_order', true) ?: 0,
                'collapsible' => get_term_meta($group_id, '_b2bsk_group_collapsible', true) ?: 'yes',
                'visibility' => get_term_meta($group_id, '_b2bsk_group_visibility', true) ?: 'always',
                'created_by' => get_term_meta($group_id, '_b2bsk_group_created_by', true),
                'created_date' => get_term_meta($group_id, '_b2bsk_group_created_date', true),
            ];

            $this->cache->set($cache_key, $meta, HOUR_IN_SECONDS);
        }

        return $meta;
    }

    /**
     * Update group
     * 
     * @param int $group_id Group term ID
     * @param array $args Update arguments
     * @return bool|WP_Error Success status
     */
    public function update_group($group_id, $args = []) {
        // Check permissions
        if (!current_user_can(self::CAPABILITY)) {
            return new \WP_Error('insufficient_permissions', __('Insufficient permissions to update field groups', 'b2b-sales-kit'));
        }

        // Update term if name or description changed
        if (isset($args['name']) || isset($args['description']) || isset($args['parent'])) {
            $term_args = [];
            if (isset($args['name'])) {
                $term_args['name'] = $args['name'];
            }
            if (isset($args['description'])) {
                $term_args['description'] = $args['description'];
            }
            if (isset($args['parent'])) {
                $term_args['parent'] = $args['parent'];
            }

            $result = wp_update_term($group_id, self::TAXONOMY, $term_args);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        // Update meta data
        $meta_fields = ['context', 'color', 'icon', 'sort_order', 'collapsible', 'visibility'];
        foreach ($meta_fields as $field) {
            if (isset($args[$field])) {
                update_term_meta($group_id, '_b2bsk_group_' . $field, $args[$field]);
            }
        }

        // Clear caches
        $context = get_term_meta($group_id, '_b2bsk_group_context', true);
        $this->clear_context_caches($context);
        $this->clear_group_field_cache($group_id);

        return true;
    }

    /**
     * Delete group
     * 
     * @param int $group_id Group term ID
     * @param int|null $reassign_to_group_id Group to reassign fields to
     * @return bool|WP_Error Success status
     */
    public function delete_group($group_id, $reassign_to_group_id = null) {
        // Check permissions
        if (!current_user_can(self::CAPABILITY)) {
            return new \WP_Error('insufficient_permissions', __('Insufficient permissions to delete field groups', 'b2b-sales-kit'));
        }

        // Get context for cache clearing
        $context = get_term_meta($group_id, '_b2bsk_group_context', true);

        // Handle field reassignment
        $fields = $this->get_group_fields($group_id);
        if (!empty($fields) && $reassign_to_group_id) {
            foreach ($fields as $field) {
                $this->assign_field_to_group($field->get_id(), $reassign_to_group_id);
            }
        } elseif (!empty($fields)) {
            // Remove fields from group (make them ungrouped)
            foreach ($fields as $field) {
                $this->remove_field_from_groups($field->get_id());
            }
        }

        // Delete term
        $result = wp_delete_term($group_id, self::TAXONOMY);

        if (!is_wp_error($result)) {
            $this->clear_context_caches($context);
            return true;
        }

        return $result;
    }

    /**
     * Get all groups across all contexts
     * 
     * @param array $args Additional query arguments
     * @return array Array of WP_Term objects
     */
    public function get_all_groups($args = []) {
        $cache_key = 'b2bsk_all_groups_' . md5(serialize($args));
        $groups = $this->cache->get($cache_key);

        if (false === $groups) {
            $default_args = [
                'taxonomy' => self::TAXONOMY,
                'hide_empty' => false,
                'orderby' => 'name',
                'order' => 'ASC',
            ];

            $query_args = array_merge($default_args, $args);
            $groups = get_terms($query_args);

            if (is_wp_error($groups)) {
                $groups = [];
            }

            $this->cache->set($cache_key, $groups, HOUR_IN_SECONDS);
        }

        return $groups;
    }

    /**
     * Get groups that a field belongs to
     * 
     * @param int $field_id Field post ID
     * @return array Array of WP_Term objects
     */
    public function get_field_groups($field_id) {
        $cache_key = 'b2bsk_field_groups_' . $field_id;
        $groups = $this->cache->get($cache_key);

        if (false === $groups) {
            $groups = wp_get_post_terms($field_id, self::TAXONOMY, [
                'hide_empty' => false,
                'orderby' => 'name',
                'order' => 'ASC',
            ]);

            if (is_wp_error($groups)) {
                $groups = [];
            }

            $this->cache->set($cache_key, $groups, HOUR_IN_SECONDS);
        }

        return $groups;
    }

    /**
     * Get next sort order for context
     * 
     * @param string $context Context identifier
     * @return int Next sort order
     */
    private function get_next_sort_order($context) {
        global $wpdb;

        $max_order = $wpdb->get_var($wpdb->prepare("
            SELECT MAX(CAST(tm.meta_value AS UNSIGNED))
            FROM {$wpdb->term_taxonomy} tt
            INNER JOIN {$wpdb->termmeta} tm1 ON tt.term_id = tm1.term_id
            INNER JOIN {$wpdb->termmeta} tm ON tt.term_id = tm.term_id
            WHERE tt.taxonomy = %s
            AND tm1.meta_key = '_b2bsk_group_context'
            AND tm1.meta_value = %s
            AND tm.meta_key = '_b2bsk_group_sort_order'
        ", self::TAXONOMY, $context));

        return intval($max_order) + 10;
    }

    /**
     * Clear context-related caches
     * 
     * @param string $context Context identifier
     */
    private function clear_context_caches($context) {
        if (!$context) return;

        // Clear context structure cache using the cache instance
        $this->cache->delete('b2bsk_context_structure_' . $context);
        
        // Clear groups cache for context - use the correct field cache prefix pattern
        global $wpdb;
        
        // The actual cache keys are: b2bsk_fields_b2bsk_groups_{context}_{hash}
        $cache_patterns = [
            "_transient_b2bsk_fields_b2bsk_groups_{$context}_%",
            "_transient_timeout_b2bsk_fields_b2bsk_groups_{$context}_%",
            "_transient_b2bsk_fields_b2bsk_ungrouped_fields_{$context}_%",
            "_transient_timeout_b2bsk_fields_b2bsk_ungrouped_fields_{$context}_%",
            "_transient_b2bsk_fields_b2bsk_fields_{$context}_%",
            "_transient_timeout_b2bsk_fields_b2bsk_fields_{$context}_%"
        ];
        
        foreach ($cache_patterns as $pattern) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $pattern
            ));
        }
        
        // Also clear any context structure caches
        $this->cache->delete('b2bsk_context_structure_' . $context);

        // Clear ungrouped fields cache
        $this->cache->delete('b2bsk_ungrouped_fields_' . $context);
    }

    /**
     * Clear group-specific field cache
     * 
     * @param int $group_id Group term ID
     */
    private function clear_group_field_cache($group_id) {
        $this->cache->delete('b2bsk_group_fields_' . $group_id);
        $this->cache->delete('b2bsk_group_meta_' . $group_id);
    }

    /**
     * Clear group caches when term is modified
     * 
     * @param int $term_id Term ID
     * @param int $tt_id Term taxonomy ID
     * @param string $taxonomy Taxonomy name
     */
    public function clear_group_caches($term_id, $tt_id = null, $taxonomy = null) {
        if ($taxonomy !== self::TAXONOMY && $tt_id) {
            // For hooks that provide tt_id, get taxonomy
            $term = get_term($term_id);
            if ($term && $term->taxonomy !== self::TAXONOMY) {
                return;
            }
        } elseif ($taxonomy && $taxonomy !== self::TAXONOMY) {
            return;
        }

        $context = get_term_meta($term_id, '_b2bsk_group_context', true);
        $this->clear_context_caches($context);
        $this->clear_group_field_cache($term_id);
    }

    /**
     * Clear caches when term meta is modified
     * 
     * @param int $meta_id Meta ID
     * @param int $term_id Term ID
     * @param string $meta_key Meta key
     * @param string $meta_value Meta value
     */
    public function clear_group_caches_by_term($meta_id, $term_id, $meta_key, $meta_value = null) {
        // Only clear for our meta keys
        if (strpos($meta_key, '_b2bsk_group_') !== 0) {
            return;
        }

        // Verify this is our taxonomy
        $term = get_term($term_id);
        if (!$term || $term->taxonomy !== self::TAXONOMY) {
            return;
        }

        $context = get_term_meta($term_id, '_b2bsk_group_context', true);
        $this->clear_context_caches($context);
        $this->clear_group_field_cache($term_id);
    }
}