# Quick Start Guide

## ✅ Setup Complete!

All dependencies have been installed and assets have been compiled successfully.

---

## 🚀 Next Steps

### 1. **Activate the Plugin in WordPress**

Copy this plugin to your WordPress installation:

```bash
# Copy to your WordPress plugins directory
cp -r /Users/user/Downloads/wpmudev-plugin-test /path/to/your/wordpress/wp-content/plugins/

# Or create a symbolic link for development
ln -s /Users/user/Downloads/wpmudev-plugin-test /path/to/your/wordpress/wp-content/plugins/wpmudev-plugin-test
```

Then:

1. Go to your WordPress admin dashboard
2. Navigate to **Plugins** → **Installed Plugins**
3. Find "WPMUDEV Plugin Test" and click **Activate**

---

### 2. **Test the Posts Maintenance Feature** (Works immediately!)

**Via Admin UI:**

1. Go to **WordPress Admin** → **Posts Maintenance**
2. Click **"Scan Posts"** button
3. Watch the progress bar as it scans all posts
4. All posts will have `wpmudev_test_last_scan` meta field updated

**Via WP-CLI:**

```bash
# Scan all posts
wp wpmudev-test scan-posts

# Scan specific post types
wp wpmudev-test scan-posts --post_types=post,page

# View scan statistics
wp wpmudev-test scan-stats

# Clear scan data
wp wpmudev-test clear-scan
```

**Via Cron:**

- Posts are automatically scanned daily at midnight
- Managed via WordPress cron system

---

### 3. **Set Up Google Drive Integration**

#### A. Create Google Cloud Project

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Create a new project (or select existing)
3. Enable **Google Drive API**:
   - Go to **APIs & Services** → **Library**
   - Search for "Google Drive API"
   - Click **Enable**

#### B. Create OAuth 2.0 Credentials

1. Go to **APIs & Services** → **Credentials**
2. Click **Create Credentials** → **OAuth client ID**
3. Configure consent screen if prompted
4. Choose **Web application**
5. Add **Authorized redirect URIs**:
   ```
   https://your-site.com/wp-json/wpmudev/v1/drive/callback
   ```
6. Save and copy:
   - **Client ID**
   - **Client Secret**

#### C. Configure in WordPress

1. Go to **WordPress Admin** → **Google Drive Test**
2. Click **"Configure Credentials"**
3. Paste your **Client ID** and **Client Secret**
4. Click **"Save Credentials"**
5. Click **"Connect to Google Drive"**
6. Authorize your Google account
7. You're ready to use Google Drive features!

#### D. Google Drive Features

Once connected, you can:

- ✅ **Upload files** to Google Drive (max 100MB)
- ✅ **Create folders** in Google Drive
- ✅ **List files and folders** with pagination
- ✅ **Download files** from Google Drive
- ✅ **View files in Google Drive** (direct link)

**Security Features:**

- ✅ Client secrets are encrypted (AES-256-CBC)
- ✅ OAuth tokens are securely stored
- ✅ Automatic token refresh
- ✅ CSRF protection
- ✅ Permission checks (requires `manage_options` capability)

---

## 🧪 Run Tests

```bash
cd /Users/user/Downloads/wpmudev-plugin-test

# Install PHPUnit (if not already installed)
composer install --dev

# Run all tests
./vendor/bin/phpunit

# Run specific test suites
./vendor/bin/phpunit tests/test-posts-maintenance.php
./vendor/bin/phpunit tests/test-drive-api.php
```

---

## 📚 Documentation

- **[README.md](README.md)** - Complete feature overview and documentation
- **[IMPLEMENTATION_GUIDE.md](IMPLEMENTATION_GUIDE.md)** - Detailed step-by-step guide of plugin architecture
- **[PACKAGE_OPTIMIZATION.md](PACKAGE_OPTIMIZATION.md)** - Build optimization details
- **[DEPENDENCY_MANAGEMENT.md](DEPENDENCY_MANAGEMENT.md)** - Conflict prevention strategy
- **[COMPLETION_SUMMARY.md](COMPLETION_SUMMARY.md)** - Full task completion summary
- **[QUESTIONS.md](QUESTIONS.md)** - Original competency-based tasks

---

## 🔧 Development Commands

```bash
# Watch and recompile assets on changes
npm run watch

# Build for production
npm run build

# Install production dependencies only
npm run composer:build

# Restore development dependencies
npm run composer:dev

# Run code linting
npm run lint:js
```

---

## 🎯 REST API Endpoints

All endpoints require authentication and `manage_options` capability.

### Google Drive Endpoints

| Endpoint                                     | Method | Description                 |
| -------------------------------------------- | ------ | --------------------------- |
| `/wp-json/wpmudev/v1/drive/save-credentials` | POST   | Save Google API credentials |
| `/wp-json/wpmudev/v1/drive/auth`             | GET    | Start OAuth flow            |
| `/wp-json/wpmudev/v1/drive/callback`         | GET    | OAuth callback handler      |
| `/wp-json/wpmudev/v1/drive/files`            | GET    | List Google Drive files     |
| `/wp-json/wpmudev/v1/drive/upload`           | POST   | Upload file to Drive        |
| `/wp-json/wpmudev/v1/drive/download`         | GET    | Download file from Drive    |
| `/wp-json/wpmudev/v1/drive/create-folder`    | POST   | Create folder in Drive      |

---

## 🐛 Troubleshooting

### Google Drive Connection Issues

1. **Check credentials are saved**:

   ```bash
   wp option get wpmudev_plugin_tests_auth
   ```

2. **Clear stored tokens** (forces re-authentication):

   ```bash
   wp option delete wpmudev_drive_access_token
   wp option delete wpmudev_drive_refresh_token
   wp option delete wpmudev_drive_token_expires
   ```

3. **Check redirect URI** matches exactly in Google Console

### Posts Maintenance Issues

1. **View scan status**:

   ```bash
   wp wpmudev-test scan-stats
   ```

2. **Clear stuck scan**:

   ```bash
   wp wpmudev-test clear-scan
   ```

3. **Check cron is running**:
   ```bash
   wp cron event list
   ```

---

## ✨ What's Been Implemented

### ✅ Task 1: Package Optimization

- Excluded dev dependencies and test files from build
- Optimized Composer autoloader
- Build size significantly reduced

### ✅ Task 2: Google Drive Admin Interface (React)

- Complete React UI with state management
- Internationalization (i18n) support
- Credentials management with encryption
- OAuth 2.0 authentication flow
- File upload with progress tracking
- Folder creation
- File listing with pagination
- Download and view in Drive

### ✅ Task 3: Credentials Storage Endpoint

- Validation and sanitization
- AES-256-CBC encryption for secrets
- Secure storage in WordPress options
- Permission checks

### ✅ Task 4: Google Drive Authentication

- Complete OAuth 2.0 flow
- Authorization URL generation
- Secure callback handling
- Token storage and refresh
- CSRF protection

### ✅ Task 5: Files List API

- Google Drive API integration
- Pagination support
- Formatted file information

### ✅ Task 6: File Upload Implementation

- Multipart upload handling
- File size validation (100MB limit)
- MIME type filtering
- Progress tracking
- Error handling

### ✅ Task 7: Posts Maintenance Admin Page

- Admin UI with scan button
- Background processing
- Post meta updates (`wpmudev_test_last_scan`)
- Customizable post type filters
- Daily scheduled execution
- Progress feedback

### ✅ Task 8: WP-CLI Integration

- `wp wpmudev-test scan-posts` command
- `wp wpmudev-test scan-stats` command
- `wp wpmudev-test clear-scan` command
- Post type customization
- Progress and summary output

### ✅ Task 9: Dependency Management

- PHP-Scoper configuration for namespace isolation
- Prevents conflicts with other plugins
- Documented approach in DEPENDENCY_MANAGEMENT.md

### ✅ Task 10: Unit Testing

- Comprehensive test suite for Posts Maintenance
- Comprehensive test suite for Google Drive API
- Edge cases and error conditions covered
- WordPress testing best practices

---

## 🎉 You're All Set!

The plugin is production-ready with all 10 tasks completed. Activate it in WordPress and start testing!

**Need Help?** Check the comprehensive documentation in the files listed above.




