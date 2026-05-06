<?php
/**
 * Modules Management Page Template
 *
 * This template displays the module management interface for B2BSK.
 * Variables available: $modules, $active_modules, $module_manager
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Admin/Partials
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap b2bsk-modules-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'B2B Sales Kit Modules', 'b2b-sales-kit' ); ?></h1>
	<hr class="wp-header-end">
	
	<p class="description">
		<?php esc_html_e( 'Control which B2B Sales Kit features are active to customize the plugin for your specific needs. Core modules are always active and cannot be disabled.', 'b2b-sales-kit' ); ?>
	</p>
	
	<div class="module-stats">
		<?php
		$active_count = count( array_filter( $active_modules, function( $status ) { return $status === 'yes'; } ) );
		$core_count = count( array_filter( $modules, function( $module ) { return ! empty( $module['core'] ); } ) );
		$optional_count = count( $modules ) - $core_count;
		?>
		<div class="stats-card">
			<span class="stats-number"><?php echo esc_html( $active_count ); ?></span>
			<span class="stats-label"><?php esc_html_e( 'Active Modules', 'b2b-sales-kit' ); ?></span>
		</div>
		<div class="stats-card">
			<span class="stats-number"><?php echo esc_html( $core_count ); ?></span>
			<span class="stats-label"><?php esc_html_e( 'Core Modules', 'b2b-sales-kit' ); ?></span>
		</div>
		<div class="stats-card">
			<span class="stats-number"><?php echo esc_html( $optional_count ); ?></span>
			<span class="stats-label"><?php esc_html_e( 'Optional Modules', 'b2b-sales-kit' ); ?></span>
		</div>
	</div>
	
	<form method="post" class="modules-form">
		<div class="modules-grid">
			<?php foreach ( $modules as $module_id => $module_data ) : ?>
				<?php
				$is_active = isset( $active_modules[ $module_id ] ) && $active_modules[ $module_id ] === 'yes';
				$is_core = ! empty( $module_data['core'] );
				$is_premium = ! empty( $module_data['premium'] );
				$file_exists = file_exists( $module_data['file'] );
				$dependencies_met = ! empty( $module_data['dependencies_satisfied'] ) ? $module_data['dependencies_satisfied'] : true;
				$is_loaded = ! empty( $module_data['loaded'] );
				$status_info = ! empty( $module_data['status_info'] ) ? $module_data['status_info'] : array();
				$missing_deps = ! empty( $module_data['missing_dependencies'] ) ? $module_data['missing_dependencies'] : array();
				?>
				<div class="module-card <?php echo $is_active ? 'active' : 'inactive'; ?> <?php echo $is_core ? 'core' : ''; ?> <?php echo ! $file_exists ? 'missing' : ''; ?>">
					<div class="module-header">
						<div class="module-toggle">
							<?php if ( $is_core ) : ?>
								<input type="hidden" name="b2bsk_modules[<?php echo esc_attr( $module_id ); ?>]" value="yes" />
								<span class="toggle-switch core" title="<?php esc_attr_e( 'Core module - always active', 'b2b-sales-kit' ); ?>">
									<span class="toggle-slider"></span>
								</span>
							<?php elseif ( ! $file_exists ) : ?>
								<span class="toggle-switch missing" title="<?php esc_attr_e( 'Module file not found', 'b2b-sales-kit' ); ?>">
									<span class="toggle-slider"></span>
								</span>
							<?php else : ?>
								<label class="toggle-switch <?php echo ! $dependencies_met ? 'disabled' : ''; ?>">
									<input type="checkbox" 
										   name="b2bsk_modules[<?php echo esc_attr( $module_id ); ?>]" 
										   value="yes" 
										   <?php checked( $is_active ); ?>
										   <?php disabled( ! $dependencies_met ); ?>
										   class="module-checkbox"
										   data-module="<?php echo esc_attr( $module_id ); ?>" />
									<span class="toggle-slider"></span>
								</label>
							<?php endif; ?>
						</div>
						
						<div class="module-info">
							<h3 class="module-name">
								<?php echo esc_html( $module_data['name'] ); ?>
								<?php if ( $is_core ) : ?>
									<span class="module-badge core"><?php esc_html_e( 'Core', 'b2b-sales-kit' ); ?></span>
								<?php elseif ( $is_premium ) : ?>
									<span class="module-badge premium"><?php esc_html_e( 'Premium', 'b2b-sales-kit' ); ?></span>
								<?php endif; ?>
								<?php if ( ! $file_exists ) : ?>
									<span class="module-badge missing"><?php esc_html_e( 'Missing', 'b2b-sales-kit' ); ?></span>
								<?php endif; ?>
							</h3>
							<p class="module-description"><?php echo esc_html( $module_data['description'] ); ?></p>
							
							<?php if ( $module_id === 'dynamic_rules' && $is_active && $is_loaded ) : ?>
								<?php
								// Get active rules count using the same logic as Command Center
								$rules = get_posts( array(
									'post_type' => 'b2bsk_price_rule',
									'post_status' => 'publish',
									'posts_per_page' => -1,
									'fields' => 'ids'
								) );
								
								$total_rules = count( $rules );
								
								// Count how many groups exist to show additional context
								$groups_count = wp_count_posts( 'b2bsk_group' );
								$total_groups = isset( $groups_count->publish ) ? absint( $groups_count->publish ) : 0;
								?>
								<div class="module-stats-inline">
									<span class="module-stat-item">
										<strong><?php echo esc_html( $total_rules ); ?></strong> 
										<?php echo _n( 'pricing rule', 'pricing rules', $total_rules, 'b2b-sales-kit' ); ?>
									</span>
									<?php if ( $total_groups > 0 ) : ?>
										<span class="module-stat-separator">•</span>
										<span class="module-stat-item">
											<strong><?php echo esc_html( $total_groups ); ?></strong> 
											<?php echo _n( 'customer group', 'customer groups', $total_groups, 'b2b-sales-kit' ); ?>
										</span>
									<?php endif; ?>
									<br>
									<small class="module-stat-note">
										<?php esc_html_e( 'View group-specific rules in the Command Center', 'b2b-sales-kit' ); ?>
									</small>
								</div>
							<?php endif; ?>
							
							<?php if ( ! empty( $module_data['dependencies'] ) ) : ?>
								<div class="module-dependencies">
									<strong><?php esc_html_e( 'Requires:', 'b2b-sales-kit' ); ?></strong>
									<?php foreach ( $module_data['dependencies'] as $dep ) : ?>
										<?php
										$dep_name = isset( $modules[ $dep ] ) ? $modules[ $dep ]['name'] : $dep;
										$dep_active = isset( $active_modules[ $dep ] ) && $active_modules[ $dep ] === 'yes';
										$is_missing = in_array( $dep, $missing_deps, true );
										?>
										<span class="dependency-badge <?php echo $dep_active ? 'active' : 'inactive'; ?>" title="<?php echo $is_missing ? esc_attr__( 'This dependency is not active', 'b2b-sales-kit' ) : ''; ?>">
											<?php echo esc_html( $dep_name ); ?>
											<?php if ( $is_missing ) : ?>
												<span class="dashicons dashicons-warning" style="font-size: 14px; width: 14px; height: 14px; vertical-align: text-top;"></span>
											<?php endif; ?>
										</span>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
							
							<?php if ( ! empty( $module_data['version'] ) ) : ?>
								<div class="module-version">
									<strong><?php esc_html_e( 'Version:', 'b2b-sales-kit' ); ?></strong>
									<span><?php echo esc_html( $module_data['version'] ); ?></span>
								</div>
							<?php endif; ?>
						</div>
					</div>
					
					<div class="module-status">
						<?php if ( ! $file_exists ) : ?>
							<span class="status-indicator missing">
								<span class="dashicons dashicons-warning"></span>
								<?php esc_html_e( 'File Missing', 'b2b-sales-kit' ); ?>
							</span>
						<?php elseif ( ! empty( $status_info['code'] ) && $status_info['code'] === 'load_error' ) : ?>
							<span class="status-indicator error" title="<?php echo esc_attr( implode( ', ', $status_info['errors'] ) ); ?>">
								<span class="dashicons dashicons-dismiss"></span>
								<?php esc_html_e( 'Load Error', 'b2b-sales-kit' ); ?>
							</span>
						<?php elseif ( $is_active && $is_loaded ) : ?>
							<span class="status-indicator active">
								<span class="dashicons dashicons-yes-alt"></span>
								<?php esc_html_e( 'Active & Loaded', 'b2b-sales-kit' ); ?>
							</span>
						<?php elseif ( $is_active && ! $is_loaded ) : ?>
							<span class="status-indicator warning">
								<span class="dashicons dashicons-warning"></span>
								<?php esc_html_e( 'Active (Not Loaded)', 'b2b-sales-kit' ); ?>
							</span>
						<?php elseif ( ! $dependencies_met ) : ?>
							<span class="status-indicator disabled">
								<span class="dashicons dashicons-lock"></span>
								<?php esc_html_e( 'Dependencies Required', 'b2b-sales-kit' ); ?>
							</span>
						<?php else : ?>
							<span class="status-indicator inactive">
								<span class="dashicons dashicons-minus"></span>
								<?php esc_html_e( 'Inactive', 'b2b-sales-kit' ); ?>
							</span>
						<?php endif; ?>
						
						<?php if ( ! empty( $status_info['errors'] ) && count( $status_info['errors'] ) > 0 ) : ?>
							<div class="module-errors">
								<?php foreach ( $status_info['errors'] as $error ) : ?>
									<small class="error-message"><?php echo esc_html( $error ); ?></small>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		
		<?php wp_nonce_field( 'b2bsk_modules', 'modules_nonce' ); ?>
		<div class="form-actions">
			<button type="submit" name="b2bsk_save_modules" class="button button-primary">
				<?php esc_html_e( 'Save Module Settings', 'b2b-sales-kit' ); ?>
			</button>
		</div>
	</form>
</div>

<style>
.b2bsk-modules-page {
	max-width: 1200px;
}

.module-stats {
	display: flex;
	gap: 20px;
	margin: 20px 0;
}

.stats-card {
	background: #fff;
	border: 1px solid #ddd;
	border-radius: 6px;
	padding: 15px 20px;
	text-align: center;
	min-width: 120px;
}

.stats-number {
	display: block;
	font-size: 24px;
	font-weight: bold;
	color: #0073aa;
	line-height: 1;
}

.stats-label {
	font-size: 13px;
	color: #646970;
	margin-top: 5px;
}

.modules-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
	gap: 20px;
	margin: 20px 0;
}

.module-card {
	border: 1px solid #ddd;
	border-radius: 8px;
	padding: 20px;
	background: #fff;
	transition: all 0.3s ease;
	position: relative;
}

.module-card.active {
	border-color: #00a32a;
	box-shadow: 0 2px 8px rgba(0, 163, 42, 0.1);
}

.module-card.core {
	border-color: #0073aa;
	background: #f8f9fa;
}

.module-card.missing {
	border-color: #d63384;
	background: #fdf2f8;
}

.module-header {
	display: flex;
	align-items: flex-start;
	gap: 15px;
	margin-bottom: 15px;
}

.toggle-switch {
	position: relative;
	width: 50px;
	height: 24px;
	background: #ccc;
	border-radius: 12px;
	cursor: pointer;
	transition: background 0.3s;
	display: inline-block;
	flex-shrink: 0;
}

.toggle-switch.core {
	background: #0073aa;
	cursor: default;
}

.toggle-switch.missing {
	background: #d63384;
	cursor: not-allowed;
}

.toggle-switch.disabled {
	background: #ddd;
	cursor: not-allowed;
}

.toggle-switch input {
	display: none;
}

.toggle-switch input:checked + .toggle-slider {
	transform: translateX(26px);
	background: #fff;
}

.toggle-switch input:checked ~ .toggle-switch,
.toggle-switch:has(input:checked) {
	background: #00a32a;
}

.toggle-slider {
	position: absolute;
	top: 2px;
	left: 2px;
	width: 20px;
	height: 20px;
	background: #fff;
	border-radius: 50%;
	transition: transform 0.3s;
}

.module-card.core .toggle-slider,
.module-card.missing .toggle-slider {
	transform: translateX(26px);
}

.module-info {
	flex: 1;
}

.module-name {
	margin: 0 0 8px 0;
	font-size: 16px;
	line-height: 1.3;
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}

.module-description {
	margin: 0 0 10px 0;
	color: #646970;
	font-size: 14px;
	line-height: 1.4;
}

.module-badge {
	font-size: 11px;
	padding: 2px 6px;
	border-radius: 3px;
	font-weight: bold;
	text-transform: uppercase;
}

.module-badge.core {
	background: #0073aa;
	color: white;
}

.module-badge.premium {
	background: #d63384;
	color: white;
}

.module-badge.missing {
	background: #dc3545;
	color: white;
}

.module-dependencies {
	margin-bottom: 8px;
	font-size: 13px;
}

.module-dependencies strong {
	display: inline-block;
	margin-right: 8px;
}

.dependency-badge {
	font-size: 11px;
	background: #f0f0f1;
	padding: 2px 6px;
	border-radius: 3px;
	margin-right: 4px;
	display: inline-block;
	margin-bottom: 2px;
}

.dependency-badge.active {
	background: #d1e7dd;
	color: #0f5132;
}

.dependency-badge.inactive {
	background: #f8d7da;
	color: #721c24;
}

.module-version {
	font-size: 13px;
	color: #646970;
}

.module-stats-inline {
	margin: 8px 0;
	padding: 8px 12px;
	background: #f0f6fc;
	border: 1px solid #c3d4e6;
	border-radius: 4px;
	font-size: 13px;
}

.module-stat-item {
	color: #1e3a5f;
}

.module-stat-item strong {
	color: #0073aa;
	font-weight: 600;
}

.module-stat-separator {
	margin: 0 8px;
	color: #646970;
}

.module-stat-note {
	color: #646970;
	font-style: italic;
	margin-top: 4px;
}

.module-status {
	margin-top: 10px;
	padding-top: 10px;
	border-top: 1px solid #eee;
}

.status-indicator {
	display: flex;
	align-items: center;
	gap: 5px;
	font-weight: 500;
	font-size: 13px;
}

.status-indicator.active {
	color: #00a32a;
}

.status-indicator.inactive {
	color: #646970;
}

.status-indicator.disabled {
	color: #d63384;
}

.status-indicator.missing {
	color: #dc3545;
}

.status-indicator.warning {
	color: #f0b849;
}

.status-indicator.error {
	color: #dc3545;
}

.module-errors {
	margin-top: 5px;
}

.error-message {
	display: block;
	color: #dc3545;
	font-size: 12px;
	line-height: 1.4;
	margin-top: 2px;
}

.form-actions {
	margin-top: 30px;
	padding-top: 20px;
	border-top: 1px solid #ddd;
}

.form-actions .button {
	min-height: 36px;
	padding: 8px 16px;
}

/* Responsive design */
@media (max-width: 768px) {
	.modules-grid {
		grid-template-columns: 1fr;
	}
	
	.module-stats {
		flex-wrap: wrap;
	}
	
	.stats-card {
		flex: 1;
		min-width: 100px;
	}
}
</style>