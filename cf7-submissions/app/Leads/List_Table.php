<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Helpers\Utility;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and IDs are cast to integers.
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The Leads list: search, status tabs, sortable columns, server-side pagination.
 */
class List_Table extends \WP_List_Table {

	const PER_PAGE = 20;

	/**
	 * From this page on, Next and Previous carry a cursor instead of counting rows with OFFSET.
	 *
	 * OFFSET reads and throws away every row before the page: 449 ms at 100,000 on 200k leads,
	 * against 0.3 ms to seek to a cursor. Below this page the numbered links stay, and cost milliseconds.
	 */
	const DEEP_PAGE = 50;

	/**
	 * What the cursor links of the current page point at.
	 *
	 * @var array{first:string,last:string}
	 */
	private $cursors = array(
		'first' => '',
		'last'  => '',
	);

	/**
	 * Sets up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		$columns = array(
			'cb'          => '<input type="checkbox" />',
			'lead'        => __( 'Lead', 'cf7-submissions' ),
			'phone'       => __( 'Phone', 'cf7-submissions' ),
			'company'     => __( 'Company', 'cf7-submissions' ),
			'submissions' => __( 'Submissions', 'cf7-submissions' ),
			'status'      => __( 'Status', 'cf7-submissions' ),
			'last_seen'   => __( 'Last activity', 'cf7-submissions' ),
		);

		/**
		 * Filters the columns of the Leads list.
		 *
		 * A column you add shows the lead's value of the same name (any column of the leads
		 * table), or what `cf7sub_leads_column_value` returns for it.
		 *
		 * @param array<string,string> $columns Column => heading.
		 */
		return Utility::array_or( apply_filters( 'cf7sub_leads_list_columns', $columns ), $columns );
	}

	/**
	 * Row checkbox.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="lead[]" value="%d" />', (int) $item['id'] );
	}

	/**
	 * Bulk actions: set a status, or delete.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		$actions = array();

		// Locked while leads are being built, so the settling pass cannot undo a person's choice.
		if ( cf7sub_user_can( Caps::MANAGE_LEADS ) && ! Backfill::is_running() ) {
			foreach ( Lead::statuses() as $status => $label ) {
				/* translators: %s: status. */
				$actions[ 'status_' . $status ] = sprintf( __( 'Mark as %s', 'cf7-submissions' ), $label );
			}
		}

		if ( cf7sub_user_can( Caps::MANAGE_LEADS ) ) {
			$actions['block_email']   = __( 'Block email', 'cf7-submissions' );
			$actions['unblock_email'] = __( 'Unblock email', 'cf7-submissions' );
		}

		if ( cf7sub_user_can( Caps::DELETE_LEADS ) ) {
			$actions['delete'] = __( 'Delete', 'cf7-submissions' );
		}

		/**
		 * Filters the bulk actions of the Leads list.
		 *
		 * An action you add is handed to the `cf7sub_leads_bulk_action` action, after the nonce
		 * and the manage capability were checked.
		 *
		 * @param array<string,string> $actions Action => label.
		 */
		return Utility::array_or( apply_filters( 'cf7sub_leads_bulk_actions', $actions ), $actions );
	}

	/**
	 * Form filter above the table.
	 *
	 * @param string $which `top` or `bottom`.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		global $wpdb;

		$form_ids = array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT form_id FROM ' . Lead::table( 'submissions' ) . ' WHERE lead_id IS NOT NULL ORDER BY form_id' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$current  = $this->current_form();

		echo '<div class="alignleft actions"><select name="form" aria-label="' . esc_attr__( 'Filter by form', 'cf7-submissions' ) . '">';
		echo '<option value="0">' . esc_html__( 'All forms', 'cf7-submissions' ) . '</option>';

		foreach ( $form_ids as $form_id ) {
			$title = get_the_title( $form_id );

			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $form_id,
				selected( $current, $form_id, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns a fixed attribute.
				esc_html( $title ? $title : sprintf( /* translators: %d: form ID. */ __( 'Form #%d', 'cf7-submissions' ), $form_id ) )
			);
		}

		echo '</select> ';
		submit_button( __( 'Filter', 'cf7-submissions' ), '', 'filter_action', false );

		if ( ! cf7sub_user_can( Caps::EXPORT_LEADS ) ) {
			echo '</div>';
			return;
		}

		// Exports what the list shows: the same status, form and search.
		$export = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action' => 'cf7sub_leads_export',
						'status' => $this->current_status(),
						'form'   => $current,
						's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter.
					)
				),
				admin_url( 'admin-post.php' )
			),
			'cf7sub_leads_export'
		);

		printf( ' <a href="%1$s" class="button">%2$s</a>', esc_url( $export ), esc_html__( 'Export CSV', 'cf7-submissions' ) );
		echo '</div>';
	}

	/**
	 * The form being filtered on, or 0.
	 *
	 * @return int
	 */
	private function current_form() {
		return isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter.
	}

	/**
	 * Sortable columns. Indexed ones only, so a sort never scans the table.
	 *
	 * @return array<string,array>
	 */
	protected function get_sortable_columns() {
		return array(
			'lead'        => array( 'email', false ),
			'submissions' => array( 'submissions_count', true ),
			'last_seen'   => array( 'last_seen_at', true ),
		);
	}

	/**
	 * Status tabs with counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		global $wpdb;

		$counts  = array();
		$results = $wpdb->get_results( 'SELECT status, COUNT(*) AS n FROM ' . Lead::table() . ' GROUP BY status', ARRAY_A );

		foreach ( (array) $results as $row ) {
			$counts[ $row['status'] ] = (int) $row['n'];
		}

		$current = $this->current_status();
		$base    = add_query_arg( 'page', 'cf7-submissions-leads', admin_url( 'admin.php' ) );
		$views   = array();
		$tabs    = array( '' => __( 'All', 'cf7-submissions' ) ) + Lead::statuses();

		foreach ( $tabs as $status => $label ) {
			$count = '' === $status ? array_sum( $counts ) : ( isset( $counts[ $status ] ) ? $counts[ $status ] : 0 );

			$views[ $status ? $status : 'all' ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( '' === $status ? $base : add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}

	/**
	 * Status being filtered on, or an empty string.
	 *
	 * @return string
	 */
	private function current_status() {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return isset( Lead::statuses()[ $status ] ) ? $status : '';
	}

	/**
	 * Loads the current page of leads.
	 *
	 * @return void
	 */
	public function prepare_items() {
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$table   = Lead::table();
		$where   = Lead_Query::where( Lead_Query::filters( $_GET ) );
		$orderby = isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], Lead_Query::SORTABLE, true ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'last_seen_at';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$after   = isset( $_GET['after'] ) ? Lead_Query::decode_cursor( sanitize_text_field( wp_unslash( $_GET['after'] ) ), $orderby ) : null;
		$before  = isset( $_GET['before'] ) ? Lead_Query::decode_cursor( sanitize_text_field( wp_unslash( $_GET['before'] ) ), $orderby ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$args = $where['args'];

		$clause = $where['clause'];
		$total  = (int) ( $args
			? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$clause}", $args ) ) // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the placeholders sit inside $clause.
			: $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$clause}" ) );

		// Only beyond DEEP_PAGE, which only this list's own links reach. WordPress's sort and page links keep
		// unknown arguments, so a stale cursor can ride along on pages below it, and page DEEP_PAGE itself is cheap.
		$cursor = $paged > self::DEEP_PAGE ? ( $after ? $after : $before ) : null;

		if ( $cursor ) {
			// Seek to the page next to the cursor: no OFFSET, so it costs the same on page 5 as on page 5,000.
			$key   = Lead_Query::keyset( $orderby, $order, $after ? 'after' : 'before', $cursor );
			$query = "SELECT * FROM {$table} WHERE {$clause} AND {$key['clause']} ORDER BY {$key['order']} LIMIT %d";

			$this->items = (array) $wpdb->get_results(
				$wpdb->prepare( $query, array_merge( $args, $key['args'], array( self::PER_PAGE ) ) ),
				ARRAY_A
			);

			// The previous page was read in the opposite order.
			if ( ! $after ) {
				$this->items = array_reverse( $this->items );
			}
		} else {
			// The ID follows the sort's direction (see Lead_Query::keyset()), so an index serves the whole ORDER BY.
			$query = "SELECT * FROM {$table} WHERE {$clause} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";

			$this->items = (array) $wpdb->get_results(
				$wpdb->prepare( $query, array_merge( $args, array( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ) ),
				ARRAY_A
			);
		}

		if ( $this->items ) {
			$this->cursors = array(
				'first' => Lead_Query::encode_cursor( $this->items[0], $orderby ),
				'last'  => Lead_Query::encode_cursor( $this->items[ count( $this->items ) - 1 ], $orderby ),
			);
		}

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'lead' );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Page links. Numbered ones, as WordPress draws them, until the pages get deep.
	 *
	 * From `DEEP_PAGE` on there is no jump-to-page box and no Last link, because both mean
	 * counting rows with OFFSET. Next and Previous carry a cursor, and First goes back to page 1.
	 *
	 * @param string $which `top` or `bottom`.
	 * @return void
	 */
	protected function pagination( $which ) {
		$paged = $this->get_pagenum();

		if ( $paged < self::DEEP_PAGE ) {
			parent::pagination( $which );
			return;
		}

		$total = (int) $this->get_pagination_arg( 'total_items' );
		$pages = max( 1, (int) $this->get_pagination_arg( 'total_pages' ) );
		$base  = remove_query_arg( array( 'paged', 'after', 'before' ), $this->deep_base_url() );

		$link = static function ( $class, $url, $label, $symbol ) {
			if ( '' === $url ) {
				return sprintf( '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">%s</span>', esc_html( $symbol ) );
			}

			return sprintf(
				'<a class="%1$s button" href="%2$s"><span class="screen-reader-text">%3$s</span><span aria-hidden="true">%4$s</span></a>',
				esc_attr( $class ),
				esc_url( $url ),
				esc_html( $label ),
				esc_html( $symbol )
			);
		};

		// Back to the last page that is still cheap to count to takes no cursor.
		$previous = add_query_arg( 'paged', $paged - 1, $base );

		// With no rows on this page (a typed page number past the end) there is no cursor to give, so go by number.
		if ( $paged > self::DEEP_PAGE + 1 && '' !== $this->cursors['first'] ) {
			$previous = add_query_arg(
				array(
					'paged'  => $paged - 1,
					'before' => $this->cursors['first'],
				),
				$base
			);
		}

		$next = $paged < $pages && '' !== $this->cursors['last']
			? add_query_arg(
				array(
					'paged' => $paged + 1,
					'after' => $this->cursors['last'],
				),
				$base
			)
			: '';

		printf(
			'<div class="tablenav-pages"><span class="displaying-num">%1$s</span><span class="pagination-links">%2$s %3$s <span class="tablenav-paging-text">%4$s</span> %5$s</span></div>',
			esc_html( sprintf( /* translators: %s: number of leads. */ _n( '%s item', '%s items', $total, 'cf7-submissions' ), number_format_i18n( $total ) ) ),
			$link( 'first-page', $base, __( 'First page', 'cf7-submissions' ), '«' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $link().
			$link( 'prev-page', $previous, __( 'Previous page', 'cf7-submissions' ), '‹' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $link().
			esc_html( sprintf( /* translators: 1: current page, 2: number of pages. */ __( 'Page %1$s of %2$s', 'cf7-submissions' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) ),
			$link( 'next-page', $next, __( 'Next page', 'cf7-submissions' ), '›' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $link().
		);
	}

	/**
	 * The list's own address with its filters and sort, and no page.
	 *
	 * @return string
	 */
	private function deep_base_url() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters, cleaned below.
		$args = array( 'page' => 'cf7-submissions-leads' );

		foreach ( Lead_Query::filters( $_GET ) as $key => $value ) {
			if ( '' !== $value && 0 !== $value ) {
				$args[ 'search' === $key ? 's' : $key ] = $value;
			}
		}

		if ( isset( $_GET['orderby'] ) && in_array( $_GET['orderby'], Lead_Query::SORTABLE, true ) ) {
			$args['orderby'] = sanitize_key( wp_unslash( $_GET['orderby'] ) );
		}

		if ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ) {
			$args['order'] = 'asc';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Shown when there is nothing to list.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No leads yet. They appear when someone sends a form with an email address.', 'cf7-submissions' );
	}

	/**
	 * Name (or email) with the email underneath.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_lead( $item ) {
		$name  = trim( $item['first_name'] . ' ' . $item['last_name'] );
		$title = '' === $name ? $item['email'] : $name;
		$link  = sprintf( '<strong><a href="%1$s">%2$s</a></strong>', esc_url( Lead::url( (int) $item['id'] ) ), esc_html( $title ) );

		// A blocked address is marked where it is picked, so nobody wonders why a reply is refused.
		if ( 'blocked' === $item['email_status'] ) {
			$link .= ' <span class="description">&mdash; ' . esc_html__( 'email blocked', 'cf7-submissions' ) . '</span>';
		}

		if ( '' === $name ) {
			return $link;
		}

		return $link . '<br />' . sprintf( '<a href="%1$s">%2$s</a>', Lead::mailto( $item['email'] ), esc_html( $item['email'] ) );
	}

	/**
	 * Submission count.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_submissions( $item ) {
		return esc_html( number_format_i18n( (int) $item['submissions_count'] ) );
	}

	/**
	 * Status label.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$statuses = Lead::statuses();

		return esc_html( isset( $statuses[ $item['status'] ] ) ? $statuses[ $item['status'] ] : $item['status'] );
	}

	/**
	 * How long ago the lead was last heard from, with the exact time on hover.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_last_seen( $item ) {
		$time = strtotime( $item['last_seen_at'] . ' UTC' );

		if ( ! $time ) {
			return '';
		}

		return sprintf(
			'<abbr title="%1$s">%2$s</abbr>',
			esc_attr( get_date_from_gmt( $item['last_seen_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
			/* translators: %s: time span such as "3 hours". */
			esc_html( sprintf( __( '%s ago', 'cf7-submissions' ), human_time_diff( $time ) ) )
		);
	}

	/**
	 * Plain columns.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		$value = isset( $item[ $column_name ] ) && is_scalar( $item[ $column_name ] ) ? esc_html( (string) $item[ $column_name ] ) : '';

		/**
		 * Filters the HTML of a cell in a column added with `cf7sub_leads_list_columns`.
		 *
		 * @param string $value       The lead's value for that column name, escaped, or an empty string.
		 * @param string $column_name Column.
		 * @param array  $item        The lead row.
		 */
		return (string) apply_filters( 'cf7sub_leads_column_value', $value, $column_name, $item );
	}
}
