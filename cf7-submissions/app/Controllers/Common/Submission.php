<?php
namespace CF7_Submissions\Controllers\Common;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Models\Submission as Submission_Model;

/**
 * Captures every Contact Form 7 submission as it is sent.
 *
 * Common rather than front-only: forms can also be submitted through admin-ajax.
 */
class Submission {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->action( 'wpcf7_mail_sent', array( $this, 'store' ) );
		$this->action( 'wpcf7_mail_failed', array( $this, 'store' ) );
	}

	/**
	 * Stores the submission that is being processed.
	 *
	 * Runs for both sent and failed mail so a bounced notification never loses the entry.
	 *
	 * @param \WPCF7_ContactForm $contact_form The form that was submitted.
	 * @return void
	 */
	public function store( $contact_form ) {
		/*
		 * The hidden `cf7sub_nonce` field only tells us the form was rendered with this
		 * plugin active. It is deliberately not verified as a nonce: this is a public
		 * form post, and a cached page's nonce would expire and silently drop entries.
		 */
		if ( ! isset( $_POST['cf7sub_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$submission = \WPCF7_Submission::get_instance();

		if ( ! $submission ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		// A user ID the site did not sign (forged, tampered or missing) is stored as 0.
		$user_id = isset( $_POST['cf7s-user_id'] ) ? cf7sub_verify_user_id( sanitize_text_field( wp_unslash( $_POST['cf7s-user_id'] ) ) ) : 0;

		$submission_id = ( new Submission_Model() )->store(
			array(
				'form_id' => isset( $_POST['_wpcf7'] ) ? absint( $_POST['_wpcf7'] ) : 0,
				'post_id' => isset( $_POST['_wpcf7_container_post'] ) ? absint( $_POST['_wpcf7_container_post'] ) : 0,
				'user_id' => $user_id,
				'ip'      => cf7sub_user_ip(),
				'time'    => date_i18n( 'U' ),
			),
			(array) $submission->get_posted_data(),
			(array) $submission->uploaded_files()
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( $submission_id ) {
			/**
			 * Fires after a submission and its files are stored.
			 *
			 * @param int                $submission_id The new submission ID.
			 * @param \WPCF7_ContactForm $contact_form The form that was submitted.
			 */
			do_action( 'cf7sub_submission_stored', $submission_id, $contact_form );
		}
	}
}
