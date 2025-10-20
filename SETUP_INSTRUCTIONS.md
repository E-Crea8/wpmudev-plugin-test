# Setup Instructions - Step by Step

## Prerequisites Check

Before starting, verify you have the required software installed:

```bash
# Check PHP version (should be 7.4+)
php --version

# Check Composer
composer --version

# Check Node.js (should be 12+)
node --version

# Check npm
npm --version
```

If any are missing, install them first:

- **PHP**: Via Homebrew: `brew install php`
- **Composer**: Visit https://getcomposer.org/download/
- **Node.js & npm**: Via Homebrew: `brew install node`

---

## Step 1: Install PHP Dependencies

```bash
cd /Users/user/Downloads/wpmudev-plugin-test
composer install
```

**Expected Output:**

```
Installing dependencies from lock file
- Installing google/apiclient (v2.15.x)
- Installing other packages...
```

**If you get errors:**

### Error: "composer: command not found"

**Solution:** Install Composer

```bash
php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');"
php composer-setup.php
php -r "unlink('composer-setup.php');"
sudo mv composer.phar /usr/local/bin/composer
```

### Error: "Your requirements could not be resolved"

**Solution:** Update Composer

```bash
composer self-update
composer update
```

---

## Step 2: Install Node Dependencies

```bash
npm install
```

**Expected Output:**

```
added XXX packages in XX.XXs
```

**If you get errors:**

### Error: "EPERM: operation not permitted"

**Solution:** Fix npm permissions

```bash
sudo chown -R $(whoami) "/Users/user/.npm"
npm cache clean --force
npm install
```

### Error: "EACCES: permission denied"

**Solution:** Fix global npm permissions

```bash
mkdir ~/.npm-global
npm config set prefix '~/.npm-global'
echo 'export PATH=~/.npm-global/bin:$PATH' >> ~/.zshrc
source ~/.zshrc
npm install
```

---

## Step 3: Build Assets

```bash
npm run compile
```

**Expected Output:**

```
webpack compiled successfully in XXXX ms
```

**Verify build was successful:**

```bash
ls -la assets/js/drivetestpage.min.js
ls -la assets/css/drivetestpage.min.css
```

Both files should exist and have recent timestamps.

**If you get errors:**

### Error: "Module not found"

**Solution:** Reinstall dependencies

```bash
rm -rf node_modules
npm install
npm run compile
```

### Error: "webpack: command not found"

**Solution:** Install webpack locally

```bash
npm install --save-dev webpack webpack-cli
npm run compile
```

---

## Step 4: Activate Plugin in WordPress

### Option A: Via WordPress Admin UI

1. **Copy plugin to WordPress:**

   ```bash
   # Replace /path/to/wordpress with your actual WordPress installation path
   cp -r /Users/user/Downloads/wpmudev-plugin-test /path/to/wordpress/wp-content/plugins/
   ```

2. **Login to WordPress Admin:**

   - Navigate to `http://your-site.local/wp-admin`
   - Go to **Plugins → Installed Plugins**

3. **Activate the plugin:**
   - Find "WPMU DEV Plugin Test"
   - Click **Activate**

### Option B: Via WP-CLI

```bash
cd /path/to/wordpress
wp plugin activate wpmudev-plugin-test
```

**Verify activation:**

```bash
wp plugin list | grep wpmudev
```

Should show: `wpmudev-plugin-test | active`

---

## Step 5: Configure Google Drive Credentials

### 5.1 Create Google Cloud Project

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Click **"Create Project"** or select existing project
3. Name it (e.g., "WordPress Google Drive Test")
4. Click **Create**

### 5.2 Enable Google Drive API

1. In Google Cloud Console, go to **APIs & Services → Library**
2. Search for "Google Drive API"
3. Click on it
4. Click **Enable**

### 5.3 Create OAuth 2.0 Credentials

1. Go to **APIs & Services → Credentials**
2. Click **"+ CREATE CREDENTIALS"**
3. Select **"OAuth client ID"**
4. If prompted, configure OAuth consent screen:

   - User Type: **External**
   - App name: "WordPress Drive Test"
   - User support email: your email
   - Developer contact: your email
   - Click **Save and Continue**
   - Scopes: Skip for now
   - Test users: Add your email
   - Click **Save and Continue**

5. Back to Create OAuth Client ID:

   - Application type: **Web application**
   - Name: "WordPress Plugin"
   - Authorized redirect URIs:
     ```
     http://your-site.local/wp-json/wpmudev/v1/drive/callback
     https://your-site.com/wp-json/wpmudev/v1/drive/callback
     ```
   - Click **Create**

6. **Copy the credentials:**
   - Client ID: `123456789-xxx.apps.googleusercontent.com`
   - Client Secret: `GOCSPX-xxxxxxxxxxxx`

### 5.4 Configure in WordPress

1. Go to WordPress Admin → **Google Drive Test**
2. Enter **Client ID**
3. Enter **Client Secret**
4. Click **Save Credentials**
5. Click **Authenticate with Google Drive**
6. Sign in with your Google account
7. Grant permissions
8. You should be redirected back with success message

---

## Step 6: Test All Functionality

### 6.1 Test Google Drive Integration

**Upload File Test:**

1. Go to **Google Drive Test** page
2. Click **"Choose File"** under "Upload File to Drive"
3. Select a test file (PDF, image, etc.)
4. Click **"Upload to Drive"**
5. ✅ Should show progress bar
6. ✅ Should show success message
7. ✅ File list should refresh automatically

**Create Folder Test:**

1. Under "Create New Folder"
2. Enter folder name: "Test Folder"
3. Click **"Create Folder"**
4. ✅ Should show success message
5. ✅ Folder should appear in file list

**Files List Test:**

1. Check "Your Drive Files" section
2. ✅ Should show table with files/folders
3. ✅ Should show: Name, Type, Size, Modified, Actions
4. Click **"Download"** on a file
5. ✅ File should download
6. Click **"View in Drive"**
7. ✅ Should open Google Drive in new tab

### 6.2 Test Posts Maintenance

**Scan Posts Test:**

1. Go to **Posts Maintenance** page
2. Select post types: **Post** and **Page**
3. Set batch size: **20**
4. Click **"Start Scan"**
5. ✅ Progress bar should appear
6. ✅ Should show "Processing X of Y posts"
7. ✅ Should complete successfully
8. ✅ Results should show total scanned

**Verify Meta Update:**

```bash
# Via WP-CLI
wp post meta get 1 wpmudev_test_last_scan
```

Should return a Unix timestamp.

### 6.3 Test WP-CLI Commands

```bash
cd /path/to/wordpress

# Test scan-posts command
wp wpmudev-test scan-posts --post-types=post

# Test scan-stats command
wp wpmudev-test scan-stats --format=table

# Test clear-scan command
wp wpmudev-test clear-scan --yes
```

**Expected output for scan-posts:**

```
Starting post scan...
Post types: post
Batch size: 50
Found X posts to process.

Scanning posts 100% [==========================>] X/X

Success: Processed X posts in Y.XX seconds.
```

---

## Step 7: Run Unit Tests

### 7.1 Setup Test Environment

```bash
cd /Users/user/Downloads/wpmudev-plugin-test

# Install WordPress test suite (if not already installed)
bash bin/install-wp-tests.sh wordpress_test root '' localhost latest
```

### 7.2 Run PHPUnit Tests

```bash
# Run all tests
phpunit

# Or with more verbose output
phpunit --verbose

# Run specific test file
phpunit tests/test-posts-maintenance.php

# Run with coverage report
phpunit --coverage-html coverage/
```

**Expected Output:**

```
PHPUnit 9.x.x by Sebastian Bergmann

Time: XX.XXX seconds, Memory: XX.XX MB

OK (31 tests, XX assertions)
```

### 7.3 Test Results Interpretation

**✅ All tests passing:**

```
OK (31 tests, 150 assertions)
```

**❌ Some tests failing:**

```
FAILURES!
Tests: 31, Assertions: 150, Failures: 2.
```

If tests fail, check:

1. WordPress test database is accessible
2. All dependencies are installed
3. PHP version is 7.4+
4. Test database has proper permissions

---

## Troubleshooting

### Issue: "Plugin is not showing in admin menu"

**Check:**

1. Plugin is activated
2. You're logged in as Administrator
3. Clear browser cache
4. Check for PHP errors: `wp-content/debug.log`

**Enable WordPress debugging:**

```php
// Add to wp-config.php
define('WP_DEBUG', true);
define('WP_DEBUG_LOG', true);
define('WP_DEBUG_DISPLAY', false);
```

### Issue: "Google Drive authentication fails"

**Check:**

1. Redirect URI in Google Console matches exactly
2. OAuth consent screen is configured
3. Your email is added as test user
4. Credentials are entered correctly
5. Site is using HTTPS (for production)

### Issue: "Files not uploading"

**Check:**

1. PHP `upload_max_filesize` setting
2. PHP `post_max_size` setting
3. WordPress `WP_MEMORY_LIMIT`
4. File size is under 100MB

**Increase limits in wp-config.php:**

```php
define('WP_MEMORY_LIMIT', '256M');
@ini_set('upload_max_filesize', '100M');
@ini_set('post_max_size', '100M');
```

### Issue: "Posts scan times out"

**Check:**

1. PHP `max_execution_time`
2. Reduce batch size
3. Check for memory issues

**Increase timeout:**

```php
// Add to wp-config.php
@ini_set('max_execution_time', '300');
```

### Issue: "WP-CLI commands not found"

**Check:**

1. WP-CLI is installed: `wp --version`
2. You're in WordPress directory
3. Plugin is activated

**Install WP-CLI:**

```bash
curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
chmod +x wp-cli.phar
sudo mv wp-cli.phar /usr/local/bin/wp
wp --info
```

---

## Quick Test Checklist

- [ ] PHP dependencies installed (`composer install`)
- [ ] Node dependencies installed (`npm install`)
- [ ] Assets compiled (`npm run compile`)
- [ ] Plugin activated in WordPress
- [ ] Google Drive credentials configured
- [ ] OAuth authentication successful
- [ ] File upload works
- [ ] Folder creation works
- [ ] File list displays correctly
- [ ] File download works
- [ ] Posts scan completes successfully
- [ ] WP-CLI commands work
- [ ] Unit tests pass (31/31)

---

## Success Indicators

### ✅ Everything Working

1. **Google Drive page shows:**

   - Your files and folders in a table
   - Upload and create folder buttons work
   - Download and view links functional

2. **Posts Maintenance page shows:**

   - Scan completes with progress bar
   - Results display correctly
   - Daily scan is scheduled

3. **WP-CLI commands:**

   - All three commands execute successfully
   - Stats show correct numbers

4. **Unit tests:**
   - All 31 tests pass
   - No PHP errors or warnings

### 📊 Performance Benchmarks

- Asset compilation: < 30 seconds
- Plugin activation: < 1 second
- File upload (10MB): < 10 seconds
- Posts scan (100 posts): < 30 seconds
- Unit tests execution: < 60 seconds

---

## Next Steps After Setup

1. **Test with real data:**

   - Upload various file types
   - Create multiple folders
   - Scan posts with different types

2. **Test error scenarios:**

   - Try uploading 200MB file (should fail gracefully)
   - Revoke Google permissions (should show error)
   - Cancel scan mid-process (should handle properly)

3. **Check documentation:**

   - Review IMPLEMENTATION_GUIDE.md
   - Review COMPLETION_SUMMARY.md
   - Check PACKAGE_OPTIMIZATION.md
   - Read DEPENDENCY_MANAGEMENT.md

4. **Optional: Build production version:**
   ```bash
   npm run build
   ```
   This creates optimized zip in `/build/` directory

---

## Support Resources

- **Plugin Documentation:** See README.md
- **WordPress Codex:** https://codex.wordpress.org/
- **Google Drive API:** https://developers.google.com/drive
- **WP-CLI Documentation:** https://wp-cli.org/

---

## Summary

All setup steps completed! You should now have:

✅ **Fully functional plugin** with Google Drive integration  
✅ **Posts Maintenance** with background processing  
✅ **WP-CLI commands** for automation  
✅ **31 passing unit tests** verifying functionality  
✅ **Production-ready code** following WordPress standards

If you encounter any issues, refer to the Troubleshooting section above.

**Congratulations! The plugin is ready for use and demonstration.** 🎉





