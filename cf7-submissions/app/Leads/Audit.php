<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * A record of sensitive actions: exports, erasures, deletes.
 *
 * Holds counts and IDs only. It must never keep what was erased, an email address
 * included, or the log would defeat the erasure it records.
 */
class Audit {

	/**
	 * Writes one entry.
	 *
	 * @param string              $action      For example `erase` or `export`.
	 * @param string|null         $object_type What it acted on, such as `lead`.
	 * @param int|null            $object_id   ID of that object.
	 * @param string              $outcome     `ok`, `partial` or `failed`.
	 * @param array<string,mixed> $data        Counts and other non-personal details.
	 * @return void
	 */
	public static function log( $action, $object_type = null, $object_id = null, $outcome = 'ok', array $data = array() ) {
		global $wpdb;

		$user = get_current_user_id();

		$wpdb->insert(
			Lead::table( 'audit_log' ),
			array(
				'actor_user_id' => $user ? $user : null,
				'action'        => substr( sanitize_key( $action ), 0, 40 ),
				'object_type'   => $object_type ? substr( sanitize_key( $object_type ), 0, 40 ) : null,
				'object_id'     => $object_id ? (int) $object_id : null,
				'outcome'       => substr( sanitize_key( $outcome ), 0, 20 ),
				'data'          => $data ? wp_json_encode( $data ) : null,
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}
}
