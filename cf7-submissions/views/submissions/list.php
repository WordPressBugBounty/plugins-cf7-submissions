<?php
use Codexpert\Plugin\Table;
use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Models\Database;

defined( 'ABSPATH' ) || exit;

if(
	isset( $_REQUEST['cf7sub_nonce'] )
	&& ! wp_verify_nonce( sanitize_text_field( $_REQUEST['cf7sub_nonce'] ), 'cf7-submissions' )
) return;

$conditions = array();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above when present.
foreach ( array(
	'form'      => 'form_id',
	'status'    => 'seen',
	'container' => 'post_id',
	'user'      => 'user_id',
) as $param => $column ) {
	if ( isset( $_REQUEST[ $param ] ) && '' !== $_REQUEST[ $param ] ) {
		$conditions[] = array( $column => absint( $_REQUEST[ $param ] ) );
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$data = array_map(
	function ( $row ) {
		return (array) $row;
	},
	( new Database( 'submissions' ) )->get_rows( $conditions )
);

/**
 * Format values where required
 * 
 * @uses array_map()
 */
$cf7sub_nonce	= wp_create_nonce( 'cf7-submissions' );
$format		= get_option( 'links_updated_date_format' );
$admin_url	= admin_url( 'admin.php' );

// One lookup for every lead on the page, not one per row.
$show_leads = Installer::schema_ready();
$leads      = array();

if ( $show_leads ) {
	global $wpdb;

	$lead_ids = array_unique( array_filter( array_map( 'absint', wp_list_pluck( $data, 'lead_id' ) ) ) );

	if ( $lead_ids ) {
		foreach ( (array) $wpdb->get_results( 'SELECT id, first_name, last_name, email FROM ' . Lead::table() . ' WHERE id IN (' . implode( ',', $lead_ids ) . ')', ARRAY_A ) as $lead ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.
			$leads[ (int) $lead['id'] ] = $lead;
		}
	}
}

$lead_url = Installer::schema_ready( Installer::ACTIVITY_VERSION );

$data = array_map( function( $row ) use ( $cf7sub_nonce, $format, $admin_url, $leads, $lead_url ) {
	
	$row_id = $row['id'];

	$row['id']			= sprintf(
		'<a href=\'%2$s\'>#%1$d</a>',
		$row_id,
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'view' => $row_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) )
	);

	// A deleted user leaves get_userdata() returning false.
	$user_data = $row['user_id'] != 0 ? get_userdata( $row['user_id'] ) : false;

	$row['user']		= sprintf(
		'<a href="%2$s">%1$s</a>',
		$row['user_id'] == 0 ? esc_html__( 'Guest User', 'cf7-submissions' ) : ( $user_data ? esc_html( $user_data->display_name ) : esc_html__( 'Deleted User', 'cf7-submissions' ) ),
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'user' => $row['user_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
	);

	// The lead's name, or its email when it has none; a dash when the submission has no lead.
	$lead = ! empty( $row['lead_id'] ) && isset( $leads[ (int) $row['lead_id'] ] ) ? $leads[ (int) $row['lead_id'] ] : null;

	if ( $lead ) {
		$lead_name   = trim( $lead['first_name'] . ' ' . $lead['last_name'] );
		$row['lead'] = $lead_url
			? sprintf( '<a href="%2$s">%1$s</a>', esc_html( '' !== $lead_name ? $lead_name : $lead['email'] ), esc_url( Lead::url( (int) $lead['id'] ) ) )
			: esc_html( '' !== $lead_name ? $lead_name : $lead['email'] );
	} else {
		$row['lead'] = '&mdash;';
	}

	$row['form']		= sprintf(
		'<a href="%2$s">%1$s</a>',
		esc_html( get_the_title( $row['form_id'] ) ),
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'form' => $row['form_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
	);

	$row['container']	= sprintf(
		'<a href="%2$s">%1$s</a>',
		esc_html( get_the_title( $row['post_id'] ) ),
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'container' => $row['post_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
	);
	
	$row['time']		= date_i18n( $format, $row['time'] );

	$row['action']	= sprintf(
		'<div>
			<a href="%1$s">%2$s</a> | <a href="%3$s">%4$s</a> | <a href="%5$s" class="cf7s-delete">%6$s</a>
		</div>',
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'view' => $row_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ),
		esc_html__( 'View', 'cf7-submissions' ),
		$row['seen'] == 1 ? esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'unread' => $row_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ) : esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'read' => $row_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ),
		$row['seen'] == 1 ? esc_html__( 'Mark Unread', 'cf7-submissions' ) : esc_html__( 'Mark Read', 'cf7-submissions' ),
		esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'delete' => $row_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ),
		esc_html__( 'Delete', 'cf7-submissions' ),
	);

	return $row;
}, $data );

/**
 * Construct the config list
 */
$columns = [
	'id'		=> esc_html__( 'Submission ID', 'cf7-submissions' ),
	'user'		=> esc_html__( 'Submitted By', 'cf7-submissions' ),
	'form'		=> esc_html__( 'Form', 'cf7-submissions' ),
	'container'	=> esc_html__( 'Container', 'cf7-submissions' ),
	'time'		=> esc_html__( 'Date &amp; Time', 'cf7-submissions' ),
	'action'	=> '',
];

// The Lead column sits right after "Submitted By". Not sortable: its cells are links.
if ( $show_leads ) {
	$columns = array_slice( $columns, 0, 2, true ) + [ 'lead' => esc_html__( 'Lead', 'cf7-submissions' ) ] + array_slice( $columns, 2, null, true );
}

$config = [
	'id'			=> 'cf7-submissions_list',
	'per_page'		=> 20,
	'columns'		=> $columns,
	'sortable'		=> [ 'id', 'user', 'form', 'container', 'time' ],
	'orderby'		=> 'time',
	'order'			=> 'desc',
	'data'			=> $data,
	'bulk_actions'	=> [
		'read'		=> esc_html__( 'Mark Read', 'cf7-submissions' ),
		'unread'	=> esc_html__( 'Mark Unread', 'cf7-submissions' ),
		'delete'	=> esc_html__( 'Delete', 'cf7-submissions' ),
	],
];

$table = new Table( $config );
echo '<form method="post" id="cf7s-list-form">';
$table->prepare_items();
$table->display();
echo '</form>';