<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table names come from $wpdb->prefix; the placeholders sit inside the clause.

/**
 * Streams the leads of the current list as CSV.
 *
 * Read in pages of 1,000 by ID, so memory stays flat however many leads there are.
 */
class Export {

	const PAGE = 1000;

	/**
	 * Column headings, in order.
	 *
	 * @return string[]
	 */
	public static function headings() {
		return array(
			'email',
			'first_name',
			'last_name',
			'phone',
			'company',
			'job_title',
			'status',
			'submissions',
			'consent',
			'first_seen_utc',
			'last_seen_utc',
			'last_replied_utc',
		);
	}

	/**
	 * Makes a cell safe to open in a spreadsheet.
	 *
	 * A cell that starts with `=`, `+`, `-` or `@` (after any spaces), or with a tab or
	 * carriage return, can run as a formula, and lead data comes from the public. Such cells
	 * get a leading apostrophe. A plain phone number, digits and punctuation only, is left as
	 * it is: it cannot call a function.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function safe( $value ) {
		$value = (string) $value;
		$first = ltrim( $value, " \n" );

		if ( '' === $first ) {
			return $value;
		}

		if ( preg_match( '/^[+-]?[0-9][0-9 .()\-]*$/', $first ) ) {
			return $value;
		}

		if ( false !== strpos( "=+-@\t\r", $first[0] ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * Yields the heading row, then one row per matching lead.
	 *
	 * @param array{status:string,form:int,search:string} $filters Output of `Lead_Query::filters()`.
	 * @return \Generator<int,array<int,string>>
	 */
	public static function rows( array $filters ) {
		global $wpdb;

		yield self::headings();

		$table = Lead::table();
		$where = Lead_Query::where( $filters );
		$last  = 0;
		$query = "SELECT * FROM {$table} WHERE {$where['clause']} AND id > %d ORDER BY id LIMIT %d";

		do {
			$batch = (array) $wpdb->get_results( $wpdb->prepare( $query, array_merge( $where['args'], array( $last, self::PAGE ) ) ), ARRAY_A );

			foreach ( $batch as $lead ) {
				$last = (int) $lead['id'];

				yield array_map(
					array( self::class, 'safe' ),
					array(
						$lead['email'],
						$lead['first_name'],
						$lead['last_name'],
						$lead['phone'],
						$lead['company'],
						$lead['job_title'],
						$lead['status'],
						$lead['submissions_count'],
						$lead['consent'],
						$lead['first_seen_at'],
						$lead['last_seen_at'],
						$lead['last_replied_at'],
					)
				);
			}

			$size = count( $batch );
		} while ( self::PAGE === $size );
	}

	/**
	 * Sends the CSV to the browser.
	 *
	 * @param array{status:string,form:int,search:string} $filters Output of `Lead_Query::filters()`.
	 * @return int Leads written.
	 */
	public static function stream( array $filters ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="leads-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to the response.

		// A byte order mark makes Excel read the file as UTF-8.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		$count = -1;

		foreach ( self::rows( $filters ) as $row ) {
			// An empty escape character: the old default is deprecated in PHP 8.4 and breaks values with a backslash.
			fputcsv( $out, $row, ',', '"', '' );
			++$count;
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return max( 0, $count );
	}
}
