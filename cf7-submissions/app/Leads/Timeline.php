<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and IDs are cast to integers.

/**
 * The activity log of a lead: status changes, replies and notes, newest first.
 *
 * Append-only. Submissions are not copied in here; the lead screen reads them from the
 * submissions table, so a backfilled lead shows the same history as a live one.
 */
class Timeline {

	const PER_PAGE = 20;

	/**
	 * Records an event.
	 *
	 * @param int                 $lead_id     Lead ID.
	 * @param string              $type        `status`, `reply` or `note`.
	 * @param string|null         $object_type What the event points at, such as `note`.
	 * @param int|null            $object_id   ID of that object.
	 * @param array<string,mixed> $data        Extra details, kept as JSON.
	 * @param int|null            $actor       User who did it. Defaults to the current user.
	 * @return int Event ID, or 0 on failure.
	 */
	public static function log( $lead_id, $type, $object_type = null, $object_id = null, array $data = array(), $actor = null ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			Lead::table( 'lead_events' ),
			array(
				'lead_id'       => (int) $lead_id,
				'type'          => substr( sanitize_key( $type ), 0, 40 ),
				'object_type'   => $object_type ? substr( sanitize_key( $object_type ), 0, 40 ) : null,
				'object_id'     => $object_id ? (int) $object_id : null,
				'actor_user_id' => null === $actor ? ( get_current_user_id() ? get_current_user_id() : null ) : (int) $actor,
				'data'          => $data ? wp_json_encode( $data ) : null,
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		if ( ! $inserted ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after an event is written to a lead's timeline.
		 *
		 * @param int    $id      Event ID.
		 * @param int    $lead_id Lead ID.
		 * @param string $type    Event type.
		 */
		do_action( 'cf7sub_event_logged', $id, (int) $lead_id, $type );

		return $id;
	}

	/**
	 * One page of a lead's events, newest first, with note text attached.
	 *
	 * @param int $lead_id Lead ID.
	 * @param int $paged   Page number, from 1.
	 * @return array{items:array<int,array>,total:int}
	 */
	public static function page( $lead_id, $paged = 1 ) {
		global $wpdb;

		$events = Lead::table( 'lead_events' );
		$notes  = Lead::table( 'lead_notes' );
		$paged  = max( 1, (int) $paged );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$events} WHERE lead_id = %d", $lead_id ) );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$events} WHERE lead_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				$lead_id,
				self::PER_PAGE,
				( $paged - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);

		$note_ids = array();

		foreach ( $rows as $row ) {
			if ( 'note' === $row['object_type'] && $row['object_id'] ) {
				$note_ids[] = (int) $row['object_id'];
			}
		}

		$bodies = array();

		if ( $note_ids ) {
			foreach ( (array) $wpdb->get_results( "SELECT id, type, body, created_at, updated_at FROM {$notes} WHERE id IN (" . implode( ',', $note_ids ) . ')', ARRAY_A ) as $note ) {
				$bodies[ (int) $note['id'] ] = $note;
			}
		}

		foreach ( $rows as $key => $row ) {
			$rows[ $key ]['data'] = $row['data'] ? (array) json_decode( $row['data'], true ) : array();
			$rows[ $key ]['note'] = $row['object_id'] && isset( $bodies[ (int) $row['object_id'] ] ) ? $bodies[ (int) $row['object_id'] ] : null;
		}

		return array(
			'items' => $rows,
			'total' => $total,
		);
	}
}
