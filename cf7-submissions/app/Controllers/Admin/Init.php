<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Traits\Asset;
use CF7_Submissions\Helpers\Utility;
use CF7_Submissions\Models\Database;

/**
 * Admin assets, the loading modal and the plugin's action links.
 */
class Init {

	use Hook;
	use Asset;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'admin_enqueue_scripts', array( $this, 'add_assets' ) );
		$this->action( 'admin_footer', array( $this, 'modal' ) );
		$this->action( 'admin_notices', array( $this, 'orphan_notice' ) );
		$this->action( 'admin_post_cf7sub_dismiss_orphans', array( $this, 'dismiss_orphans' ) );
		$this->filter( 'plugin_action_links_contact-form-7/wp-contact-form-7.php', array( $this, 'action_links' ) );
		$this->filter( 'plugin_action_links_' . plugin_basename( CF7_SUBMISSIONS_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Enqueues and localises the admin script and stylesheets.
	 *
	 * @return void
	 */
	public function add_assets() {
		if ( ! Utility::is_plugin_screen() ) {
			return;
		}

		$this->enqueue_style( 'cf7-submissions_chosen', CF7_SUBMISSIONS_ASSETS_URL . 'admin/css/chosen.min.css', array(), '1.8.7' );
		$this->enqueue_script( 'cf7-submissions_chosen', CF7_SUBMISSIONS_ASSETS_URL . 'admin/js/chosen.jquery.min.js', array( 'jquery' ), '1.8.7' );

		$this->enqueue_style( 'cf7-submissions_admin', CF7_SUBMISSIONS_ASSETS_URL . 'admin/css/style.css' );
		$this->enqueue_script( 'cf7-submissions_admin', CF7_SUBMISSIONS_ASSETS_URL . 'admin/js/init.js', array( 'jquery', 'cf7-submissions_chosen' ) );

		$localized = array(
			'ajaxurl'      => admin_url( 'admin-ajax.php' ),
			'cf7sub_nonce' => wp_create_nonce( 'cf7-submissions' ),
			'confirm'      => esc_html__( 'Are you sure you want to delete this? The data and its associated files will be completely erased. This action cannot be undone!', 'cf7-submissions' ),
			'confirm_all'  => esc_html__( 'Are you sure you want to delete these? The data and their associated files will be completely erased. This action cannot be undone!', 'cf7-submissions' ),
			'unexpected'   => esc_html__( 'The server sent an unexpected reply. Check your PHP error log, or the browser console for the details.', 'cf7-submissions' ),
			'submissions'  => cf7sub_submission_counts(),
		);

		$this->localize_script( 'cf7-submissions_admin', 'CF7S', apply_filters( 'cf7-submissions-localized', $localized ) );
	}

	/**
	 * Counts saved field values that belong to no submission.
	 *
	 * Before the IP column was widened, an entry from an IPv6 visitor failed to save its
	 * row but still wrote its field values with `submission_id = 0`. Those entries never
	 * show in the list. The result is cached for an hour.
	 *
	 * `entries` is a lower bound: the most common field name appears once per lost entry
	 * of that form, so the largest count of any one field is at least the number of entries.
	 *
	 * @return array{values:int,entries:int}
	 */
	public function orphans() {
		global $wpdb;

		$stats = get_transient( 'cf7-submissions_orphans' );

		if ( ! is_array( $stats ) ) {
			$table = ( new Database( 'submission_data' ) )->get_table();

			$stats = array(
				'values'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE submission_id = 0" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
				'entries' => (int) $wpdb->get_var( "SELECT MAX(n) FROM ( SELECT COUNT(*) AS n FROM {$table} WHERE submission_id = 0 GROUP BY field ) AS per_field" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
			);

			set_transient( 'cf7-submissions_orphans', $stats, HOUR_IN_SECONDS );
		}

		return $stats;
	}

	/**
	 * The notice about orphaned values, or an empty string when there is nothing to say.
	 *
	 * Hidden once dismissed, and shown again only if more orphaned values turn up than
	 * were there when it was dismissed.
	 *
	 * @return string HTML.
	 */
	public function orphan_notice_html() {
		$stats = $this->orphans();

		if ( $stats['values'] < 1 || $stats['values'] <= (int) get_option( 'cf7-submissions_orphans_dismissed', 0 ) ) {
			return '';
		}

		$entries = max( 1, $stats['entries'] );

		$text = sprintf(
			/* translators: 1: number of saved field values, 2: "at least N lost entry/entries". */
			_n(
				'%1$s saved field value belongs to no submission, so it is not in the list (from %2$s). It was saved before the 0.80 fix, when a visitor with an IPv6 address made an entry fail to save. The data is still in your database; a recovery tool is planned.',
				'%1$s saved field values belong to no submission, so they are not in the list (from %2$s). They were saved before the 0.80 fix, when a visitor with an IPv6 address made an entry fail to save. The data is still in your database; a recovery tool is planned.',
				$stats['values'],
				'cf7-submissions'
			),
			number_format_i18n( $stats['values'] ),
			sprintf(
				/* translators: %s: number of lost entries. */
				_n( 'at least %s lost entry', 'at least %s lost entries', $entries, 'cf7-submissions' ),
				number_format_i18n( $entries )
			)
		);

		return sprintf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $text ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cf7sub_dismiss_orphans' ), 'cf7sub_dismiss_orphans' ) ),
			esc_html__( 'Dismiss', 'cf7-submissions' )
		);
	}

	/**
	 * Tells the admin about entries lost to the old IP column, on this plugin's screens.
	 *
	 * @return void
	 */
	public function orphan_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! Utility::is_plugin_screen() ) {
			return;
		}

		echo $this->orphan_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built.
	}

	/**
	 * Remembers how many orphaned values were there, so the notice stays away until there are more.
	 *
	 * @return void
	 */
	public function remember_orphans_dismissal() {
		update_option( 'cf7-submissions_orphans_dismissed', $this->orphans()['values'], false );
	}

	/**
	 * Handles the Dismiss link, then returns to the page it came from.
	 *
	 * @return void
	 */
	public function dismiss_orphans() {
		check_admin_referer( 'cf7sub_dismiss_orphans' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}

		$this->remember_orphans_dismissal();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=cf7-submissions' ) );
		exit;
	}

	/**
	 * Prints the loading modal the admin script toggles during AJAX calls.
	 *
	 * @return void
	 */
	public function modal() {
		if ( ! Utility::is_plugin_screen() ) {
			return;
		}

		printf(
			'<div id="cf7-submissions-modal" style="display: none">
				<img id="cf7-submissions-modal-loader" src="%1$s" alt="%2$s" />
			</div>',
			esc_url( CF7_SUBMISSIONS_ASSETS_URL . 'common/img/loader.gif' ),
			esc_attr__( 'Loading', 'cf7-submissions' )
		);
	}

	/**
	 * Adds a "Submissions" shortcut to the plugin rows of Contact Form 7 and this plugin.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$new_links = array(
			'submissions' => sprintf(
				'<a href="%1$s" style="font-weight: bold">%2$s</a>',
				esc_url( add_query_arg( 'page', 'cf7-submissions', admin_url( 'admin.php' ) ) ),
				esc_html__( 'Submissions', 'cf7-submissions' )
			),
		);

		return array_merge( $new_links, $links );
	}
}
