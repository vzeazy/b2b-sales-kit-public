<?php
/**
 * Tab URL Manager
 *
 * Manages URL state preservation for the unified custom fields interface.
 * Ensures tab state, filters, and pagination persist across navigation.
 *
 * @package B2BSalesKit\Modules\CustomFields\Admin
 * @since 2.0.0
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Tab URL Manager Class
 *
 * Handles URL parameter preservation and state management for tabbed interface
 */
class B2BSK_Tab_URL_Manager {
    
    /**
     * Parameters to preserve across navigation
     *
     * @var array
     */
    private $preserved_params = [
        'tab',
        's',
        'context',
        'status',
        'group',
        'field_type',
        'required',
        'field_group',
        'orderby',
        'order',
        'paged'
    ];
    
    /**
     * Current tab identifier
     *
     * @var string
     */
    private $current_tab;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
        $this->current_tab = sanitize_key($_GET['tab'] ?? 'all');
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Preserve tab in pagination links
        add_filter('paginate_links', [$this, 'preserve_tab_in_pagination'], 10, 1);
        
        // Preserve tab in bulk action redirects
        add_filter('wp_redirect', [$this, 'preserve_tab_in_redirect'], 10, 2);
        
        // Preserve tab in admin URLs
        add_filter('admin_url', [$this, 'preserve_tab_in_admin_url'], 10, 2);
        
        // Preserve tab in list table column sorting
        add_filter('manage_b2bsk_custom_field_posts_columns', [$this, 'add_tab_to_column_links'], 99);
        
        // Handle bulk action form submission
        add_action('admin_init', [$this, 'handle_bulk_action_redirect']);
        
        // Add hidden fields to forms
        add_action('restrict_manage_posts', [$this, 'add_hidden_tab_field']);
        
        // Preserve in search box
        add_action('admin_footer', [$this, 'add_tab_to_search_form']);
    }
    
    /**
     * Preserve tab parameter in URL
     *
     * @param string $url URL to modify
     * @param array $additional_params Additional parameters to add
     * @return string Modified URL
     */
    public function preserve_tab_in_url($url, $additional_params = []) {
        // Get current parameters
        $params = $this->get_current_params();
        
        // Merge with additional parameters
        if (!empty($additional_params)) {
            $params = array_merge($params, $additional_params);
        }
        
        // Add parameters to URL
        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }
        
        return $url;
    }
    
    /**
     * Get current preserved parameters from request
     *
     * @return array Current parameters
     */
    private function get_current_params() {
        $params = [];
        
        foreach ($this->preserved_params as $param) {
            if (isset($_GET[$param]) && !empty($_GET[$param])) {
                $params[$param] = sanitize_text_field($_GET[$param]);
            }
        }
        
        // Always include page parameter for our unified interface
        if (isset($_GET['page']) && $_GET['page'] === 'b2bsk-custom-fields') {
            $params['page'] = 'b2bsk-custom-fields';
        }
        
        return $params;
    }
    
    /**
     * Preserve tab in pagination links
     *
     * @param string $link Pagination link HTML
     * @return string Modified link HTML
     */
    public function preserve_tab_in_pagination($link) {
        if (!$this->is_unified_fields_page()) {
            return $link;
        }
        
        $params = $this->get_current_params();
        
        // Parse the link and add parameters
        if (!empty($params)) {
            // For paginate_links output, we need to modify each URL
            $dom = new \DOMDocument();
            @$dom->loadHTML($link, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            
            $links = $dom->getElementsByTagName('a');
            foreach ($links as $anchor) {
                $href = $anchor->getAttribute('href');
                if ($href) {
                    $href = add_query_arg($params, $href);
                    $anchor->setAttribute('href', $href);
                }
            }
            
            $link = $dom->saveHTML();
        }
        
        return $link;
    }
    
    /**
     * Preserve tab in redirects
     *
     * @param string $location Redirect location
     * @param int $status HTTP status code
     * @return string Modified location
     */
    public function preserve_tab_in_redirect($location, $status) {
        // Only modify if we're on our page and redirecting within admin
        if (!$this->is_unified_fields_page() || !is_admin()) {
            return $location;
        }
        
        // Check if this is a redirect to our page
        if (strpos($location, 'page=b2bsk-custom-fields') !== false || 
            strpos($location, 'post_type=b2bsk_custom_field') !== false) {
            
            $params = $this->get_current_params();
            
            // If redirecting to CPT list, redirect to unified interface instead
            if (strpos($location, 'post_type=b2bsk_custom_field') !== false && 
                strpos($location, 'action=edit') === false) {
                
                $location = admin_url('admin.php');
                $params['page'] = 'b2bsk-custom-fields';
            }
            
            $location = add_query_arg($params, $location);
        }
        
        return $location;
    }
    
    /**
     * Preserve tab in admin URLs
     *
     * @param string $url Admin URL
     * @param string $path Path relative to admin URL
     * @return string Modified URL
     */
    public function preserve_tab_in_admin_url($url, $path) {
        // Don't modify post-new.php URLs - they should be clean
        if (strpos($url, 'post-new.php') !== false) {
            return $url;
        }
        
        // Only modify URLs related to our functionality
        if (strpos($path, 'b2bsk') === false && strpos($url, 'b2bsk') === false) {
            return $url;
        }
        
        if ($this->is_unified_fields_page()) {
            $current_params = $this->get_current_params();
            
            if (!empty($current_params)) {
                // Parse the target URL to check what parameters it already has
                $parsed_url = wp_parse_url($url);
                $existing_params = [];
                
                if (isset($parsed_url['query'])) {
                    parse_str($parsed_url['query'], $existing_params);
                }
                
                // Only preserve parameters that are NOT already explicitly set in the target URL
                $params_to_preserve = [];
                foreach ($current_params as $key => $value) {
                    // Special handling for context parameter - never override intentional context settings
                    if ($key === 'context' && isset($existing_params['context'])) {
                        continue; // Skip - preserve the intentional context in the URL
                    }
                    
                    // For other parameters, only add if not already present
                    if (!isset($existing_params[$key])) {
                        $params_to_preserve[$key] = $value;
                    }
                }
                
                // Apply only the non-conflicting parameters
                if (!empty($params_to_preserve)) {
                    $url = add_query_arg($params_to_preserve, $url);
                }
            }
        }
        
        return $url;
    }
    
    /**
     * Add tab parameter to column sorting links
     *
     * @param array $columns Table columns
     * @return array Modified columns
     */
    public function add_tab_to_column_links($columns) {
        if (!$this->is_unified_fields_page()) {
            return $columns;
        }
        
        // This would be implemented when creating the list table
        // to ensure sorting links preserve the tab parameter
        
        return $columns;
    }
    
    /**
     * Handle bulk action form submissions
     */
    public function handle_bulk_action_redirect() {
        if (!$this->is_unified_fields_page()) {
            return;
        }
        
        // Check if this is a bulk action submission
        if (isset($_REQUEST['action']) && $_REQUEST['action'] !== '-1') {
            // Bulk action is being processed
            // The redirect will be handled by preserve_tab_in_redirect filter
        }
    }
    
    /**
     * Add hidden tab field to filter forms
     */
    public function add_hidden_tab_field() {
        if (!$this->is_unified_fields_page()) {
            return;
        }
        
        $tab = sanitize_key($_GET['tab'] ?? 'all');
        ?>
        <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>">
        <?php
        
        // Add page parameter if not already present
        if (!isset($_GET['page'])) {
            ?>
            <input type="hidden" name="page" value="b2bsk-custom-fields">
            <?php
        }
    }
    
    /**
     * Add tab parameter to search forms via JavaScript
     */
    public function add_tab_to_search_form() {
        if (!$this->is_unified_fields_page()) {
            return;
        }
        
        $params = $this->get_current_params();
        ?>
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Add hidden fields to search form
            var searchForm = $('#posts-filter, #custom-fields-filter');
            if (searchForm.length) {
                <?php foreach ($params as $key => $value): ?>
                if (!searchForm.find('input[name="<?php echo esc_js($key); ?>"]').length) {
                    searchForm.append('<input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">');
                }
                <?php endforeach; ?>
            }
            
            // Update all form action URLs
            $('form').each(function() {
                var action = $(this).attr('action');
                if (action && action.indexOf('admin.php') !== -1) {
                    <?php foreach ($params as $key => $value): ?>
                    if (action.indexOf('<?php echo esc_js($key); ?>=') === -1) {
                        action = action + (action.indexOf('?') !== -1 ? '&' : '?') + 
                                '<?php echo esc_js($key); ?>=' + '<?php echo esc_js($value); ?>';
                    }
                    <?php endforeach; ?>
                    $(this).attr('action', action);
                }
            });
        });
        </script>
        <?php
    }
    
    /**
     * Check if we're on the unified fields page
     *
     * @return bool True if on unified fields page
     */
    private function is_unified_fields_page() {
        if (!is_admin()) {
            return false;
        }
        
        $page = $_GET['page'] ?? '';
        $post_type = $_GET['post_type'] ?? '';
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        
        return (
            $page === 'b2bsk-custom-fields' ||
            $post_type === 'b2bsk_custom_field' ||
            ($screen && $screen->id === 'b2b-sales-kit_page_b2bsk-custom-fields')
        );
    }
    
    /**
     * Get URL for a specific tab
     *
     * @param string $tab Tab identifier
     * @param array $additional_params Additional parameters
     * @return string Tab URL
     */
    public function get_tab_url($tab, $additional_params = []) {
        $base_url = admin_url('admin.php');
        
        $params = [
            'page' => 'b2bsk-custom-fields',
            'tab' => $tab
        ];
        
        // Preserve certain parameters when switching tabs
        $preserve_on_tab_switch = ['s', 'context', 'status'];
        foreach ($preserve_on_tab_switch as $param) {
            if (isset($_GET[$param]) && !isset($additional_params[$param])) {
                $params[$param] = sanitize_text_field($_GET[$param]);
            }
        }
        
        // Merge with additional parameters
        if (!empty($additional_params)) {
            $params = array_merge($params, $additional_params);
        }
        
        return add_query_arg($params, $base_url);
    }
    
    /**
     * Get clean URL without specific parameters
     *
     * @param array $remove_params Parameters to remove
     * @return string Clean URL
     */
    public function get_clean_url($remove_params = []) {
        $base_url = admin_url('admin.php');
        $params = $this->get_current_params();
        
        // Remove specified parameters
        foreach ($remove_params as $param) {
            unset($params[$param]);
        }
        
        // Always keep page and tab
        $params['page'] = 'b2bsk-custom-fields';
        if (!isset($params['tab'])) {
            $params['tab'] = $this->current_tab;
        }
        
        return add_query_arg($params, $base_url);
    }
    
    /**
     * Generate URL with modified parameters
     *
     * @param array $modify_params Parameters to add/modify
     * @param array $remove_params Parameters to remove
     * @return string Modified URL
     */
    public function modify_current_url($modify_params = [], $remove_params = []) {
        $params = $this->get_current_params();
        
        // Remove specified parameters
        foreach ($remove_params as $param) {
            unset($params[$param]);
        }
        
        // Add/modify parameters
        foreach ($modify_params as $key => $value) {
            if ($value === null || $value === '') {
                unset($params[$key]);
            } else {
                $params[$key] = $value;
            }
        }
        
        // Ensure page parameter is always present
        if (!isset($params['page'])) {
            $params['page'] = 'b2bsk-custom-fields';
        }
        
        return add_query_arg($params, admin_url('admin.php'));
    }
    
    /**
     * Get current tab
     *
     * @return string Current tab identifier
     */
    public function get_current_tab() {
        return $this->current_tab;
    }
    
    /**
     * Output JavaScript for URL state management
     */
    public function output_state_management_script() {
        ?>
        <script type="text/javascript">
        var B2BSK_URL_Manager = {
            currentParams: <?php echo json_encode($this->get_current_params()); ?>,
            
            preserveParams: function(url) {
                var params = this.currentParams;
                for (var key in params) {
                    if (params.hasOwnProperty(key) && url.indexOf(key + '=') === -1) {
                        url += (url.indexOf('?') !== -1 ? '&' : '?') + key + '=' + encodeURIComponent(params[key]);
                    }
                }
                return url;
            },
            
            updateURL: function(params) {
                var url = new URL(window.location);
                for (var key in params) {
                    if (params[key] === null || params[key] === '') {
                        url.searchParams.delete(key);
                    } else {
                        url.searchParams.set(key, params[key]);
                    }
                }
                window.history.replaceState({}, '', url);
            }
        };
        </script>
        <?php
    }
}