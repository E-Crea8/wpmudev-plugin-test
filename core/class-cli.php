<?php
/**
 * WP-CLI Commands for WPMUDEV Plugin Test.
 *
 * @link    https://wpmudev.com/
 * @since   1.0.0
 *
 * @author  WPMUDEV (https://wpmudev.com)
 * @package WPMUDEV_PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WP_CLI;

/**
 * Manages posts maintenance operations.
 *
 * @package WPMUDEV\PluginTest
 */
class CLI {

	/**
	 * Post meta key for last scan timestamp.
	 *
	 * @var string
	 */
	private $meta_key = 'wpmudev_test_last_scan';

	/**
	 * Scans all public posts and updates their metadata.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<post-types>]
	 * : Comma-separated list of post types to scan.
	 * ---
	 * default: post,page
	 * ---
	 *
	 * [--batch-size=<size>]
	 * : Number of posts to process per batch.
	 * ---
	 * default: 50
	 * ---
	 *
	 * [--dry-run]
	 * : Run without making any changes.
	 *
	 * ## EXAMPLES
	 *
	 *     # Scan all posts and pages
	 *     $ wp wpmudev-test scan-posts
	 *
	 *     # Scan only posts
	 *     $ wp wpmudev-test scan-posts --post-types=post
	 *
	 *     # Scan with custom batch size
	 *     $ wp wpmudev-test scan-posts --batch-size=100
	 *
	 *     # Dry run to see what would be updated
	 *     $ wp wpmudev-test scan-posts --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function scan_posts( $args, $assoc_args ) {
		$post_types = isset( $assoc_args['post-types'] ) 
			? explode( ',', $assoc_args['post-types'] ) 
			: array( 'post', 'page' );

		$batch_size = isset( $assoc_args['batch-size'] ) 
			? absint( $assoc_args['batch-size'] ) 
			: 50;

		$dry_run = isset( $assoc_args['dry-run'] );

		// Sanitize and validate post types
		$post_types        = array_map( 'trim', $post_types );
		$public_post_types = get_post_types( array( 'public' => true ) );
		$valid_post_types  = array_intersect( $post_types, $public_post_types );

		if ( empty( $valid_post_types ) ) {
			WP_CLI::error( 'No valid public post types specified.' );
		}

		$invalid_types = array_diff( $post_types, $valid_post_types );
		if ( ! empty( $invalid_types ) ) {
			WP_CLI::warning( 'Ignoring invalid post types: ' . implode( ', ', $invalid_types ) );
		}

		WP_CLI::log( 'Starting post scan...' );
		WP_CLI::log( 'Post types: ' . implode( ', ', $valid_post_types ) );
		WP_CLI::log( 'Batch size: ' . $batch_size );

		if ( $dry_run ) {
			WP_CLI::warning( 'DRY RUN - No changes will be made.' );
		}

		// Count total posts
		$total_posts = 0;
		foreach ( $valid_post_types as $post_type ) {
			$count = wp_count_posts( $post_type );
			$total_posts += $count->publish;
		}

		if ( 0 === $total_posts ) {
			WP_CLI::warning( 'No published posts found.' );
			return;
		}

		WP_CLI::log( "Found {$total_posts} posts to process." );
		WP_CLI::log( '' );

		// Process in batches
		$processed   = 0;
		$offset      = 0;
		$start_time  = microtime( true );
		$current_time = current_time( 'timestamp' );

		$progress = \WP_CLI\Utils\make_progress_bar( 'Scanning posts', $total_posts );

		while ( $processed < $total_posts ) {
			$args = array(
				'post_type'      => $valid_post_types,
				'post_status'    => 'publish',
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			);

			$posts = get_posts( $args );

			if ( empty( $posts ) ) {
				break;
			}

			foreach ( $posts as $post_id ) {
				if ( ! $dry_run ) {
					update_post_meta( $post_id, $this->meta_key, $current_time );
				}
				$processed++;
				$progress->tick();
			}

			$offset += $batch_size;

			// Prevent memory issues
			$this->stop_the_insanity();
		}

		$progress->finish();

		$end_time = microtime( true );
		$duration = round( $end_time - $start_time, 2 );

		WP_CLI::log( '' );
		WP_CLI::success( "Processed {$processed} posts in {$duration} seconds." );

		if ( ! $dry_run ) {
			WP_CLI::log( "Post meta '{$this->meta_key}' updated with timestamp: {$current_time}" );
		}
	}

	/**
	 * Gets statistics about scanned posts.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<post-types>]
	 * : Comma-separated list of post types to check.
	 * ---
	 * default: post,page
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Get scan statistics
	 *     $ wp wpmudev-test scan-stats
	 *
	 *     # Get stats for specific post types in JSON format
	 *     $ wp wpmudev-test scan-stats --post-types=post --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function scan_stats( $args, $assoc_args ) {
		$post_types = isset( $assoc_args['post-types'] ) 
			? explode( ',', $assoc_args['post-types'] ) 
			: array( 'post', 'page' );

		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		// Sanitize and validate post types
		$post_types        = array_map( 'trim', $post_types );
		$public_post_types = get_post_types( array( 'public' => true ) );
		$valid_post_types  = array_intersect( $post_types, $public_post_types );

		if ( empty( $valid_post_types ) ) {
			WP_CLI::error( 'No valid public post types specified.' );
		}

		$stats = array();

		foreach ( $valid_post_types as $post_type ) {
			// Get total posts
			$count = wp_count_posts( $post_type );
			$total = $count->publish;

			// Get scanned posts
			$scanned_query = new \WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => $this->meta_key,
							'compare' => 'EXISTS',
						),
					),
				)
			);

			$scanned = $scanned_query->found_posts;
			wp_reset_postdata();

			// Get most recent scan time
			$latest_scan_query = new \WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'orderby'        => 'meta_value_num',
					'order'          => 'DESC',
					'meta_key'       => $this->meta_key,
				)
			);

			$latest_scan = null;
			if ( $latest_scan_query->have_posts() ) {
				$post_id     = $latest_scan_query->posts[0]->ID;
				$latest_scan = get_post_meta( $post_id, $this->meta_key, true );
			}
			wp_reset_postdata();

			$percentage = $total > 0 ? round( ( $scanned / $total ) * 100, 2 ) : 0;

			$stats[] = array(
				'Post Type'    => $post_type,
				'Total'        => $total,
				'Scanned'      => $scanned,
				'Percentage'   => $percentage . '%',
				'Last Scan'    => $latest_scan ? date( 'Y-m-d H:i:s', $latest_scan ) : 'Never',
			);
		}

		if ( empty( $stats ) ) {
			WP_CLI::warning( 'No statistics available.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $stats, array( 'Post Type', 'Total', 'Scanned', 'Percentage', 'Last Scan' ) );
	}

	/**
	 * Clears all scan metadata from posts.
	 *
	 * ## OPTIONS
	 *
	 * [--post-types=<post-types>]
	 * : Comma-separated list of post types to clear.
	 * ---
	 * default: post,page
	 * ---
	 *
	 * [--yes]
	 * : Skip confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     # Clear all scan metadata
	 *     $ wp wpmudev-test clear-scan --yes
	 *
	 *     # Clear metadata for specific post types
	 *     $ wp wpmudev-test clear-scan --post-types=post
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function clear_scan( $args, $assoc_args ) {
		$post_types = isset( $assoc_args['post-types'] ) 
			? explode( ',', $assoc_args['post-types'] ) 
			: array( 'post', 'page' );

		// Sanitize and validate post types
		$post_types        = array_map( 'trim', $post_types );
		$public_post_types = get_post_types( array( 'public' => true ) );
		$valid_post_types  = array_intersect( $post_types, $public_post_types );

		if ( empty( $valid_post_types ) ) {
			WP_CLI::error( 'No valid public post types specified.' );
		}

		WP_CLI::confirm( 
			'Are you sure you want to clear all scan metadata from ' . implode( ', ', $valid_post_types ) . '?', 
			$assoc_args 
		);

		WP_CLI::log( 'Clearing scan metadata...' );

		$cleared = 0;

		foreach ( $valid_post_types as $post_type ) {
			$query = new \WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => $this->meta_key,
							'compare' => 'EXISTS',
						),
					),
				)
			);

			if ( $query->have_posts() ) {
				foreach ( $query->posts as $post_id ) {
					delete_post_meta( $post_id, $this->meta_key );
					$cleared++;
				}
			}

			wp_reset_postdata();
		}

		WP_CLI::success( "Cleared scan metadata from {$cleared} posts." );
	}

	/**
	 * Clear all of the caches for memory management.
	 *
	 * @return void
	 */
	protected function stop_the_insanity() {
		global $wpdb, $wp_object_cache;

		$wpdb->queries = array();

		if ( is_object( $wp_object_cache ) ) {
			$wp_object_cache->group_ops      = array();
			$wp_object_cache->stats          = array();
			$wp_object_cache->memcache_debug = array();
			$wp_object_cache->cache          = array();

			if ( method_exists( $wp_object_cache, '__remoteset' ) ) {
				$wp_object_cache->__remoteset();
			}
		}
	}
}



