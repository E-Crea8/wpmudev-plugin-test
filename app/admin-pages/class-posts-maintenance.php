<?php
/**
 * Posts Maintenance admin page.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\App\Admin_Pages;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;

/**
 * Class Posts_Maintenance
 *
 * Handles post scanning and maintenance functionality.
 *
 * @package WPMUDEV\PluginTest\App\Admin_Pages
 */
class Posts_Maintenance extends Base {

	/**
	 * The page slug.
	 *
	 * @var string
	 */
	private $page_slug = 'wpmudev_posts_maintenance';

	/**
	 * Option name for storing scan progress.
	 *
	 * @var string
	 */
	private $progress_option = 'wpmudev_scan_progress';

	/**
	 * Option name for storing scan status.
	 *
	 * @var string
	 */
	private $status_option = 'wpmudev_scan_status';

	/**
	 * Post meta key for last scan timestamp.
	 *
	 * @var string
	 */
	private $meta_key = 'wpmudev_test_last_scan';

	/**
	 * Cron hook name.
	 *
	 * @var string
	 */
	private $cron_hook = 'wpmudev_daily_posts_scan';

	/**
	 * Initialize the page.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_wpmudev_start_scan', array( $this, 'ajax_start_scan' ) );
		add_action( 'wp_ajax_wpmudev_scan_batch', array( $this, 'ajax_scan_batch' ) );
		add_action( 'wp_ajax_wpmudev_scan_status', array( $this, 'ajax_get_scan_status' ) );
		add_action( 'wp_ajax_wpmudev_cancel_scan', array( $this, 'ajax_cancel_scan' ) );
		add_action( $this->cron_hook, array( $this, 'run_scheduled_scan' ) );
		add_action( 'admin_init', array( $this, 'schedule_daily_scan' ) );
	}

	/**
	 * Register the admin page.
	 *
	 * @return void
	 */
	public function register_admin_page() {
		add_menu_page(
			__( 'Posts Maintenance', 'wpmudev-plugin-test' ),
			__( 'Posts Maintenance', 'wpmudev-plugin-test' ),
			'manage_options',
			$this->page_slug,
			array( $this, 'render_page' ),
			'dashicons-admin-tools',
			8
		);
	}

	/**
	 * Enqueue page assets.
	 *
	 * @param string $hook The current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_' . $this->page_slug !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'wpmudev-posts-maintenance',
			WPMUDEV_PLUGINTEST_URL . '/assets/css/posts-maintenance.css',
			array(),
			WPMUDEV_PLUGINTEST_VERSION
		);

		wp_enqueue_script(
			'wpmudev-posts-maintenance',
			WPMUDEV_PLUGINTEST_URL . '/assets/js/posts-maintenance.js',
			array( 'jquery' ),
			WPMUDEV_PLUGINTEST_VERSION,
			true
		);

		wp_localize_script(
			'wpmudev-posts-maintenance',
			'wpmudevPostsMaintenance',
			array(
				'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
				'nonce'            => wp_create_nonce( 'wpmudev_posts_maintenance' ),
				'batchSize'        => apply_filters( 'wpmudev_scan_batch_size', 20 ),
				'strings'          => array(
					'scanning'      => __( 'Scanning...', 'wpmudev-plugin-test' ),
					'completed'     => __( 'Scan completed successfully!', 'wpmudev-plugin-test' ),
					'error'         => __( 'An error occurred during scanning.', 'wpmudev-plugin-test' ),
					'processing'    => __( 'Processing batch %d of %d...', 'wpmudev-plugin-test' ),
					'confirmCancel' => __( 'Are you sure you want to cancel the scan?', 'wpmudev-plugin-test' ),
				),
			)
		);
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wpmudev-plugin-test' ) );
		}

		$scan_status   = get_option( $this->status_option, 'idle' );
		$scan_progress = get_option( $this->progress_option, array() );
		$post_types    = get_post_types( array( 'public' => true ), 'objects' );
		$last_scan     = get_option( 'wpmudev_last_scan_completed', 0 );
		$next_scheduled = wp_next_scheduled( $this->cron_hook );

		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="wpmudev-maintenance-container">
				<!-- Scan Status Card -->
				<div class="card">
					<h2><?php esc_html_e( 'Scan Status', 'wpmudev-plugin-test' ); ?></h2>
					
					<div class="scan-status-info">
						<p>
							<strong><?php esc_html_e( 'Current Status:', 'wpmudev-plugin-test' ); ?></strong>
							<span id="scan-status-text" class="status-<?php echo esc_attr( $scan_status ); ?>">
								<?php echo esc_html( ucfirst( $scan_status ) ); ?>
							</span>
						</p>

						<?php if ( $last_scan ) : ?>
							<p>
								<strong><?php esc_html_e( 'Last Completed:', 'wpmudev-plugin-test' ); ?></strong>
								<?php echo esc_html( human_time_diff( $last_scan, current_time( 'timestamp' ) ) ); ?> 
								<?php esc_html_e( 'ago', 'wpmudev-plugin-test' ); ?>
							</p>
						<?php endif; ?>

						<?php if ( $next_scheduled ) : ?>
							<p>
								<strong><?php esc_html_e( 'Next Scheduled Scan:', 'wpmudev-plugin-test' ); ?></strong>
								<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_scheduled ) ); ?>
							</p>
						<?php endif; ?>
					</div>

					<div id="scan-progress" style="display: <?php echo 'running' === $scan_status ? 'block' : 'none'; ?>;">
						<div class="progress-bar-container">
							<div id="scan-progress-bar" class="progress-bar" style="width: 0%;">
								<span id="scan-progress-text">0%</span>
							</div>
						</div>
						<p id="progress-details"></p>
					</div>
				</div>

				<!-- Scan Configuration -->
				<div class="card">
					<h2><?php esc_html_e( 'Scan Configuration', 'wpmudev-plugin-test' ); ?></h2>
					
					<form id="scan-settings-form">
						<table class="form-table">
							<tr>
								<th scope="row">
									<label><?php esc_html_e( 'Post Types', 'wpmudev-plugin-test' ); ?></label>
								</th>
								<td>
									<fieldset>
										<legend class="screen-reader-text">
											<span><?php esc_html_e( 'Post Types', 'wpmudev-plugin-test' ); ?></span>
										</legend>
										<?php foreach ( $post_types as $post_type ) : ?>
											<label>
												<input 
													type="checkbox" 
													name="post_types[]" 
													value="<?php echo esc_attr( $post_type->name ); ?>"
													<?php checked( in_array( $post_type->name, array( 'post', 'page' ), true ) ); ?>
												>
												<?php echo esc_html( $post_type->label ); ?>
											</label><br>
										<?php endforeach; ?>
									</fieldset>
									<p class="description">
										<?php esc_html_e( 'Select which post types to scan. Only public post types are shown.', 'wpmudev-plugin-test' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="batch-size"><?php esc_html_e( 'Batch Size', 'wpmudev-plugin-test' ); ?></label>
								</th>
								<td>
									<input 
										type="number" 
										id="batch-size" 
										name="batch_size" 
										value="20" 
										min="10" 
										max="100" 
										class="small-text"
									>
									<p class="description">
										<?php esc_html_e( 'Number of posts to process per batch (10-100).', 'wpmudev-plugin-test' ); ?>
									</p>
								</td>
							</tr>
						</table>

						<p class="submit" id="scan-controls">
							<button 
								type="button" 
								id="wpmudev-start-scan" 
								class="button button-primary"
								<?php disabled( 'running', $scan_status ); ?>
							>
								<span class="dashicons dashicons-update"></span>
								<?php esc_html_e( 'Start Scan', 'wpmudev-plugin-test' ); ?>
							</button>

							<button 
								type="button" 
								id="wpmudev-cancel-scan" 
								class="button"
								style="display: <?php echo 'running' === $scan_status ? 'inline-block' : 'none'; ?>;"
							>
								<?php esc_html_e( 'Cancel Scan', 'wpmudev-plugin-test' ); ?>
							</button>
						</p>
					</form>
				</div>

				<!-- Scan Results -->
				<div class="card">
					<h2><?php esc_html_e( 'Scan Results', 'wpmudev-plugin-test' ); ?></h2>
					
					<div id="scan-results">
						<?php if ( ! empty( $scan_progress ) ) : ?>
							<table class="wp-list-table widefat fixed striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Metric', 'wpmudev-plugin-test' ); ?></th>
										<th><?php esc_html_e( 'Value', 'wpmudev-plugin-test' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td><?php esc_html_e( 'Total Posts Scanned', 'wpmudev-plugin-test' ); ?></td>
										<td><?php echo isset( $scan_progress['processed'] ) ? absint( $scan_progress['processed'] ) : 0; ?></td>
									</tr>
									<tr>
										<td><?php esc_html_e( 'Total Posts', 'wpmudev-plugin-test' ); ?></td>
										<td><?php echo isset( $scan_progress['total'] ) ? absint( $scan_progress['total'] ) : 0; ?></td>
									</tr>
									<tr>
										<td><?php esc_html_e( 'Start Time', 'wpmudev-plugin-test' ); ?></td>
										<td>
											<?php
											if ( ! empty( $scan_progress['start_time'] ) ) {
												echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan_progress['start_time'] ) );
											}
											?>
										</td>
									</tr>
									<?php if ( ! empty( $scan_progress['end_time'] ) ) : ?>
										<tr>
											<td><?php esc_html_e( 'Duration', 'wpmudev-plugin-test' ); ?></td>
											<td>
												<?php
												$duration = $scan_progress['end_time'] - $scan_progress['start_time'];
												echo esc_html( human_time_diff( 0, $duration ) );
												?>
											</td>
										</tr>
									<?php endif; ?>
								</tbody>
							</table>
						<?php else : ?>
							<p><?php esc_html_e( 'No scan results available yet. Run a scan to see results.', 'wpmudev-plugin-test' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<!-- Daily Scan Schedule -->
				<div class="card">
					<h2><?php esc_html_e( 'Automatic Daily Scan', 'wpmudev-plugin-test' ); ?></h2>
					<p><?php esc_html_e( 'A scan will automatically run daily at midnight server time to keep post metadata up to date.', 'wpmudev-plugin-test' ); ?></p>
					
					<?php if ( $next_scheduled ) : ?>
						<p>
							<strong><?php esc_html_e( 'Next Scheduled Run:', 'wpmudev-plugin-test' ); ?></strong>
							<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_scheduled ) ); ?>
						</p>
					<?php else : ?>
						<p class="notice notice-warning inline">
							<?php esc_html_e( 'Daily scan is not scheduled. Please save settings or reactivate the plugin.', 'wpmudev-plugin-test' ); ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<style>
			.wpmudev-maintenance-container {
				margin-top: 20px;
			}
			.wpmudev-maintenance-container .card {
				max-width: 100%;
				margin-bottom: 20px;
			}
			.progress-bar-container {
				width: 100%;
				height: 30px;
				background-color: #f0f0f0;
				border-radius: 4px;
				overflow: hidden;
				margin: 15px 0;
			}
			.progress-bar {
				height: 100%;
				background-color: #2271b1;
				text-align: center;
				line-height: 30px;
				color: white;
				transition: width 0.3s ease;
			}
			.status-idle { color: #999; }
			.status-running { color: #2271b1; font-weight: bold; }
			.status-completed { color: #00a32a; font-weight: bold; }
			.status-error { color: #d63638; font-weight: bold; }
			#progress-details {
				font-style: italic;
				color: #666;
			}
			.scan-status-info p {
				margin: 10px 0;
			}
		</style>
		<?php
	}

	/**
	 * AJAX handler to start a scan.
	 *
	 * @return void
	 */
	public function ajax_start_scan() {
		check_ajax_referer( 'wpmudev_posts_maintenance', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wpmudev-plugin-test' ) ) );
		}

		// Get post types from request
		$post_types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['post_types'] ) ) : array( 'post', 'page' );
		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 20;

		// Validate post types
		$public_post_types = get_post_types( array( 'public' => true ) );
		$post_types        = array_intersect( $post_types, $public_post_types );

		if ( empty( $post_types ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid post types selected.', 'wpmudev-plugin-test' ) ) );
		}

		// Count total posts
		$total_posts = 0;
		foreach ( $post_types as $post_type ) {
			$count = wp_count_posts( $post_type );
			$total_posts += $count->publish;
		}

		if ( 0 === $total_posts ) {
			wp_send_json_error( array( 'message' => __( 'No posts found to scan.', 'wpmudev-plugin-test' ) ) );
		}

		// Initialize scan progress
		$progress = array(
			'total'      => $total_posts,
			'processed'  => 0,
			'post_types' => $post_types,
			'batch_size' => $batch_size,
			'offset'     => 0,
			'start_time' => current_time( 'timestamp' ),
		);

		update_option( $this->progress_option, $progress );
		update_option( $this->status_option, 'running' );

		// Process all posts immediately
		$current_time = current_time( 'timestamp' );
		$processed = 0;

		foreach ( $post_types as $post_type ) {
			$args = array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			);

			$posts = get_posts( $args );

			foreach ( $posts as $post_id ) {
				update_post_meta( $post_id, $this->meta_key, $current_time );
				$processed++;
			}
		}

		// Mark as completed
		$progress['processed'] = $processed;
		$progress['end_time'] = current_time( 'timestamp' );
		update_option( $this->progress_option, $progress );
		update_option( $this->status_option, 'completed' );
		update_option( 'wpmudev_last_scan_completed', current_time( 'timestamp' ) );

		do_action( 'wpmudev_posts_scan_completed', $progress );

		wp_send_json_success(
			array(
				'message'   => __( 'Scan completed successfully!', 'wpmudev-plugin-test' ),
				'total'     => $total_posts,
				'processed' => $processed,
			)
		);
	}

	/**
	 * AJAX handler to process a batch of posts.
	 *
	 * @return void
	 */
	public function ajax_scan_batch() {
		check_ajax_referer( 'wpmudev_posts_maintenance', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wpmudev-plugin-test' ) ) );
		}

		$progress = get_option( $this->progress_option, array() );

		if ( empty( $progress ) ) {
			wp_send_json_error( array( 'message' => __( 'No scan in progress.', 'wpmudev-plugin-test' ) ) );
		}

		// Process batch
		$result = $this->process_batch( $progress );

		if ( is_wp_error( $result ) ) {
			update_option( $this->status_option, 'error' );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// Update progress
		update_option( $this->progress_option, $result['progress'] );

		if ( $result['completed'] ) {
			$result['progress']['end_time'] = current_time( 'timestamp' );
			update_option( $this->progress_option, $result['progress'] );
			update_option( $this->status_option, 'completed' );
			update_option( 'wpmudev_last_scan_completed', current_time( 'timestamp' ) );

			do_action( 'wpmudev_posts_scan_completed', $result['progress'] );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler to get scan status.
	 *
	 * @return void
	 */
	public function ajax_get_scan_status() {
		check_ajax_referer( 'wpmudev_posts_maintenance', 'nonce' );

		$status   = get_option( $this->status_option, 'idle' );
		$progress = get_option( $this->progress_option, array() );
		$last_scan = get_option( 'wpmudev_last_scan_completed', 0 );
		
		// Calculate total scanned
		$total_scanned = 0;
		if ( ! empty( $progress['total'] ) ) {
			$total_scanned = $progress['processed'];
		} elseif ( $last_scan > 0 ) {
			// Get total from all post types if scan completed
			$post_types = get_post_types( array( 'public' => true ) );
			foreach ( $post_types as $post_type ) {
				$count = wp_count_posts( $post_type );
				$total_scanned += $count->publish;
			}
		}

		// Format last scan time
		$last_scan_formatted = '';
		if ( $last_scan > 0 ) {
			$last_scan_formatted = human_time_diff( $last_scan, current_time( 'timestamp' ) ) . ' ' . __( 'ago', 'wpmudev-plugin-test' );
		}

		// Calculate progress percentage
		$progress_percent = 0;
		if ( ! empty( $progress['total'] ) && $progress['total'] > 0 ) {
			$progress_percent = round( ( $progress['processed'] / $progress['total'] ) * 100 );
		}

		wp_send_json_success(
			array(
				'status'         => $status,
				'progress'       => $progress_percent,
				'processed'      => ! empty( $progress['processed'] ) ? $progress['processed'] : 0,
				'total'          => ! empty( $progress['total'] ) ? $progress['total'] : 0,
				'last_scan'      => $last_scan_formatted,
				'total_scanned'  => $total_scanned,
			)
		);
	}

	/**
	 * AJAX handler to cancel scan.
	 *
	 * @return void
	 */
	public function ajax_cancel_scan() {
		check_ajax_referer( 'wpmudev_posts_maintenance', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wpmudev-plugin-test' ) ) );
		}

		// Clear scan status
		delete_option( $this->status_option );
		delete_option( $this->progress_option );

		wp_send_json_success(
			array(
				'message' => __( 'Scan cancelled successfully.', 'wpmudev-plugin-test' ),
			)
		);
	}

	/**
	 * Process a batch of posts.
	 *
	 * @param array $progress Current progress data.
	 * @return array|WP_Error Result with updated progress.
	 */
	private function process_batch( $progress ) {
		$batch_size = $progress['batch_size'];
		$offset     = $progress['offset'];
		$post_types = $progress['post_types'];

		$args = array(
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => $batch_size,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
		);

		$posts = get_posts( $args );

		if ( empty( $posts ) ) {
			return array(
				'completed' => true,
				'progress'  => $progress,
			);
		}

		// Update post meta for each post
		$current_time = current_time( 'timestamp' );
		foreach ( $posts as $post_id ) {
			update_post_meta( $post_id, $this->meta_key, $current_time );
		}

		// Update progress
		$progress['processed'] += count( $posts );
		$progress['offset']    += $batch_size;

		$completed = $progress['processed'] >= $progress['total'];

		return array(
			'completed' => $completed,
			'progress'  => $progress,
			'processed' => count( $posts ),
		);
	}

	/**
	 * Run scheduled scan (called by cron).
	 *
	 * @return void
	 */
	public function run_scheduled_scan() {
		// Get all public post types
		$post_types = get_post_types( array( 'public' => true ) );

		// Count total posts
		$total_posts = 0;
		foreach ( $post_types as $post_type ) {
			$count = wp_count_posts( $post_type );
			$total_posts += $count->publish;
		}

		if ( 0 === $total_posts ) {
			return;
		}

		// Initialize progress
		$progress = array(
			'total'      => $total_posts,
			'processed'  => 0,
			'post_types' => array_values( $post_types ),
			'batch_size' => 50,
			'offset'     => 0,
			'start_time' => current_time( 'timestamp' ),
		);

		// Process all posts in batches
		$completed = false;
		while ( ! $completed ) {
			$result = $this->process_batch( $progress );

			if ( is_wp_error( $result ) ) {
				do_action( 'wpmudev_scheduled_scan_error', $result );
				break;
			}

			$progress  = $result['progress'];
			$completed = $result['completed'];
		}

		// Mark as completed
		if ( $completed ) {
			$progress['end_time'] = current_time( 'timestamp' );
			update_option( $this->progress_option, $progress );
			update_option( 'wpmudev_last_scan_completed', current_time( 'timestamp' ) );
			do_action( 'wpmudev_scheduled_scan_completed', $progress );
		}
	}

	/**
	 * Schedule daily scan.
	 *
	 * @return void
	 */
	public function schedule_daily_scan() {
		if ( ! wp_next_scheduled( $this->cron_hook ) ) {
			wp_schedule_event( strtotime( 'tomorrow midnight' ), 'daily', $this->cron_hook );
		}
	}
}


