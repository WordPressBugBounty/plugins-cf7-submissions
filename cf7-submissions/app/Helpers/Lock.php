<?php
namespace CF7_Submissions\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * A mutual-exclusion lock kept in the options table.
 *
 * Same technique as core's `WP_Upgrader::create_lock()`: `add_option()` is atomic, so
 * exactly one caller creates the row. A row older than the TTL belongs to a run that
 * died, and is taken over with a conditional `UPDATE` so two callers cannot both win.
 * Long jobs call `heartbeat()` to keep the lock fresh.
 */
class Lock {

	/**
	 * Prefix of every lock's option name.
	 */
	const PREFIX = 'cf7-submissions_lock_';

	/**
	 * Option name of this lock.
	 *
	 * @var string
	 */
	private $option;

	/**
	 * Seconds after which a lock that was not refreshed counts as abandoned.
	 *
	 * @var int
	 */
	private $ttl;

	/**
	 * Sets up a lock.
	 *
	 * @param string $name Lock name, for example `upgrade` or `backfill`.
	 * @param int    $ttl  Seconds before an untouched lock is taken over.
	 */
	public function __construct( $name, $ttl = 300 ) {
		$this->option = self::PREFIX . sanitize_key( $name );
		$this->ttl    = max( 1, (int) $ttl );
	}

	/**
	 * Option name that stores this lock.
	 *
	 * @return string
	 */
	public function option_name() {
		return $this->option;
	}

	/**
	 * Takes the lock.
	 *
	 * One row decides it: whoever inserts it holds the lock. A row older than the TTL belongs
	 * to a run that died, and is taken over with a conditional UPDATE so two callers cannot
	 * both win.
	 *
	 * @return bool True when the caller now holds it.
	 */
	public function acquire() {
		global $wpdb;

		/*
		 * INSERT IGNORE, as core's WP_Upgrader::create_lock() does: it inserts one row, or none
		 * when the row exists. add_option() is not atomic here: it ends in ON DUPLICATE KEY
		 * UPDATE, so two requests that both pass its check both count as having inserted.
		 */
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') /* LOCK */",
				$this->option,
				(string) time()
			)
		);

		// The row bypassed the options cache, so forget what it knew about it.
		wp_cache_delete( $this->option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( 1 === $inserted ) {
			return true;
		}

		$now     = time();
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
				(string) $now,
				$this->option,
				$now - $this->ttl
			)
		);

		wp_cache_delete( $this->option, 'options' );

		return 1 === $updated;
	}

	/**
	 * Marks the lock as still in use, so a long job is not taken over.
	 *
	 * @return bool True when the row was refreshed.
	 */
	public function heartbeat() {
		global $wpdb;

		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => (string) time() ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions
			array( 'option_name' => $this->option )
		);

		wp_cache_delete( $this->option, 'options' );

		return 1 === $updated;
	}

	/**
	 * Gives the lock up.
	 *
	 * @return void
	 */
	public function release() {
		delete_option( $this->option );
	}

	/**
	 * Deletes every lock row, whoever holds it. For uninstall.
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::PREFIX ) . '%'
			)
		);
	}
}
