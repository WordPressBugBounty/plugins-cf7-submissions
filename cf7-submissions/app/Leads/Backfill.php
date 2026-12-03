<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and IDs are cast to integers.
use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Helpers\Lock;

/**
 * Links the submissions stored before leads existed.
 *
 * Idempotent and resumable: it walks submissions by ID in batches of 500, each batch in
 * one transaction, and remembers where it stopped. Then it settles the status of the leads
 * it created, in chunks of lead IDs, by the mode the admin chose. Three drivers: the
 * "Build now" loop on the Leads screen (an AJAX step per request), a time-boxed pass on
 * every load of that screen, and a self-rescheduling cron event.
 *
 * States: `idle` (never started), `running` (linking), `finalising` (settling statuses),
 * `done` and `error`.
 */
class Backfill {

	/**
	 * Option holding the progress, and the name of the cron event.
	 */
	const OPTION = 'cf7-submissions_backfill';
	const HOOK   = 'cf7-submissions_backfill';

	/**
	 * Submissions handled per transaction.
	 */
	const BATCH = 500;

	/**
	 * Lead IDs settled per query once the linking is done.
	 */
	const FINAL_CHUNK = 5000;

	/**
	 * What happens to the status of the leads the build creates.
	 *
	 * `recommended`: stay "needs reply" if any submission is unread or newer than 14 days,
	 * else closed. `needs_reply`: every lead stays "needs reply". `closed`: every lead is closed.
	 */
	const MODES = array( 'recommended', 'needs_reply', 'closed' );

	/**
	 * Current progress.
	 *
	 * @return array{state:string,mode:string,last_id:int,scanned:int,linked:int,unlinked:int,failed:int,total:int,started_at:string,final_id:int,final_max:int}
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'state'      => 'idle',
				'mode'       => 'recommended',
				'final_id'   => 0,
				'final_max'  => 0,
				'last_id'    => 0,
				'scanned'    => 0,
				'linked'     => 0,
				'unlinked'   => 0,
				'failed'     => 0,
				'total'      => 0,
				'started_at' => '',
			)
		);
	}

	/**
	 * A mode this class knows, or the recommended one.
	 *
	 * @param mixed $mode Requested mode.
	 * @return string
	 */
	public static function sanitize_mode( $mode ) {
		return is_string( $mode ) && in_array( $mode, self::MODES, true ) ? $mode : 'recommended';
	}

	/**
	 * Submissions that no lead has been looked for yet.
	 *
	 * @return int
	 */
	public static function pending() {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lead::table( 'submissions' ) . ' WHERE lead_id IS NULL' );
	}

	/**
	 * Asks for a submission to be linked soon, after a live capture could not write its lead.
	 *
	 * Without this a finished backfill never looks at that submission again. A backfill that
	 * has not started yet will find it anyway.
	 *
	 * @param int $submission_id Submission that was left unlinked.
	 * @return void
	 */
	public static function catch_up( $submission_id ) {
		$state = self::state();
		$from  = max( 0, (int) $submission_id - 1 );

		if ( 'idle' === $state['state'] ) {
			return;
		}

		if ( 'done' === $state['state'] ) {
			$state = array_merge(
				$state,
				array(
					'state'      => 'running',
					// A live lead is new, so the safe rule applies whatever the first run chose.
					'mode'       => 'recommended',
					'final_id'   => 0,
					'last_id'    => $from,
					'scanned'    => 0,
					'linked'     => 0,
					'unlinked'   => 0,
					'failed'     => 0,
					'total'      => 1,
					'started_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
		} else {
			$state['last_id']  = min( (int) $state['last_id'], $from );
			$state['final_id'] = 0;
			$state['state']    = 'running';
		}

		update_option( self::OPTION, $state, false );

		self::schedule();
	}

	/**
	 * True while there is still something to link or settle.
	 *
	 * @return bool
	 */
	public static function is_running() {
		return in_array( self::state()['state'], array( 'running', 'finalising' ), true );
	}

	/**
	 * Starts the backfill the first time, once the leads schema is in place.
	 *
	 * @param string $mode One of `MODES`: what happens to the status of the leads it creates.
	 * @return void
	 */
	public static function maybe_start( $mode = 'recommended' ) {
		if ( 'idle' !== self::state()['state'] || ! Installer::schema_ready() ) {
			return;
		}

		$total = self::pending();

		update_option(
			self::OPTION,
			array(
				'state'      => $total > 0 ? 'running' : 'done',
				'mode'       => self::sanitize_mode( $mode ),
				'final_id'   => 0,
				'final_max'  => 0,
				'last_id'    => 0,
				'scanned'    => 0,
				'linked'     => 0,
				'unlinked'   => 0,
				'total'      => $total,
				'started_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			false
		);

		self::schedule();
	}

	/**
	 * Restarts from the beginning (Tools → Rebuild). Already linked submissions are skipped.
	 *
	 * @param string $mode One of `MODES`.
	 * @return void
	 */
	public static function restart( $mode = 'recommended' ) {
		delete_option( self::OPTION );
		self::maybe_start( $mode );
	}

	/**
	 * Queues the next cron pass while the backfill is running.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( self::is_running() && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Cron entry point.
	 *
	 * @return void
	 */
	public static function cron() {
		self::run( 20 );
		self::schedule();
	}

	/**
	 * Processes batches until the time budget is used or nothing is left.
	 *
	 * @param int $seconds Time budget.
	 * @return array Progress after the run.
	 */
	public static function run( $seconds = 10 ) {
		if ( ! self::is_running() || ! Installer::schema_ready() ) {
			return self::state();
		}

		$lock = new Lock( 'backfill', 120 );

		if ( ! $lock->acquire() ) {
			return self::state();
		}

		$deadline = microtime( true ) + max( 1, (int) $seconds );

		try {
			do {
				$more = 'finalising' === self::state()['state'] ? self::finalise() : self::batch();
				$lock->heartbeat();
			} while ( $more && microtime( true ) < $deadline );
		} finally {
			$lock->release();
		}

		return self::state();
	}

	/**
	 * Links one batch of submissions.
	 *
	 * @return bool True when there may be more to do.
	 */
	private static function batch() {
		global $wpdb;

		$state       = self::state();
		$submissions = Lead::table( 'submissions' );
		$data        = Lead::table( 'submission_data' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, form_id, time FROM {$submissions} WHERE id > %d AND lead_id IS NULL ORDER BY id LIMIT %d",
				$state['last_id'],
				self::BATCH
			),
			ARRAY_A
		);

		if ( ! $rows ) {
			return self::start_finalising( $state );
		}

		$ids    = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$fields = array();

		$values = $wpdb->get_results( "SELECT submission_id, field, value FROM {$data} WHERE submission_id IN (" . implode( ',', $ids ) . ')', ARRAY_A );

		foreach ( (array) $values as $value ) {
			$fields[ (int) $value['submission_id'] ][ $value['field'] ] = $value['value'];
		}

		$wpdb->query( 'START TRANSACTION' );

		try {
			$links   = array();
			$touched = array();
			$failed  = 0;

			foreach ( $rows as $row ) {
				$id      = (int) $row['id'];
				$details = Field_Map::resolve( isset( $fields[ $id ] ) ? $fields[ $id ] : array(), Form_Settings::get( $row['form_id'] ) );

				if ( '' === $details['email'] ) {
					continue;
				}

				$lead_id = Lead::upsert( $details, Lead::utc_from_site_time( $row['time'] ), false );

				// One row that cannot be written must not stop the job: count it and go on.
				if ( ! $lead_id ) {
					++$failed;
					continue;
				}

				$links[ $id ]        = $lead_id;
				$touched[ $lead_id ] = $lead_id;
			}

			if ( $links ) {
				$case = '';

				foreach ( $links as $submission_id => $lead_id ) {
					$case .= sprintf( ' WHEN %d THEN %d', $submission_id, $lead_id );
				}

				$wpdb->query( "UPDATE {$submissions} SET lead_id = CASE id{$case} END WHERE id IN (" . implode( ',', array_keys( $links ) ) . ')' );
				Lead::recount( $touched );
			}

			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			update_option( self::OPTION, array_merge( $state, array( 'state' => 'error' ) ), false );

			return false;
		}

		$state['last_id']   = max( $ids );
		$state['scanned']  += count( $rows );
		$state['linked']   += count( $links );
		$state['unlinked'] += count( $rows ) - count( $links ) - $failed;
		$state['failed']   += $failed;

		update_option( self::OPTION, $state, false );

		return true;
	}

	/**
	 * Linking is over: move on to settling statuses, unless the mode leaves them alone.
	 *
	 * @param array $state Progress.
	 * @return bool True when there is more to do.
	 */
	private static function start_finalising( array $state ) {
		global $wpdb;

		if ( 'needs_reply' === $state['mode'] ) {
			self::complete( $state );
			return false;
		}

		$state['state']     = 'finalising';
		$state['final_id']  = 0;
		$state['final_max'] = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . Lead::table() );

		update_option( self::OPTION, $state, false );

		return true;
	}

	/**
	 * Settles one chunk of lead IDs by the chosen mode.
	 *
	 * Only leads this run created (created at or after it started), that nobody replied to
	 * and that no live submission has touched since it started are changed. A lead that
	 * already existed keeps whatever status a person gave it, and so does a lead a visitor
	 * wrote to while the build was running.
	 *
	 * @return bool True when there is more to do.
	 */
	private static function finalise() {
		global $wpdb;

		$state       = self::state();
		$leads       = Lead::table();
		$submissions = Lead::table( 'submissions' );
		$from        = (int) $state['final_id'];
		$to          = $from + self::FINAL_CHUNK;

		if ( 'closed' === $state['mode'] ) {
			$sql = $wpdb->prepare(
				"UPDATE {$leads} SET status = 'closed'
				WHERE id > %d AND id <= %d AND status = 'needs_reply' AND last_replied_at IS NULL
				AND created_at >= %s AND last_seen_at < %s",
				$from,
				$to,
				$state['started_at'],
				$state['started_at']
			);
		} else {
			$sql = $wpdb->prepare(
				"UPDATE {$leads} SET status = 'closed'
				WHERE id > %d AND id <= %d AND status = 'needs_reply' AND last_replied_at IS NULL
				AND created_at >= %s AND last_seen_at < %s
				AND NOT EXISTS ( SELECT 1 FROM {$submissions} s WHERE s.lead_id = {$leads}.id AND s.seen = 0 )",
				$from,
				$to,
				$state['started_at'],
				gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS )
			);
		}

		if ( false === $wpdb->query( $sql ) ) {
			update_option( self::OPTION, array_merge( $state, array( 'state' => 'error' ) ), false );

			return false;
		}

		$state['final_id'] = $to;

		if ( $to >= (int) $state['final_max'] ) {
			self::complete( $state );

			return false;
		}

		update_option( self::OPTION, $state, false );

		return true;
	}

	/**
	 * Marks the run done and writes one audit row for it.
	 *
	 * @param array $state Progress.
	 * @return void
	 */
	private static function complete( array $state ) {
		$state['state'] = 'done';

		update_option( self::OPTION, $state, false );
		wp_clear_scheduled_hook( self::HOOK );

		Audit::log(
			'imported',
			'lead',
			null,
			$state['failed'] ? 'partial' : 'ok',
			array(
				'mode'     => $state['mode'],
				'scanned'  => (int) $state['scanned'],
				'linked'   => (int) $state['linked'],
				'unlinked' => (int) $state['unlinked'],
				'failed'   => (int) $state['failed'],
			)
		);
	}
}
