<?php
/**
 * Checkout Fields Query Builder
 *
 * Optimized query builder for checkout fields with caching,
 * performance optimizations, and support for complex filtering.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields query class.
 */
class B2BSK_Checkout_Fields_Query {

    /**
     * Cache group for object caching.
     *
     * @var string
     */
    private $cache_group = 'b2bsk_checkout_fields';

    /**
     * Default cache expiration.
     *
     * @var int
     */
    private $cache_expiry = HOUR_IN_SECONDS;

    /**
     * Get checkout fields based on criteria.
     *
     * @param array $args Query arguments.
     * @return array Array of field objects.
     */
    public function get_fields( $args = array() ) {
        $defaults = array(
            'user_id'      => get_current_user_id(),
            'section'      => '',
            'enabled_only' => true,
            'visible_only' => true,
            'context'      => 'checkout',
            'orderby'      => 'priority',
            'order'        => 'ASC',
            'limit'        => -1,
            'cache'        => true,
        );

        $args = wp_parse_args( $args, $defaults );

        // Generate cache key
        $cache_key = $this->generate_cache_key( 'fields', $args );

        if ( $args['cache'] ) {
            $cached_fields = wp_cache_get( $cache_key, $this->cache_group );
            if ( false !== $cached_fields ) {
                return $cached_fields;
            }
        }

        // Build WP_Query args
        $query_args = $this->build_query_args( $args );
        
        // Execute query
        $query = new \WP_Query( $query_args );
        $fields = $query->posts;

        // Post-process results
        $fields = $this->filter_fields_by_visibility( $fields, $args );
        $fields = $this->sort_fields( $fields, $args );

        // Cache results
        if ( $args['cache'] && ! empty( $fields ) ) {
            wp_cache_set( $cache_key, $fields, $this->cache_group, $this->cache_expiry );
        }

        return $fields;
    }

    /**
     * Get next available priority number.
     *
     * @return int Next priority.
     */
    public function get_next_priority() {
        global $wpdb;

        $max_priority = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(CAST(meta_value AS UNSIGNED)) 
                 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
                 WHERE p.post_type = %s
                 AND pm.meta_key = %s
                 AND pm.meta_value REGEXP '^[0-9]+$'",
                'b2bsk_checkout_field',
                '_b2bsk_field_priority'
            )
        );

        return $max_priority ? intval( $max_priority ) + 10 : 10;
    }

    /**
     * Filter fields by visibility rules.
     *
     * @param array $fields Array of field objects.
     * @param array $args Query arguments.
     * @return array Filtered fields.
     */
    private function filter_fields_by_visibility( $fields, $args ) {
        if ( ! $args['visible_only'] ) {
            return $fields;
        }

        $user_id = $args['user_id'];
        $filtered_fields = array();

        foreach ( $fields as $field ) {
            if ( $this->is_field_visible_to_user( $field, $user_id ) ) {
                $filtered_fields[] = $field;
            }
        }

        return $filtered_fields;
    }

    /**
     * Check if field is visible to specific user.
     *
     * @param object $field Field object.
     * @param int    $user_id User ID.
     * @return bool True if visible.
     */
    private function is_field_visible_to_user( $field, $user_id ) {
        $visibility = get_post_meta( $field->ID, '_b2bsk_field_visibility', true );

        switch ( $visibility ) {
            case 'guest':
                return ! $user_id;

            case 'logged_in':
                return $user_id > 0;

            case 'b2b':
                return $user_id && \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'b2c':
                return ! $user_id || ! \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'groups':
                if ( ! $user_id ) {
                    return false;
                }
                $visible_groups = get_post_meta( $field->ID, '_b2bsk_field_visible_groups', true );
                $visible_groups = is_array( $visible_groups ) ? $visible_groups : json_decode( $visible_groups, true );
                $user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
                return is_array( $visible_groups ) && in_array( $user_group, $visible_groups );

            case 'all':
            default:
                return true;
        }
    }

    /**
     * Build WP_Query arguments from search criteria.
     *
     * @param array $args Search arguments.
     * @return array WP_Query arguments.
     */
    private function build_query_args( $args ) {
        $query_args = array(
            'post_type'      => 'b2bsk_checkout_field',
            'post_status'    => 'publish',
            'posts_per_page' => $args['limit'],
            'meta_query'     => array(),
            'orderby'        => $this->get_orderby_clause( $args['orderby'] ),
            'order'          => $args['order'],
        );

        // Filter by enabled status
        if ( $args['enabled_only'] ) {
            $query_args['meta_query'][] = array(
                'key'     => '_b2bsk_field_enabled',
                'value'   => 'yes',
                'compare' => '=',
            );
        }

        // Filter by section
        if ( ! empty( $args['section'] ) ) {
            $query_args['meta_query'][] = array(
                'key'     => '_b2bsk_field_section',
                'value'   => $args['section'],
                'compare' => '=',
            );
        }

        // Set meta_query relation if multiple conditions
        if ( count( $query_args['meta_query'] ) > 1 ) {
            $query_args['meta_query']['relation'] = 'AND';
        }

        return $query_args;
    }

    /**
     * Sort fields based on criteria.
     *
     * @param array $fields Array of field objects.
     * @param array $args Query arguments.
     * @return array Sorted fields.
     */
    private function sort_fields( $fields, $args ) {
        if ( empty( $fields ) ) {
            return $fields;
        }

        switch ( $args['orderby'] ) {
            case 'priority':
                usort( $fields, function( $a, $b ) use ( $args ) {
                    $priority_a = get_post_meta( $a->ID, '_b2bsk_field_priority', true ) ?: 50;
                    $priority_b = get_post_meta( $b->ID, '_b2bsk_field_priority', true ) ?: 50;
                    
                    $result = intval( $priority_a ) - intval( $priority_b );
                    
                    return $args['order'] === 'DESC' ? -$result : $result;
                });
                break;

            case 'title':
                usort( $fields, function( $a, $b ) use ( $args ) {
                    $result = strcmp( $a->post_title, $b->post_title );
                    return $args['order'] === 'DESC' ? -$result : $result;
                });
                break;
        }

        return $fields;
    }

    /**
     * Get orderby clause for WP_Query.
     *
     * @param string $orderby Orderby parameter.
     * @return string WP_Query orderby value.
     */
    private function get_orderby_clause( $orderby ) {
        switch ( $orderby ) {
            case 'priority':
                return 'meta_value_num';
            case 'title':
                return 'title';
            case 'date':
                return 'date';
            default:
                return 'menu_order';
        }
    }

    /**
     * Generate cache key.
     *
     * @param string $type Cache type.
     * @param mixed  $data Data to hash.
     * @return string Cache key.
     */
    private function generate_cache_key( $type, $data ) {
        $hash = is_array( $data ) ? md5( serialize( $data ) ) : md5( (string) $data );
        return "b2bsk_checkout_fields_{$type}_{$hash}";
    }
}