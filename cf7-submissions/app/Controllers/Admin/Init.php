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
			'submissions'  => cf7sub_submission_counts(),
		);

		$this->localize_script( 'cf7-submissions_admin', 'CF7S', apply_filters( 'cf7-submissions-localized', $localized ) );
	}

	/**
	 * Counts saved field values that belong to no submission.
	 *
	 * Before the IP column was widened, an entry from an IPv6 visitor failed to save its
	 * row but still wrote its field values with `submission_id = 0`. Those entries never
	 * show in the list. The count is cached for an hour.
	 *
	 * @return int
	 */
	public function orphan_count() {
		$count = get_transient( 'cf7-submissions_orphans' );

		if ( false === $count ) {
			$count = ( new Database( 'submission_data' ) )->get_count( array( array( 'submission_id' => 0 ) ) );
			set_transient( 'cf7-submissions_orphans', $count, HOUR_IN_SECONDS );
		}

		return (int) $count;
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

		$count = $this->orphan_count();

		if ( ! $count ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: number of saved field values. */
					_n(
						'%s saved field value belongs to no entry. It comes from a form submitted before the IPv6 fix and cannot be shown in the list. A recovery tool is planned.',
						'%s saved field values belong to no entry. They come from forms submitted before the IPv6 fix and cannot be shown in the list. A recovery tool is planned.',
						$count,
						'cf7-submissions'
					),
					number_format_i18n( $count )
				)
			)
		);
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
