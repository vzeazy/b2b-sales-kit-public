<?php
/**
 * Field Grouping Migration
 * 
 * Handles automatic migration of existing fields to default groups
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Grouping Migration Class
 * 
 * Analyzes existing fields and creates logical default groups
 */
class B2BSK_Field_Grouping_Migration {

    /**
     * Group manager instance
     * @var B2BSK_Field_Group_Manager
     */
    private $group_manager;

    /**
     * Field manager instance
     * @var B2BSK_Field_Manager
     */
    private $field_manager;

    /**
     * Migration log
     * @var array
     */
    private $migration_log = [];

    /**
     * Constructor
     */
    public function __construct() {
        $this->group_manager = new B2BSK_Field_Group_Manager();
        $this->field_manager = new B2BSK_Field_Manager();
    }

    /**
     * Run the complete migration
     * 
     * @param bool $dry_run Whether to perform a dry run
     * @return array Migration results
     */
    public function migrate_existing_fields($dry_run = false) {
        $this->migration_log = [
            'dry_run' => $dry_run,
            'started_at' => current_time('mysql'),
            'groups_created' => 0,
            'fields_assigned' => 0,
            'errors' => [],
            'contexts' => [],
        ];

        try {
            // Create default groups for each context
            $default_groups = $this->create_default_groups($dry_run);
            
            // Analyze and assign existing fields to logical groups
            $this->auto_assign_fields_to_groups($default_groups, $dry_run);
            
            // Handle ungrouped fields
            $this->handle_ungrouped_fields($dry_run);
            
            $this->migration_log['completed_at'] = current_time('mysql');
            $this->migration_log['success'] = true;

        } catch (\Exception $e) {
            $this->migration_log['errors'][] = $e->getMessage();
            $this->migration_log['success'] = false;
        }

        return $this->migration_log;
    }

    /**
     * Create default groups for all contexts
     * 
     * @param bool $dry_run Whether to perform a dry run
     * @return array Created group mappings
     */
    private function create_default_groups($dry_run = false) {
        $default_group_definitions = [
            'registration' => [
                'Contact Information' => [
                    'keywords' => ['email', 'phone', 'name', 'contact', 'mobile', 'telephone'],
                    'color' => '#2196F3',
                    'icon' => 'dashicons-phone',
                    'description' => __('Basic contact information fields', 'b2b-sales-kit'),
                ],
                'Company Details' => [
                    'keywords' => ['company', 'business', 'organization', 'corp', 'inc', 'ltd', 'tax', 'vat', 'registration'],
                    'color' => '#FF9800',
                    'icon' => 'dashicons-building',
                    'description' => __('Company and business information', 'b2b-sales-kit'),
                ],
                'Address Information' => [
                    'keywords' => ['address', 'billing', 'shipping', 'street', 'city', 'state', 'country', 'postal', 'zip'],
                    'color' => '#4CAF50',
                    'icon' => 'dashicons-location-alt',
                    'description' => __('Address and location fields', 'b2b-sales-kit'),
                ],
                'Additional Information' => [
                    'keywords' => ['website', 'url', 'notes', 'comments', 'additional', 'other', 'custom'],
                    'color' => '#9C27B0',
                    'icon' => 'dashicons-info',
                    'description' => __('Additional and custom information', 'b2b-sales-kit'),
                ],
            ],
            'checkout' => [
                'Billing Information' => [
                    'keywords' => ['billing', 'invoice', 'payment', 'card', 'account'],
                    'color' => '#2196F3',
                    'icon' => 'dashicons-money-alt',
                    'description' => __('Billing and payment related fields', 'b2b-sales-kit'),
                ],
                'Shipping Information' => [
                    'keywords' => ['shipping', 'delivery', 'ship', 'deliver', 'courier'],
                    'color' => '#4CAF50',
                    'icon' => 'dashicons-products',
                    'description' => __('Shipping and delivery information', 'b2b-sales-kit'),
                ],
                'Order Information' => [
                    'keywords' => ['order', 'purchase', 'po', 'reference', 'notes', 'comments'],
                    'color' => '#FF9800',
                    'icon' => 'dashicons-cart',
                    'description' => __('Order specific information', 'b2b-sales-kit'),
                ],
                'Additional Fields' => [
                    'keywords' => ['additional', 'other', 'custom', 'special'],
                    'color' => '#9C27B0',
                    'icon' => 'dashicons-plus-alt',
                    'description' => __('Additional checkout fields', 'b2b-sales-kit'),
                ],
            ],
            'quote' => [
                'Project Details' => [
                    'keywords' => ['project', 'job', 'work', 'scope', 'requirement', 'specification'],
                    'color' => '#2196F3',
                    'icon' => 'dashicons-portfolio',
                    'description' => __('Project and scope information', 'b2b-sales-kit'),
                ],
                'Contact Information' => [
                    'keywords' => ['contact', 'email', 'phone', 'name', 'person', 'manager'],
                    'color' => '#4CAF50',
                    'icon' => 'dashicons-businessman',
                    'description' => __('Contact person details', 'b2b-sales-kit'),
                ],
                'Delivery Requirements' => [
                    'keywords' => ['delivery', 'deadline', 'timeline', 'urgency', 'when', 'schedule'],
                    'color' => '#FF9800',
                    'icon' => 'dashicons-calendar-alt',
                    'description' => __('Timeline and delivery requirements', 'b2b-sales-kit'),
                ],
                'Technical Specifications' => [
                    'keywords' => ['technical', 'spec', 'requirement', 'feature', 'function', 'capability'],
                    'color' => '#607D8B',
                    'icon' => 'dashicons-admin-tools',
                    'description' => __('Technical requirements and specifications', 'b2b-sales-kit'),
                ],
                'Budget & Preferences' => [
                    'keywords' => ['budget', 'price', 'cost', 'preference', 'option', 'choice'],
                    'color' => '#795548',
                    'icon' => 'dashicons-money',
                    'description' => __('Budget and preference information', 'b2b-sales-kit'),
                ],
            ],
        ];

        $created_groups = [];

        foreach ($default_group_definitions as $context => $groups) {
            $created_groups[$context] = [];
            $this->migration_log['contexts'][$context] = [
                'groups_created' => 0,
                'fields_processed' => 0,
                'fields_assigned' => 0,
            ];

            foreach ($groups as $group_name => $group_config) {
                if (!$dry_run) {
                    // Check if group already exists
                    $existing_groups = $this->group_manager->get_groups_by_context($context);
                    $group_exists = false;
                    
                    foreach ($existing_groups as $existing_group) {
                        if ($existing_group->name === $group_name) {
                            $created_groups[$context][$group_name] = [
                                'id' => $existing_group->term_id,
                                'keywords' => $group_config['keywords'],
                                'existing' => true,
                            ];
                            $group_exists = true;
                            break;
                        }
                    }

                    if (!$group_exists) {
                        $group_id = $this->group_manager->create_group($group_name, $context, [
                            'description' => $group_config['description'],
                            'color' => $group_config['color'],
                            'icon' => $group_config['icon'],
                        ]);

                        if (!is_wp_error($group_id)) {
                            $created_groups[$context][$group_name] = [
                                'id' => $group_id,
                                'keywords' => $group_config['keywords'],
                                'existing' => false,
                            ];
                            $this->migration_log['groups_created']++;
                            $this->migration_log['contexts'][$context]['groups_created']++;
                        } else {
                            $this->migration_log['errors'][] = "Failed to create group '{$group_name}' in {$context}: " . $group_id->get_error_message();
                        }
                    }
                } else {
                    // Dry run - just log what would be created
                    $created_groups[$context][$group_name] = [
                        'id' => 'dry_run_' . sanitize_title($group_name),
                        'keywords' => $group_config['keywords'],
                        'existing' => false,
                    ];
                    $this->migration_log['groups_created']++;
                    $this->migration_log['contexts'][$context]['groups_created']++;
                }
            }
        }

        return $created_groups;
    }

    /**
     * Auto-assign existing fields to appropriate groups
     * 
     * @param array $default_groups Created group mappings
     * @param bool $dry_run Whether to perform a dry run
     */
    private function auto_assign_fields_to_groups($default_groups, $dry_run = false) {
        foreach (['registration', 'checkout', 'quote'] as $context) {
            if (!isset($default_groups[$context])) {
                continue;
            }

            // Get all fields for this context
            $fields = $this->field_manager->get_fields_by_context($context);
            $this->migration_log['contexts'][$context]['fields_processed'] = count($fields);

            foreach ($fields as $field) {
                // Skip fields that are already assigned to groups
                $existing_groups = wp_get_object_terms($field->get_id(), 'b2bsk_field_group');
                if (!empty($existing_groups) && !is_wp_error($existing_groups)) {
                    continue;
                }

                $assigned = $this->assign_field_to_best_group($field, $default_groups[$context], $dry_run);
                if ($assigned) {
                    $this->migration_log['fields_assigned']++;
                    $this->migration_log['contexts'][$context]['fields_assigned']++;
                }
            }
        }
    }

    /**
     * Assign a field to the best matching group
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param array $groups Available groups for context
     * @param bool $dry_run Whether to perform a dry run
     * @return bool Whether field was assigned
     */
    private function assign_field_to_best_group($field, $groups, $dry_run = false) {
        $field_text = strtolower($field->get_title() . ' ' . $field->get_label());
        $field_type = $field->get_type();
        $best_match_score = 0;
        $best_match_group = null;

        foreach ($groups as $group_name => $group_data) {
            $score = 0;
            
            // Check keyword matches
            foreach ($group_data['keywords'] as $keyword) {
                if (strpos($field_text, $keyword) !== false) {
                    // Give higher score for exact matches
                    if (strpos($field_text, ' ' . $keyword . ' ') !== false || 
                        strpos($field_text, $keyword . ' ') === 0 || 
                        strpos($field_text, ' ' . $keyword) === strlen($field_text) - strlen($keyword) - 1) {
                        $score += 3;
                    } else {
                        $score += 1;
                    }
                }
            }

            // Bonus points for field type relevance
            if ($group_name === 'Address Information' && strpos($field_type, 'address') !== false) {
                $score += 5;
            } elseif ($group_name === 'Contact Information' && in_array($field_type, ['email', 'tel', 'text'])) {
                $score += 2;
            } elseif ($group_name === 'Additional Information' && $field_type === 'textarea') {
                $score += 1;
            }

            if ($score > $best_match_score) {
                $best_match_score = $score;
                $best_match_group = $group_data;
            }
        }

        // Only assign if we have a reasonable match (score >= 1)
        if ($best_match_score >= 1 && $best_match_group) {
            if (!$dry_run) {
                $result = $this->group_manager->assign_field_to_group($field->get_id(), $best_match_group['id']);
                return $result === true;
            } else {
                // Dry run - just log the assignment
                return true;
            }
        }

        return false;
    }

    /**
     * Create "Ungrouped" groups for fields that couldn't be categorized
     * 
     * @param bool $dry_run Whether to perform a dry run
     */
    private function handle_ungrouped_fields($dry_run = false) {
        foreach (['registration', 'checkout', 'quote'] as $context) {
            if (!$dry_run) {
                $ungrouped_fields = $this->group_manager->get_ungrouped_fields($context);
            } else {
                // For dry run, estimate ungrouped fields
                $ungrouped_fields = [];
            }

            if (!empty($ungrouped_fields)) {
                // Create "Ungrouped" group if needed
                $groups = $this->group_manager->get_groups_by_context($context);
                $ungrouped_group_exists = false;
                
                foreach ($groups as $group) {
                    if ($group->name === __('Ungrouped Fields', 'b2b-sales-kit')) {
                        $ungrouped_group_exists = true;
                        break;
                    }
                }

                if (!$ungrouped_group_exists && !$dry_run) {
                    $this->group_manager->create_group(
                        __('Ungrouped Fields', 'b2b-sales-kit'),
                        $context,
                        [
                            'description' => __('Fields that could not be automatically categorized', 'b2b-sales-kit'),
                            'color' => '#9E9E9E',
                            'icon' => 'dashicons-category',
                        ]
                    );
                }
            }
        }
    }

    /**
     * Get migration status
     * 
     * @return array Current migration status
     */
    public function get_migration_status() {
        $status = [
            'migration_needed' => false,
            'total_fields' => 0,
            'grouped_fields' => 0,
            'ungrouped_fields' => 0,
            'contexts' => [],
        ];

        foreach (['registration', 'checkout', 'quote'] as $context) {
            $fields = $this->field_manager->get_fields_by_context($context);
            $ungrouped = $this->group_manager->get_ungrouped_fields($context);
            $groups = $this->group_manager->get_groups_by_context($context);

            $context_total = count($fields);
            $context_ungrouped = count($ungrouped);
            $context_grouped = $context_total - $context_ungrouped;

            $status['contexts'][$context] = [
                'total_fields' => $context_total,
                'grouped_fields' => $context_grouped,
                'ungrouped_fields' => $context_ungrouped,
                'groups_count' => count($groups),
            ];

            $status['total_fields'] += $context_total;
            $status['grouped_fields'] += $context_grouped;
            $status['ungrouped_fields'] += $context_ungrouped;
        }

        // Migration is needed if there are ungrouped fields and no groups exist
        $status['migration_needed'] = ($status['ungrouped_fields'] > 0 && 
            array_sum(array_column($status['contexts'], 'groups_count')) === 0);

        return $status;
    }

    /**
     * Reset migration (remove all groups and assignments)
     * 
     * @return bool Success status
     */
    public function reset_migration() {
        try {
            // Remove all field group assignments
            foreach (['registration', 'checkout', 'quote'] as $context) {
                $fields = $this->field_manager->get_fields_by_context($context);
                foreach ($fields as $field) {
                    wp_remove_object_terms($field->get_id(), [], 'b2bsk_field_group');
                }

                // Delete all groups for this context
                $groups = $this->group_manager->get_groups_by_context($context);
                foreach ($groups as $group) {
                    $this->group_manager->delete_group($group->term_id);
                }
            }

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}