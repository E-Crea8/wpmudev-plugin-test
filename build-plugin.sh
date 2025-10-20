#!/bin/bash
# Build script for WPMUDEV Plugin Test
# Creates a production-ready zip file without development dependencies

set -e

echo "🚀 Building WPMUDEV Plugin Test..."
echo ""

# Step 1: Install production PHP dependencies
echo "📦 Installing production PHP dependencies..."
composer install --no-dev --optimize-autoloader --classmap-authoritative

# Step 2: Clean and create build directory
echo "🧹 Cleaning build directory..."
rm -rf build
mkdir -p build/wpmudev-plugin-test

# Step 3: Copy files to build directory
echo "📋 Copying plugin files..."

# Copy main files
cp -r app build/wpmudev-plugin-test/
cp -r core build/wpmudev-plugin-test/
cp -r assets build/wpmudev-plugin-test/
cp -r languages build/wpmudev-plugin-test/
cp -r vendor build/wpmudev-plugin-test/
cp wpmudev-plugin-test.php build/wpmudev-plugin-test/
cp changelog.txt build/wpmudev-plugin-test/ 2>/dev/null || echo "  ⚠️  changelog.txt not found, skipping..."
cp readme.txt build/wpmudev-plugin-test/ 2>/dev/null || echo "  ⚠️  readme.txt not found, skipping..."

# Step 4: Clean up vendor directory (remove dev files)
echo "🧹 Cleaning vendor directory..."
find build/wpmudev-plugin-test/vendor -type d -name "tests" -o -name "test" -o -name "Tests" -o -name "Test" | xargs rm -rf 2>/dev/null || true
find build/wpmudev-plugin-test/vendor -type d -name ".git" -o -name ".github" -o -name "docs" -o -name "examples" | xargs rm -rf 2>/dev/null || true
find build/wpmudev-plugin-test/vendor -type f -name "*.md" -o -name "composer.json" -o -name "composer.lock" -o -name ".gitignore" | xargs rm -f 2>/dev/null || true
find build/wpmudev-plugin-test/vendor -name "bin" -type d | xargs rm -rf 2>/dev/null || true

# Step 5: Remove source maps
echo "🗺️  Removing source maps..."
find build/wpmudev-plugin-test -name "*.map" -type f -delete

# Step 6: Remove .DS_Store files
echo "🍎 Removing .DS_Store files..."
find build/wpmudev-plugin-test -name ".DS_Store" -type f -delete

# Step 7: Get version from package.json
VERSION=$(node -p "require('./package.json').version")

# Step 8: Create zip file
echo "🗜️  Creating zip file..."
cd build
zip -r "wpmudev-plugin-test-${VERSION}.zip" wpmudev-plugin-test -q
cd ..

# Step 9: Restore dev dependencies
echo "🔄 Restoring development dependencies..."
composer install

# Done!
echo ""
echo "✅ Build complete!"
echo ""
echo "📦 Plugin zip created: build/wpmudev-plugin-test-${VERSION}.zip"
echo ""

# Show file size
if [ -f "build/wpmudev-plugin-test-${VERSION}.zip" ]; then
    SIZE=$(du -h "build/wpmudev-plugin-test-${VERSION}.zip" | cut -f1)
    echo "   File size: ${SIZE}"
    echo ""
fi

echo "🎉 Ready to install in WordPress!"
echo ""





