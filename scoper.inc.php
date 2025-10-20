<?php
/**
 * PHP-Scoper Configuration
 *
 * This configuration file is used by PHP-Scoper to prefix all PHP namespaces
 * in the vendor directory to prevent conflicts with other plugins.
 *
 * @link https://github.com/humbug/php-scoper
 */

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

// Prefix to use for all scoped classes
$prefix = 'WPMUDEV_PluginTest_Vendor';

// Timestamp for cache busting
$timestamp = time();

return [
	// The prefix to use for all scoped classes
	'prefix' => $prefix,

	// The base output directory for the prefixed code
	'output-dir' => 'build/vendor-scoped',

	// Files to process
	'finders' => [
		// Process all PHP files in vendor directory
		Finder::create()
			->files()
			->ignoreVCS(true)
			->notName('/LICENSE|.*\\.md|.*\\.dist|Makefile|composer\\.json|composer\\.lock/')
			->exclude([
				'doc',
				'test',
				'test_old',
				'tests',
				'Tests',
				'vendor-bin',
			])
			->in('vendor'),

		// Process composer autoload files
		Finder::create()->append([
			'vendor/autoload.php',
			'vendor/composer/autoload_real.php',
			'vendor/composer/autoload_static.php',
			'vendor/composer/ClassLoader.php',
		]),
	],

	// Patchers allow you to manipulate the content of the files before they are prefixed
	'patchers' => [
		// Fix autoloader paths
		function (string $filePath, string $prefix, string $content): string {
			if (strpos($filePath, 'vendor/autoload.php') !== false) {
				return str_replace(
					"require __DIR__ . '/composer/autoload_real.php'",
					"require __DIR__ . '/composer/autoload_real.php'",
					$content
				);
			}
			return $content;
		},

		// Fix Google Client API specific issues
		function (string $filePath, string $prefix, string $content): string {
			// Don't prefix Google service discovery paths
			if (strpos($filePath, 'google/apiclient/') !== false) {
				$content = str_replace(
					'__DIR__ . \'/../',
					'dirname(__DIR__) . \'/',
					$content
				);
			}
			return $content;
		},
	],

	// Symbols that should not be prefixed
	'exclude-namespaces' => [
		// WordPress namespaces should never be prefixed
		'WP_CLI',
		'WP_CLI\\',
	],

	'exclude-classes' => [
		// WordPress core classes
		'/^WP_.*/',
		'/^wp_.*/',
		
		// Exception classes that WordPress might catch
		'Exception',
		'LogicException',
		'RuntimeException',
		'InvalidArgumentException',
	],

	'exclude-functions' => [
		// WordPress functions
		'/^wp_.*/',
		'/^_.*/',
		'/^add_.*/',
		'/^apply_.*/',
		'/^do_.*/',
		'/^get_.*/',
		'/^is_.*/',
		'/^have_.*/',
		'/^the_.*/',
		'/^update_.*/',
		'/^delete_.*/',
		'/^esc_.*/',
		'/^sanitize_.*/',
		'/^__()',
		'/_e()',
		'/_n()',
		'/_x()',
	],

	'exclude-constants' => [
		// WordPress constants
		'/^WP_.*/',
		'/^WPINC$/',
		'ABSPATH',
		'WPMUDEV_PLUGINTEST_VERSION',
		'WPMUDEV_PLUGINTEST_PLUGIN_FILE',
		'WPMUDEV_PLUGINTEST_DIR',
		'WPMUDEV_PLUGINTEST_URL',
		'WPMUDEV_PLUGINTEST_ASSETS_URL',
		'WPMUDEV_PLUGINTEST_SUI_VERSION',
	],

	// Whitelist global classes that should be accessible
	'expose-global-classes' => false,
	'expose-global-constants' => false,
	'expose-global-functions' => false,
];



