<?php
/**
 * B2BSK Tweaks Admin Class
 *
 * Handles the admin interface for the Tweaks Module using the same design patterns as the modules page.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweaks_Registry;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * B2BSK Tweaks Admin Class
 *
 * @since 1.0.0
 */
class B2BSK_Tweaks_Admin {

	/**
	 * Render the integrated tweaks page (called from settings tab)
	 *
	 * @since 1.0.0
	 */
	public function render_integrated_page() {
		// Get the tweaks registry
		$registry = B2BSK_Tweaks_Registry::get_instance();
		$all_tweaks = $registry->get_all_tweaks();
		$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );

		// Handle form submission
		if ( isset( $_POST['b2bsk_save_tweaks'] ) && wp_verify_nonce( $_POST['tweaks_nonce'], 'b2bsk_tweaks' ) ) {
			$this->handle_tweaks_settings_save( $all_tweaks );
			// Refresh enabled tweaks after save
			$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );
		}

		// Category icons for visual distinction
		$category_icons = array(
			'conversion' => 'dashicons-groups',
			'ordering'   => 'dashicons-cart',
			'admin'      => 'dashicons-admin-tools',
			'utility'    => 'dashicons-admin-generic',
		);

		?>
		<div class="b2bsk-modules-section tweaks-section">
			<p class="description">
				<?php esc_html_e( 'Enable small workflow enhancements and productivity features to optimize your B2B operations. Each tweak can be configured individually.', 'b2b-sales-kit' ); ?>
			</p>

			<div class="b2bsk-module-stats">
				<div class="b2bsk-stats-card">
					<span class="b2bsk-stats-number"><?php echo count( array_filter( $enabled_tweaks, function( $status ) { return $status === 'yes'; } ) ); ?></span>
					<span class="b2bsk-stats-label"><?php esc_html_e( 'Active Tweaks', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="b2bsk-stats-card">
					<span class="b2bsk-stats-number"><?php echo count( $all_tweaks ); ?></span>
					<span class="b2bsk-stats-label"><?php esc_html_e( 'Total Available', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="b2bsk-stats-card">
					<span class="b2bsk-stats-number"><?php echo count( $registry->get_available_tweaks() ); ?></span>
					<span class="b2bsk-stats-label"><?php esc_html_e( 'Available', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>

			<form method="post" class="modules-form">
				<?php wp_nonce_field( 'b2bsk_tweaks', 'tweaks_nonce' ); ?>
				
				<div class="b2bsk-modules-grid">
					<?php foreach ( $all_tweaks as $tweak_id => $tweak ) : ?>
						<?php 
						$is_enabled = isset( $enabled_tweaks[ $tweak_id ] ) && $enabled_tweaks[ $tweak_id ] === 'yes';
						$is_available = $tweak->is_available();
						$category = $tweak->get_category();
						$category_icon = isset( $category_icons[ $category ] ) ? $category_icons[ $category ] : 'dashicons-admin-generic';
						?>
						<div class="b2bsk-module-card <?php echo $is_enabled ? 'active' : 'inactive'; ?> <?php echo ! $is_available ? 'missing' : ''; ?>">
							<div class="b2bsk-module-header">
								<div class="module-toggle">
									<?php if ( ! $is_available ) : ?>
										<span class="b2bsk-toggle missing" title="<?php esc_attr_e( 'Dependencies not met', 'b2b-sales-kit' ); ?>">
											<span class="b2bsk-toggle-slider"></span>
										</span>
									<?php else : ?>
										<label class="b2bsk-toggle">
											<input type="checkbox" 
												   name="b2bsk_tweaks[<?php echo esc_attr( $tweak_id ); ?>]" 
												   value="yes" 
												   <?php checked( $is_enabled ); ?>
												   class="tweak-checkbox"
												   data-tweak="<?php echo esc_attr( $tweak_id ); ?>" />
											<span class="b2bsk-toggle-slider"></span>
										</label>
									<?php endif; ?>
								</div>
								
								<div class="module-info">
									<h3 class="module-name">
										<span class="dashicons <?php echo esc_attr( $category_icon ); ?> tweak-category-icon" title="<?php echo esc_attr( ucfirst( $category ) ); ?>"></span>
										<?php echo esc_html( $tweak->get_name() ); ?>
										<span class="b2bsk-module-badge tweak-category"><?php echo esc_html( ucfirst( $category ) ); ?></span>
									</h3>
									<p class="module-description"><?php echo esc_html( $tweak->get_description() ); ?></p>
									
									<?php if ( ! $is_available ) : ?>
										<div class="b2bsk-module-error">
											<span class="dashicons dashicons-warning"></span>
											<?php esc_html_e( 'Dependencies not available', 'b2b-sales-kit' ); ?>
										</div>
									<?php endif; ?>

									<?php 
									$settings = $tweak->get_settings();
									if ( ! empty( $settings ) && $is_enabled ) : ?>
										<div class="module-actions">
											<button type="button" class="button button-small tweak-settings-btn" data-tweak="<?php echo esc_attr( $tweak_id ); ?>">
												<span class="dashicons dashicons-admin-generic"></span>
												<?php esc_html_e( 'Settings', 'b2b-sales-kit' ); ?>
											</button>
										</div>
									<?php endif; ?>
								</div>
							</div>
							
							<div class="module-status">
								<?php if ( $is_enabled && $is_available ) : ?>
									<span class="b2bsk-status-indicator active">
										<span class="dashicons dashicons-yes-alt"></span>
										<?php esc_html_e( 'Active', 'b2b-sales-kit' ); ?>
									</span>
								<?php elseif ( ! $is_available ) : ?>
									<span class="b2bsk-status-indicator missing">
										<span class="dashicons dashicons-dismiss"></span>
										<?php esc_html_e( 'Unavailable', 'b2b-sales-kit' ); ?>
									</span>
								<?php else : ?>
									<span class="b2bsk-status-indicator inactive">
										<span class="dashicons dashicons-minus"></span>
										<?php esc_html_e( 'Inactive', 'b2b-sales-kit' ); ?>
									</span>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<p class="submit">
					<input type="submit" name="b2bsk_save_tweaks" class="button button-primary" value="<?php esc_attr_e( 'Save Tweaks Settings', 'b2b-sales-kit' ); ?>" />
				</p>
			</form>
		</div>

		<!-- Settings Modal -->
		<div id="tweak-settings-modal" class="b2bsk-modal" style="display: none;">
			<div class="b2bsk-modal-content">
				<div class="b2bsk-modal-header">
					<h2><?php esc_html_e( 'Tweak Settings', 'b2b-sales-kit' ); ?></h2>
					<button type="button" class="b2bsk-modal-close">&times;</button>
				</div>
				<div class="b2bsk-modal-body">
					<div class="loading"><?php esc_html_e( 'Loading settings...', 'b2b-sales-kit' ); ?></div>
				</div>
			</div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Handle settings button clicks
			$(document).on('click', '.tweak-settings-btn', function(e) {
				e.preventDefault();
				var tweakId = $(this).data('tweak');
				var tweakName = $(this).closest('.b2bsk-module-card').find('.module-name').text().trim();
				
				// Update modal title
				$('#tweak-settings-modal .b2bsk-modal-header h2').text('Settings: ' + tweakName);
				
				// Show modal and load settings
				$('#tweak-settings-modal').show();
				$('#tweak-settings-modal .b2bsk-modal-body').html('<div class="loading">Loading settings...</div>');
				
				// Load settings via AJAX
				$.post(ajaxurl, {
					action: 'b2bsk_get_tweak_settings',
					tweak_id: tweakId,
					nonce: '<?php echo wp_create_nonce( 'b2bsk_tweak_settings' ); ?>'
				}, function(response) {
					if (response.success) {
						$('#tweak-settings-modal .b2bsk-modal-body').html(response.data);
					} else {
						$('#tweak-settings-modal .b2bsk-modal-body').html('<p class="error">Failed to load settings: ' + response.data + '</p>');
					}
				}).fail(function() {
					$('#tweak-settings-modal .b2bsk-modal-body').html('<p class="error">Failed to load settings.</p>');
				});
			});
			
			// Handle modal close
			$(document).on('click', '.b2bsk-modal-close', function(e) {
				e.preventDefault();
				$('#tweak-settings-modal').hide();
			});
			
			// Handle settings form submission
			$(document).on('submit', '#tweak-settings-form', function(e) {
				e.preventDefault();
				var $form = $(this);
				var tweakId = $form.data('tweak');
				var formData = $form.serializeArray();
				var submitData = {
					action: 'b2bsk_save_tweak_settings',
					tweak_id: tweakId,
					nonce: '<?php echo wp_create_nonce( 'b2bsk_tweak_settings' ); ?>'
				};
				
				// Add form data to submit data
				$.each(formData, function(i, field) {
					submitData[field.name] = field.value;
				});
				
				// Show loading state
				$form.find('button[type="submit"]').prop('disabled', true).text('Saving...');
				
				// Save via AJAX
				$.post(ajaxurl, submitData, function(response) {
					if (response.success) {
						// Remove any existing notices
						$('#tweak-settings-modal .notice').remove();
						
						// Show success message at the top
						var $successNotice = $('<div class="notice notice-success is-dismissible"><p><strong>' + response.data.message + '</strong></p></div>');
						$('#tweak-settings-modal .b2bsk-modal-body').prepend($successNotice);
						
						// Scroll to top to show the message
						$('#tweak-settings-modal .b2bsk-modal-body').scrollTop(0);
						
						// Update button to show success state
						$form.find('button[type="submit"]').removeClass('button-primary').addClass('button-secondary')
							.text('✓ Saved!').prop('disabled', false);
						
						// Reset button after 3 seconds and allow modal to stay open
						setTimeout(function() {
							$form.find('button[type="submit"]').removeClass('button-secondary').addClass('button-primary')
								.text('Save Settings');
						}, 3000);
						
						// Auto-close modal after longer delay (optional - user can close manually)
						setTimeout(function() {
							if ($('#tweak-settings-modal').is(':visible')) {
								$('#tweak-settings-modal').hide();
							}
						}, 5000);
						
					} else {
						// Remove any existing notices
						$('#tweak-settings-modal .notice').remove();
						
						// Show error message
						var $errorNotice = $('<div class="notice notice-error is-dismissible"><p><strong>Error:</strong> ' + response.data + '</p></div>');
						$('#tweak-settings-modal .b2bsk-modal-body').prepend($errorNotice);
						
						// Scroll to top to show the error
						$('#tweak-settings-modal .b2bsk-modal-body').scrollTop(0);
					}
				}).fail(function() {
					// Remove any existing notices
					$('#tweak-settings-modal .notice').remove();
					
					// Show error message
					var $errorNotice = $('<div class="notice notice-error is-dismissible"><p><strong>Failed to save settings.</strong> Please try again.</p></div>');
					$('#tweak-settings-modal .b2bsk-modal-body').prepend($errorNotice);
					
					// Scroll to top to show the error
					$('#tweak-settings-modal .b2bsk-modal-body').scrollTop(0);
				}).always(function() {
					// Only reset if it's not in success state
					if (!$form.find('button[type="submit"]').hasClass('button-secondary')) {
						$form.find('button[type="submit"]').prop('disabled', false).text('Save Settings');
					}
				});
			});
			
			// Close modal when clicking outside
			$(document).on('click', '#tweak-settings-modal', function(e) {
				if (e.target === this) {
					$(this).hide();
				}
			});
		});
		</script>


		<script>
		jQuery(document).ready(function($) {
			// Settings modal handling
			$('.tweak-settings-btn').on('click', function() {
				var tweakId = $(this).data('tweak');
				$('#tweak-settings-modal').show();
				
				// Load settings via AJAX
				$.post(ajaxurl, {
					action: 'b2bsk_get_tweak_settings',
					tweak_id: tweakId,
					nonce: '<?php echo wp_create_nonce( 'b2bsk_tweak_settings' ); ?>'
				}, function(response) {
					if (response.success) {
						$('#tweak-settings-modal .b2bsk-modal-body').html(response.data);
					} else {
						$('#tweak-settings-modal .b2bsk-modal-body').html('<p>Error loading settings.</p>');
					}
				});
			});

			// Close modal
			$('.b2bsk-modal-close, .b2bsk-modal').on('click', function(e) {
				if (e.target === this) {
					$('#tweak-settings-modal').hide();
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * Handle tweaks settings save
	 *
	 * @param array $tweaks All registered tweaks
	 * @return void
	 */
	private function handle_tweaks_settings_save( $tweaks ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$new_settings = array();
		
		// Get submitted tweaks
		$submitted_tweaks = isset( $_POST['b2bsk_tweaks'] ) ? $_POST['b2bsk_tweaks'] : array();
		
		foreach ( $tweaks as $tweak_id => $tweak ) {
			if ( isset( $submitted_tweaks[ $tweak_id ] ) && $submitted_tweaks[ $tweak_id ] === 'yes' ) {
				$new_settings[ $tweak_id ] = 'yes';
			} else {
				$new_settings[ $tweak_id ] = 'no';
			}
		}

		update_option( 'b2b_sales_kit_tweaks_enabled', $new_settings );

		// Show success message
		add_action( 'admin_notices', function() {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Tweaks settings saved successfully.', 'b2b-sales-kit' ) . '</p></div>';
		} );
	}
}

// AJAX handler for getting tweak settings
add_action( 'wp_ajax_b2bsk_get_tweak_settings', function() {
	if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_tweak_settings' ) ) {
		wp_die( 'Security check failed' );
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( 'Insufficient permissions' );
	}

	$tweak_id = sanitize_text_field( $_POST['tweak_id'] );
	$registry = B2BSK_Tweaks_Registry::get_instance();
	$tweak = $registry->get_tweak( $tweak_id );

	if ( ! $tweak ) {
		wp_send_json_error( 'Tweak not found' );
	}

	$settings = $tweak->get_settings();
	$current_settings = get_option( 'b2b_sales_kit_tweaks_settings', array() );
	$tweak_settings = isset( $current_settings[ $tweak_id ] ) ? $current_settings[ $tweak_id ] : array();

	if ( empty( $settings ) ) {
		wp_send_json_success( '<p>' . esc_html__( 'This tweak has no configurable settings.', 'b2b-sales-kit' ) . '</p>' );
	}

	$html = '<form id="tweak-settings-form" data-tweak="' . esc_attr( $tweak_id ) . '">';
	$html .= '<table class="form-table" role="presentation">';
	
	foreach ( $settings as $key => $config ) {
		$value = isset( $tweak_settings[ $key ] ) ? $tweak_settings[ $key ] : ( $config['default'] ?? '' );
		
		$html .= '<tr>';
		$html .= '<th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $config['label'] ) . '</label></th>';
		$html .= '<td>';
		
		if ( $config['type'] === 'checkbox' ) {
			$html .= '<fieldset>';
			$html .= '<legend class="screen-reader-text"><span>' . esc_html( $config['label'] ) . '</span></legend>';
			$html .= '<label for="' . esc_attr( $key ) . '">';
			$html .= '<input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="yes" ' . checked( $value, 'yes', false ) . ' />';
			$html .= ' ' . ( ! empty( $config['description'] ) ? esc_html( $config['description'] ) : esc_html( $config['label'] ) );
			$html .= '</label>';
			$html .= '</fieldset>';
		} elseif ( $config['type'] === 'select' ) {
			$html .= '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="regular-text">';
			foreach ( $config['options'] as $option_value => $option_label ) {
				$html .= '<option value="' . esc_attr( $option_value ) . '" ' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
			}
			$html .= '</select>';
			if ( ! empty( $config['description'] ) ) {
				$html .= '<p class="description">' . esc_html( $config['description'] ) . '</p>';
			}
		} elseif ( $config['type'] === 'textarea' ) {
			$html .= '<textarea id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" class="large-text" rows="4">' . esc_textarea( $value ) . '</textarea>';
			if ( ! empty( $config['description'] ) ) {
				$html .= '<p class="description">' . esc_html( $config['description'] ) . '</p>';
			}
		} elseif ( $config['type'] === 'number' ) {
			$html .= '<input type="number" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="small-text" />';
			if ( ! empty( $config['description'] ) ) {
				$html .= '<p class="description">' . esc_html( $config['description'] ) . '</p>';
			}
		} elseif ( $config['type'] === 'multiselect' ) {
			// Ensure value is an array
			$selected_values = is_array( $value ) ? $value : array();
			$html .= '<fieldset class="b2bsk-multiselect-fieldset">';
			$html .= '<legend class="screen-reader-text">' . esc_html( $config['label'] ) . '</legend>';
			
			foreach ( $config['options'] as $option_value => $option_label ) {
				$checkbox_id = $key . '_' . $option_value;
				$checked = in_array( $option_value, $selected_values, true ) ? 'checked="checked"' : '';
				
				$html .= '<div class="b2bsk-checkbox-item">';
				$html .= '<label for="' . esc_attr( $checkbox_id ) . '">';
				$html .= '<input type="checkbox" id="' . esc_attr( $checkbox_id ) . '" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $option_value ) . '" ' . $checked . ' />';
				$html .= '<span>' . esc_html( $option_label ) . '</span>';
				$html .= '</label>';
				$html .= '</div>';
			}
			
			$html .= '</fieldset>';
			if ( ! empty( $config['description'] ) ) {
				$html .= '<p class="description">' . esc_html( $config['description'] ) . '</p>';
			}
		} else {
			// Default to text input with regular-text class
			$html .= '<input type="' . esc_attr( $config['type'] ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" class="regular-text" />';
			if ( ! empty( $config['description'] ) ) {
				$html .= '<p class="description">' . esc_html( $config['description'] ) . '</p>';
			}
		}
		
		$html .= '</td>';
		$html .= '</tr>';
	}
	
	$html .= '</table>';
	$html .= '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save Settings', 'b2b-sales-kit' ) . '</button></p>';
	$html .= '</form>';

	wp_send_json_success( $html );
} );

// AJAX handler for saving tweak settings
add_action( 'wp_ajax_b2bsk_save_tweak_settings', function() {
	if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_tweak_settings' ) ) {
		wp_die( 'Security check failed' );
	}

	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json_error( 'Insufficient permissions' );
	}

	$tweak_id = sanitize_text_field( $_POST['tweak_id'] );
	$registry = B2BSK_Tweaks_Registry::get_instance();
	$tweak = $registry->get_tweak( $tweak_id );

	if ( ! $tweak ) {
		wp_send_json_error( 'Tweak not found' );
	}

	$settings_config = $tweak->get_settings();
	$new_settings = array();

	// Process each setting field
	foreach ( $settings_config as $key => $config ) {
		$submitted_value = isset( $_POST[ $key ] ) ? $_POST[ $key ] : '';

		// Validate the setting
		$validated_value = $tweak->validate_setting( $key, $submitted_value );

		if ( is_wp_error( $validated_value ) ) {
			wp_send_json_error( 'Validation failed for ' . $key . ': ' . $validated_value->get_error_message() );
		}

		$new_settings[ $key ] = $validated_value;
	}

	// Get current settings and update for this tweak
	$all_settings = get_option( 'b2b_sales_kit_tweaks_settings', array() );
	$all_settings[ $tweak_id ] = $new_settings;
	
	// Save settings
	update_option( 'b2b_sales_kit_tweaks_settings', $all_settings );

	wp_send_json_success( array(
		'message' => __( 'Settings saved successfully.', 'b2b-sales-kit' ),
		'tweak_name' => $tweak->get_name()
	) );
} );
