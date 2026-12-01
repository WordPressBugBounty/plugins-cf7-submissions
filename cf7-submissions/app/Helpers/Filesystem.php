<?php
namespace CF7_Submissions\Helpers;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

/**
 * Direct filesystem access for submission attachments.
 *
 * Attachments live in a private uploads folder, so the "direct" method is the
 * right one: there is no credentials prompt to run through.
 */
class Filesystem extends \WP_Filesystem_Direct {

	/**
	 * Skips the parent constructor — it only prepares an error object this class never reads.
	 */
	public function __construct() {}

	/**
	 * Creates a directory and locks it against direct web access.
	 *
	 * @param string $dir Absolute directory path.
	 * @return void
	 */
	public function prepare_dir( $dir ) {

		$htaccess_file = path_join( $dir, '.htaccess' );

		if ( $this->exists( $htaccess_file ) ) {
			return;
		}

		$this->mkdir( $dir, 0755 );

		if ( $this->is_dir( $dir ) && $this->is_writable( $dir ) ) {
			$this->put_contents(
				$htaccess_file,
				"# Apache 2.4+\n<IfModule authz_core_module>\n\tRequire all denied\n</IfModule>\n\n# Apache 2.2\n<IfModule !authz_core_module>\n\tDeny from all\n</IfModule>\n",
				0644
			);
		}
	}
}
