<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Traits\Menu as Menu_Trait;
use CF7_Submissions\Models\Database;
use CF7_Submissions\Helpers\Utility;

/**
 * Registers the top-level Submissions menu, next to Contact Form 7's, and renders it.
 */
class Menu {

	use Hook;
	use Menu_Trait;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'admin_menu', array( $this, 'register' ) );
	}

	/**
	 * Registers the Submissions menu and the Submissions column on CF7's forms list.
	 *
	 * @return void
	 */
	public function register() {
		global $admin_page_hooks;

		// Contact Form 7 6.2+ moved its menu under the `wpcf7-dashboard` parent.
		$parent = isset( $admin_page_hooks['wpcf7-dashboard'] ) ? 'wpcf7-dashboard' : 'wpcf7';

		$this->filter( 'manage_' . get_plugin_page_hookname( 'wpcf7', $parent ) . '_columns', array( $this, 'add_table_column' ), 11 );

		$title    = esc_html__( 'Submissions', 'cf7-submissions' );
		$callback = array( $this, 'callback_main_menu' );

		$capability = $this->menu_capability();

		$this->add_menu( $title, $title, $capability, 'cf7-submissions', $callback, 'dashicons-feedback', $this->position_after( $parent ) );

		// Without this WordPress names the first submenu item after the menu; it is the Submissions list.
		$this->add_submenu( 'cf7-submissions', $title, $title, $capability, 'cf7-submissions', $callback );

		$this->add_unread_badge( current_user_can( 'manage_options' ) ? $this->unread_count() : 0 );
	}

	/**
	 * The capability the menu and its first item are registered with.
	 *
	 * Administrators get what they always had. Someone who only holds a Leads or Settings
	 * capability still has to reach the menu, because WordPress refuses a submenu page
	 * whose parent the user may not open. The Submissions list itself stays admin-only:
	 * `callback_main_menu()` shows them a pointer instead.
	 *
	 * @return string
	 */
	private function menu_capability() {
		if ( current_user_can( 'manage_options' ) ) {
			return 'manage_options';
		}

		foreach ( array( Caps::VIEW_LEADS, Caps::MANAGE_SETTINGS ) as $capability ) {
			if ( current_user_can( $capability ) ) {
				return $capability;
			}
		}

		return 'manage_options';
	}

	/**
	 * Appends the unread count to the menu's label.
	 *
	 * Added after the menu is registered, not in its title: WordPress derives the screen
	 * ID from the title, so a count in it would change the ID (and the saved column
	 * preferences) with every new entry.
	 *
	 * @param int $count Unread submissions.
	 * @return void
	 */
	private function add_unread_badge( $count ) {
		global $menu;

		if ( $count < 1 ) {
			return;
		}

		foreach ( (array) $menu as $position => $item ) {
			if ( isset( $item[2] ) && 'cf7-submissions' === $item[2] ) {
				$menu[ $position ][0] .= sprintf( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
					$count,
					esc_html( number_format_i18n( $count ) )
				);
				return;
			}
		}
	}

	/**
	 * Menu position that places this menu directly after Contact Form 7's.
	 *
	 * CF7 sits at position 30 unless another plugin moved it, so its real slot is read
	 * from the menu rather than assumed. WordPress keeps a fractional position unique,
	 * so the menu lands right below CF7's without pushing other items around.
	 *
	 * @param string $parent CF7's menu slug.
	 * @return float
	 */
	private function position_after( $parent ) {
		global $menu;

		foreach ( (array) $menu as $position => $item ) {
			if ( isset( $item[2] ) && $parent === $item[2] ) {
				return (float) $position + 0.01;
			}
		}

		return 30.01;
	}

	/**
	 * Inserts a Submissions column ahead of Author and Date on CF7's forms list.
	 *
	 * @param array $columns List table columns.
	 * @return array
	 */
	public function add_table_column( $columns ) {

		if ( ! isset( $columns['author'], $columns['date'] ) ) {
			return $columns;
		}

		$author = $columns['author'];
		$date   = $columns['date'];

		unset( $columns['author'], $columns['date'] );

		$columns['submissions'] = esc_html__( 'Submissions', 'cf7-submissions' );
		$columns['author']      = $author;
		$columns['date']        = $date;

		return $columns;
	}

	/**
	 * Number of unread submissions.
	 *
	 * The submission being viewed in this request is marked as read after the menu
	 * is rendered, so it is excluded from the count.
	 *
	 * @return int
	 */
	public function unread_count() {
		$viewing = 0;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (
			isset( $_GET['page'], $_GET['view'], $_REQUEST['cf7sub_nonce'] )
			&& 'cf7-submissions' === $_GET['page']
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['cf7sub_nonce'] ) ), 'cf7-submissions' )
		) {
			$viewing = absint( $_GET['view'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return ( new Database( 'submissions' ) )->get_count(
			array(
				array( 'seen' => 0 ),
				array( 'id' => array( '!=', $viewing ) ),
			)
		);
	}

	/**
	 * Renders the single submission or the submissions list.
	 *
	 * @return void
	 */
	public function callback_main_menu() {

		// Reached through a Leads or Settings capability only: the submissions are not theirs to read.
		if ( ! current_user_can( 'manage_options' ) ) {
			printf(
				'<div class="wrap"><h1>%1$s</h1><p>%2$s</p>%3$s</div>',
				esc_html__( 'Submissions', 'cf7-submissions' ),
				esc_html__( 'The submissions list is for administrators.', 'cf7-submissions' ),
				current_user_can( Caps::VIEW_LEADS ) ? sprintf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( add_query_arg( 'page', 'cf7-submissions-leads', admin_url( 'admin.php' ) ) ), esc_html__( 'Go to Leads', 'cf7-submissions' ) ) : ''
			);
			return;
		}

		echo '<div class="wrap metabox-holder">';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the single view template verifies the nonce.
		$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0;

		if ( $view > 0 ) {
			printf(
				'<h2>%1$s #%2$d <a class="page-title-action" href="%4$s">%3$s</a></h2>',
				esc_html__( 'Submission', 'cf7-submissions' ),
				(int) $view,
				esc_html__( 'All Submissions', 'cf7-submissions' ),
				esc_url( add_query_arg( 'page', 'cf7-submissions', admin_url( 'admin.php' ) ) )
			);

			// Template markup is generated by our own view and escaped inside it.
			echo Utility::get_template( 'submissions/single.php' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			printf( '<h2>%s</h2>', esc_html__( 'Submissions', 'cf7-submissions' ) );

			/**
			 * Fires above the submissions list.
			 */
			do_action( 'cf7sub_list_before' );

			echo Utility::get_template( 'submissions/list.php' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '</div><!-- .wrap.metabox-holder -->';
	}
}
