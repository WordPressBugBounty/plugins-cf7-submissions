<?php
namespace CF7_Submissions\Privacy;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and IDs are cast to integers.

use CF7_Submissions\Leads\Field_Map;
use CF7_Submissions\Leads\Form_Settings;
use CF7_Submissions\Leads\Lead;

/**
 * Finds everything the plugin holds about one email address.
 *
 * Shared by the exporter and the eraser, so what is exported is what is erased.
 */
class Subject {

	/**
	 * Locates a person's data.
	 *
	 * Submissions linked to the lead always count. Others count only when their own email
	 * (the same resolver capture uses) is this address. A submission that merely mentions
	 * it, such as a "refer a friend" field, belongs to someone else and is reported as
	 * skipped. It is never touched.
	 *
	 * @param string $email Address, in any case.
	 * @return array{email:string,lead_id:int,submission_ids:int[],skipped:int,orphans:int}
	 */
	public static function find( $email ) {
		global $wpdb;

		$result = array(
			'email'          => Field_Map::normalise_email( $email ),
			'lead_id'        => 0,
			'submission_ids' => array(),
			'skipped'        => 0,
			'orphans'        => 0,
		);

		if ( '' === $result['email'] ) {
			return $result;
		}

		$submissions = Lead::table( 'submissions' );
		$data        = Lead::table( 'submission_data' );

		$result['lead_id'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Lead::table() . ' WHERE email = %s', $result['email'] ) );

		$linked = $result['lead_id']
			? array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$submissions} WHERE lead_id = %d ORDER BY id", $result['lead_id'] ) ) )
			: array();

		// Entries holding this exact value in any field: a full scan, fine for a rare privacy request.
		$candidates = array_diff(
			array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT submission_id FROM {$data} WHERE submission_id > 0 AND LOWER(TRIM(value)) = %s", $result['email'] ) ) ),
			$linked
		);

		$attributed = array();

		foreach ( array_chunk( $candidates, 200 ) as $chunk ) {
			$ids   = implode( ',', $chunk );
			$forms = $wpdb->get_results( "SELECT id, form_id, lead_id FROM {$submissions} WHERE id IN ({$ids})", OBJECT_K );
			$rows  = $wpdb->get_results( "SELECT submission_id, field, value FROM {$data} WHERE submission_id IN ({$ids})", ARRAY_A );
			$byid  = array();

			foreach ( (array) $rows as $row ) {
				$byid[ (int) $row['submission_id'] ][ $row['field'] ] = $row['value'];
			}

			foreach ( $chunk as $id ) {
				if ( ! isset( $forms[ $id ] ) ) {
					continue;
				}

				$owner = (int) $forms[ $id ]->lead_id;

				if ( $owner && $owner !== $result['lead_id'] ) {
					++$result['skipped'];
					continue;
				}

				// A form set to "no leads" names no sender, so look for the address the automatic way.
				// A form that names its sender's field is trusted exactly, so a mention elsewhere stays someone else's.
				$settings = Form_Settings::get( (int) $forms[ $id ]->form_id );
				$settings = 'none' === $settings['mode'] ? array() : $settings;
				$resolved = Field_Map::resolve( isset( $byid[ $id ] ) ? $byid[ $id ] : array(), $settings );

				if ( $resolved['email'] === $result['email'] ) {
					$attributed[] = $id;
				} else {
					++$result['skipped'];
				}
			}
		}

		$all = array_unique( array_merge( $linked, $attributed ) );
		sort( $all );

		$result['submission_ids'] = $all;
		$result['orphans']        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$data} WHERE submission_id = 0 AND LOWER(TRIM(value)) = %s", $result['email'] ) );

		return $result;
	}
}
