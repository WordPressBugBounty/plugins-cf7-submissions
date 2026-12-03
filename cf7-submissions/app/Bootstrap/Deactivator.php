<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation.
 *
 * Deactivation is reversible: it must only stop the plugin from doing work.
 * Anything that destroys user data belongs in Uninstaller instead.
 */
class Deactivator {

	/**
	 * Static method for plugin deactivation tasks.
	 */
	public static function deactivate() {
		$deactivator = new self();

		$deactivator->clear_cron();

		delete_option( 'cf7-submissions_activated' );
	}

	/**
	 * Scheduled hooks cleared on deactivation.
	 *
	 * `codexpert-daily` was scheduled by earlier releases, so it is still cleared to
	 * stop it lingering in the cron list. The upgrade event is queued while a schema
	 * upgrade is pending.
	 *
	 * @var string[]
	 */
	private $cron_hooks = array( 'codexpert-daily', 'cf7-submissions_db_upgrade', 'cf7-submissions_backfill', 'cf7-submissions_purge_events' );

	/**
	 * Clears the scheduled events listed in $cron_hooks.
	 *
	 * @return void
	 */
	public function clear_cron() {
		foreach ( $this->cron_hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
