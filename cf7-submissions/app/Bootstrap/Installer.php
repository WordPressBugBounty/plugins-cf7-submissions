<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Lock;
use CF7_Submissions\Models\Database;

/**
 * Creates the plugin's database schema and brings existing sites up to date.
 *
 * The schema moves forward in versioned steps (see `steps()`). Each step runs once, in
 * order, and the stored version advances after every step, so a run that fails halfway
 * resumes where it stopped.
 */
class Installer {

	/**
	 * One-off cron event that runs the upgrade when no admin has visited yet.
	 */
	const UPGRADE_HOOK = 'cf7-submissions_db_upgrade';

	/**
	 * Name of the lock that keeps two upgrades from running at once.
	 */
	const LOCK_NAME = 'upgrade';

	/**
	 * Seconds after which a lock left by a crashed run is taken over.
	 */
	const LOCK_TTL = 300;

	/**
	 * Schema version that introduced leads.
	 */
	const LEADS_VERSION = '1.1.0';

	/**
	 * Schema version that added lead notes and the activity timeline.
	 */
	const ACTIVITY_VERSION = '1.2.0';

	/**
	 * Schema version that added the audit log.
	 */
	const AUDIT_VERSION = '1.3.0';

	/**
	 * Run installation routines.
	 */
	public static function install() {
		$installer = new self();

		if ( ! $installer->is_database_up_to_date() && $installer->upgrade() ) {
			$installer->update_db_version();
		}
	}

	/**
	 * Brings the schema of an already installed site up to date.
	 *
	 * Activation only runs when the plugin is switched on, not when it is updated, so
	 * existing sites reach the current schema through here (hooked to `admin_init`, and
	 * to a cron event). Failures are retried at most every ten minutes so a broken
	 * database is not hammered.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installer = new self();

		if ( $installer->is_database_up_to_date() || get_transient( 'cf7-submissions_upgrade_failed' ) ) {
			return;
		}

		$lock = new Lock( self::LOCK_NAME, self::LOCK_TTL );

		// Another request (or the cron event) is already running the upgrade.
		if ( ! $lock->acquire() ) {
			return;
		}

		try {
			if ( $installer->upgrade() ) {
				$installer->update_db_version();
				return;
			}

			set_transient( 'cf7-submissions_upgrade_failed', 1, 10 * MINUTE_IN_SECONDS );
		} finally {
			$lock->release();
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
	 * Re-applies every table definition, then reports what is still wrong.
	 *
	 * The dbDelta call is safe to repeat: it adds a missing table, column or index and leaves
	 * the rest. Backs the "Repair" tool; run from an admin request.
	 *
	 * @return string[] Problems left after the repair. Empty when the schema is complete.
	 */
	public static function repair() {
		$installer = new self();
		$installer->create_tables();

		return self::check();
	}

	/**
	 * Whether the leads tables are in place, so lead work can run.
	 *
	 * Until then submissions are still stored, and the backfill links them later.
	 *
	 * @param string $version Schema version the caller needs. Defaults to the leads table.
	 * @return bool
	 */
	public static function schema_ready( $version = self::LEADS_VERSION ) {
		return version_compare( (string) get_option( 'cf7-submissions_db_version', '0' ), $version, '>=' );
	}

	/**
	 * Compares the database with the schema the plugin expects.
	 *
	 * Backs the "Check database" tool: tables, columns and indexes that are missing.
	 * It only reports, it changes nothing.
	 *
	 * @return string[] One line per problem. Empty when the schema is complete.
	 */
	public static function check() {
		$installer = new self();
		$problems  = array();

		foreach ( $installer->tables() as $name => $definition ) {
			$model = new Database( $name );
			$db    = $model->get_instance();
			$table = $model->get_table();

			if ( $table !== $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $table ) ) ) ) {
				$problems[] = sprintf( 'Missing table %s', $table );
				continue;
			}

			$columns = $db->get_col( "SHOW COLUMNS FROM `{$table}`", 0 );

			foreach ( array_diff( array_keys( $definition['columns'] ), $columns ) as $column ) {
				$problems[] = sprintf( 'Missing column %s.%s', $table, $column );
			}

			$have    = $db->get_col( "SHOW INDEX FROM `{$table}`", 2 );
			$options = $definition['options'];
			$wanted  = array_merge(
				array( 'PRIMARY' ),
				array_keys( isset( $options['unique_keys'] ) ? $options['unique_keys'] : array() ),
				array_keys( isset( $options['indexes'] ) ? $options['indexes'] : array() )
			);

			foreach ( array_diff( $wanted, $have ) as $index ) {
				$problems[] = sprintf( 'Missing index %s on %s', $index, $table );
			}
		}

		return $problems;
	}

	/**
	 * The schema steps, oldest first: database version => method.
	 *
	 * Add a step for every change to a table, and set CF7_SUBMISSIONS_DB_VERSION to the
	 * version of the last one. A step must be safe to run twice and return true on success.
	 *
	 * @return array<string,string>
	 */
	protected function steps() {
		return array(
			// The three tables the first release created.
			'1.0.0' => 'step_create_tables',
			// `ip` was VARCHAR(15): IPv6 addresses did not fit and the submission was lost.
			'1.0.1' => 'step_widen_ip',
			// Leads: the leads table, and `lead_id` plus indexes on submissions.
			'1.1.0' => 'step_leads',
			// Lead notes and the activity timeline.
			'1.2.0' => 'step_lead_activity',
			// The audit log: exports, erasures, bulk deletes.
			'1.3.0' => 'step_audit_log',
			// `submission_id` indexes on the field and file tables, which every lookup of an entry goes through.
			'1.4.0' => 'step_submission_indexes',
		);
	}

	/**
	 * Runs every step the site has not seen yet.
	 *
	 * @return bool True when the schema is current.
	 */
	protected function upgrade() {
		$installed = (string) get_option( 'cf7-submissions_db_version', '0' );

		foreach ( $this->steps() as $version => $method ) {
			if ( version_compare( $installed, $version, '>=' ) ) {
				continue;
			}

			if ( ! $this->$method() ) {
				return false;
			}

			update_option( 'cf7-submissions_db_version', $version );
			$installed = $version;
		}

		return true;
	}

	/**
	 * Step 1.0.0: create the tables at their first definition.
	 *
	 * @return bool
	 */
	protected function step_create_tables() {
		$this->create_tables();

		$missing = $this->missing_tables( '1.0.0' );

		return ! $missing;
	}

	/**
	 * Step 1.4.0: index `submission_id` on `submission_data` and `submission_files`.
	 *
	 * Opening, deleting, exporting and erasing an entry, the reply-address check and the
	 * backfill all look rows up by it. Without the keys each of those scanned the whole table,
	 * and the backfill did it once per batch of 500. dbDelta adds the missing keys and touches
	 * nothing else. It runs from admin or cron under the lock, never from a visitor request.
	 *
	 * @return bool
	 */
	protected function step_submission_indexes() {
		$this->create_tables();

		return ! self::check();
	}

	/**
	 * Step 1.3.0: add the audit log.
	 *
	 * @return bool
	 */
	protected function step_audit_log() {
		$this->create_tables();

		$problems = self::check();

		return ! $problems;
	}

	/**
	 * Step 1.2.0: add the notes and activity tables.
	 *
	 * @return bool
	 */
	protected function step_lead_activity() {
		$this->create_tables();

		$problems = self::check();

		return ! $problems;
	}

	/**
	 * Step 1.1.0: add the leads table and link submissions to it.
	 *
	 * The dbDelta call adds the missing column and keys to `submissions` and creates `leads`.
	 * It runs from admin or cron under the lock, never from a visitor request.
	 *
	 * @return bool
	 */
	protected function step_leads() {
		$this->create_tables();

		$problems = self::check();

		return ! $problems;
	}

	/**
	 * Step 1.0.1: widen `ip` to hold an IPv6 address.
	 *
	 * Targeted on purpose: a plain `ALTER` changes only the column that needs it, where
	 * re-running dbDelta over tables created by older releases could touch every column.
	 *
	 * @return bool
	 */
	protected function step_widen_ip() {
		$submissions = new Database( 'submissions' );
		$db          = $submissions->get_instance();
		$table       = $submissions->get_table();

		// Someone dropped the table: create everything at the current definition.
		$missing = $this->missing_tables( '1.0.1' );

		if ( $missing ) {
			$this->create_tables();

			$missing = $this->missing_tables( '1.0.1' );

			return ! $missing;
		}

		$column = $db->get_row( "SHOW COLUMNS FROM `{$table}` LIKE 'ip'", ARRAY_A );

		if ( $column && preg_match( '/^varchar\((\d+)\)/i', $column['Type'], $match ) && (int) $match[1] < 45 ) {
			return false !== $db->query( "ALTER TABLE `{$table}` MODIFY ip VARCHAR(45) NOT NULL DEFAULT '0.0.0.0'" );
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
	 * Names of the plugin tables that do not exist.
	 *
	 * @param string $upto Only tables introduced at or before this schema version. Empty for all.
	 * @return string[]
	 */
	protected function missing_tables( $upto = '' ) {
		$missing = array();

		foreach ( $this->tables( $upto ) as $name => $definition ) {
			$model = new Database( $name );
			$db    = $model->get_instance();
			$table = $model->get_table();

			if ( $table !== $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $table ) ) ) ) {
				$missing[] = $table;
			}
		}

		return $missing;
	}

	/**
	 * The tables and their current definition.
	 *
	 * Table names match the ones earlier releases created (`{prefix}cf7_submissions`
	 * and friends), so existing submissions stay readable after an update. Integer
	 * widths are explicit (`BIGINT(20)`) because MySQL 5.7 and MariaDB report them, and
	 * dbDelta would otherwise issue a `CHANGE COLUMN` for each on every run.
	 *
	 * Each entry: `columns` (name => SQL), and optional `options` for `create_table()`:
	 * `primary_key`, `unique_keys` (name => columns) and `indexes` (name => columns).
	 *
	 * @param string $upto Only tables introduced at or before this schema version. Empty for all.
	 * @return array<string,array>
	 */
	protected function tables( $upto = '' ) {
		$tables = array(
			'submissions'      => array(
				'columns' => array(
					'id'      => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
					'form_id' => 'BIGINT(20) NOT NULL',
					'post_id' => 'BIGINT(20) NOT NULL DEFAULT 0',
					'user_id' => 'MEDIUMINT(9) NOT NULL DEFAULT 0',
					'fields'  => 'SMALLINT(3) NOT NULL',
					'files'   => 'SMALLINT(3) NOT NULL',
					'ip'      => "VARCHAR(45) NOT NULL DEFAULT '0.0.0.0'",
					'seen'    => 'TINYINT(2) NOT NULL DEFAULT 0',
					'time'    => 'INT(10) NOT NULL',
					'lead_id' => 'BIGINT(20) UNSIGNED DEFAULT NULL',
				),
				'options' => array(
					'indexes' => array(
						'form_lead' => 'form_id,lead_id',
						'lead_id'   => 'lead_id',
						'seen'      => 'seen',
					),
				),
			),
			'submission_data'  => array(
				'columns' => array(
					'id'            => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
					'submission_id' => 'BIGINT(20) NOT NULL',
					'field'         => 'VARCHAR(255) NOT NULL',
					'value'         => 'LONGTEXT NOT NULL',
				),
				'options' => array(
					'indexes' => array(
						'submission_id' => 'submission_id',
					),
				),
			),
			'submission_files' => array(
				'columns' => array(
					'id'            => 'BIGINT(20) NOT NULL AUTO_INCREMENT',
					'submission_id' => 'BIGINT(20) NOT NULL',
					'field'         => 'VARCHAR(255) NOT NULL',
					'name'          => 'VARCHAR(255) NOT NULL',
					'path'          => 'TEXT NOT NULL',
					'type'          => 'VARCHAR(255) NOT NULL',
					'size'          => 'BIGINT(20) NOT NULL',
				),
				'options' => array(
					'indexes' => array(
						'submission_id' => 'submission_id',
					),
				),
			),
			'leads'            => array(
				'since'   => '1.1.0',
				'columns' => array(
					'id'                => 'BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'email'             => 'VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL',
					'first_name'        => 'VARCHAR(100) DEFAULT NULL',
					'last_name'         => 'VARCHAR(100) DEFAULT NULL',
					'phone'             => 'VARCHAR(50) DEFAULT NULL',
					'company'           => 'VARCHAR(190) DEFAULT NULL',
					'job_title'         => 'VARCHAR(150) DEFAULT NULL',
					'country'           => 'VARCHAR(2) DEFAULT NULL',
					'timezone'          => 'VARCHAR(64) DEFAULT NULL',
					'status'            => "VARCHAR(20) NOT NULL DEFAULT 'needs_reply'",
					'source'            => "VARCHAR(30) NOT NULL DEFAULT 'cf7'",
					'source_ref'        => 'VARCHAR(190) DEFAULT NULL',
					'owner_user_id'     => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'consent'           => "VARCHAR(20) NOT NULL DEFAULT 'unknown'",
					'consent_source'    => 'VARCHAR(60) DEFAULT NULL',
					'consent_at'        => 'DATETIME DEFAULT NULL',
					'email_status'      => "VARCHAR(20) NOT NULL DEFAULT 'active'",
					'unsubscribed_at'   => 'DATETIME DEFAULT NULL',
					'unsubscribe_token' => 'CHAR(32) NOT NULL',
					'submissions_count' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
					'emails_sent_count' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
					'first_seen_at'     => 'DATETIME NOT NULL',
					'last_seen_at'      => 'DATETIME NOT NULL',
					'last_replied_at'   => 'DATETIME DEFAULT NULL',
					'last_contacted_at' => 'DATETIME DEFAULT NULL',
					'next_follow_up_at' => 'DATETIME DEFAULT NULL',
					'score'             => 'INT(11) DEFAULT NULL',
					'created_at'        => 'DATETIME NOT NULL',
					'updated_at'        => 'DATETIME NOT NULL',
				),
				'options' => array(
					'unique_keys' => array(
						'email'             => 'email',
						'unsubscribe_token' => 'unsubscribe_token',
					),
					'indexes'     => array(
						'status_last_seen' => 'status,last_seen_at',
						'last_seen_at'     => 'last_seen_at',
					),
				),
			),
			'lead_events'      => array(
				'since'   => '1.2.0',
				'columns' => array(
					'id'            => 'BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'lead_id'       => 'BIGINT(20) UNSIGNED NOT NULL',
					'type'          => 'VARCHAR(40) NOT NULL',
					'object_type'   => 'VARCHAR(40) DEFAULT NULL',
					'object_id'     => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'actor_user_id' => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'data'          => 'LONGTEXT',
					'created_at'    => 'DATETIME NOT NULL',
				),
				'options' => array(
					'indexes' => array(
						'lead_created' => 'lead_id,created_at',
						'type_created' => 'type,created_at',
					),
				),
			),
			'audit_log'        => array(
				'since'   => '1.3.0',
				'columns' => array(
					'id'            => 'BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'actor_user_id' => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'action'        => 'VARCHAR(40) NOT NULL',
					'object_type'   => 'VARCHAR(40) DEFAULT NULL',
					'object_id'     => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'outcome'       => "VARCHAR(20) NOT NULL DEFAULT 'ok'",
					'data'          => 'LONGTEXT',
					'created_at'    => 'DATETIME NOT NULL',
				),
				'options' => array(
					'indexes' => array(
						'actor_created' => 'actor_user_id,created_at',
						'object'        => 'object_type,object_id',
					),
				),
			),
			'lead_notes'       => array(
				'since'   => '1.2.0',
				'columns' => array(
					'id'         => 'BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'lead_id'    => 'BIGINT(20) UNSIGNED NOT NULL',
					'type'       => "VARCHAR(20) NOT NULL DEFAULT 'note'",
					'body'       => 'LONGTEXT NOT NULL',
					'created_by' => 'BIGINT(20) UNSIGNED DEFAULT NULL',
					'created_at' => 'DATETIME NOT NULL',
					'updated_at' => 'DATETIME NOT NULL',
				),
				'options' => array(
					'indexes' => array(
						'lead_created' => 'lead_id,created_at',
					),
				),
			),
		);

		if ( '' === $upto ) {
			return $tables;
		}

		return array_filter(
			$tables,
			static function ( $definition ) use ( $upto ) {
				return version_compare( isset( $definition['since'] ) ? $definition['since'] : '1.0.0', $upto, '<=' );
			}
		);
	}

	/**
	 * Creates, or brings in line with the definition, every table in `tables()`.
	 */
	protected function create_tables() {
		foreach ( $this->tables() as $name => $definition ) {
			( new Database( $name ) )->create_table( $definition['columns'], $definition['options'] );
		}
	}

	/**
	 * Update or add the database version to the options table.
	 */
	protected function update_db_version() {
		update_option( 'cf7-submissions_db_version', CF7_SUBMISSIONS_DB_VERSION );
	}
}
