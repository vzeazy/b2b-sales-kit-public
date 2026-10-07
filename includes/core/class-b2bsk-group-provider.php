<?php
/**
 * Group Provider Service
 *
 * Provides unified access to both real B2B groups and virtual B2C group.
 * This service abstracts group retrieval to seamlessly handle the virtual
 * B2C group alongside database-stored B2B groups.
 *
 * @package B2BSalesKit\Core
 * @since 2.0.0
 */

namespace B2BSalesKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Group provider service class.
 *
 * Handles retrieval and management of both real and virtual groups.
 */
class B2BSK_Group_Provider {

    /**
     * Get all groups including virtual B2C group.
     *
     * Returns all groups with B2C group always appearing first.
     * This maintains consistent ordering for UI components.
     *
     * @return array Array of group objects
     */
    public static function get_all_groups() {
        // Get real B2B groups from database
        $b2b_groups = get_posts([
            'post_type' => 'b2bsk_group',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC'
        ]);
        
        // Create virtual B2C group
        $b2c_group = self::create_virtual_b2c_group();
        
        // B2C group always appears first
        return array_merge([$b2c_group], $b2b_groups);
    }
    
    /**
     * Get specific group by ID (handles virtual B2C).
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return object|false Group object or false if not found
     */
    public static function get_group( $group_id ) {
        if ( 'b2c' === $group_id ) {
            return self::create_virtual_b2c_group();
        }
        
        $group_id = absint( $group_id );
        if ( ! $group_id ) {
            return false;
        }
        
        $group = get_post( $group_id );
        return $group && 'b2bsk_group' === $group->post_type ? $group : false;
    }
    
    /**
     * Check if group is virtual B2C group.
     *
     * @param object|int|string $group Group object or ID
     * @return bool True if B2C group
     */
    public static function is_b2c_group( $group ) {
        if ( is_object( $group ) ) {
            return isset( $group->is_virtual ) && $group->is_virtual && 'b2c' === $group->ID;
        }
        return 'b2c' === $group;
    }
    
    /**
     * Check if group exists (handles virtual B2C).
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return bool True if group exists
     */
    public static function group_exists( $group_id ) {
        if ( 'b2c' === $group_id ) {
            return true;
        }
        
        $group = self::get_group( $group_id );
        return false !== $group;
    }
    
    /**
     * Get group capabilities.
     *
     * Returns what features are available for a specific group.
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return array Array of capabilities
     */
    public static function get_group_capabilities( $group_id ) {
        // Check if the offers module is active
        $offers_module_active = false;
        $module_manager = B2BSK_Module_Manager::get_instance();
        if ( $module_manager ) {
            $offers_module_active = $module_manager->is_module_active( 'offers' );
        }
        
        if ( 'b2c' === $group_id ) {
            return [
                'dashboard' => true,
                'members' => true, // Show retail customers without B2B assignments
                'settings' => true, // Manage B2C shipping/payment methods
                'pricing' => true,
                'visibility' => true,
                'offers' => $offers_module_active,
                'shop_as' => true
            ];
        }
        
        // B2B groups have full capabilities
        return [
            'dashboard' => true,
            'members' => true,
            'settings' => true,
            'pricing' => true,
            'visibility' => true,
            'offers' => $offers_module_active,
            'shop_as' => true
        ];
    }
    
    /**
     * Get group display name.
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return string Group display name
     */
    public static function get_group_name( $group_id ) {
        if ( 'b2c' === $group_id ) {
            return __( 'Retail Customers', 'b2b-sales-kit' );
        }
        
        $group = self::get_group( $group_id );
        return $group ? $group->post_title : '';
    }
    
    /**
     * Create virtual B2C group object.
     *
     * Creates a standardized object that mimics a WP_Post object
     * but represents the virtual B2C customer group.
     *
     * @return object Virtual B2C group object
     */
    private static function create_virtual_b2c_group() {
        $b2c_group = (object) [
            'ID' => 'b2c',
            'post_title' => __( 'Retail Customers', 'b2b-sales-kit' ),
            'post_content' => __( 'Default group for all B2C/retail customers who are not assigned to specific B2B groups.', 'b2b-sales-kit' ),
            'post_excerpt' => __( 'All customers who are not in a B2B group', 'b2b-sales-kit' ),
            'post_type' => 'b2bsk_group',
            'post_status' => 'publish',
            'post_date' => current_time( 'mysql' ),
            'post_modified' => current_time( 'mysql' ),
            
            // Virtual group flags
            'is_virtual' => true,
            'is_editable' => false,
            'can_add_members' => false,
            'can_remove_members' => false,
            'can_delete' => false,
            
            // UI customization
            'icon' => 'cart',
            'badge' => __( 'Default', 'b2b-sales-kit' ),
            'description' => __( 'All customers who are not in a B2B group', 'b2b-sales-kit' ),
            'css_class' => 'b2c-group',
            
            // Feature availability - use dynamic capabilities
            'supports' => self::get_group_capabilities( 'b2c' )
        ];
        
        /**
         * Filter virtual B2C group properties.
         *
         * Allows customization of the virtual B2C group object.
         *
         * @param object $b2c_group Virtual B2C group object
         * @return object Modified B2C group object
         */
        return apply_filters( 'b2bsk_virtual_b2c_group', $b2c_group );
    }
    
    /**
     * Get groups for dropdown/select options.
     *
     * Returns array suitable for HTML select options.
     *
     * @param bool $include_b2c Whether to include B2C group
     * @return array Array of group_id => group_name pairs
     */
    public static function get_groups_for_options( $include_b2c = true ) {
        $groups = [];
        
        if ( $include_b2c ) {
            $groups['b2c'] = __( 'Retail Customers', 'b2b-sales-kit' );
        }
        
        $b2b_groups = get_posts([
            'post_type' => 'b2bsk_group',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC'
        ]);
        
        foreach ( $b2b_groups as $group ) {
            $groups[ $group->ID ] = $group->post_title;
        }
        
        return $groups;
    }
    
    /**
     * Get member count for group.
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return int Member count
     */
    public static function get_group_member_count( $group_id ) {
        if ( 'b2c' === $group_id ) {
            return B2BSK_Helper::get_b2c_customer_count();
        }
        
        return B2BSK_Helper::get_group_member_count( $group_id );
    }
    
    /**
     * Check if current user can manage group.
     *
     * @param int|string $group_id Group ID or 'b2c'
     * @return bool True if user can manage group
     */
    public static function current_user_can_manage_group( $group_id ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return false;
        }
        
        if ( 'b2c' === $group_id ) {
            // B2C group requires higher capability
            return current_user_can( 'manage_options' );
        }
        
        // B2B groups require post edit capability
        return current_user_can( 'edit_post', $group_id );
    }
}