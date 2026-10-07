<?php
/**
 * B2B Sales Kit Table Rate Calculator
 *
 * Handles the calculation and modification of shipping rates based on
 * B2B group settings and configurations.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations\Bridges\TableRateShipping;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Table Rate Calculator Class
 */
class B2BSK_Table_Rate_Calculator {

	/**
	 * Plugin type
	 *
	 * @var string
	 */
	private $plugin_type;

	/**
	 * Constructor
	 *
	 * @param string $plugin_type Type of table rate plugin
	 */
	public function __construct( $plugin_type ) {
		$this->plugin_type = $plugin_type;
	}

	/**
	 * Modify shipping rates for a B2B group
	 *
	 * @param array $rates Original shipping rates
	 * @param int   $group_id B2B group ID
	 * @param array $package Shipping package
	 * @return array Modified rates
	 */
	public function modify_rates_for_group( $rates, $group_id, $package ) {
		if ( ! $group_id || empty( $rates ) ) {
			return $rates;
		}

		// Get group shipping settings
		$group_settings = $this->get_group_shipping_settings( $group_id );
		
		if ( empty( $group_settings ) ) {
			return $rates;
		}

		$modified_rates = array();
		$package_total = $this->calculate_package_total( $package );

		foreach ( $rates as $rate_id => $rate ) {
			$method_id = $rate->get_method_id();
			$instance_id = $rate->get_instance_id();
			
			// Check if this method has group-specific settings
			$method_settings = $this->get_method_settings_for_group( $method_id, $instance_id, $group_id );
			
			if ( ! empty( $method_settings ) ) {
				// Apply modifications
				$modified_rate = clone $rate;
				
				// Apply rate modifier
				if ( isset( $method_settings['modifier'] ) ) {
					$this->apply_rate_modifier( $modified_rate, $method_settings['modifier'] );
				}
				
				// Check free shipping threshold
				if ( isset( $method_settings['free_shipping_threshold'] ) && 
				     $package_total >= $method_settings['free_shipping_threshold'] ) {
					$modified_rate->set_cost( 0 );
					$modified_rate->set_taxes( array() );
					$modified_rate->set_label( $modified_rate->get_label() . ' ' . __( '(Free for B2B)', 'b2b-sales-kit' ) );
				}
				
				// Apply minimum and maximum limits
				if ( isset( $method_settings['min_cost'] ) && $modified_rate->get_cost() < $method_settings['min_cost'] ) {
					$modified_rate->set_cost( $method_settings['min_cost'] );
				}
				
				if ( isset( $method_settings['max_cost'] ) && $modified_rate->get_cost() > $method_settings['max_cost'] ) {
					$modified_rate->set_cost( $method_settings['max_cost'] );
				}
				
				$modified_rates[ $rate_id ] = $modified_rate;
			} else {
				// Keep original rate if no group settings
				$modified_rates[ $rate_id ] = $rate;
			}
		}

		return $modified_rates;
	}

	/**
	 * Modify Flexible Shipping specific rates
	 *
	 * @param array  $rates Calculated rates
	 * @param int    $group_id B2B group ID
	 * @param object $method Shipping method instance
	 * @param array  $package Shipping package
	 * @return array Modified rates
	 */
	public function modify_flexible_shipping_rates( $rates, $group_id, $method, $package ) {
		if ( ! $group_id || empty( $rates ) ) {
			return $rates;
		}

		// Get method instance ID
		$instance_id = $method->get_instance_id();
		$method_settings = $this->get_method_settings_for_group( 'flexible_shipping', $instance_id, $group_id );
		
		if ( empty( $method_settings ) ) {
			return $rates;
		}

		$package_total = $this->calculate_package_total( $package );
		$modified_rates = array();

		foreach ( $rates as $rate_key => $rate_data ) {
			$modified_data = $rate_data;
			
			// Apply modifier to cost
			if ( isset( $method_settings['modifier'] ) && isset( $rate_data['cost'] ) ) {
				$modified_data['cost'] = $this->calculate_modified_cost( 
					$rate_data['cost'], 
					$method_settings['modifier'] 
				);
			}
			
			// Check free shipping threshold
			if ( isset( $method_settings['free_shipping_threshold'] ) && 
			     $package_total >= $method_settings['free_shipping_threshold'] ) {
				$modified_data['cost'] = 0;
			}
			
			$modified_rates[ $rate_key ] = $modified_data;
		}

		return $modified_rates;
	}

	/**
	 * Apply rate modifier to a shipping rate
	 *
	 * @param object $rate WC_Shipping_Rate object
	 * @param array  $modifier Modifier settings
	 */
	private function apply_rate_modifier( &$rate, $modifier ) {
		$original_cost = $rate->get_cost();
		
		if ( ! $original_cost || $original_cost <= 0 ) {
			return;
		}

		$modified_cost = $this->calculate_modified_cost( $original_cost, $modifier );
		$rate->set_cost( $modified_cost );

		// Recalculate taxes if needed
		if ( $rate->get_taxes() ) {
			$taxes = WC_Tax::calc_shipping_tax( $modified_cost, WC_Tax::get_shipping_tax_rates() );
			$rate->set_taxes( $taxes );
		}
	}

	/**
	 * Calculate modified cost based on modifier settings
	 *
	 * @param float $original_cost Original cost
	 * @param array $modifier Modifier settings
	 * @return float Modified cost
	 */
	private function calculate_modified_cost( $original_cost, $modifier ) {
		if ( ! isset( $modifier['type'] ) || ! isset( $modifier['value'] ) ) {
			return $original_cost;
		}

		switch ( $modifier['type'] ) {
			case 'percentage':
				// Value is a percentage (-100 to 100)
				$multiplier = 1 + ( $modifier['value'] / 100 );
				$modified_cost = $original_cost * $multiplier;
				break;
				
			case 'fixed':
				// Value is a fixed amount to add/subtract
				$modified_cost = $original_cost + $modifier['value'];
				break;
				
			case 'multiply':
				// Value is a multiplication factor
				$modified_cost = $original_cost * $modifier['value'];
				break;
				
			default:
				$modified_cost = $original_cost;
		}

		// Ensure cost doesn't go below 0
		return max( 0, $modified_cost );
	}

	/**
	 * Calculate package total for free shipping threshold
	 *
	 * @param array $package Shipping package
	 * @return float Package total
	 */
	private function calculate_package_total( $package ) {
		$total = 0;
		
		if ( ! empty( $package['contents'] ) ) {
			foreach ( $package['contents'] as $item ) {
				$total += $item['line_total'];
				
				// Include tax if prices include tax
				if ( wc_prices_include_tax() && isset( $item['line_tax'] ) ) {
					$total += $item['line_tax'];
				}
			}
		}

		return $total;
	}

	/**
	 * Get group shipping settings
	 *
	 * @param int $group_id Group ID
	 * @return array Group settings
	 */
	private function get_group_shipping_settings( $group_id ) {
		$cache_key = 'b2b_sales_kit_group_shipping_settings_' . $group_id;
		$settings = get_transient( $cache_key );

		if ( false === $settings ) {
			$settings = get_post_meta( $group_id, '_b2bsk_shipping_settings', true );
			
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}

			set_transient( $cache_key, $settings, HOUR_IN_SECONDS );
		}

		return $settings;
	}

	/**
	 * Get method-specific settings for a group
	 *
	 * @param string $method_id Shipping method ID
	 * @param int    $instance_id Method instance ID
	 * @param int    $group_id Group ID
	 * @return array Method settings for group
	 */
	private function get_method_settings_for_group( $method_id, $instance_id, $group_id ) {
		// First check method instance settings
		$option_key = 'woocommerce_' . $method_id . '_' . $instance_id . '_settings';
		$method_settings = get_option( $option_key, array() );
		
		// Look for B2B group settings
		if ( isset( $method_settings['b2b_group_settings'] ) && 
		     isset( $method_settings['b2b_group_settings'][ $group_id ] ) ) {
			return $method_settings['b2b_group_settings'][ $group_id ];
		}

		// Fall back to group's general shipping settings
		$group_settings = $this->get_group_shipping_settings( $group_id );
		
		if ( isset( $group_settings['methods'] ) && 
		     isset( $group_settings['methods'][ $method_id . ':' . $instance_id ] ) ) {
			return $group_settings['methods'][ $method_id . ':' . $instance_id ];
		}

		// Check for method-wide settings (not instance-specific)
		if ( isset( $group_settings['methods'] ) && 
		     isset( $group_settings['methods'][ $method_id ] ) ) {
			return $group_settings['methods'][ $method_id ];
		}

		return array();
	}

	/**
	 * Check if a shipping method is available for a group
	 *
	 * @param string $method_id Method ID
	 * @param int    $instance_id Instance ID
	 * @param int    $group_id Group ID
	 * @return bool
	 */
	public function is_method_available_for_group( $method_id, $instance_id, $group_id ) {
		$method_settings = $this->get_method_settings_for_group( $method_id, $instance_id, $group_id );
		
		// If explicitly disabled
		if ( isset( $method_settings['enabled'] ) && ! $method_settings['enabled'] ) {
			return false;
		}

		// Check group's allowed methods
		$group_settings = $this->get_group_shipping_settings( $group_id );
		
		if ( isset( $group_settings['allowed_methods'] ) && is_array( $group_settings['allowed_methods'] ) ) {
			$method_key = $method_id . ':' . $instance_id;
			return in_array( $method_key, $group_settings['allowed_methods'], true );
		}

		// Default to available
		return true;
	}

	/**
	 * Get shipping savings for display
	 *
	 * @param float $original_cost Original shipping cost
	 * @param float $modified_cost Modified shipping cost
	 * @param int   $group_id Group ID
	 * @return array Savings data
	 */
	public function calculate_shipping_savings( $original_cost, $modified_cost, $group_id ) {
		$savings = array(
			'amount' => $original_cost - $modified_cost,
			'percentage' => 0,
			'display' => '',
		);

		if ( $original_cost > 0 && $savings['amount'] > 0 ) {
			$savings['percentage'] = round( ( $savings['amount'] / $original_cost ) * 100 );
			$savings['display'] = sprintf(
				__( 'You save %s (%d%%)', 'b2b-sales-kit' ),
				wc_price( $savings['amount'] ),
				$savings['percentage']
			);
		}

		return apply_filters( 'b2bsk_shipping_savings_display', $savings, $original_cost, $modified_cost, $group_id );
	}
}