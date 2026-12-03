<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Helpers\Reply_Headers;
use CF7_Submissions\Leads\Field_Map;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Models\Database;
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
			|| ! cf7sub_user_can( Caps::MANAGE_LEADS )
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

		// Only an address the submission holds, or a lead's own, so this cannot be used to mail strangers.
		foreach ( $recipients as $recipient ) {
			if ( ! $this->may_reply_to( $recipient, $id ) ) {
				$lead = Lead::find_by_email( $recipient );

				$this->fail(
					$lead && 'blocked' === $lead['email_status']
						? __( 'Failed. This address is blocked from receiving email.', 'cf7-submissions' )
						: __( 'Failed. Please choose a recipient from the list.', 'cf7-submissions' )
				);
			}
		}

		if ( '' === $subject ) {
			$this->fail( __( 'Failed. Please add a subject.', 'cf7-submissions' ) );
		}

		if ( '' === $message ) {
			$this->fail( __( 'Failed. Please add a message.', 'cf7-submissions' ) );
		}

		if ( ! wp_mail( $recipients, $subject, $message, $this->headers( $id ) ) ) {
			$this->fail( __( 'Failed. The email could not be sent.', 'cf7-submissions' ) );
		}

		// Note the reply on the lead's timeline. A lead problem must not turn a sent email into a failure.
		if ( Installer::schema_ready( Installer::ACTIVITY_VERSION ) ) {
			try {
				foreach ( $recipients as $recipient ) {
					Lead::record_reply( $recipient, $subject, $message, get_current_user_id() );
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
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
	 * Whether a reply may go to an address.
	 *
	 * Yes for a lead's address (unless it is blocked), or for an address among the values of
	 * the submission the reply is about.
	 *
	 * @param string $email         Address.
	 * @param int    $submission_id Submission the reply is about. 0 when none.
	 * @return bool
	 */
	public function may_reply_to( $email, $submission_id ) {
		global $wpdb;

		$normal = Field_Map::normalise_email( $email );

		if ( '' === $normal ) {
			return false;
		}

		$lead = Lead::find_by_email( $normal );

		if ( $lead ) {
			return 'blocked' !== $lead['email_status'];
		}

		if ( ! $submission_id ) {
			return false;
		}

		$table = ( new Database( 'submission_data' ) )->get_table();

		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE submission_id = %d AND LOWER(TRIM(value)) = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
				(int) $submission_id,
				$normal
			)
		);
	}

	/**
	 * Headers for a reply to a submission: the From (and Reply-To) its form is set up with.
	 *
	 * Never fails the reply. A missing submission or form, or an unusable value, gives no
	 * headers, and WordPress sends with its own default.
	 *
	 * @param int $submission_id Submission ID.
	 * @return string[]
	 */
	public function headers( $submission_id ) {
		try {
			$submission = $submission_id ? ( new Database( 'submissions' ) )->get_by_id( (int) $submission_id ) : null;

			return $submission ? Reply_Headers::for_form( (int) $submission->form_id ) : array();
		} catch ( \Throwable $e ) {
			return array();
		}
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
