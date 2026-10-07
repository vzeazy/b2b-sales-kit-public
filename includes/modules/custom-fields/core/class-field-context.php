<?php
/**
 * Field Context Manager
 * 
 * Manages field contexts and their interactions
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Context Class
 * 
 * Coordinates context-specific field operations
 */
class B2BSK_Field_Context {

    /**
     * Available contexts
     * @var array
     */
    private $contexts = [];

    /**
     * Register a context
     * 
     * @param string $key Context key
     * @param object $context Context instance
     */
    public function register_context($key, $context) {
        $this->contexts[$key] = $context;
    }

    /**
     * Get a context by key
     * 
     * @param string $key Context key
     * @return object|null Context instance or null
     */
    public function get_context($key) {
        return $this->contexts[$key] ?? null;
    }

    /**
     * Get all contexts
     * 
     * @return array All registered contexts
     */
    public function get_all_contexts() {
        return $this->contexts;
    }
}