# WPMUDEV Plugin Test - Complete Implementation Guide

## Table of Contents

1. [Overview](#overview)
2. [Plugin Architecture](#plugin-architecture)
3. [How the Plugin Works](#how-the-plugin-works)
4. [Implementation Tasks](#implementation-tasks)
5. [Setup Instructions](#setup-instructions)
6. [Technical Documentation](#technical-documentation)

---

## Overview

**WPMUDEV Plugin Test** is a WordPress plugin designed to integrate Google Drive functionality into WordPress admin dashboard. It demonstrates advanced WordPress plugin development skills including:

- React-based admin interfaces
- REST API development
- OAuth 2.0 authentication
- Background processing
- WP-CLI commands
- Composer dependency management
- Unit testing

---

## Plugin Architecture

### Directory Structure

```
wpmudev-plugin-test/
├── wpmudev-plugin-test.php          # Main plugin file (entry point)
├── core/                             # Core framework classes
│   ├── class-base.php               # Base abstract class (Singleton pattern)
│   ├── class-loader.php             # Plugin bootstrapper
│   ├── class-singleton.php          # Singleton implementation
│   └── class-endpoint.php           # REST API base class
├── app/                             # Application layer
│   ├── admin-pages/                 # Admin page controllers
│   │   └── class-googledrive-settings.php  # Google Drive admin page
│   └── endpoints/                   # REST API endpoints
│       └── v1/
│           └── class-googledrive-rest.php  # Google Drive API endpoints
├── src/                             # React source files (uncompiled)
│   └── googledrive-page/
│       ├── main.jsx                 # React component for Google Drive interface
│       └── scss/style.scss          # Styling
├── assets/                          # Compiled assets (generated)
│   ├── js/drivetestpage.min.js     # Compiled React bundle
│   └── css/drivetestpage.min.css   # Compiled CSS
├── languages/                       # Translation files
├── tests/                          # PHPUnit tests
├── vendor/                         # Composer dependencies
└── node_modules/                   # NPM dependencies
```

### Key Technologies

1. **Backend (PHP)**

   - WordPress Plugin API
   - REST API (WP_REST_Controller)
   - Google API PHP Client (`google/apiclient`)
   - Composer for dependency management
   - WP-CLI for command-line tools

2. **Frontend (React)**

   - React 18 (via @wordpress/element)
   - WordPress Components (@wordpress/components)
   - WordPress i18n for translations
   - Shared UI library (@wpmudev/shared-ui)

3. **Build Tools**
   - Webpack 5 (module bundling)
   - Babel (ES6+ transpilation)
   - Sass (CSS preprocessing)
   - Grunt (build automation)

---

## How the Plugin Works

### Step-by-Step Functionality Flow

#### Phase 1: Plugin Initialization

1. **WordPress Loads the Plugin**

   - File: `wpmudev-plugin-test.php`
   - Defines plugin constants (paths, versions, URLs)
   - Loads Composer autoloader for dependencies
   - Registers `init` action hook

2. **Singleton Instance Creation**

   - `WPMUDEV_PluginTest::get_instance()->load()` is called
   - Loads text domain for translations
   - Initializes `WPMUDEV\PluginTest\Loader` singleton

3. **Loader Bootstraps the Plugin**
   - File: `core/class-loader.php`
   - Checks PHP version (>= 7.4) and WP version (>= 6.1)
   - Initializes admin pages and REST endpoints:
     - `Google_Drive::instance()->init()` - Admin page
     - `Drive_API::instance()->init()` - REST API endpoints

#### Phase 2: Admin Interface Setup

4. **Google Drive Admin Page Registration**

   - File: `app/admin-pages/class-googledrive-settings.php`
   - **Action**: `admin_menu` hook
   - Creates menu item: "Google Drive Test" with cloud icon
   - Menu position: 7 (below Settings)
   - Capability required: `manage_options`

5. **Asset Preparation**

   - **Action**: `load-{$page}` hook (fires before page renders)
   - Prepares script handles and dependencies
   - Localizes JavaScript with configuration:
     ```php
     wpmudevDriveTest = {
         dom_element_id: "wpmudev_plugintest_drive_main_wrap-{version}",
         restEndpointSave: "wpmudev/v1/drive/save-credentials",
         restEndpointAuth: "wpmudev/v1/drive/auth",
         restEndpointFiles: "wpmudev/v1/drive/files",
         restEndpointUpload: "wpmudev/v1/drive/upload",
         restEndpointDownload: "wpmudev/v1/drive/download",
         restEndpointCreate: "wpmudev/v1/drive/create-folder",
         nonce: wp_create_nonce('wp_rest'),
         authStatus: boolean,
         redirectUri: "https://yoursite.com/wp-json/wpmudev/v1/drive/callback",
         hasCredentials: boolean
     }
     ```

6. **Assets Enqueued**

   - **Action**: `admin_enqueue_scripts` hook
   - Enqueues React bundle: `drivetestpage.min.js`
   - Enqueues stylesheet: `drivetestpage.min.css`
   - Dependencies: react, wp-element, wp-i18n, wp-components

7. **Page Renders**
   - Outputs single div: `<div id="wpmudev_plugintest_drive_main_wrap-{version}"></div>`
   - React takes over and mounts the application

#### Phase 3: React Application Flow

8. **React Component Initialization**

   - File: `src/googledrive-page/main.jsx`
   - Finds DOM element using `window.wpmudevDriveTest.dom_element_id`
   - Creates React root and renders `WPMUDEV_DriveTest` component

9. **State Management**

   ```javascript
   const [isAuthenticated, setIsAuthenticated] = useState(authStatus);
   const [hasCredentials, setHasCredentials] = useState(hasCredentials);
   const [showCredentials, setShowCredentials] = useState(!hasCredentials);
   const [files, setFiles] = useState([]);
   const [uploadFile, setUploadFile] = useState(null);
   const [folderName, setFolderName] = useState("");
   const [notice, setNotice] = useState({ message: "", type: "" });
   ```

10. **Conditional Rendering Logic**
    ```
    if (showCredentials) {
        → Show Credentials Form (Client ID, Client Secret)
    } else if (!isAuthenticated) {
        → Show Authentication Button
    } else {
        → Show Main Interface (Upload, Create Folder, Files List)
    }
    ```

#### Phase 4: Google Drive Integration Workflow

**Step 1: Save Credentials**

11. User enters Google OAuth credentials

    - Client ID from Google Cloud Console
    - Client Secret from Google Cloud Console
    - Required redirect URI: `{site_url}/wp-json/wpmudev/v1/drive/callback`

12. Frontend sends POST request to `/wp-json/wpmudev/v1/drive/save-credentials`

    ```javascript
    fetch(restUrl + "save-credentials", {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-WP-Nonce": nonce,
      },
      body: JSON.stringify({
        client_id: "...",
        client_secret: "...",
      }),
    });
    ```

13. Backend saves credentials
    - File: `app/endpoints/v1/class-googledrive-rest.php`
    - Validates and sanitizes input
    - Stores in WordPress options: `wpmudev_plugin_tests_auth`
    - Reinitializes Google Client with new credentials

**Step 2: OAuth Authentication**

14. User clicks "Authenticate with Google Drive"

15. Frontend sends POST to `/wp-json/wpmudev/v1/drive/auth`

16. Backend generates Google OAuth URL

    - Creates authorization URL with:
      - Client ID and Secret
      - Redirect URI
      - Scopes: `drive.file`, `drive.readonly`
      - Access type: offline
      - Prompt: consent
    - Returns URL to frontend

17. Frontend redirects user to Google OAuth page

    - User signs in with Google account
    - User grants permissions
    - Google redirects back to: `{site}/wp-json/wpmudev/v1/drive/callback?code={auth_code}&state={state}`

18. Backend handles OAuth callback
    - Extracts authorization code
    - Exchanges code for access token and refresh token
    - Stores tokens in WordPress options:
      - `wpmudev_drive_access_token`
      - `wpmudev_drive_refresh_token`
      - `wpmudev_drive_token_expires`
    - Redirects to admin page with success message

**Step 3: Token Management**

19. Token validation on each API request
    - Method: `ensure_valid_token()`
    - Checks if token is expired
    - If expired, uses refresh token to get new access token
    - Updates stored access token

**Step 4: File Operations**

20. **List Files**

    - GET request to `/wp-json/wpmudev/v1/drive/files`
    - Backend calls Google Drive API: `files->listFiles()`
    - Returns array of files with metadata:
      - id, name, mimeType, size, modifiedTime, webViewLink

21. **Upload File**

    - User selects file from computer
    - POST multipart request to `/wp-json/wpmudev/v1/drive/upload`
    - Backend:
      - Validates file
      - Creates Google_Service_Drive_DriveFile object
      - Uploads to Google Drive
      - Returns file metadata
    - Frontend refreshes file list

22. **Create Folder**

    - User enters folder name
    - POST request to `/wp-json/wpmudev/v1/drive/create-folder`
    - Backend:
      - Creates folder with mimeType: `application/vnd.google-apps.folder`
      - Returns folder metadata
    - Frontend refreshes file list

23. **Download File**
    - User clicks download button
    - GET request to `/wp-json/wpmudev/v1/drive/download?file_id={id}`
    - Backend:
      - Fetches file content from Google Drive
      - Returns base64-encoded content
    - Frontend decodes and triggers browser download

#### Phase 5: REST API Architecture

24. **REST Route Registration**

    - Hook: `rest_api_init`
    - Namespace: `wpmudev/v1/drive`
    - Routes:
      ```
      POST   /drive/save-credentials
      POST   /drive/auth
      GET    /drive/callback
      GET    /drive/files
      POST   /drive/upload
      GET    /drive/download?file_id=
      POST   /drive/create-folder
      ```

25. **Authentication & Permissions**

    - Uses WordPress nonce verification
    - Checks `manage_options` capability
    - Validates current user permissions

26. **Error Handling**
    - Returns WP_Error objects with:
      - Error code
      - Error message
      - HTTP status code
    - Frontend displays errors in Notice components

#### Phase 6: Google API Client Integration

27. **Google Client Setup**

    ```php
    $client = new Google_Client();
    $client->setClientId($client_id);
    $client->setClientSecret($client_secret);
    $client->setRedirectUri($redirect_uri);
    $client->setScopes([
        Google_Service_Drive::DRIVE_FILE,      // Create and manage own files
        Google_Service_Drive::DRIVE_READONLY    // Read all files
    ]);
    $client->setAccessType('offline');  // Get refresh token
    $client->setPrompt('consent');      // Force consent screen
    ```

28. **Drive Service Usage**

    ```php
    $drive_service = new Google_Service_Drive($client);

    // List files
    $results = $drive_service->files->listFiles($options);

    // Upload file
    $drive_service->files->create($fileMetadata, $uploadOptions);

    // Get file
    $drive_service->files->get($fileId, $options);
    ```

---

## Implementation Tasks

### Current Status: INCOMPLETE

The plugin has the basic structure in place but requires implementation of key functionality:

### ❌ Missing Implementations

#### 1. **Package Optimization (Question 1)**

- **Problem**: Build zip file is too large
- **Solution Needed**: Exclude vendor dependencies from build, use PHP Scoper

#### 2. **React Frontend (Question 2)**

- **Missing**:
  - i18n implementation (translatable strings)
  - Credentials save functionality
  - OAuth authentication flow
  - File upload with progress
  - Folder creation
  - File list with download buttons
- **Files**: `src/googledrive-page/main.jsx`

#### 3. **Backend: Save Credentials Endpoint (Question 3)**

- **Missing**:
  - Request validation
  - Sanitization
  - Permission checks
  - Encryption (bonus)
- **Files**: `app/endpoints/v1/class-googledrive-rest.php::save_credentials()`

#### 4. **Backend: OAuth Flow (Question 4)**

- **Missing**:
  - Generate auth URL
  - Handle callback properly
  - Token storage and refresh
- **Files**: `app/endpoints/v1/class-googledrive-rest.php::start_auth()`, `handle_callback()`

#### 5. **Backend: Files List (Question 5)**

- **Missing**:
  - Return actual file data
  - Pagination support
- **Files**: `app/endpoints/v1/class-googledrive-rest.php::list_files()`

#### 6. **Backend: File Upload (Question 6)**

- **Current**: Basic implementation exists
- **Needs**: Enhanced validation, error handling

#### 7. **Posts Maintenance Page (Question 7)**

- **Missing**: Entire admin page and functionality
- **Needs**:
  - New admin page class
  - Scan posts button
  - Update post meta: `wpmudev_test_last_scan`
  - Background processing
  - Daily cron job

#### 8. **WP-CLI Command (Question 8)**

- **Missing**: Entire WP-CLI integration
- **Command**: `wp wpmudev-test scan-posts`

#### 9. **Dependency Management (Question 9)**

- **Missing**: PHP-Scoper configuration
- **Needs**: Prevent conflicts with other plugins

#### 10. **Unit Tests (Question 10)**

- **Missing**: Comprehensive test coverage
- **Files**: `tests/` directory

---

## Setup Instructions

### Prerequisites

- PHP 7.4 or higher
- WordPress 6.1 or higher
- Composer installed
- Node.js and npm installed
- Google Cloud Project with Drive API enabled

### Installation Steps

1. **Clone/Download Plugin**

   ```bash
   cd /path/to/wordpress/wp-content/plugins/
   # Extract or clone the plugin
   ```

2. **Install PHP Dependencies**

   ```bash
   cd wpmudev-plugin-test
   composer install
   ```

3. **Install Node Dependencies**

   ```bash
   npm install
   ```

4. **Build Assets**

   ```bash
   # Development (with watch)
   npm run watch

   # Production
   npm run compile
   ```

5. **Activate Plugin**

   - Go to WordPress admin → Plugins
   - Activate "WPMU DEV Plugin Test"

6. **Configure Google OAuth**

   - Go to [Google Cloud Console](https://console.cloud.google.com/)
   - Create new project or select existing
   - Enable Google Drive API
   - Create OAuth 2.0 credentials
   - Add authorized redirect URI: `https://yoursite.com/wp-json/wpmudev/v1/drive/callback`
   - Copy Client ID and Client Secret

7. **Configure Plugin**
   - Go to WordPress admin → Google Drive Test
   - Enter Client ID and Client Secret
   - Click "Authenticate with Google Drive"
   - Grant permissions
   - Start using the plugin!

---

## Technical Documentation

### Data Storage

**WordPress Options Table**

```sql
-- Credentials
wpmudev_plugin_tests_auth = {
    "client_id": "xxx.apps.googleusercontent.com",
    "client_secret": "xxx"
}

-- Access Token
wpmudev_drive_access_token = "ya29.xxx"

-- Refresh Token
wpmudev_drive_refresh_token = "1//xxx"

-- Token Expiration (Unix timestamp)
wpmudev_drive_token_expires = 1234567890

-- Posts Maintenance Meta (per post)
Post Meta Key: wpmudev_test_last_scan
Post Meta Value: Unix timestamp
```

### API Endpoints Reference

| Endpoint                             | Method | Purpose                  | Auth Required |
| ------------------------------------ | ------ | ------------------------ | ------------- |
| `/wpmudev/v1/drive/save-credentials` | POST   | Save OAuth credentials   | ✅            |
| `/wpmudev/v1/drive/auth`             | POST   | Start OAuth flow         | ✅            |
| `/wpmudev/v1/drive/callback`         | GET    | OAuth callback handler   | ❌            |
| `/wpmudev/v1/drive/files`            | GET    | List Drive files         | ✅            |
| `/wpmudev/v1/drive/upload`           | POST   | Upload file to Drive     | ✅            |
| `/wpmudev/v1/drive/download`         | GET    | Download file from Drive | ✅            |
| `/wpmudev/v1/drive/create-folder`    | POST   | Create Drive folder      | ✅            |

### Security Considerations

1. **Nonce Verification**: All REST requests use WordPress nonces
2. **Capability Checks**: `manage_options` required for all operations
3. **Sanitization**: All inputs sanitized with `sanitize_text_field()`
4. **Validation**: File uploads validated for type and size
5. **Encryption**: Credentials should be encrypted (bonus task)
6. **HTTPS**: OAuth requires HTTPS in production
7. **Token Storage**: Tokens stored in WordPress options (private)

### Performance Considerations

1. **Background Processing**: Long-running tasks should use Action Scheduler
2. **Pagination**: File lists should be paginated
3. **Caching**: Consider transient caching for file lists
4. **Token Refresh**: Automatic refresh prevents re-authentication

### WordPress Coding Standards

- **PSR-4 Autoloading**: Classes organized by namespace
- **WPCS Compliant**: Follows WordPress Coding Standards
- **Hooks**: Uses proper action and filter hooks
- **Translations**: All strings wrapped in `__()`, `_e()`, `esc_html__()`
- **Escaping**: Output escaped with `esc_attr()`, `esc_html()`, `esc_url()`
- **Naming**: Functions/methods use snake_case, classes use PascalCase
- **Documentation**: PHPDoc blocks for all classes and methods

---

## Development Workflow

### Making Changes

1. **PHP Changes**

   - Edit files in `core/` or `app/`
   - Follow WordPress Coding Standards
   - Test with `composer phpcs`

2. **React Changes**

   - Edit `src/googledrive-page/main.jsx`
   - Run `npm run watch` for auto-compilation
   - Test in browser

3. **Testing**

   - Run unit tests: `composer test` or `phpunit`
   - Test manually in WordPress admin

4. **Building**
   - Development: `npm run compile`
   - Production: `npm run build` (creates zip in `/build/`)

### Debugging

- Enable WordPress debug mode in `wp-config.php`:
  ```php
  define('WP_DEBUG', true);
  define('WP_DEBUG_LOG', true);
  define('WP_DEBUG_DISPLAY', false);
  ```
- Check logs: `wp-content/debug.log`
- Use browser console for React debugging
- Test REST API with tools like Postman or curl

---

## Next Steps

To complete this plugin, implement the missing functionality in the order listed in the Implementation Tasks section. Each task has detailed requirements in the QUESTIONS.md file.

Good luck! 🚀





