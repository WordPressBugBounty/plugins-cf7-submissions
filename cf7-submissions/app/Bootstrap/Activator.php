<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one-off setup when the plugin is activated.
 */
class Activator {

	/**
	 * Static method for plugin activation tasks.
	 */
	public static function activate() {
		// Set a flag that indicates the plugin has been activated.
		update_option( 'cf7-submissions_activated', true );
	}
}
