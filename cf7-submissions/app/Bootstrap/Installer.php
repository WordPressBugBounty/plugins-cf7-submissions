<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Models\Database;

/**
 * Creates the plugin's database schema on activation.
 */
class Installer {

	/**
	 * One-off cron event that runs the upgrade when no admin has visited yet.
	 */
	const UPGRADE_HOOK = 'cf7-submissions_db_upgrade';

	/**
	 * Option row used as the upgrade lock (holds the time it was taken).
	 */
	const LOCK_OPTION = 'cf7-submissions_upgrade_lock';

	/**
	 * Seconds after which a lock left by a crashed run is taken over.
	 */
	const LOCK_TTL = 300;

	/**
	 * Run installation routines.
	 */
	public static function install() {
		$installer = new self();

		if ( ! $installer->is_database_up_to_date() ) {
			$installer->create_tables();
			$installer->update_db_version();
		}
	}

	/**
	 * Brings the schema of an already installed site up to date.
	 *
	 * Activation only runs when the plugin is switched on, not when it is updated, so
	 * existing sites reach the current schema through here (hooked to `admin_init`).
	 * Failures are retried at most every ten minutes so a broken database is not hammered.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installer = new self();

		if ( $installer->is_database_up_to_date() || get_transient( 'cf7-submissions_upgrade_failed' ) ) {
			return;
		}

		// Another request (or the cron event) is already running the upgrade.
		if ( ! $installer->acquire_lock() ) {
			return;
		}

		try {
			if ( $installer->upgrade() ) {
				$installer->update_db_version();
				return;
			}

			set_transient( 'cf7-submissions_upgrade_failed', 1, 10 * MINUTE_IN_SECONDS );
		} finally {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Queues the upgrade as a cron event while the schema is behind.
	 *
	 * The upgrade normally runs on `admin_init`. A site whose admin is not visited for a
	 * while would keep losing the IP of IPv6 visitors, so cron covers that gap. It never
	 * runs inside a visitor's request: the `ALTER` can take long on a big table.
	 *
	 * @return void
	 */
	public static function schedule_upgrade() {
		$installer = new self();

		if ( $installer->is_database_up_to_date() || get_transient( 'cf7-submissions_upgrade_failed' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::UPGRADE_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::UPGRADE_HOOK );
		}
	}

	/**
	 * Takes the upgrade lock.
	 *
	 * `add_option()` is atomic, so exactly one caller creates the row. A row older than
	 * LOCK_TTL belongs to a run that died, and is taken over with a conditional `UPDATE`
	 * so two callers cannot both win.
	 *
	 * @return bool True when this request holds the lock.
	 */
	protected function acquire_lock() {
		global $wpdb;

		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}

		$now     = time();
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				(string) $now,
				self::LOCK_OPTION,
				$now - self::LOCK_TTL
			)
		);

		wp_cache_delete( self::LOCK_OPTION, 'options' );

		return 1 === $updated;
	}

	/**
	 * Applies the schema changes made since the first release.
	 *
	 * Targeted on purpose: a plain `ALTER` changes only the column that needs it, where
	 * re-running dbDelta over tables created by older releases could touch every column.
	 *
	 * @return bool True when the schema is current.
	 */
	protected function upgrade() {
		$submissions = new Database( 'submissions' );
		$db          = $submissions->get_instance();
		$table       = $submissions->get_table();

		$like = $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $table ) );

		// Nothing installed yet: create everything at the current definition.
		if ( $table !== $db->get_var( $like ) ) {
			$this->create_tables();
			return $table === $db->get_var( $like );
		}

		// `ip` was VARCHAR(15): IPv6 addresses did not fit and the submission was lost.
		$column = $db->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'ip'", ARRAY_A );

		if ( $column && preg_match( '/^varchar\((\d+)\)/i', $column['Type'], $match ) && (int) $match[1] < 45 ) {
			if ( false === $db->query( "ALTER TABLE `{$table}` MODIFY ip VARCHAR(45) NOT NULL DEFAULT '0.0.0.0'" ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check if the database is up to date.
	 *
	 * @return bool
	 */
	protected function is_database_up_to_date() {
		$installed_ver = get_option( 'cf7-submissions_db_version' );

		if ( empty( $installed_ver ) ) {
			return false;
		}

		return version_compare( $installed_ver, CF7_SUBMISSIONS_DB_VERSION, '>=' );
	}

	/**
	 * Create database tables.
	 *
	 * Table names match the ones earlier releases created (`{prefix}cf7_submissions`
	 * and friends), so existing submissions stay readable after an update.
	 */
	protected function create_tables() {

		( new Database( 'submissions' ) )->create_table(
			array(
				'id'      => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
				'form_id' => 'BIGINT(20) NOT NULL',
				'post_id' => 'BIGINT(20) NOT NULL DEFAULT 0',
				'user_id' => 'MEDIUMINT(9) NOT NULL DEFAULT 0',
				'fields'  => 'SMALLINT(3) NOT NULL',
				'files'   => 'SMALLINT(3) NOT NULL',
				'ip'      => "VARCHAR(45) NOT NULL DEFAULT '0.0.0.0'",
				'seen'    => 'TINYINT(2) NOT NULL DEFAULT 0',
				'time'    => 'INT(10) NOT NULL',
			)
		);

		( new Database( 'submission_data' ) )->create_table(
			array(
				'id'            => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
				'submission_id' => 'BIGINT(20) NOT NULL',
				'field'         => 'VARCHAR(255) NOT NULL',
				'value'         => 'LONGTEXT NOT NULL',
			)
		);

		( new Database( 'submission_files' ) )->create_table(
			array(
				'id'            => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
				'submission_id' => 'BIGINT(20) NOT NULL',
				'field'         => 'VARCHAR(255) NOT NULL',
				'name'          => 'VARCHAR(255) NOT NULL',
				'path'          => 'TEXT NOT NULL',
				'type'          => 'VARCHAR(255) NOT NULL',
				'size'          => 'BIGINT(20) NOT NULL',
			)
		);
	}

	/**
	 * Update or add the database version to the options table.
	 */
	protected function update_db_version() {
		update_option( 'cf7-submissions_db_version', CF7_SUBMISSIONS_DB_VERSION );
	}
}
