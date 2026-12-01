<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;

/**
 * Lets an admin reply to a submitter from the single submission screen.
 */
class Contact {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->ajax_priv( 'cf7s-contact', array( $this, 'send' ) );
	}

	/**
	 * Sends the reply and answers the AJAX call.
	 *
	 * @return void
	 */
	public function send() {

		if (
			! isset( $_REQUEST['cf7sub_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['cf7sub_nonce'] ) ), 'cf7-submissions' )
			|| ! current_user_can( 'manage_options' )
		) {
			wp_send_json_error(
				array(
					'status'  => 0,
					'message' => __( 'Unauthorized', 'cf7-submissions' ),
				),
				401
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$recipients = empty( $_POST['to'] ) ? array() : array_filter( array_map( 'sanitize_email', wp_unslash( (array) $_POST['to'] ) ) );
		$subject    = empty( $_POST['subject'] ) ? '' : sanitize_text_field( wp_unslash( $_POST['subject'] ) );
		$message    = empty( $_POST['message'] ) ? '' : sanitize_textarea_field( wp_unslash( $_POST['message'] ) );
		$id         = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $recipients ) ) {
			$this->fail( __( 'Failed. Please choose a recipient.', 'cf7-submissions' ) );
		}

		if ( '' === $subject ) {
			$this->fail( __( 'Failed. Please add a subject.', 'cf7-submissions' ) );
		}

		if ( '' === $message ) {
			$this->fail( __( 'Failed. Please add a message.', 'cf7-submissions' ) );
		}

		if ( ! wp_mail( $recipients, $subject, $message ) ) {
			$this->fail( __( 'Failed. The email could not be sent.', 'cf7-submissions' ) );
		}

		wp_send_json_success(
			array(
				'status'  => 1,
				'message' => __( 'Email sent successfully', 'cf7-submissions' ),
			),
			200
		);
	}

	/**
	 * Answers the AJAX call with a failure message.
	 *
	 * @param string $message Message shown to the admin.
	 * @return void
	 */
	private function fail( $message ) {
		wp_send_json_success(
			array(
				'status'  => 0,
				'message' => $message,
			),
			200
		);
	}
}
