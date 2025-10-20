<?php
/**
 * Google Drive API endpoints using Google Client Library.
 *
 * @link          https://wpmudev.com/
 * @since         1.0.0
 *
 * @author        WPMUDEV (https://wpmudev.com)
 * @package       WPMUDEV\PluginTest
 *
 * @copyright (c) 2025, Incsub (http://incsub.com)
 */

namespace WPMUDEV\PluginTest\Endpoints\V1;

// Abort if called directly.
defined( 'WPINC' ) || die;

use WPMUDEV\PluginTest\Base;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use Google_Client;
use Google_Service_Drive;
use Google_Service_Drive_DriveFile;

class Drive_API extends Base {

	/**
	 * Google Client instance.
	 *
	 * @var Google_Client
	 */
	private $client;

	/**
	 * Google Drive service.
	 *
	 * @var Google_Service_Drive
	 */
	private $drive_service;

	/**
	 * OAuth redirect URI.
	 *
	 * @var string
	 */
	private $redirect_uri;

	/**
	 * Google Drive API scopes.
	 *
	 * @var array
	 */
	private $scopes = array(
		Google_Service_Drive::DRIVE_FILE,
		Google_Service_Drive::DRIVE_READONLY,
	);

	/**
	 * Initialize the class.
	 */
	public function init() {
		$this->redirect_uri = home_url( '/wp-json/wpmudev/v1/drive/callback' );
		$this->setup_google_client();

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Setup Google Client.
	 */
	private function setup_google_client() {
		$auth_creds = get_option( 'wpmudev_plugin_tests_auth', array() );
		
		if ( empty( $auth_creds['client_id'] ) || empty( $auth_creds['client_secret'] ) ) {
			return;
		}

		// Decrypt client secret if it's encrypted
		$client_secret = $auth_creds['client_secret'];
		if ( ! empty( $auth_creds['encrypted'] ) && $auth_creds['encrypted'] === true ) {
			$client_secret = $this->decrypt_data( $client_secret );
		}

		$this->client = new Google_Client();
		$this->client->setClientId( $auth_creds['client_id'] );
		$this->client->setClientSecret( $client_secret );
		$this->client->setRedirectUri( $this->redirect_uri );
		$this->client->setScopes( $this->scopes );
		$this->client->setAccessType( 'offline' );
		$this->client->setPrompt( 'consent' );

		// Set access token if available
		$access_token = get_option( 'wpmudev_drive_access_token', '' );
		if ( ! empty( $access_token ) ) {
			$this->client->setAccessToken( $access_token );
		}

		$this->drive_service = new Google_Service_Drive( $this->client );
	}

	/**
	 * Register REST API routes.
	 */
	public function register_routes() {
		// Save credentials endpoint
		register_rest_route(
			'wpmudev/v1/drive',
			'/save-credentials',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_credentials' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'client_id'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_client_id' ),
					),
					'client_secret' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => array( $this, 'validate_client_secret' ),
					),
				),
			)
		);

		// Authentication endpoint
		register_rest_route(
			'wpmudev/v1/drive',
			'/auth',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_auth' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// OAuth callback (no permission check - Google redirects here)
		register_rest_route(
			'wpmudev/v1/drive',
			'/callback',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_callback' ),
				'permission_callback' => '__return_true',
			)
		);

		// List files
		register_rest_route(
			'wpmudev/v1/drive',
			'/files',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_files' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Upload file
		register_rest_route(
			'wpmudev/v1/drive',
			'/upload',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'upload_file' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Download file
		register_rest_route(
			'wpmudev/v1/drive',
			'/download',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'download_file' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'file_id' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Create folder
		register_rest_route(
			'wpmudev/v1/drive',
			'/create-folder',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_folder' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'name' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Check if current user has admin permissions.
	 *
	 * @return bool|WP_Error
	 */
	public function check_admin_permissions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to perform this action.', 'wpmudev-plugin-test' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Validate Client ID format.
	 *
	 * @param string $value The client ID value.
	 * @return bool|WP_Error
	 */
	public function validate_client_id( $value ) {
		if ( empty( $value ) || ! is_string( $value ) ) {
			return new WP_Error(
				'invalid_client_id',
				__( 'Client ID is required and must be a valid string.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		// Google Client IDs typically end with .apps.googleusercontent.com
		if ( ! preg_match( '/^[a-zA-Z0-9\-_]+\.apps\.googleusercontent\.com$/', $value ) ) {
			return new WP_Error(
				'invalid_client_id_format',
				__( 'Client ID format is invalid. It should end with .apps.googleusercontent.com', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Validate Client Secret format.
	 *
	 * @param string $value The client secret value.
	 * @return bool|WP_Error
	 */
	public function validate_client_secret( $value ) {
		if ( empty( $value ) || ! is_string( $value ) ) {
			return new WP_Error(
				'invalid_client_secret',
				__( 'Client Secret is required and must be a valid string.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		// Google Client Secrets are typically 24-36 characters alphanumeric with hyphens/underscores
		if ( strlen( $value ) < 20 || strlen( $value ) > 50 ) {
			return new WP_Error(
				'invalid_client_secret_length',
				__( 'Client Secret length is invalid.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Encrypt sensitive data (bonus feature).
	 *
	 * @param string $data Data to encrypt.
	 * @return string Encrypted data.
	 */
	private function encrypt_data( $data ) {
		// Use WordPress salts for encryption key
		$key = wp_salt( 'auth' );

		// Check if OpenSSL is available
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );
			$iv        = openssl_random_pseudo_bytes( $iv_length );
			$encrypted = openssl_encrypt( $data, 'aes-256-cbc', $key, 0, $iv );

			// Return base64 encoded string with IV prepended
			return base64_encode( $iv . $encrypted );
		}

		// Fallback to base64 encoding (not secure but better than plain text)
		return base64_encode( $data );
	}

	/**
	 * Decrypt sensitive data.
	 *
	 * @param string $encrypted Encrypted data.
	 * @return string Decrypted data.
	 */
	private function decrypt_data( $encrypted ) {
		$key = wp_salt( 'auth' );

		// Check if OpenSSL is available
		if ( function_exists( 'openssl_decrypt' ) ) {
			$data      = base64_decode( $encrypted );
			$iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );
			$iv        = substr( $data, 0, $iv_length );
			$encrypted = substr( $data, $iv_length );

			return openssl_decrypt( $encrypted, 'aes-256-cbc', $key, 0, $iv );
		}

		// Fallback for base64 encoded data
		return base64_decode( $encrypted );
	}

	/**
	 * Save Google OAuth credentials.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_credentials( WP_REST_Request $request ) {
		// Get sanitized and validated parameters
		$client_id     = $request->get_param( 'client_id' );
		$client_secret = $request->get_param( 'client_secret' );

		// Additional security check
		if ( empty( $client_id ) || empty( $client_secret ) ) {
			return new WP_Error(
				'missing_credentials',
				__( 'Both Client ID and Client Secret are required.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		// Encrypt credentials (bonus feature)
		$encrypted_client_secret = $this->encrypt_data( $client_secret );

		// Prepare credentials array
		$credentials = array(
			'client_id'     => $client_id,
			'client_secret' => $encrypted_client_secret,
			'encrypted'     => true,
			'updated_at'    => current_time( 'mysql' ),
			'updated_by'    => get_current_user_id(),
		);

		// Save credentials
		$updated = update_option( 'wpmudev_plugin_tests_auth', $credentials );

		if ( ! $updated && get_option( 'wpmudev_plugin_tests_auth' ) !== $credentials ) {
			return new WP_Error(
				'save_failed',
				__( 'Failed to save credentials. Please try again.', 'wpmudev-plugin-test' ),
				array( 'status' => 500 )
			);
		}

		// Clear any existing tokens as credentials have changed
		delete_option( 'wpmudev_drive_access_token' );
		delete_option( 'wpmudev_drive_refresh_token' );
		delete_option( 'wpmudev_drive_token_expires' );

		// Reinitialize Google Client with new credentials
		$this->setup_google_client();

		// Log the action
		do_action( 'wpmudev_plugin_test_credentials_saved', $client_id, get_current_user_id() );

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Credentials saved successfully.', 'wpmudev-plugin-test' ),
			),
			200
		);
	}

	/**
	 * Start Google OAuth flow.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start_auth( WP_REST_Request $request ) {
		if ( ! $this->client ) {
			return new WP_Error(
				'missing_credentials',
				__( 'Google OAuth credentials not configured. Please save your credentials first.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		try {
			// Generate a state token for CSRF protection
			$state = wp_generate_password( 32, false );
			set_transient( 'wpmudev_drive_oauth_state_' . get_current_user_id(), $state, 600 ); // 10 minutes

			// Generate authorization URL
			$auth_url = $this->client->createAuthUrl();
			
			// Add state parameter for security
			$auth_url .= '&state=' . $state;

			// Log the authentication attempt
			do_action( 'wpmudev_plugin_test_auth_started', get_current_user_id() );

			return new WP_REST_Response(
				array(
					'success'  => true,
					'auth_url' => $auth_url,
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_Error(
				'auth_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to generate authentication URL: %s', 'wpmudev-plugin-test' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Handle OAuth callback.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return void
	 */
	public function handle_callback( WP_REST_Request $request ) {
		$code  = $request->get_param( 'code' );
		$state = $request->get_param( 'state' );
		$error = $request->get_param( 'error' );

		// Handle OAuth errors
		if ( ! empty( $error ) ) {
			wp_die(
				sprintf(
					/* translators: %s: Error message */
					esc_html__( 'Google OAuth Error: %s', 'wpmudev-plugin-test' ),
					esc_html( $error )
				)
			);
		}

		// Validate authorization code
		if ( empty( $code ) ) {
			wp_die( esc_html__( 'Authorization code not received', 'wpmudev-plugin-test' ) );
		}

		// Verify state token for CSRF protection
		// Note: In a real implementation, you would check this against all active admin users
		// For simplicity, we're checking transients that may exist
		$valid_state = false;
		foreach ( get_users( array( 'role' => 'administrator' ) ) as $user ) {
			$stored_state = get_transient( 'wpmudev_drive_oauth_state_' . $user->ID );
			if ( $stored_state && $stored_state === $state ) {
				$valid_state = true;
				delete_transient( 'wpmudev_drive_oauth_state_' . $user->ID );
				break;
			}
		}

		if ( ! $valid_state && ! empty( $state ) ) {
			wp_die( esc_html__( 'Invalid state parameter. Possible CSRF attack detected.', 'wpmudev-plugin-test' ) );
		}

		if ( ! $this->client ) {
			wp_die( esc_html__( 'Google Client not initialized', 'wpmudev-plugin-test' ) );
		}

		try {
			// Exchange authorization code for access token
			$access_token = $this->client->fetchAccessTokenWithAuthCode( $code );

			// Check for errors in token response
			if ( array_key_exists( 'error', $access_token ) ) {
				throw new Exception( $access_token['error_description'] ?? $access_token['error'] );
			}

			// Store access token
			update_option( 'wpmudev_drive_access_token', wp_json_encode( $access_token ) );

			// Store refresh token if provided
			if ( isset( $access_token['refresh_token'] ) ) {
				update_option( 'wpmudev_drive_refresh_token', $access_token['refresh_token'] );
			}

			// Calculate and store token expiration time
			$expires_in = isset( $access_token['expires_in'] ) ? absint( $access_token['expires_in'] ) : 3600;
			$expires_at = time() + $expires_in;
			update_option( 'wpmudev_drive_token_expires', $expires_at );

			// Log successful authentication
			do_action( 'wpmudev_plugin_test_auth_success', get_current_user_id() );

			// Redirect back to admin page with success message
			wp_safe_redirect( admin_url( 'admin.php?page=wpmudev_plugintest_drive&auth=success' ) );
			exit;

		} catch ( Exception $e ) {
			// Log the error
			do_action( 'wpmudev_plugin_test_auth_failed', $e->getMessage() );

			wp_die(
				sprintf(
					/* translators: %s: Error message */
					esc_html__( 'Failed to get access token: %s', 'wpmudev-plugin-test' ),
					esc_html( $e->getMessage() )
				)
			);
		}
	}

	/**
	 * Ensure we have a valid access token.
	 *
	 * @return bool
	 */
	private function ensure_valid_token() {
		if ( ! $this->client ) {
			return false;
		}

		// Check if token is expired and refresh if needed
		if ( $this->client->isAccessTokenExpired() ) {
			$refresh_token = get_option( 'wpmudev_drive_refresh_token' );
			
			if ( empty( $refresh_token ) ) {
				return false;
			}

			try {
				$new_token = $this->client->fetchAccessTokenWithRefreshToken( $refresh_token );
				
				if ( array_key_exists( 'error', $new_token ) ) {
					// Clear invalid tokens
					delete_option( 'wpmudev_drive_access_token' );
					delete_option( 'wpmudev_drive_refresh_token' );
					delete_option( 'wpmudev_drive_token_expires' );
					return false;
				}

				// Store new access token
				update_option( 'wpmudev_drive_access_token', wp_json_encode( $new_token ) );
				
				// Calculate and store new expiration time
				$expires_in = isset( $new_token['expires_in'] ) ? absint( $new_token['expires_in'] ) : 3600;
				$expires_at = time() + $expires_in;
				update_option( 'wpmudev_drive_token_expires', $expires_at );
				
				// Update refresh token if a new one is provided
				if ( isset( $new_token['refresh_token'] ) ) {
					update_option( 'wpmudev_drive_refresh_token', $new_token['refresh_token'] );
				}
				
				return true;
			} catch ( Exception $e ) {
				// Log the error
				do_action( 'wpmudev_plugin_test_token_refresh_failed', $e->getMessage() );
				return false;
			}
		}

		return true;
	}

	/**
	 * List files in Google Drive.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_files( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error(
				'no_access_token',
				__( 'Not authenticated with Google Drive. Please authenticate first.', 'wpmudev-plugin-test' ),
				array( 'status' => 401 )
			);
		}

		try {
			// Get pagination parameters
			$page_size  = $request->get_param( 'page_size' ) ? absint( $request->get_param( 'page_size' ) ) : 20;
			$page_token = $request->get_param( 'page_token' ) ? sanitize_text_field( $request->get_param( 'page_token' ) ) : '';
			
			// Get query parameters
			$query = $request->get_param( 'query' ) ? sanitize_text_field( $request->get_param( 'query' ) ) : 'trashed=false';
			
			// Limit page size to reasonable maximum
			$page_size = min( $page_size, 100 );

			$options = array(
				'pageSize' => $page_size,
				'q'        => $query,
				'fields'   => 'nextPageToken, files(id, name, mimeType, size, modifiedTime, webViewLink, createdTime)',
				'orderBy'  => 'modifiedTime desc',
			);

			// Add page token if provided
			if ( ! empty( $page_token ) ) {
				$options['pageToken'] = $page_token;
			}

			$results = $this->drive_service->files->listFiles( $options );
			$files   = $results->getFiles();

			$file_list = array();
			foreach ( $files as $file ) {
				$file_list[] = array(
					'id'           => $file->getId(),
					'name'         => $file->getName(),
					'mimeType'     => $file->getMimeType(),
					'size'         => $file->getSize(),
					'modifiedTime' => $file->getModifiedTime(),
					'createdTime'  => $file->getCreatedTime(),
					'webViewLink'  => $file->getWebViewLink(),
				);
			}

			return new WP_REST_Response(
				array(
					'success'       => true,
					'files'         => $file_list,
					'nextPageToken' => $results->getNextPageToken(),
					'count'         => count( $file_list ),
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_Error(
				'api_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to list files: %s', 'wpmudev-plugin-test' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Upload file to Google Drive.
	 *
	 * @param WP_REST_Request $request The REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_file( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error(
				'no_access_token',
				__( 'Not authenticated with Google Drive. Please authenticate first.', 'wpmudev-plugin-test' ),
				array( 'status' => 401 )
			);
		}

		$files = $request->get_file_params();
		
		if ( empty( $files['file'] ) ) {
			return new WP_Error(
				'no_file',
				__( 'No file provided for upload.', 'wpmudev-plugin-test' ),
				array( 'status' => 400 )
			);
		}

		$file = $files['file'];
		
		// Check for upload errors
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			$error_message = $this->get_upload_error_message( $file['error'] );
			return new WP_Error( 'upload_error', $error_message, array( 'status' => 400 ) );
		}

		// Validate file size (max 100MB)
		$max_size = 100 * 1024 * 1024; // 100MB
		if ( $file['size'] > $max_size ) {
			return new WP_Error(
				'file_too_large',
				sprintf(
					/* translators: %s: Maximum file size */
					__( 'File is too large. Maximum size is %s.', 'wpmudev-plugin-test' ),
					size_format( $max_size )
				),
				array( 'status' => 400 )
			);
		}

		// Validate mime type (basic check)
		$allowed_types = apply_filters( 'wpmudev_plugin_test_allowed_upload_types', array(
			// Images
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
			'image/svg+xml',
			// Documents
			'application/pdf',
			'application/msword',
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'application/vnd.ms-excel',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'application/vnd.ms-powerpoint',
			'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			// Text
			'text/plain',
			'text/csv',
			'text/html',
			'text/css',
			'text/javascript',
			// Archives
			'application/zip',
			'application/x-zip-compressed',
			'application/x-rar-compressed',
			'application/x-tar',
			'application/gzip',
			'application/x-7z-compressed',
			// Other common types
			'application/json',
			'application/xml',
			'text/xml',
			'application/octet-stream',
		) );

		// Check if allowed types filter is applied, if not allow all
		if ( ! empty( $allowed_types ) && ! in_array( $file['type'], $allowed_types, true ) ) {
			return new WP_Error(
				'invalid_file_type',
				sprintf(
					/* translators: %s: File type */
					__( 'File type "%s" is not allowed.', 'wpmudev-plugin-test' ),
					$file['type']
				),
				array( 'status' => 400 )
			);
		}

		// Sanitize filename
		$filename = sanitize_file_name( $file['name'] );

		try {
			// Create file metadata
			$drive_file = new Google_Service_Drive_DriveFile();
			$drive_file->setName( $filename );

			// Get file content
			$file_content = file_get_contents( $file['tmp_name'] );
			
			if ( false === $file_content ) {
				throw new Exception( __( 'Failed to read uploaded file.', 'wpmudev-plugin-test' ) );
			}

			// Upload file
			$result = $this->drive_service->files->create(
				$drive_file,
				array(
					'data'       => $file_content,
					'mimeType'   => $file['type'],
					'uploadType' => 'multipart',
					'fields'     => 'id, name, mimeType, size, webViewLink, createdTime',
				)
			);

			// Clean up
			unset( $file_content );

			// Log successful upload
			do_action( 'wpmudev_plugin_test_file_uploaded', $result->getId(), $filename, get_current_user_id() );

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'File uploaded successfully.', 'wpmudev-plugin-test' ),
					'file'    => array(
						'id'          => $result->getId(),
						'name'        => $result->getName(),
						'mimeType'    => $result->getMimeType(),
						'size'        => $result->getSize(),
						'webViewLink' => $result->getWebViewLink(),
						'createdTime' => $result->getCreatedTime(),
					),
				),
				201
			);

		} catch ( Exception $e ) {
			// Log the error
			do_action( 'wpmudev_plugin_test_upload_failed', $filename, $e->getMessage() );

			return new WP_Error(
				'upload_failed',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to upload file: %s', 'wpmudev-plugin-test' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get human-readable upload error message.
	 *
	 * @param int $error_code PHP upload error code.
	 * @return string Error message.
	 */
	private function get_upload_error_message( $error_code ) {
		$upload_errors = array(
			UPLOAD_ERR_INI_SIZE   => __( 'The uploaded file exceeds the upload_max_filesize directive in php.ini.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_FORM_SIZE  => __( 'The uploaded file exceeds the MAX_FILE_SIZE directive in the HTML form.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_PARTIAL    => __( 'The uploaded file was only partially uploaded.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_NO_FILE    => __( 'No file was uploaded.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_NO_TMP_DIR => __( 'Missing a temporary folder.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_CANT_WRITE => __( 'Failed to write file to disk.', 'wpmudev-plugin-test' ),
			UPLOAD_ERR_EXTENSION  => __( 'A PHP extension stopped the file upload.', 'wpmudev-plugin-test' ),
		);

		return isset( $upload_errors[ $error_code ] ) 
			? $upload_errors[ $error_code ] 
			: __( 'Unknown upload error.', 'wpmudev-plugin-test' );
	}

	/**
	 * Download file from Google Drive.
	 */
	public function download_file( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', __( 'Not authenticated with Google Drive. Please authenticate first.', 'wpmudev-plugin-test' ), array( 'status' => 401 ) );
		}

		$file_id = $request->get_param( 'file_id' );
		
		if ( empty( $file_id ) ) {
			return new WP_Error( 'missing_file_id', __( 'File ID is required.', 'wpmudev-plugin-test' ), array( 'status' => 400 ) );
		}

		try {
			// Get file metadata
			$file = $this->drive_service->files->get( $file_id, array(
				'fields' => 'id,name,mimeType,size',
			) );

			$mime_type = $file->getMimeType();
			$file_name = $file->getName();
			
			// Check if it's a Google Apps file (Docs, Sheets, Slides, etc.)
			$google_apps_types = array(
				'application/vnd.google-apps.document'     => array( 'mimeType' => 'application/pdf', 'extension' => '.pdf' ),
				'application/vnd.google-apps.spreadsheet'  => array( 'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'extension' => '.xlsx' ),
				'application/vnd.google-apps.presentation' => array( 'mimeType' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'extension' => '.pptx' ),
				'application/vnd.google-apps.drawing'      => array( 'mimeType' => 'application/pdf', 'extension' => '.pdf' ),
			);

			if ( isset( $google_apps_types[ $mime_type ] ) ) {
				// It's a Google Apps file - use export instead of download
				$export_format = $google_apps_types[ $mime_type ];
				$response = $this->drive_service->files->export( $file_id, $export_format['mimeType'], array( 'alt' => 'media' ) );
				
				// Update filename with correct extension if needed
				if ( ! preg_match( '/\.' . preg_quote( ltrim( $export_format['extension'], '.' ), '/' ) . '$/', $file_name ) ) {
					$file_name .= $export_format['extension'];
				}
				
				$mime_type = $export_format['mimeType'];
			} else {
				// Regular file - use standard download
				$response = $this->drive_service->files->get( $file_id, array(
					'alt' => 'media',
				) );
			}

			// Get content from the HTTP client response
			$content = $response->getBody();
			
			// Handle different response body types
			if ( is_resource( $content ) ) {
				$content = stream_get_contents( $content );
			} elseif ( is_object( $content ) && method_exists( $content, 'getContents' ) ) {
				$content = $content->getContents();
			} elseif ( is_object( $content ) && method_exists( $content, '__toString' ) ) {
				$content = (string) $content;
			}

			if ( empty( $content ) && $content !== '0' ) {
				throw new Exception( __( 'Failed to read file content from Google Drive.', 'wpmudev-plugin-test' ) );
			}

			// Log successful download
			do_action( 'wpmudev_plugin_test_file_downloaded', $file_id, $file_name, get_current_user_id() );

			// Return file content as base64 for JSON response
			return new WP_REST_Response( array(
				'success'  => true,
				'content'  => base64_encode( $content ),
				'filename' => $file_name,
				'mimeType' => $mime_type,
				'size'     => strlen( $content ),
			), 200 );

		} catch ( Exception $e ) {
			// Log the error
			do_action( 'wpmudev_plugin_test_download_failed', $file_id, $e->getMessage() );
			
			return new WP_Error(
				'download_failed',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to download file: %s', 'wpmudev-plugin-test' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Create folder in Google Drive.
	 */
	public function create_folder( WP_REST_Request $request ) {
		if ( ! $this->ensure_valid_token() ) {
			return new WP_Error( 'no_access_token', 'Not authenticated with Google Drive', array( 'status' => 401 ) );
		}

		$name = $request->get_param( 'name' );
		
		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', 'Folder name is required', array( 'status' => 400 ) );
		}

		try {
			$folder = new Google_Service_Drive_DriveFile();
			$folder->setName( sanitize_text_field( $name ) );
			$folder->setMimeType( 'application/vnd.google-apps.folder' );

			$result = $this->drive_service->files->create( $folder, array(
				'fields' => 'id,name,mimeType,webViewLink',
			) );

			return new WP_REST_Response( array(
				'success' => true,
				'folder'  => array(
					'id'          => $result->getId(),
					'name'        => $result->getName(),
					'mimeType'    => $result->getMimeType(),
					'webViewLink' => $result->getWebViewLink(),
				),
			) );

		} catch ( Exception $e ) {
			return new WP_Error( 'create_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}
}