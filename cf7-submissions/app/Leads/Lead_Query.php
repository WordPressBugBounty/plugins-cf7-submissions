<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * The filters of the Leads list, turned into SQL. Shared by the list and the CSV export,
 * so an export holds exactly the leads the list shows.
 */
class Lead_Query {

	/**
	 * Reads and cleans the filters from a request.
	 *
	 * @param array<string,mixed> $source `$_GET`, or any array with `status`, `form` and `s`.
	 * @return array{status:string,form:int,search:string}
	 */
	public static function filters( array $source ) {
		$status = isset( $source['status'] ) ? sanitize_key( wp_unslash( $source['status'] ) ) : '';

		return array(
			'status' => isset( Lead::statuses()[ $status ] ) ? $status : '',
			'form'   => isset( $source['form'] ) ? absint( $source['form'] ) : 0,
			'search' => isset( $source['s'] ) ? trim( sanitize_text_field( wp_unslash( $source['s'] ) ) ) : '',
		);
	}

	/**
	 * Columns the list can be sorted by, and so the columns a cursor can hold.
	 */
	const SORTABLE = array( 'last_seen_at', 'email', 'submissions_count' );

	/**
	 * Packs a row's position into a cursor for the next or previous page.
	 *
	 * @param array  $row     A lead row.
	 * @param string $orderby One of `SORTABLE`.
	 * @return string URL-safe text.
	 */
	public static function encode_cursor( array $row, $orderby ) {
		$orderby = in_array( $orderby, self::SORTABLE, true ) ? $orderby : 'last_seen_at';

		return rtrim( strtr( base64_encode( wp_json_encode( array( (string) $row[ $orderby ], (int) $row['id'] ) ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a cursor, not a secret.
	}

	/**
	 * Reads a cursor back. Anything that does not look like one made by `encode_cursor()` is refused.
	 *
	 * A cursor is only ever used as a prepared value, so a forged one can show a different slice of
	 * what the user may already see, nothing more.
	 *
	 * @param mixed  $raw     The value from the request.
	 * @param string $orderby The column the list is sorted by.
	 * @return array{0:string,1:int}|null Sort value and lead ID, or null.
	 */
	public static function decode_cursor( $raw, $orderby ) {
		if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 400 || ! in_array( $orderby, self::SORTABLE, true ) ) {
			return null;
		}

		$json = base64_decode( strtr( $raw, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a cursor, not a secret.
		$data = false === $json ? null : json_decode( $json, true );

		if ( ! is_array( $data ) || 2 !== count( $data ) || ! isset( $data[0], $data[1] ) || ! is_string( $data[0] ) || ! is_int( $data[1] ) || $data[1] < 1 ) {
			return null;
		}

		if ( 'last_seen_at' === $orderby && ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $data[0] ) ) {
			return null;
		}

		if ( 'submissions_count' === $orderby && ! ctype_digit( $data[0] ) ) {
			return null;
		}

		if ( 'email' === $orderby && strlen( $data[0] ) > Field_Map::EMAIL_MAX ) {
			return null;
		}

		return array( $data[0], $data[1] );
	}

	/**
	 * The condition and the ORDER BY that seek to a page next to a cursor, with no OFFSET.
	 *
	 * The list is ordered by the chosen column, then by ID in the same direction, so one index
	 * walked one way serves the whole ORDER BY (a mixed direction would sort every row past the
	 * cursor). `after` is the page that follows the cursor in that order. `before` is the page
	 * that precedes it: it is read in the opposite order and the caller reverses the rows.
	 *
	 * @param string                $orderby   One of `SORTABLE`.
	 * @param string                $order     `ASC` or `DESC`.
	 * @param string                $direction `after` or `before`.
	 * @param array{0:string,1:int} $cursor Output of `decode_cursor()`.
	 * @return array{clause:string,args:array,order:string}
	 */
	public static function keyset( $orderby, $order, $direction, array $cursor ) {
		$orderby = in_array( $orderby, self::SORTABLE, true ) ? $orderby : 'last_seen_at';
		$desc    = 'ASC' !== strtoupper( $order );
		$after   = 'before' !== $direction;
		$value   = 'submissions_count' === $orderby ? (int) $cursor[0] : (string) $cursor[0];
		$type    = 'submissions_count' === $orderby ? '%d' : '%s';

		// Rows after the cursor sort lower than it when descending, higher when ascending, and equal values
		// break by ID the same way.
		$beyond = ( $desc === $after ) ? '<' : '>';
		$dir    = ( $desc === $after ) ? 'DESC' : 'ASC';

		return array(
			'clause' => "( {$orderby} {$beyond} {$type} OR ( {$orderby} = {$type} AND id {$beyond} %d ) )",
			'args'   => array( $value, $value, (int) $cursor[1] ),
			'order'  => "{$orderby} {$dir}, id {$dir}",
		);
	}

	/**
	 * Builds the WHERE clause and its placeholders values.
	 *
	 * The clause uses `%s` and `%d` placeholders and the leads table's own name, so it can
	 * be dropped into a query on that table and passed to `$wpdb->prepare()`.
	 *
	 * @param array{status:string,form:int,search:string} $filters Output of `filters()`.
	 * @return array{clause:string,args:array}
	 */
	public static function where( array $filters ) {
		global $wpdb;

		$table = Lead::table();
		$where = array( '1 = 1' );
		$args  = array();

		if ( '' !== $filters['status'] ) {
			$where[] = 'status = %s';
			$args[]  = $filters['status'];
		}

		if ( $filters['form'] ) {
			// Uses the (form_id, lead_id) index on submissions.
			$where[] = 'EXISTS ( SELECT 1 FROM ' . Lead::table( 'submissions' ) . " s WHERE s.lead_id = {$table}.id AND s.form_id = %d )";
			$args[]  = $filters['form'];
		}

		if ( '' !== $filters['search'] ) {
			$contains = '%' . $wpdb->esc_like( $filters['search'] ) . '%';

			// The email column is case-sensitive and stored lower-case, so its prefix search is too.
			$where[] = "( email LIKE %s OR CONCAT_WS(' ', first_name, last_name) LIKE %s OR company LIKE %s )";
			$args[]  = $wpdb->esc_like( function_exists( 'mb_strtolower' ) ? mb_strtolower( $filters['search'], 'UTF-8' ) : strtolower( $filters['search'] ) ) . '%';
			$args[]  = $contains;
			$args[]  = $contains;
		}

		return array(
			'clause' => implode( ' AND ', $where ),
			'args'   => $args,
		);
	}
}
