<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * How long a lead's activity is kept.
 *
 * The timeline (status changes, replies, blocking) grows with every action. With a retention
 * period set, a daily job deletes activity older than that. Notes are written by a person, so
 * they are never purged, and neither are leads and submissions: those are deleted on purpose,
 * or erased through WordPress's privacy tools.
 */
class Retention {

	/**
	 * Option holding the number of days, and the cron event that purges.
	 */
	const OPTION = 'cf7-submissions_event_retention_days';
	const HOOK   = 'cf7-submissions_purge_events';

	/**
	 * Rows deleted per query, so one statement never holds a lock for long.
	 */
	const BATCH = 1000;

	/**
	 * The longest period that can be set: ten years.
	 */
	const MAX_DAYS = 3650;

	/**
	 * Days activity is kept. 0 keeps it for ever, which is the default.
	 *
	 * @return int
	 */
	public static function days() {
		return self::sanitize_days( get_option( self::OPTION, 0 ) );
	}

	/**
	 * A whole number of days between 0 and `MAX_DAYS`. Anything else counts as 0, so a bad value never deletes.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_days( $value ) {
		if ( ! is_scalar( $value ) || ! preg_match( '/^\s*\d{1,5}\s*$/', (string) $value ) ) {
			return 0;
		}

		return min( self::MAX_DAYS, (int) $value );
	}

	/**
	 * Saves the period and sets the daily job up, or takes it away.
	 *
	 * @param mixed $value Raw value.
	 * @return int The value that was saved.
	 */
	public static function set_days( $value ) {
		$days = self::sanitize_days( $value );

		// Autoloaded: it is a few bytes, read on every admin request.
		update_option( self::OPTION, $days, true );
		self::schedule();

		return $days;
	}

	/**
	 * Keeps the daily job in line with the setting. Run from the admin and when the period is saved.
	 *
	 * @return void
	 */
	public static function schedule() {
		$next = wp_next_scheduled( self::HOOK );

		if ( self::days() > 0 ) {
			if ( ! $next ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
			}
		} elseif ( $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public static function cron() {
		self::purge();
	}

	/**
	 * Deletes activity older than the period, in batches, until the time budget is used.
	 *
	 * Writes one audit row when something was deleted. When the budget ran out with more left,
	 * another pass is queued in a few minutes.
	 *
	 * @param int $seconds Time budget.
	 * @return int Events deleted.
	 */
	public static function purge( $seconds = 20 ) {
		global $wpdb;

		$days = self::days();

		if ( $days < 1 ) {
			return 0;
		}

		$table    = Lead::table( 'lead_events' );
		$cutoff   = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$deadline = microtime( true ) + max( 1, (int) $seconds );
		$total    = 0;
		$more     = false;

		do {
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE type <> 'note' AND created_at < %s LIMIT %d", $cutoff, self::BATCH ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.

			// Nothing left (or the query failed): there is no next pass to queue, even if the last batch was full.
			if ( ! $deleted ) {
				$more = false;
				break;
			}

			$total += (int) $deleted;
			$more   = self::BATCH === (int) $deleted;
		} while ( $more && microtime( true ) < $deadline );

		if ( $more ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK );
		}

		if ( $total ) {
			Audit::log(
				'purge_events',
				'lead',
				null,
				'ok',
				array(
					'events' => $total,
					'days'   => $days,
				)
			);
		}

		return $total;
	}
}
