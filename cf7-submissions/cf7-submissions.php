<?php
/**
 * Plugin Name: CF7 Submissions
 * Plugin URI: https://pluggable.io/plugin/cf7-submissions
 * Author: Codexpert, Inc
 * Author URI: https://codexpert.io
 * Description: Securely Store and Manage Contact Form 7 Submissions Hassle-Free
 * Version: 0.80
 * Requires at least: 6.0
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Requires Plugins: contact-form-7
 * Text Domain: cf7-submissions
 * Domain Path: /languages
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * CF7 Submissions is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 *
 * CF7 Submissions is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package CF7_Submissions
 */

namespace CF7_Submissions;

defined( 'ABSPATH' ) || exit;

define( 'CF7_SUBMISSIONS_FILE', __FILE__ );
define( 'CF7_SUBMISSIONS_VERSION', '0.80' );

/**
 * Schema version, bumped only when the database structure changes.
 *
 * Kept separate from CF7_SUBMISSIONS_VERSION so a routine release does not re-run the
 * installer against every existing site.
 */
define( 'CF7_SUBMISSIONS_DB_VERSION', '1.4.0' );

define( 'CF7_SUBMISSIONS_PLUGIN_DIR', plugin_dir_path( CF7_SUBMISSIONS_FILE ) );
define( 'CF7_SUBMISSIONS_PLUGIN_URL', plugin_dir_url( CF7_SUBMISSIONS_FILE ) );
define( 'CF7_SUBMISSIONS_ASSETS_URL', CF7_SUBMISSIONS_PLUGIN_URL . 'assets/' );

require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( CF7_SUBMISSIONS_FILE, __NAMESPACE__ . '\\cf7s_install' );

/**
 * Runs the install routines when the plugin is activated.
 *
 * Installs database tables, sets initial seeds and checks database versions.
 *
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 * @return void
 */
function cf7s_install( $network_wide = false ) {
	if ( $network_wide && is_multisite() ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			cf7s_install_site();
			restore_current_blog();
		}

		return;
	}

	cf7s_install_site();
}

/**
 * Runs the install routines against the current site.
 *
 * @return void
 */
function cf7s_install_site() {
	Bootstrap\Installer::install();
	Bootstrap\Activator::activate();
}

add_action( 'wp_initialize_site', __NAMESPACE__ . '\\cf7s_install_new_site', 100 );

/**
 * Runs the install routines on newly created multisite sites.
 *
 * @param \WP_Site $site The site that was just created.
 * @return void
 */
function cf7s_install_new_site( $site ) {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	if ( ! is_plugin_active_for_network( plugin_basename( CF7_SUBMISSIONS_FILE ) ) ) {
		return;
	}

	switch_to_blog( (int) $site->id );
	cf7s_install_site();
	restore_current_blog();
}

register_deactivation_hook( CF7_SUBMISSIONS_FILE, __NAMESPACE__ . '\\cf7s_deactivate' );

/**
 * Runs reversible cleanup when the plugin is deactivated.
 *
 * Scheduled events and runtime flags only — data removal happens in uninstall.php.
 *
 * @return void
 */
function cf7s_deactivate() {
	Bootstrap\Deactivator::deactivate();
}

/*
 * Priority 5, ahead of the default 10: the dependency notice from the bundled
 * Codexpert library registers its own `plugins_loaded` callback while booting.
 */
add_action( 'plugins_loaded', __NAMESPACE__ . '\\cf7s_initialize', 5 );

/**
 * Initializes the plugin once all active plugins are loaded.
 *
 * Sets the plugin's runtime environment and registers its hooks.
 *
 * @return void
 */
function cf7s_initialize() {
	Bootstrap\Initializer::initialize();
}
