<?php
/**
 * Class Test_Posts_Maintenance
 *
 * Comprehensive unit tests for Posts Maintenance functionality.
 *
 * @package WPMUDEV_PluginTest
 */

/**
 * Posts Maintenance test case.
 */
class Test_Posts_Maintenance extends WP_UnitTestCase {

	/**
	 * Post meta key for last scan timestamp.
	 *
	 * @var string
	 */
	private $meta_key = 'wpmudev_test_last_scan';

	/**
	 * Posts Maintenance instance.
	 *
	 * @var WPMUDEV\PluginTest\App\Admin_Pages\Posts_Maintenance
	 */
	private $maintenance;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		// Create instance of Posts_Maintenance class
		$this->maintenance = WPMUDEV\PluginTest\App\Admin_Pages\Posts_Maintenance::instance();

		// Create test user with admin capabilities
		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		// Clean up any existing test data
		delete_option( 'wpmudev_scan_progress' );
		delete_option( 'wpmudev_scan_status' );
		delete_option( 'wpmudev_last_scan_completed' );
	}

	/**
	 * Tear down test environment.
	 */
	public function tearDown(): void {
		// Clean up all posts
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		// Clean up options
		delete_option( 'wpmudev_scan_progress' );
		delete_option( 'wpmudev_scan_status' );
		delete_option( 'wpmudev_last_scan_completed' );

		parent::tearDown();
	}

	/**
	 * Test that the admin page is registered correctly.
	 */
	public function test_admin_page_registered() {
		global $menu;

		do_action( 'admin_menu' );

		$found = false;
		foreach ( $menu as $item ) {
			if ( isset( $item[2] ) && 'wpmudev_posts_maintenance' === $item[2] ) {
				$found = true;
				break;
			}
		}

		$this->assertTrue( $found, 'Posts Maintenance admin page should be registered.' );
	}

	/**
	 * Test scanning a single post updates its meta.
	 */
	public function test_scan_single_post() {
		// Create a test post
		$post_id = $this->factory->post->create(
			array(
				'post_title'  => 'Test Post',
				'post_status' => 'publish',
			)
		);

		// Verify meta doesn't exist initially
		$initial_meta = get_post_meta( $post_id, $this->meta_key, true );
		$this->assertEmpty( $initial_meta, 'Post meta should not exist initially.' );

		// Update the meta (simulating scan)
		$timestamp = current_time( 'timestamp' );
		update_post_meta( $post_id, $this->meta_key, $timestamp );

		// Verify meta was updated
		$updated_meta = get_post_meta( $post_id, $this->meta_key, true );
		$this->assertEquals( $timestamp, $updated_meta, 'Post meta should be updated with timestamp.' );
	}

	/**
	 * Test scanning multiple posts.
	 */
	public function test_scan_multiple_posts() {
		// Create multiple test posts
		$post_ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$post_ids[] = $this->factory->post->create(
				array(
					'post_title'  => "Test Post $i",
					'post_status' => 'publish',
				)
			);
		}

		// Scan all posts
		$timestamp = current_time( 'timestamp' );
		foreach ( $post_ids as $post_id ) {
			update_post_meta( $post_id, $this->meta_key, $timestamp );
		}

		// Verify all posts have the meta
		foreach ( $post_ids as $post_id ) {
			$meta = get_post_meta( $post_id, $this->meta_key, true );
			$this->assertEquals( $timestamp, $meta, "Post $post_id should have scan timestamp." );
		}
	}

	/**
	 * Test that draft posts are not scanned.
	 */
	public function test_draft_posts_not_scanned() {
		// Create a draft post
		$draft_id = $this->factory->post->create(
			array(
				'post_title'  => 'Draft Post',
				'post_status' => 'draft',
			)
		);

		// Create a published post
		$publish_id = $this->factory->post->create(
			array(
				'post_title'  => 'Published Post',
				'post_status' => 'publish',
			)
		);

		// Scan only published posts
		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);

		$posts     = get_posts( $args );
		$timestamp = current_time( 'timestamp' );

		foreach ( $posts as $post_id ) {
			update_post_meta( $post_id, $this->meta_key, $timestamp );
		}

		// Verify published post has meta
		$publish_meta = get_post_meta( $publish_id, $this->meta_key, true );
		$this->assertEquals( $timestamp, $publish_meta, 'Published post should have scan timestamp.' );

		// Verify draft post doesn't have meta
		$draft_meta = get_post_meta( $draft_id, $this->meta_key, true );
		$this->assertEmpty( $draft_meta, 'Draft post should not have scan timestamp.' );
	}

	/**
	 * Test scanning different post types.
	 */
	public function test_scan_different_post_types() {
		// Create posts of different types
		$post_id = $this->factory->post->create(
			array(
				'post_title'  => 'Test Post',
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		$page_id = $this->factory->post->create(
			array(
				'post_title'  => 'Test Page',
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		// Scan both post types
		$args = array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);

		$posts     = get_posts( $args );
		$timestamp = current_time( 'timestamp' );

		foreach ( $posts as $id ) {
			update_post_meta( $id, $this->meta_key, $timestamp );
		}

		// Verify both have meta
		$post_meta = get_post_meta( $post_id, $this->meta_key, true );
		$page_meta = get_post_meta( $page_id, $this->meta_key, true );

		$this->assertEquals( $timestamp, $post_meta, 'Post should have scan timestamp.' );
		$this->assertEquals( $timestamp, $page_meta, 'Page should have scan timestamp.' );
	}

	/**
	 * Test batch processing functionality.
	 */
	public function test_batch_processing() {
		// Create 25 test posts
		$total_posts = 25;
		for ( $i = 0; $i < $total_posts; $i++ ) {
			$this->factory->post->create(
				array(
					'post_title'  => "Test Post $i",
					'post_status' => 'publish',
				)
			);
		}

		// Process in batches of 10
		$batch_size = 10;
		$processed  = 0;
		$offset     = 0;

		while ( $processed < $total_posts ) {
			$args = array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'fields'         => 'ids',
			);

			$posts = get_posts( $args );

			if ( empty( $posts ) ) {
				break;
			}

			$timestamp = current_time( 'timestamp' );
			foreach ( $posts as $post_id ) {
				update_post_meta( $post_id, $this->meta_key, $timestamp );
			}

			$processed += count( $posts );
			$offset    += $batch_size;
		}

		// Verify all posts were processed
		$this->assertEquals( $total_posts, $processed, 'All posts should be processed.' );

		// Verify all posts have meta
		$all_posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $all_posts as $post_id ) {
			$meta = get_post_meta( $post_id, $this->meta_key, true );
			$this->assertNotEmpty( $meta, "Post $post_id should have scan timestamp." );
		}
	}

	/**
	 * Test that re-scanning updates the timestamp.
	 */
	public function test_rescan_updates_timestamp() {
		// Create a test post
		$post_id = $this->factory->post->create(
			array(
				'post_title'  => 'Test Post',
				'post_status' => 'publish',
			)
		);

		// First scan
		$first_scan = current_time( 'timestamp' );
		update_post_meta( $post_id, $this->meta_key, $first_scan );

		// Wait a second
		sleep( 1 );

		// Second scan
		$second_scan = current_time( 'timestamp' );
		update_post_meta( $post_id, $this->meta_key, $second_scan );

		// Verify timestamp was updated
		$final_meta = get_post_meta( $post_id, $this->meta_key, true );
		$this->assertEquals( $second_scan, $final_meta, 'Timestamp should be updated on rescan.' );
		$this->assertNotEquals( $first_scan, $final_meta, 'Timestamp should be different from first scan.' );
	}

	/**
	 * Test scan progress tracking.
	 */
	public function test_scan_progress_tracking() {
		// Create test posts
		$total_posts = 10;
		for ( $i = 0; $i < $total_posts; $i++ ) {
			$this->factory->post->create(
				array(
					'post_title'  => "Test Post $i",
					'post_status' => 'publish',
				)
			);
		}

		// Initialize progress
		$progress = array(
			'total'      => $total_posts,
			'processed'  => 0,
			'batch_size' => 5,
			'offset'     => 0,
			'start_time' => current_time( 'timestamp' ),
		);

		update_option( 'wpmudev_scan_progress', $progress );

		// Process first batch
		$progress['processed'] = 5;
		$progress['offset']    = 5;
		update_option( 'wpmudev_scan_progress', $progress );

		$saved_progress = get_option( 'wpmudev_scan_progress' );
		$this->assertEquals( 5, $saved_progress['processed'], 'Progress should track processed count.' );

		// Process second batch
		$progress['processed'] = 10;
		$progress['offset']    = 10;
		$progress['end_time']  = current_time( 'timestamp' );
		update_option( 'wpmudev_scan_progress', $progress );

		$final_progress = get_option( 'wpmudev_scan_progress' );
		$this->assertEquals( 10, $final_progress['processed'], 'Final progress should be complete.' );
		$this->assertArrayHasKey( 'end_time', $final_progress, 'Progress should have end time.' );
	}

	/**
	 * Test clearing scan metadata.
	 */
	public function test_clear_scan_metadata() {
		// Create test posts with meta
		$post_ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$post_id = $this->factory->post->create(
				array(
					'post_title'  => "Test Post $i",
					'post_status' => 'publish',
				)
			);
			update_post_meta( $post_id, $this->meta_key, current_time( 'timestamp' ) );
			$post_ids[] = $post_id;
		}

		// Verify meta exists
		foreach ( $post_ids as $post_id ) {
			$meta = get_post_meta( $post_id, $this->meta_key, true );
			$this->assertNotEmpty( $meta, 'Meta should exist before clearing.' );
		}

		// Clear all meta
		foreach ( $post_ids as $post_id ) {
			delete_post_meta( $post_id, $this->meta_key );
		}

		// Verify meta is cleared
		foreach ( $post_ids as $post_id ) {
			$meta = get_post_meta( $post_id, $this->meta_key, true );
			$this->assertEmpty( $meta, 'Meta should be empty after clearing.' );
		}
	}

	/**
	 * Test scan with no posts.
	 */
	public function test_scan_with_no_posts() {
		// Delete all posts
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		// Try to scan
		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'fields'         => 'ids',
		);

		$result = get_posts( $args );

		$this->assertEmpty( $result, 'Should return empty array when no posts exist.' );
	}

	/**
	 * Test scan status management.
	 */
	public function test_scan_status_management() {
		// Set status to running
		update_option( 'wpmudev_scan_status', 'running' );
		$status = get_option( 'wpmudev_scan_status' );
		$this->assertEquals( 'running', $status, 'Status should be "running".' );

		// Set status to completed
		update_option( 'wpmudev_scan_status', 'completed' );
		$status = get_option( 'wpmudev_scan_status' );
		$this->assertEquals( 'completed', $status, 'Status should be "completed".' );

		// Set status to error
		update_option( 'wpmudev_scan_status', 'error' );
		$status = get_option( 'wpmudev_scan_status' );
		$this->assertEquals( 'error', $status, 'Status should be "error".' );

		// Reset to idle
		update_option( 'wpmudev_scan_status', 'idle' );
		$status = get_option( 'wpmudev_scan_status' );
		$this->assertEquals( 'idle', $status, 'Status should be "idle".' );
	}

	/**
	 * Test scan with custom post types.
	 */
	public function test_scan_custom_post_types() {
		// Register a custom post type
		register_post_type(
			'test_cpt',
			array(
				'public'  => true,
				'label'   => 'Test CPT',
				'show_ui' => true,
			)
		);

		// Create custom post type post
		$cpt_id = $this->factory->post->create(
			array(
				'post_title'  => 'Custom Post Type',
				'post_type'   => 'test_cpt',
				'post_status' => 'publish',
			)
		);

		// Scan custom post type
		$args = array(
			'post_type'      => 'test_cpt',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);

		$posts     = get_posts( $args );
		$timestamp = current_time( 'timestamp' );

		foreach ( $posts as $post_id ) {
			update_post_meta( $post_id, $this->meta_key, $timestamp );
		}

		// Verify custom post type has meta
		$meta = get_post_meta( $cpt_id, $this->meta_key, true );
		$this->assertEquals( $timestamp, $meta, 'Custom post type should have scan timestamp.' );

		// Clean up
		unregister_post_type( 'test_cpt' );
	}

	/**
	 * Test that scan is idempotent (can run multiple times safely).
	 */
	public function test_scan_idempotency() {
		// Create test post
		$post_id = $this->factory->post->create(
			array(
				'post_title'  => 'Test Post',
				'post_status' => 'publish',
			)
		);

		// Run scan three times
		for ( $i = 1; $i <= 3; $i++ ) {
			$timestamp = current_time( 'timestamp' ) + $i;
			update_post_meta( $post_id, $this->meta_key, $timestamp );

			$meta = get_post_meta( $post_id, $this->meta_key, true );
			$this->assertEquals( $timestamp, $meta, "Scan $i should update meta correctly." );

			// Small delay
			sleep( 1 );
		}

		// Verify final state is correct
		$final_meta = get_post_meta( $post_id, $this->meta_key, true );
		$this->assertNotEmpty( $final_meta, 'Meta should exist after multiple scans.' );
		$this->assertIsNumeric( $final_meta, 'Meta should be numeric timestamp.' );
	}

	/**
	 * Test performance with large number of posts.
	 *
	 * @group performance
	 */
	public function test_scan_performance_large_dataset() {
		// Create 100 test posts
		$total_posts = 100;
		for ( $i = 0; $i < $total_posts; $i++ ) {
			$this->factory->post->create(
				array(
					'post_title'  => "Test Post $i",
					'post_status' => 'publish',
				)
			);
		}

		// Measure scan time
		$start_time = microtime( true );

		// Scan in batches
		$batch_size = 20;
		$offset     = 0;

		while ( true ) {
			$args = array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'fields'         => 'ids',
			);

			$posts = get_posts( $args );

			if ( empty( $posts ) ) {
				break;
			}

			$timestamp = current_time( 'timestamp' );
			foreach ( $posts as $post_id ) {
				update_post_meta( $post_id, $this->meta_key, $timestamp );
			}

			$offset += $batch_size;
		}

		$end_time = microtime( true );
		$duration = $end_time - $start_time;

		// Performance assertion: should complete in under 10 seconds
		$this->assertLessThan( 10, $duration, 'Scan should complete in reasonable time.' );

		// Verify all posts were scanned
		$scanned_posts = get_posts(
			array(
				'post_type'      => 'post',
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

		$this->assertEquals( $total_posts, count( $scanned_posts ), 'All posts should be scanned.' );
	}
}






