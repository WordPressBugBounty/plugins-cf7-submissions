<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Models\Database;
use CF7_Submissions\Models\Submission as Submission_Model;
use CF7_Submissions\Helpers\Filesystem;

// Every request handler below runs only after is_authorized() has verified the nonce and capability.
// phpcs:disable WordPress.Security.NonceVerification

/**
 * Handles the delete, read/unread, bulk and download requests of the Submissions screen.
 */
class Submission {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'admin_init', array( $this, 'delete' ) );
		$this->action( 'admin_init', array( $this, 'read_unread' ) );
		$this->action( 'admin_init', array( $this, 'bulk_action' ) );
		$this->action( 'admin_init', array( $this, 'download' ) );
	}

	/**
	 * Whether the current request is an authorised action on the Submissions screen.
	 *
	 * @return bool
	 */
	private function is_authorized() {
		return isset( $_REQUEST['cf7sub_nonce'], $_GET['page'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['cf7sub_nonce'] ) ), 'cf7-submissions' )
			&& current_user_can( 'manage_options' )
			&& 'cf7-submissions' === $_GET['page'];
	}

	/**
	 * Sends the user back to the submissions list.
	 *
	 * @return void
	 */
	private function redirect_to_list() {
		wp_safe_redirect( add_query_arg( 'page', 'cf7-submissions', admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Deletes one submission.
	 *
	 * @return void
	 */
	public function delete() {
		if ( ! $this->is_authorized() || empty( $_GET['delete'] ) ) {
			return;
		}

		( new Submission_Model() )->delete( absint( $_GET['delete'] ) );

		$this->redirect_to_list();
	}

	/**
	 * Marks one submission as read or unread.
	 *
	 * @return void
	 */
	public function read_unread() {
		if ( ! $this->is_authorized() || ! ( isset( $_GET['read'] ) || isset( $_GET['unread'] ) ) ) {
			return;
		}

		$is_read = isset( $_GET['read'] );
		$id      = absint( $is_read ? $_GET['read'] : $_GET['unread'] );

		( new Submission_Model() )->set_seen( $id, $is_read );

		$this->redirect_to_list();
	}

	/**
	 * Runs the bulk action chosen above or below the list.
	 *
	 * @return void
	 */
	public function bulk_action() {
		if ( ! $this->is_authorized() || ! isset( $_POST['action'], $_POST['ids'] ) ) {
			return;
		}

		// The bottom dropdown is submitted as `action2`.
		$action = sanitize_key( wp_unslash( $_POST['action'] ) );

		if ( '-1' === $action && isset( $_POST['action2'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}

		$ids = array_map(
			function ( $id ) {
				return absint( str_replace( '#', '', $id ) );
			},
			array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['ids'] ) )
		);

		$model = new Submission_Model();

		foreach ( $ids as $id ) {
			if ( 'read' === $action ) {
				$model->set_seen( $id, true );
			} elseif ( 'unread' === $action ) {
				$model->set_seen( $id, false );
			} elseif ( 'delete' === $action ) {
				$model->delete( $id );
			}
		}
	}

	/**
	 * Streams an uploaded attachment, only ever from inside the plugin's upload directory.
	 *
	 * @return void
	 */
	public function download() {
		if ( ! $this->is_authorized() || empty( $_GET['download'] ) ) {
			return;
		}

		$file = ( new Database( 'submission_files' ) )->get_by_id( absint( $_GET['download'] ) );

		if ( ! $file ) {
			return;
		}

		$upload_dir = realpath( cf7sub_upload_dir() );
		$file_path  = realpath( trailingslashit( cf7sub_upload_dir() ) . $file->path );

		// Make sure the file exists and resides inside the upload directory.
		if (
			! $upload_dir || ! $file_path
			|| 0 !== strpos( wp_normalize_path( $file_path ), trailingslashit( wp_normalize_path( $upload_dir ) ) )
			|| ! is_file( $file_path )
		) {
			return;
		}

		// Set headers to force a file download.
		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $file->name ) . '"' );
		header( 'Expires: 0' );
		header( 'Cache-Control: must-revalidate' );
		header( 'Pragma: public' );
		header( 'Content-Length: ' . filesize( $file_path ) );

		// The file is a raw download, not markup — escaping it would corrupt it.
		exit( ( new Filesystem() )->get_contents( $file_path ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
