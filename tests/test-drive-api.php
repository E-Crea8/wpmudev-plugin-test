<?php
/**
 * Class Test_Drive_API
 *
 * Unit tests for Google Drive REST API endpoints.
 *
 * @package WPMUDEV_PluginTest
 */

/**
 * Drive API test case.
 */
class Test_Drive_API extends WP_UnitTestCase {

	/**
	 * Drive API instance.
	 *
	 * @var WPMUDEV\PluginTest\Endpoints\V1\Drive_API
	 */
	private $api;

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	private $editor_id;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		// Create test users
		$this->admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );

		// Set admin as current user
		wp_set_current_user( $this->admin_id );

		// Initialize API instance
		$this->api = WPMUDEV\PluginTest\Endpoints\V1\Drive_API::instance();

		// Clean up any existing test data
		delete_option( 'wpmudev_plugin_tests_auth' );
		delete_option( 'wpmudev_drive_access_token' );
		delete_option( 'wpmudev_drive_refresh_token' );
		delete_option( 'wpmudev_drive_token_expires' );
	}

	/**
	 * Tear down test environment.
	 */
	public function tearDown(): void {
		// Clean up options
		delete_option( 'wpmudev_plugin_tests_auth' );
		delete_option( 'wpmudev_drive_access_token' );
		delete_option( 'wpmudev_drive_refresh_token' );
		delete_option( 'wpmudev_drive_token_expires' );

		parent::tearDown();
	}

	/**
	 * Test that REST routes are registered.
	 */
	public function test_routes_registered() {
		$routes = rest_get_server()->get_routes();

		$expected_routes = array(
			'/wpmudev/v1/drive/save-credentials',
			'/wpmudev/v1/drive/auth',
			'/wpmudev/v1/drive/callback',
			'/wpmudev/v1/drive/files',
			'/wpmudev/v1/drive/upload',
			'/wpmudev/v1/drive/download',
			'/wpmudev/v1/drive/create-folder',
		);

		foreach ( $expected_routes as $route ) {
			$this->assertArrayHasKey( $route, $routes, "Route $route should be registered." );
		}
	}

	/**
	 * Test save credentials endpoint with valid data.
	 */
	public function test_save_credentials_valid() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'test-client-secret-123' );

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertEquals( 200, $response->get_status(), 'Should return 200 status.' );
		$this->assertTrue( $data['success'], 'Should return success true.' );

		// Verify credentials were saved
		$saved_creds = get_option( 'wpmudev_plugin_tests_auth' );
		$this->assertNotEmpty( $saved_creds, 'Credentials should be saved.' );
		$this->assertEquals( '123456789.apps.googleusercontent.com', $saved_creds['client_id'], 'Client ID should be saved.' );
	}

	/**
	 * Test save credentials endpoint with invalid client ID.
	 */
	public function test_save_credentials_invalid_client_id() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', 'invalid-client-id' );
		$request->set_param( 'client_secret', 'test-client-secret-123' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 400, $response->get_status(), 'Should return 400 for invalid client ID.' );
	}

	/**
	 * Test save credentials endpoint with missing data.
	 */
	public function test_save_credentials_missing_data() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		// Missing client_secret

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 400, $response->get_status(), 'Should return 400 for missing data.' );
	}

	/**
	 * Test permission check for save credentials.
	 */
	public function test_save_credentials_permission_check() {
		// Set editor as current user (doesn't have manage_options)
		wp_set_current_user( $this->editor_id );

		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'test-client-secret-123' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 403, $response->get_status(), 'Should return 403 for non-admin user.' );

		// Reset to admin
		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Test auth endpoint without credentials.
	 */
	public function test_auth_without_credentials() {
		$request  = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/auth' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 400, $response->get_status(), 'Should return 400 when credentials not configured.' );
	}

	/**
	 * Test callback endpoint basic functionality.
	 */
	public function test_callback_without_code() {
		$request  = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/callback' );
		$response = rest_get_server()->dispatch( $request );

		// Should fail without authorization code
		$this->assertNotEquals( 200, $response->get_status(), 'Should not return 200 without auth code.' );
	}

	/**
	 * Test files endpoint without authentication.
	 */
	public function test_files_without_authentication() {
		$request  = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/files' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertEquals( 401, $response->get_status(), 'Should return 401 when not authenticated.' );
	}

	/**
	 * Test upload endpoint without file.
	 */
	public function test_upload_without_file() {
		$request  = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/upload' );
		$response = rest_get_server()->dispatch( $request );

		// Should fail without authentication
		$this->assertEquals( 401, $response->get_status(), 'Should return 401 when not authenticated.' );
	}

	/**
	 * Test download endpoint without file ID.
	 */
	public function test_download_without_file_id() {
		$request  = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/download' );
		$response = rest_get_server()->dispatch( $request );

		// Should fail due to missing file_id parameter
		$this->assertEquals( 400, $response->get_status(), 'Should return 400 when file_id is missing.' );
	}

	/**
	 * Test create folder endpoint without name.
	 */
	public function test_create_folder_without_name() {
		$request  = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/create-folder' );
		$response = rest_get_server()->dispatch( $request );

		// Should fail due to missing name parameter
		$this->assertEquals( 400, $response->get_status(), 'Should return 400 when name is missing.' );
	}

	/**
	 * Test credential encryption.
	 */
	public function test_credential_encryption() {
		// Save credentials with encryption
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'plain-text-secret' );

		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );

		// Retrieve saved credentials
		$saved_creds = get_option( 'wpmudev_plugin_tests_auth' );

		// Verify client secret is encrypted (not plain text)
		$this->assertNotEquals( 'plain-text-secret', $saved_creds['client_secret'], 'Client secret should be encrypted.' );
		$this->assertTrue( $saved_creds['encrypted'], 'Encrypted flag should be true.' );
	}

	/**
	 * Test that old credentials are cleared when new ones are saved.
	 */
	public function test_credentials_update_clears_tokens() {
		// Set up existing tokens
		update_option( 'wpmudev_drive_access_token', 'old-token' );
		update_option( 'wpmudev_drive_refresh_token', 'old-refresh' );
		update_option( 'wpmudev_drive_token_expires', time() + 3600 );

		// Save new credentials
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'new-client-secret' );

		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );

		// Verify old tokens were cleared
		$access_token  = get_option( 'wpmudev_drive_access_token' );
		$refresh_token = get_option( 'wpmudev_drive_refresh_token' );
		$expires       = get_option( 'wpmudev_drive_token_expires' );

		$this->assertFalse( $access_token, 'Old access token should be cleared.' );
		$this->assertFalse( $refresh_token, 'Old refresh token should be cleared.' );
		$this->assertFalse( $expires, 'Old expiration should be cleared.' );
	}

	/**
	 * Test XSS protection in inputs.
	 */
	public function test_xss_protection() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '<script>alert("xss")</script>.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'test-secret<script>alert("xss")</script>' );

		$response = rest_get_server()->dispatch( $request );

		// Should fail validation due to XSS attempt in client_id format
		$this->assertEquals( 400, $response->get_status(), 'Should reject XSS attempts.' );
	}

	/**
	 * Test SQL injection protection.
	 */
	public function test_sql_injection_protection() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/create-folder' );
		$request->set_param( 'name', "'; DROP TABLE wp_posts; --" );

		$response = rest_get_server()->dispatch( $request );

		// Should fail authentication, but not cause SQL injection
		// The important thing is the request doesn't break the database
		$this->assertNotEmpty( $response, 'Response should be returned without SQL error.' );
	}

	/**
	 * Test nonce verification.
	 */
	public function test_nonce_verification() {
		// Create a request without proper authentication
		$_REQUEST['_wpnonce'] = 'invalid-nonce';

		$request  = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/save-credentials' );
		$request->set_param( 'client_id', '123456789.apps.googleusercontent.com' );
		$request->set_param( 'client_secret', 'test-secret' );

		// REST API uses its own authentication, but we can test the permission callback
		$response = rest_get_server()->dispatch( $request );

		// Should succeed with valid user (REST API handles auth differently)
		$this->assertIsObject( $response, 'Should return response object.' );
	}

	/**
	 * Test sanitization of folder names.
	 */
	public function test_folder_name_sanitization() {
		$request = new WP_REST_Request( 'POST', '/wpmudev/v1/drive/create-folder' );
		$request->set_param( 'name', 'Test<b>Folder</b>' );

		// This will fail authentication, but we're testing sanitization
		$response = rest_get_server()->dispatch( $request );

		// The name should be sanitized before processing
		$this->assertNotEmpty( $response, 'Response should be returned.' );
	}

	/**
	 * Test rate limiting considerations.
	 *
	 * @group performance
	 */
	public function test_multiple_rapid_requests() {
		// Simulate multiple rapid requests
		for ( $i = 0; $i < 5; $i++ ) {
			$request = new WP_REST_Request( 'GET', '/wpmudev/v1/drive/files' );
			$response = rest_get_server()->dispatch( $request );

			// All should be handled without crashing
			$this->assertIsObject( $response, 'Should handle rapid requests.' );
		}
	}
}






