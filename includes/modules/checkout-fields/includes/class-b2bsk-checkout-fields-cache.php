<?php
/**
 * Checkout Fields Caching System
 *
 * Implements a sophisticated caching strategy for checkout fields
 * using both WordPress object cache and transients for optimal performance.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Includes
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields cache class.
 */
class B2BSK_Checkout_Fields_Cache {

    /**
     * Cache group identifier.
     *
     * @var string
     */
    private $cache_group = 'b2bsk_checkout';

    /**
     * Default cache expiry time.
     *
     * @var int
     */
    private $cache_expiry = HOUR_IN_SECONDS;

    /**
     * Query builder instance.
     *
     * @var B2BSK_Checkout_Fields_Query
     */
    private $query;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->init_query_builder();
        $this->register_hooks();
    }

    /**
     * Initialize query builder.
     */
    private function init_query_builder() {
        require_once __DIR__ . '/class-b2bsk-checkout-fields-query.php';
        $this->query = new B2BSK_Checkout_Fields_Query();
    }

    /**
     * Register cache-related hooks.
     */
    private function register_hooks() {
        // Clear cache when fields are modified
        add_action( 'save_post', array( $this, 'maybe_invalidate_cache' ) );
        add_action( 'deleted_post', array( $this, 'maybe_invalidate_cache' ) );
        add_action( 'trashed_post', array( $this, 'maybe_invalidate_cache' ) );

        // Clear user-specific cache when user data changes
        add_action( 'profile_update', array( $this, 'invalidate_user_cache' ) );
        add_action( 'user_register', array( $this, 'invalidate_user_cache' ) );

        // Clear group-specific cache when groups change
        add_action( 'save_post', array( $this, 'maybe_invalidate_group_cache' ) );

        // Maintenance hook for cache cleanup
        add_action( 'b2bsk_daily_maintenance', array( $this, 'cleanup_expired_cache' ) );
    }

    /**
     * Get fields for a specific user with caching.
     *
     * @param int   $user_id User ID (0 for guest).
     * @param array $context Context data for cache key generation.
     * @return array Array of field objects.
     */
    public function get_fields_for_user( $user_id = 0, $context = array() ) {
        $cache_key = $this->generate_cache_key( $user_id, $context );
        
        // Try object cache first (fastest)
        $fields = wp_cache_get( $cache_key, $this->cache_group );
        
        if ( false === $fields ) {
            // Try transient cache (persistent)
            $fields = get_transient( $cache_key );
            
            if ( false === $fields ) {
                // Build fields from database
                $fields = $this->build_fields_for_user( $user_id, $context );
                
                // Store in both caches
                $this->set_cache( $cache_key, $fields );
                
                // Track cache miss for analytics
                $this->track_cache_event( 'miss', $cache_key );
            } else {
                // Restore to object cache
                wp_cache_set( $cache_key, $fields, $this->cache_group, $this->cache_expiry );
                
                // Track cache hit
                $this->track_cache_event( 'hit', $cache_key );
            }
        } else {
            // Track cache hit
            $this->track_cache_event( 'hit', $cache_key );
        }
        
        return $fields;
    }

    /**
     * Get all enabled checkout fields with caching.
     *
     * @param array $args Query arguments.
     * @return array Array of field objects.
     */
    public function get_enabled_fields( $args = array() ) {
        $cache_key = 'enabled_fields_' . md5( serialize( $args ) );
        
        $fields = wp_cache_get( $cache_key, $this->cache_group );
        
        if ( false === $fields ) {
            $fields = get_transient( $cache_key );
            
            if ( false === $fields ) {
                $args['status'] = 'enabled';
                $fields = $this->query->get_checkout_fields( $args );
                
                $this->set_cache( $cache_key, $fields );
            } else {
                wp_cache_set( $cache_key, $fields, $this->cache_group, $this->cache_expiry );
            }
        }
        
        return $fields;
    }

    /**
     * Get fields for a specific section with caching.
     *
     * @param string $section Section name.
     * @param int    $user_id User ID for visibility filtering.
     * @return array Array of field objects.
     */
    public function get_section_fields( $section, $user_id = 0 ) {
        $cache_key = 'section_fields_' . $section . '_' . $user_id;
        
        $fields = wp_cache_get( $cache_key, $this->cache_group );
        
        if ( false === $fields ) {
            $fields = get_transient( $cache_key );
            
            if ( false === $fields ) {
                $all_fields = $this->get_fields_for_user( $user_id );
                $fields = array();
                
                foreach ( $all_fields as $field ) {
                    $field_section = get_post_meta( $field->ID, '_b2bsk_field_section', true );
                    if ( $field_section === $section ) {
                        $fields[] = $field;
                    }
                }
                
                $this->set_cache( $cache_key, $fields );
            } else {
                wp_cache_set( $cache_key, $fields, $this->cache_group, $this->cache_expiry );
            }
        }
        
        return $fields;
    }

    /**
     * Get field statistics with caching.
     *
     * @return array Field statistics.
     */
    public function get_field_stats() {
        $cache_key = 'field_stats';
        
        $stats = wp_cache_get( $cache_key, $this->cache_group );
        
        if ( false === $stats ) {
            $stats = get_transient( $cache_key );
            
            if ( false === $stats ) {
                $stats = $this->build_field_stats();
                
                // Cache stats for longer period
                wp_cache_set( $cache_key, $stats, $this->cache_group, DAY_IN_SECONDS );
                set_transient( $cache_key, $stats, DAY_IN_SECONDS );
            } else {
                wp_cache_set( $cache_key, $stats, $this->cache_group, DAY_IN_SECONDS );
            }
        }
        
        return $stats;
    }

    /**
     * Build fields for a specific user.
     *
     * @param int   $user_id User ID.
     * @param array $context Context data.
     * @return array Array of field objects.
     */
    private function build_fields_for_user( $user_id, $context ) {
        $all_fields = $this->query->get_checkout_fields( array(
            'status' => 'enabled',
            'orderby' => 'priority',
            'order' => 'ASC'
        ) );

        $visible_fields = array();

        foreach ( $all_fields as $field ) {
            if ( $this->is_field_visible_to_user( $field, $user_id, $context ) ) {
                $visible_fields[] = $field;
            }
        }

        return $visible_fields;
    }

    /**
     * Check if field is visible to specific user.
     *
     * @param object $field Field object.
     * @param int    $user_id User ID.
     * @param array  $context Context data.
     * @return bool True if visible.
     */
    private function is_field_visible_to_user( $field, $user_id, $context ) {
        $visibility = get_post_meta( $field->ID, '_b2bsk_field_visibility', true );

        switch ( $visibility ) {
            case 'guest':
                return $user_id === 0;

            case 'logged_in':
                return $user_id > 0;

            case 'b2b':
                if ( $user_id === 0 ) {
                    return false;
                }
                return \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'b2c':
                if ( $user_id === 0 ) {
                    return true;
                }
                return ! \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'groups':
                if ( $user_id === 0 ) {
                    return false;
                }
                $visible_groups = get_post_meta( $field->ID, '_b2bsk_field_visible_groups', true );
                $visible_groups = is_array( $visible_groups ) ? $visible_groups : json_decode( $visible_groups, true );
                $user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
                return is_array( $visible_groups ) && in_array( $user_group, $visible_groups );

            case 'roles':
                if ( $user_id === 0 ) {
                    return false;
                }
                $visible_roles = get_post_meta( $field->ID, '_b2bsk_field_visible_roles', true );
                $visible_roles = is_array( $visible_roles ) ? $visible_roles : json_decode( $visible_roles, true );
                $user = get_user_by( 'id', $user_id );
                return $user && is_array( $visible_roles ) && array_intersect( $user->roles, $visible_roles );

            case 'all':
            default:
                return true;
        }
    }

    /**
     * Build field statistics.
     *
     * @return array Statistics array.
     */
    private function build_field_stats() {
        global $wpdb;

        $stats = array(
            'total_fields' => 0,
            'enabled_fields' => 0,
            'disabled_fields' => 0,
            'fields_by_type' => array(),
            'fields_by_section' => array(),
            'fields_by_visibility' => array(),
        );

        // Get basic counts
        $total_query = $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != %s", 'b2bsk_checkout_field', 'trash' );
        $stats['total_fields'] = intval( $wpdb->get_var( $total_query ) );

        // Get enabled/disabled counts
        $enabled_query = $wpdb->prepare( "
            SELECT COUNT(*) 
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = %s 
            AND p.post_status != %s
            AND pm.meta_key = %s
            AND pm.meta_value = %s
        ", 'b2bsk_checkout_field', 'trash', '_b2bsk_field_enabled', 'yes' );
        $stats['enabled_fields'] = intval( $wpdb->get_var( $enabled_query ) );
        $stats['disabled_fields'] = $stats['total_fields'] - $stats['enabled_fields'];

        // Get counts by field type
        $type_query = $wpdb->prepare( "
            SELECT pm.meta_value, COUNT(*) as count
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = %s
            AND p.post_status != %s
            AND pm.meta_key = %s
            GROUP BY pm.meta_value
        ", 'b2bsk_checkout_field', 'trash', '_b2bsk_field_type' );
        $type_results = $wpdb->get_results( $type_query );
        
        foreach ( $type_results as $row ) {
            $stats['fields_by_type'][ $row->meta_value ] = intval( $row->count );
        }

        // Get counts by section
        $section_query = $wpdb->prepare( "
            SELECT pm.meta_value, COUNT(*) as count
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = %s
            AND p.post_status != %s
            AND pm.meta_key = %s
            GROUP BY pm.meta_value
        ", 'b2bsk_checkout_field', 'trash', '_b2bsk_field_section' );
        $section_results = $wpdb->get_results( $section_query );
        
        foreach ( $section_results as $row ) {
            $stats['fields_by_section'][ $row->meta_value ] = intval( $row->count );
        }

        // Get counts by visibility
        $visibility_query = $wpdb->prepare( "
            SELECT pm.meta_value, COUNT(*) as count
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = %s
            AND p.post_status != %s
            AND pm.meta_key = %s
            GROUP BY pm.meta_value
        ", 'b2bsk_checkout_field', 'trash', '_b2bsk_field_visibility' );
        $visibility_results = $wpdb->get_results( $visibility_query );
        
        foreach ( $visibility_results as $row ) {
            $stats['fields_by_visibility'][ $row->meta_value ] = intval( $row->count );
        }

        return $stats;
    }

    /**
     * Generate cache key for user and context.
     *
     * @param int   $user_id User ID.
     * @param array $context Context data.
     * @return string Cache key.
     */
    private function generate_cache_key( $user_id, $context ) {
        $key_parts = array(
            'b2bsk_checkout_fields',
            $user_id,
            md5( serialize( $context ) ),
            get_locale() // Include locale for multilingual support
        );
        
        return implode( '_', $key_parts );
    }

    /**
     * Set data in both object cache and transient.
     *
     * @param string $cache_key Cache key.
     * @param mixed  $data Data to cache.
     * @param int    $expiry Optional. Cache expiry time.
     */
    private function set_cache( $cache_key, $data, $expiry = null ) {
        if ( null === $expiry ) {
            $expiry = $this->cache_expiry;
        }

        // Object cache (memory)
        wp_cache_set( $cache_key, $data, $this->cache_group, $expiry );
        
        // Transient (database)
        set_transient( $cache_key, $data, $expiry );
    }

    /**
     * Track cache events for analytics.
     *
     * @param string $event_type Event type (hit/miss).
     * @param string $cache_key Cache key.
     */
    private function track_cache_event( $event_type, $cache_key ) {
        // Only track in development/debug mode to avoid performance impact
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        $stats = get_option( 'b2bsk_checkout_fields_cache_stats', array(
            'hits' => 0,
            'misses' => 0,
            'hit_rate' => 0
        ) );

        if ( 'hit' === $event_type ) {
            $stats['hits']++;
        } else {
            $stats['misses']++;
        }

        $total_requests = $stats['hits'] + $stats['misses'];
        $stats['hit_rate'] = $total_requests > 0 ? ( $stats['hits'] / $total_requests ) * 100 : 0;

        update_option( 'b2bsk_checkout_fields_cache_stats', $stats );
    }

    /**
     * Invalidate cache with different scopes.
     *
     * @param string $scope Cache scope to invalidate.
     */
    public function invalidate_cache( $scope = 'all' ) {
        global $wpdb;
        
        if ( 'all' === $scope ) {
            // Clear all checkout field caches
            $wpdb->query( 
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} 
                    WHERE option_name LIKE %s 
                    OR option_name LIKE %s",
                    $wpdb->esc_like( '_transient_b2bsk_checkout_fields_' ) . '%',
                    $wpdb->esc_like( '_transient_timeout_b2bsk_checkout_fields_' ) . '%'
                )
            );
            
            // Clear object cache group
            wp_cache_flush_group( $this->cache_group );
            
        } elseif ( is_numeric( $scope ) ) {
            // Clear specific user cache
            $pattern = 'b2bsk_checkout_fields_' . $scope . '_';
            
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                WHERE option_name LIKE %s 
                OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_' . $pattern ) . '%',
                $wpdb->esc_like( '_transient_timeout_' . $pattern ) . '%'
            ) );
            
        } elseif ( 'group_' === substr( $scope, 0, 6 ) ) {
            // Clear group-specific caches
            $group_id = substr( $scope, 6 );
            $this->invalidate_group_caches( $group_id );
            
        } elseif ( 'section_' === substr( $scope, 0, 8 ) ) {
            // Clear section-specific caches
            $section = substr( $scope, 8 );
            $this->invalidate_section_caches( $section );
        }
        
        // Clear field stats cache
        wp_cache_delete( 'field_stats', $this->cache_group );
        delete_transient( 'field_stats' );
        
        // Trigger cache cleared action
        do_action( 'b2bsk_checkout_fields_cache_cleared', $scope );
    }

    /**
     * Maybe invalidate cache when posts are modified.
     *
     * @param int $post_id Post ID.
     */
    public function maybe_invalidate_cache( $post_id ) {
        if ( get_post_type( $post_id ) === 'b2bsk_checkout_field' ) {
            $this->invalidate_cache( 'all' );
        }
    }

    /**
     * Invalidate user-specific cache.
     *
     * @param int $user_id User ID.
     */
    public function invalidate_user_cache( $user_id ) {
        $this->invalidate_cache( $user_id );
    }

    /**
     * Maybe invalidate group cache.
     *
     * @param int $post_id Post ID.
     */
    public function maybe_invalidate_group_cache( $post_id ) {
        if ( get_post_type( $post_id ) === 'b2bsk_group' ) {
            $this->invalidate_cache( 'group_' . $post_id );
        }
    }

    /**
     * Invalidate group-specific caches.
     *
     * @param int $group_id Group ID.
     */
    private function invalidate_group_caches( $group_id ) {
        global $wpdb;
        
        // Find all users in this group
        $user_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT user_id FROM {$wpdb->usermeta} 
            WHERE meta_key = '_b2bsk_group_id' 
            AND meta_value = %s",
            $group_id
        ) );
        
        // Clear cache for each user in the group
        foreach ( $user_ids as $user_id ) {
            $this->invalidate_cache( $user_id );
        }
    }

    /**
     * Invalidate section-specific caches.
     *
     * @param string $section Section name.
     */
    private function invalidate_section_caches( $section ) {
        global $wpdb;
        
        $pattern = 'section_fields_' . $section . '_';
        
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} 
            WHERE option_name LIKE %s 
            OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_' . $pattern ) . '%',
            $wpdb->esc_like( '_transient_timeout_' . $pattern ) . '%'
        ) );
    }

    /**
     * Clean up expired cache entries.
     */
    public function cleanup_expired_cache() {
        global $wpdb;
        
        // Clean up expired transients
        $wpdb->query(
            $wpdb->prepare(
                "DELETE a, b FROM {$wpdb->options} a, {$wpdb->options} b
                WHERE a.option_name LIKE %s
                AND a.option_name = CONCAT('_transient_timeout_', SUBSTRING(b.option_name, 12))
                AND a.option_value < %d",
                $wpdb->esc_like( '_transient_timeout_b2bsk_checkout_fields_' ) . '%',
                time()
            )
        );
        
        // Log cleanup activity
    }

    /**
     * Get cache statistics.
     *
     * @return array Cache statistics.
     */
    public function get_cache_stats() {
        $stats = get_option( 'b2bsk_checkout_fields_cache_stats', array(
            'hits' => 0,
            'misses' => 0,
            'hit_rate' => 0
        ) );
        
        return $stats;
    }

    /**
     * Reset cache statistics.
     */
    public function reset_cache_stats() {
        delete_option( 'b2bsk_checkout_fields_cache_stats' );
    }
}