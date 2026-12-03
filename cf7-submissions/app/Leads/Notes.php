<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Private notes on a lead. Each one also appears on the timeline.
 */
class Notes {

	/**
	 * Note types.
	 *
	 * @return array<string,string> Type => label.
	 */
	public static function types() {
		return array(
			'note'    => __( 'Note', 'cf7-submissions' ),
			'call'    => __( 'Call', 'cf7-submissions' ),
			'meeting' => __( 'Meeting', 'cf7-submissions' ),
			'email'   => __( 'Email', 'cf7-submissions' ),
		);
	}

	/**
	 * Adds a note.
	 *
	 * @param int    $lead_id Lead ID.
	 * @param string $body    Note text.
	 * @param string $type    One of `types()`.
	 * @param int    $user_id Author. Defaults to the current user.
	 * @return int Note ID, or 0 when the text is empty or the write failed.
	 */
	public static function add( $lead_id, $body, $type = 'note', $user_id = 0 ) {
		global $wpdb;

		$body = trim( sanitize_textarea_field( $body ) );

		if ( '' === $body || ! Lead::find( $lead_id ) ) {
			return 0;
		}

		$now    = gmdate( 'Y-m-d H:i:s' );
		$author = $user_id ? (int) $user_id : get_current_user_id();

		$inserted = $wpdb->insert(
			Lead::table( 'lead_notes' ),
			array(
				'lead_id'    => (int) $lead_id,
				'type'       => isset( self::types()[ $type ] ) ? $type : 'note',
				'body'       => $body,
				'created_by' => $author ? $author : null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		if ( ! $inserted ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;

		Timeline::log( $lead_id, 'note', 'note', $id, array(), $author ? $author : null );

		return $id;
	}

	/**
	 * Changes a note's text and type. The author and the date it was written stay as they were.
	 *
	 * @param int    $note_id Note ID.
	 * @param int    $lead_id Lead it must belong to, so one lead's screen cannot edit another's note.
	 * @param string $body    New text.
	 * @param string $type    One of `types()`.
	 * @return bool True when the note was saved. False when it does not exist or the text is empty.
	 */
	public static function update( $note_id, $lead_id, $body, $type = 'note' ) {
		global $wpdb;

		$body = trim( sanitize_textarea_field( $body ) );

		if ( '' === $body ) {
			return false;
		}

		$table = Lead::table( 'lead_notes' );

		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d AND lead_id = %d", (int) $note_id, (int) $lead_id ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
			return false;
		}

		$saved = $wpdb->update(
			$table,
			array(
				'type'       => isset( self::types()[ $type ] ) ? $type : 'note',
				'body'       => $body,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'      => (int) $note_id,
				'lead_id' => (int) $lead_id,
			)
		);

		return false !== $saved;
	}

	/**
	 * Deletes a note and its timeline entry.
	 *
	 * @param int $note_id Note ID.
	 * @param int $lead_id Lead it must belong to, so one lead's screen cannot delete another's note.
	 * @return bool True when a note was removed.
	 */
	public static function delete( $note_id, $lead_id ) {
		global $wpdb;

		$deleted = $wpdb->delete(
			Lead::table( 'lead_notes' ),
			array(
				'id'      => (int) $note_id,
				'lead_id' => (int) $lead_id,
			)
		);

		if ( ! $deleted ) {
			return false;
		}

		$wpdb->delete(
			Lead::table( 'lead_events' ),
			array(
				'lead_id'     => (int) $lead_id,
				'object_type' => 'note',
				'object_id'   => (int) $note_id,
			)
		);

		return true;
	}
}
