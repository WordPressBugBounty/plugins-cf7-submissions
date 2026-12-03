<?php
namespace CF7_Submissions\Privacy;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Leads\Audit;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Leads\Notes;

/**
 * Adds this plugin's data to WordPress's "Export Personal Data" tool.
 */
class Exporter {

	/**
	 * Submissions per page of the export.
	 */
	const PER_PAGE = 100;

	/**
	 * Registers the exporter with core.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function register( $exporters ) {
		$exporters['cf7-submissions'] = array(
			'exporter_friendly_name' => __( 'CF7 Submissions', 'cf7-submissions' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Exports one page.
	 *
	 * Page 1 carries the lead's profile, notes and activity. Every page carries up to
	 * 100 of the person's submissions, with their field values, file names and IP.
	 *
	 * @param string $email Address being exported.
	 * @param int    $page  Page number, from 1.
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email, $page = 1 ) {
		// This runs in an admin request, so a pending upgrade can be done right now.
		Installer::maybe_upgrade();

		if ( ! Installer::schema_ready( Installer::AUDIT_VERSION ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$page    = max( 1, (int) $page );
		$subject = Subject::find( $email );
		$items   = array();

		if ( 1 === $page && $subject['lead_id'] ) {
			$items = array_merge( $items, self::lead_items( $subject['lead_id'] ) );
		}

		foreach ( array_slice( $subject['submission_ids'], ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $id ) {
			$items[] = self::submission_item( $id );
		}

		$done = $page * self::PER_PAGE >= count( $subject['submission_ids'] );

		if ( $done && ( $subject['lead_id'] || $subject['submission_ids'] ) ) {
			Audit::log(
				'export',
				'lead',
				$subject['lead_id'],
				'ok',
				array( 'submissions' => count( $subject['submission_ids'] ) )
			);
		}

		return array(
			'data' => $items,
			'done' => $done,
		);
	}

	/**
	 * Profile, notes and activity of a lead.
	 *
	 * @param int $lead_id Lead ID.
	 * @return array<int,array>
	 */
	private static function lead_items( $lead_id ) {
		global $wpdb;

		$lead = Lead::find( $lead_id );

		if ( ! $lead ) {
			return array();
		}

		$statuses = Lead::statuses();
		$items    = array(
			array(
				'group_id'    => 'cf7-lead',
				'group_label' => __( 'Lead', 'cf7-submissions' ),
				'item_id'     => 'cf7-lead-' . $lead_id,
				'data'        => self::pairs(
					array(
						__( 'Email', 'cf7-submissions' )   => $lead['email'],
						__( 'First name', 'cf7-submissions' ) => $lead['first_name'],
						__( 'Last name', 'cf7-submissions' ) => $lead['last_name'],
						__( 'Phone', 'cf7-submissions' )   => $lead['phone'],
						__( 'Company', 'cf7-submissions' ) => $lead['company'],
						__( 'Job title', 'cf7-submissions' ) => $lead['job_title'],
						__( 'Status', 'cf7-submissions' )  => isset( $statuses[ $lead['status'] ] ) ? $statuses[ $lead['status'] ] : $lead['status'],
						__( 'Consent', 'cf7-submissions' ) => $lead['consent'],
						__( 'First seen (UTC)', 'cf7-submissions' ) => $lead['first_seen_at'],
						__( 'Last seen (UTC)', 'cf7-submissions' ) => $lead['last_seen_at'],
					)
				),
			),
		);

		$types = Notes::types();

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, body, created_at FROM ' . Lead::table( 'lead_notes' ) . ' WHERE lead_id = %d ORDER BY id', $lead_id ), ARRAY_A ) as $note ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$items[] = array(
				'group_id'    => 'cf7-lead-notes',
				'group_label' => __( 'Lead notes', 'cf7-submissions' ),
				'item_id'     => 'cf7-lead-note-' . $note['id'],
				'data'        => self::pairs(
					array(
						__( 'Type', 'cf7-submissions' ) => isset( $types[ $note['type'] ] ) ? $types[ $note['type'] ] : $note['type'],
						__( 'Note', 'cf7-submissions' ) => $note['body'],
						__( 'Date (UTC)', 'cf7-submissions' ) => $note['created_at'],
					)
				),
			);
		}

		// Status changes and the emails sent to this person (notes are already above).
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, data, created_at FROM ' . Lead::table( 'lead_events' ) . ' WHERE lead_id = %d AND type <> %s ORDER BY id LIMIT 1000', $lead_id, 'note' ), ARRAY_A ) as $event ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$details = $event['data'] ? (array) json_decode( $event['data'], true ) : array();

			$items[] = array(
				'group_id'    => 'cf7-lead-activity',
				'group_label' => __( 'Lead activity', 'cf7-submissions' ),
				'item_id'     => 'cf7-lead-event-' . $event['id'],
				'data'        => self::pairs(
					array(
						__( 'Event', 'cf7-submissions' )   => $event['type'],
						__( 'From', 'cf7-submissions' )    => isset( $details['from'] ) ? $details['from'] : '',
						__( 'To', 'cf7-submissions' )      => isset( $details['to'] ) ? $details['to'] : '',
						__( 'Subject', 'cf7-submissions' ) => isset( $details['subject'] ) ? $details['subject'] : '',
						__( 'Excerpt', 'cf7-submissions' ) => isset( $details['excerpt'] ) ? $details['excerpt'] : '',
						__( 'Date (UTC)', 'cf7-submissions' ) => $event['created_at'],
					)
				),
			);
		}

		return $items;
	}

	/**
	 * One submission as an export item.
	 *
	 * @param int $id Submission ID.
	 * @return array
	 */
	private static function submission_item( $id ) {
		global $wpdb;

		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT form_id, ip, time FROM ' . Lead::table( 'submissions' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$title = $row ? get_the_title( (int) $row['form_id'] ) : '';

		$pairs = array(
			__( 'Form', 'cf7-submissions' )       => $title ? $title : ( $row ? '#' . $row['form_id'] : '' ),
			__( 'Date', 'cf7-submissions' )       => $row ? wp_date( 'Y-m-d H:i:s', (int) $row['time'], new \DateTimeZone( 'UTC' ) ) : '',
			__( 'IP address', 'cf7-submissions' ) => $row ? $row['ip'] : '',
		);

		$data = self::pairs( $pairs );

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT field, value FROM ' . Lead::table( 'submission_data' ) . ' WHERE submission_id = %d ORDER BY id', $id ), ARRAY_A ) as $field ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$data[] = array(
				'name'  => $field['field'],
				'value' => $field['value'],
			);
		}

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT field, name FROM ' . Lead::table( 'submission_files' ) . ' WHERE submission_id = %d ORDER BY id', $id ), ARRAY_A ) as $file ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$data[] = array(
				/* translators: %s: field name. */
				'name'  => sprintf( __( 'Uploaded file (%s)', 'cf7-submissions' ), $file['field'] ),
				'value' => $file['name'],
			);
		}

		return array(
			'group_id'    => 'cf7-submissions',
			'group_label' => __( 'Form submissions', 'cf7-submissions' ),
			'item_id'     => 'cf7-submission-' . $id,
			'data'        => $data,
		);
	}

	/**
	 * Turns label => value into the name/value list core expects, skipping empty values.
	 *
	 * @param array<string,mixed> $pairs Label => value.
	 * @return array<int,array{name:string,value:string}>
	 */
	private static function pairs( array $pairs ) {
		$out = array();

		foreach ( $pairs as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}

			$out[] = array(
				'name'  => (string) $name,
				'value' => (string) $value,
			);
		}

		return $out;
	}
}
