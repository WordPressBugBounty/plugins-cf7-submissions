<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Models\Database;
use CF7_Submissions\Helpers\Utility;

/**
 * Customises the submissions list table: unread highlighting and the filter bar.
 *
 * The list itself is rendered by the bundled `Codexpert\Plugin\Table`, which exposes
 * these two hooks.
 */
class Table {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->filter( 'cx-plugin_table_row_class', array( $this, 'row_class' ), 10, 2 );
		$this->action( 'cx-plugin_tablenav', array( $this, 'filter_buttons' ), 10, 2 );
	}

	/**
	 * Marks a row as seen or unseen so unread submissions stand out.
	 *
	 * @param string $classes Row classes.
	 * @param array  $item    The row data.
	 * @return string
	 */
	public function row_class( $classes, $item ) {
		return $classes . ( empty( $item['seen'] ) ? ' unseen' : ' seen' );
	}

	/**
	 * Prints the nonce field and the form / container / user / status filters above the list.
	 *
	 * @param array  $config Table configuration.
	 * @param string $which  Where the nav is rendered, `top` or `bottom`.
	 * @return void
	 */
	public function filter_buttons( $config, $which ) {
		if ( ! isset( $config['id'] ) || 'cf7-submissions_list' !== $config['id'] || 'bottom' === $which ) {
			return;
		}

		// The bulk action handler verifies this nonce.
		wp_nonce_field( 'cf7-submissions', 'cf7sub_nonce' );

		$db = new Database( 'submissions' );

		$forms      = Utility::get_posts( array( 'post_type' => 'wpcf7_contact_form' ) );
		$containers = array();
		$users      = array();
		$statuses   = array(
			0 => esc_html__( 'Unseen', 'cf7-submissions' ),
			1 => esc_html__( 'Seen', 'cf7-submissions' ),
		);

		foreach ( $db->get_distinct( 'post_id' ) as $post_id ) {
			$containers[ (int) $post_id ] = get_the_title( (int) $post_id );
		}

		foreach ( $db->get_distinct( 'user_id' ) as $user_id ) {
			$user                    = (int) $user_id ? get_userdata( (int) $user_id ) : false;
			$users[ (int) $user_id ] = $user ? $user->display_name : esc_html__( 'Guest Users', 'cf7-submissions' );
		}

		echo '<div class="alignleft">';

		$this->select( 'form', esc_html__( 'Select a Form', 'cf7-submissions' ), $forms );
		$this->select( 'container', esc_html__( 'Select a Container', 'cf7-submissions' ), $containers );
		$this->select( 'user', esc_html__( 'Select a User', 'cf7-submissions' ), $users );
		$this->select( 'status', esc_html__( 'Select Status', 'cf7-submissions' ), $statuses );

		printf(
			' <input type="submit" class="button button-primary action" value="%s">',
			esc_attr__( 'Filter Submissions', 'cf7-submissions' )
		);

		echo '</div>';
	}

	/**
	 * Prints one filter dropdown.
	 *
	 * @param string $name    Request parameter the dropdown submits.
	 * @param string $label   Label of the empty option.
	 * @param array  $options Value => title.
	 * @return void
	 */
	private function select( $name, $label, array $options ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only pre-selects an option.
		$current = isset( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : '';

		printf( '<select name="%s"><option value="">%s</option>', esc_attr( $name ), esc_html( $label ) );

		foreach ( $options as $value => $title ) {
			printf(
				'<option value="%1$d" %2$s>%3$s</option>',
				(int) $value,
				selected( '' !== $current && (int) $current === (int) $value, true, false ),
				esc_html( $title )
			);
		}

		echo '</select>';
	}
}
