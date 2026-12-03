<?php
namespace CF7_Submissions\Bootstrap;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Leads\Backfill;
use CF7_Submissions\Leads\Retention;
use CF7_Submissions\Privacy\Eraser;
use CF7_Submissions\Privacy\Exporter;

/**
 * Boots the plugin's controllers for the current request context.
 */
class Initializer {

	/**
	 * Controllers that only run inside wp-admin.
	 *
	 * @var string[]
	 */
	private $admin_controllers = array(
		\CF7_Submissions\Controllers\Admin\Init::class,
		\CF7_Submissions\Controllers\Admin\Menu::class,
		\CF7_Submissions\Controllers\Admin\Leads::class,
		\CF7_Submissions\Controllers\Admin\Form_Panel::class,
		\CF7_Submissions\Controllers\Admin\Settings::class,
		\CF7_Submissions\Controllers\Admin\Submission::class,
		\CF7_Submissions\Controllers\Admin\Table::class,
		\CF7_Submissions\Controllers\Admin\Contact::class,
		\CF7_Submissions\Controllers\Admin\Marketing::class,
	);

	/**
	 * Controllers that only run on the public-facing site.
	 *
	 * @var string[]
	 */
	private $front_controllers = array(
		\CF7_Submissions\Controllers\Front\Init::class,
	);

	/**
	 * Controllers that run in both contexts.
	 *
	 * @var string[]
	 */
	private $common_controllers = array(
		\CF7_Submissions\Controllers\Common\Submission::class,
	);

	/**
	 * Initialize the plugin's components.
	 */
	public static function initialize() {
		$initializer = new self();

		Caps::register();

		add_action( 'init', array( $initializer, 'load_textdomain' ) );
		add_action( 'admin_init', array( Installer::class, 'maybe_upgrade' ) );
		add_action( 'init', array( Installer::class, 'schedule_upgrade' ) );
		add_action( Installer::UPGRADE_HOOK, array( Installer::class, 'maybe_upgrade' ) );
		add_action( Backfill::HOOK, array( Backfill::class, 'cron' ) );
		// Admin only: reading an option that was never saved costs a query on every request, and the job is set up when the period is saved.
		add_action( 'admin_init', array( Retention::class, 'schedule' ) );
		add_action( Retention::HOOK, array( Retention::class, 'cron' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( Exporter::class, 'register' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( Eraser::class, 'register' ) );

		// Common controllers load first, so the context controllers can rely on what they register.
		$initializer->load_common_controllers();
		$initializer->load_admin_controllers();
		$initializer->load_public_controllers();
	}

	/**
	 * Loads the plugin translations.
	 *
	 * Hooked to `init` — loading earlier triggers a `_load_textdomain_just_in_time`
	 * notice on WordPress 6.7+.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'cf7-submissions', false, dirname( plugin_basename( CF7_SUBMISSIONS_FILE ) ) . '/languages' );
	}

	/**
	 * Initialize controllers for wp-admin.
	 */
	private function load_admin_controllers() {
		if ( is_admin() ) {
			$this->boot( $this->admin_controllers );
		}
	}

	/**
	 * Initialize controllers for public-facing parts of the site.
	 */
	private function load_public_controllers() {
		if ( ! is_admin() ) {
			$this->boot( $this->front_controllers );
		}
	}

	/**
	 * Initialize controllers that operate on both admin and public.
	 */
	private function load_common_controllers() {
		$this->boot( $this->common_controllers );
	}

	/**
	 * Instantiates a list of controllers.
	 *
	 * Registering controllers explicitly (rather than globbing the directory on
	 * every request) keeps boot order deterministic and avoids three filesystem
	 * scans per page load.
	 *
	 * @param string[] $controllers Fully qualified class names.
	 */
	private function boot( array $controllers ) {
		/**
		 * Filters the controllers instantiated on this request.
		 *
		 * @param string[] $controllers Fully qualified class names.
		 */
		$controllers = (array) apply_filters( 'cf7-submissions_controllers', $controllers );

		foreach ( $controllers as $controller ) {
			if ( class_exists( $controller ) ) {
				new $controller();
			}
		}
	}
}
