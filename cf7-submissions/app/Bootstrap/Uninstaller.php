<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Filesystem;
use CF7_Submissions\Helpers\Lock;
use CF7_Submissions\Models\Database;

/**
 * Runs on plugin uninstall (deleting the plugin), not on deactivation.
 *
 * Everything the plugin ever wrote is removed here, so a reinstall starts clean.
 */
class Uninstaller {

	/**
	 * Tables created by Installer, without the `wp_cf7_` prefix.
	 *
	 * @var string[]
	 */
	private $tables = array( 'submissions', 'submission_data', 'submission_files', 'leads', 'lead_events', 'lead_notes', 'audit_log' );

	/**
	 * Options the plugin writes.
	 *
	 * @var string[]
	 */
	private $options = array(
		'cf7-submissions_activated',
		'cf7-submissions_db_version',
		'cf7-submissions_backfill',
		'cf7-submissions_orphans_dismissed',
		'cf7-submissions_delete_data',
		'cf7-submissions_erase_submissions',
		'cf7-submissions_secret',
		'cf7-submissions_event_retention_days',
		// Written by releases before 0.9.0.
		'cf7s-submissions_version',
		'cf7s-submissions_install_time',
		// Written by the bundled Pluggable marketing library.
		'cf7-submissions_install_time',
		'cf7-submissions_install_time_estimated',
		'pl-survey_cf7-submissions-activated',
	);

	/**
	 * Run uninstall routines.
	 */
	public static function uninstall() {
		$uninstaller = new self();

		/*
		 * Submissions and their uploaded files are the site owner's data. They are
		 * only erased when a site opts in, so deleting the plugin never loses them.
		 */
		if ( apply_filters( 'cf7-submissions_delete_data_on_uninstall', (bool) get_option( 'cf7-submissions_delete_data', false ) ) ) {
			$uninstaller->drop_tables();
			$uninstaller->remove_uploads();
		}

		$uninstaller->remove_options();
	}

	/**
	 * Drops every table the plugin created.
	 */
	protected function drop_tables() {
		foreach ( $this->tables as $table ) {
			( new Database( $table ) )->drop_table();
		}
	}

	/**
	 * Deletes the directory holding uploaded submission attachments.
	 */
	protected function remove_uploads() {
		/*
		 * The same direct filesystem the attachments were written with. WP_Filesystem()
		 * can pick FTP when file owners differ, and with no credentials that object is
		 * unconnected: calling it raises a TypeError in the middle of the uninstall.
		 */
		$fs  = new Filesystem();
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'cf7-submissions';

		if ( $fs->is_dir( $dir ) ) {
			$fs->delete( $dir, true );
		}
	}

	/**
	 * Deletes plugin options.
	 */
	protected function remove_options() {
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		delete_transient( 'cf7-submissions_upgrade_failed' );
		delete_transient( 'cf7-submissions_orphans' );

		Lock::purge();
	}
}
