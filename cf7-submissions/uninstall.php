<?php
/**
 * Fired when the plugin is deleted from the Plugins screen.
 *
 * @package CF7_Submissions
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

// Constants are not defined during uninstall — the main plugin file never runs.
if ( ! defined( 'CF7_SUBMISSIONS_FILE' ) ) {
	define( 'CF7_SUBMISSIONS_FILE', __DIR__ . '/cf7-submissions.php' );
	define( 'CF7_SUBMISSIONS_PLUGIN_DIR', plugin_dir_path( CF7_SUBMISSIONS_FILE ) );
	define( 'CF7_SUBMISSIONS_PLUGIN_URL', plugin_dir_url( CF7_SUBMISSIONS_FILE ) );
	define( 'CF7_SUBMISSIONS_ASSETS_URL', CF7_SUBMISSIONS_PLUGIN_URL . 'assets/' );
}

if ( is_multisite() ) {
	$cf7s_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $cf7s_site_ids as $cf7s_site_id ) {
		switch_to_blog( $cf7s_site_id );
		CF7_Submissions\Bootstrap\Uninstaller::uninstall();
		restore_current_blog();
	}
} else {
	CF7_Submissions\Bootstrap\Uninstaller::uninstall();
}
