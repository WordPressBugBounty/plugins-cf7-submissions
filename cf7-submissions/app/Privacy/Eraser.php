<?php
namespace CF7_Submissions\Privacy;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Leads\Audit;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Models\Submission;

/**
 * Adds this plugin's data to WordPress's "Erase Personal Data" tool.
 */
class Eraser {

	/**
	 * Submissions removed per call, so a person with thousands of entries does not time out.
	 */
	const BATCH = 50;

	/**
	 * Registers the eraser with core.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function register( $erasers ) {
		$erasers['cf7-submissions'] = array(
			'eraser_friendly_name' => __( 'CF7 Submissions', 'cf7-submissions' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Whether erasing a person also deletes their submissions.
	 *
	 * On by default. When off, their submissions stay (unlinked from the lead) and the
	 * eraser says so.
	 *
	 * @return bool
	 */
	public static function erases_submissions() {
		return (bool) apply_filters( 'cf7sub_erase_submissions', (bool) get_option( 'cf7-submissions_erase_submissions', '1' ) );
	}

	/**
	 * Erases one batch.
	 *
	 * Each call removes up to 50 submissions and reports `done = false` until none are left.
	 * The last call also removes the lead, its notes and its activity. The `$page` core
	 * passes is ignored on purpose: what was already erased is simply no longer found.
	 *
	 * @param string $email Address being erased.
	 * @param int    $page  Page number from core.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;

		unset( $page );

		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);

		// This runs in an admin request, so a pending upgrade can be done right now.
		Installer::maybe_upgrade();

		if ( ! Installer::schema_ready( Installer::AUDIT_VERSION ) ) {
			// Say so: reporting "done" would tell the admin a person was erased when nothing was touched.
			$response['items_retained'] = true;
			$response['messages'][]     = __( 'The plugin\'s database upgrade is not finished, so nothing was erased. Open any wp-admin page, wait a minute, and run the request again.', 'cf7-submissions' );

			return $response;
		}

		$subject = Subject::find( $email );
		$ids     = $subject['submission_ids'];
		$lead_id = $subject['lead_id'];

		if ( ! $lead_id && ! $ids && ! $subject['orphans'] && ! $subject['skipped'] ) {
			return $response;
		}

		if ( self::erases_submissions() ) {
			$model = new Submission();

			$batch = array_slice( $ids, 0, self::BATCH );

			foreach ( $batch as $id ) {
				$model->delete( $id );
			}

			// Anything still there could not be deleted. Stop instead of asking core to try again forever.
			$left = $batch
				? (array) $wpdb->get_col( 'SELECT id FROM ' . Lead::table( 'submissions' ) . ' WHERE id IN (' . implode( ',', array_map( 'intval', $batch ) ) . ')' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.
				: array();

			$response['items_removed'] = count( $left ) < count( $batch );

			if ( $left ) {
				$response['items_retained'] = true;
				$response['messages'][]     = sprintf(
					/* translators: %d: number of submissions. */
					_n( '%d submission could not be deleted, so this person was not fully erased. Try again.', '%d submissions could not be deleted, so this person was not fully erased. Try again.', count( $left ), 'cf7-submissions' ),
					count( $left )
				);

				Audit::log( 'erase', 'lead', $lead_id, 'failed', array( 'undeleted' => count( $left ) ) );

				return $response;
			}

			// More left: core calls again.
			if ( count( $ids ) > self::BATCH ) {
				$response['done'] = false;

				return $response;
			}
		} elseif ( $ids ) {
			// Kept on purpose, and marked "unlinked on purpose" (lead_id 0, not NULL) so that linking
			// submissions to leads again never brings this person's lead back.
			$wpdb->query( 'UPDATE ' . Lead::table( 'submissions' ) . ' SET lead_id = 0 WHERE id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.

			$response['items_retained'] = true;
			$response['messages'][]     = sprintf(
				/* translators: %d: number of submissions. */
				_n( '%d submission was kept, because the setting "erasing a person also deletes their submissions" is off.', '%d submissions were kept, because the setting "erasing a person also deletes their submissions" is off.', count( $ids ), 'cf7-submissions' ),
				count( $ids )
			);
		}

		$counts = array(
			'submissions' => count( $ids ),
			'notes'       => 0,
			'events'      => 0,
		);

		if ( $lead_id ) {
			$lead = Lead::find( $lead_id );

			$counts['notes']  = (int) $wpdb->delete( Lead::table( 'lead_notes' ), array( 'lead_id' => $lead_id ) );
			$counts['events'] = (int) $wpdb->delete( Lead::table( 'lead_events' ), array( 'lead_id' => $lead_id ) );

			$removed                   = (bool) $wpdb->delete( Lead::table(), array( 'id' => $lead_id ) );
			$response['items_removed'] = $removed || $response['items_removed'];

			// Same hook as Lead::delete_many(), so whatever keeps a copy of a lead hears about an erasure too.
			if ( $removed && $lead ) {
				/** This action is documented in app/Leads/Lead.php. */
				do_action( 'cf7sub_lead_deleted', (int) $lead_id, $lead );
			}
		}

		if ( $subject['skipped'] ) {
			$response['items_retained'] = true;
			$response['messages'][]     = sprintf(
				/* translators: %d: number of submissions. */
				_n( '%d other submission mentions this address but was sent by someone else, so it was left in place.', '%d other submissions mention this address but were sent by someone else, so they were left in place.', $subject['skipped'], 'cf7-submissions' ),
				$subject['skipped']
			);
		}

		if ( $subject['orphans'] ) {
			$response['items_retained'] = true;
			$response['messages'][]     = sprintf(
				/* translators: %d: number of saved values. */
				_n( '%d saved value without an entry contains this address and cannot be erased automatically yet.', '%d saved values without an entry contain this address and cannot be erased automatically yet.', $subject['orphans'], 'cf7-submissions' ),
				$subject['orphans']
			);
		}

		Audit::log(
			'erase',
			'lead',
			$lead_id,
			$response['items_retained'] ? 'partial' : 'ok',
			$counts + array(
				'skipped' => $subject['skipped'],
				'orphans' => $subject['orphans'],
			)
		);

		return $response;
	}
}
