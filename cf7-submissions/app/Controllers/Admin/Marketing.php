<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use Codexpert\Plugin\Notice;
use Pluggable\Marketing\Feature;
use Pluggable\Marketing\Survey;
use Pluggable\Marketing\Deactivator;

/**
 * Boots the bundled Codexpert/Pluggable admin modules: requirement notices,
 * "more plugins" suggestions, the usage survey and the deactivation survey.
 */
class Marketing {

	/**
	 * Constructor to boot the modules.
	 */
	public function __construct() {
		$plugin = $this->plugin_data();

		new Notice( $plugin );

		new Feature(
			$plugin,
			array(
				// The last one shows up first.
				'featured' => array( 'image-sizes', 'wc-affiliate', 'easycommerce' ),
				'reserved' => array(),
			)
		);

		new Survey( $plugin );
		new Deactivator( $plugin );
	}

	/**
	 * The plugin descriptor the bundled modules expect.
	 *
	 * @return array
	 */
	private function plugin_data() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin = get_plugin_data( CF7_SUBMISSIONS_FILE, false, false );

		$plugin['basename'] = plugin_basename( CF7_SUBMISSIONS_FILE );
		$plugin['file']     = CF7_SUBMISSIONS_FILE;
		$plugin['server']   = apply_filters( 'cf7-submissions_server', 'https://codexpert.io/dashboard' );
		$plugin['min_php']  = '7.4';
		$plugin['min_wp']   = '6.0';
		$plugin['icon']     = CF7_SUBMISSIONS_ASSETS_URL . 'common/img/icon.png';
		$plugin['depends']  = array( 'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7' );

		$plugin['hash_deactivator'] = 'fd149c48-25af-4612-8e6e-06496e983099';
		$plugin['hash_survey']      = '680b0b59-8acf-4c44-a020-ff106ba4c2df';
		$plugin['hash_wizard']      = '193060fe-c1f6-42ed-92f7-2b652bd75b0c';

		return $plugin;
	}
}
