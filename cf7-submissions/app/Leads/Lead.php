<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Helpers\Utility;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table names come from $wpdb->prefix and IDs are cast to integers.
/**
 * Writes leads: one row per email, filled from the submissions that mention it.
 */
class Lead {

	/**
	 * Workflow statuses. 1.0 adds more but never changes these.
	 *
	 * @return array<string,string> Status => label.
	 */
	public static function statuses() {
		return apply_filters(
			'cf7sub_lead_statuses',
			array(
				'needs_reply' => __( 'Needs reply', 'cf7-submissions' ),
				'replied'     => __( 'Replied', 'cf7-submissions' ),
				'closed'      => __( 'Closed', 'cf7-submissions' ),
				'spam'        => __( 'Spam', 'cf7-submissions' ),
			)
		);
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Table without prefix.
	 * @return string
	 */
	public static function table( $name = 'leads' ) {
		global $wpdb;

		return $wpdb->prefix . 'cf7_' . $name;
	}

	/**
	 * Converts a submission's stored time to a UTC datetime.
	 *
	 * `cf7_submissions.time` holds the site-local clock reading as if it were a UTC
	 * timestamp (WordPress's `date_i18n( 'U' )`), so it is read back as local time.
	 *
	 * @param int $time Stored value.
	 * @return string `Y-m-d H:i:s` in UTC.
	 */
	public static function utc_from_site_time( $time ) {
		$local = date_create( gmdate( 'Y-m-d H:i:s', (int) $time ), wp_timezone() );

		if ( ! $local ) {
			return gmdate( 'Y-m-d H:i:s' );
		}

		return $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Creates the lead, or updates the one with this email.
	 *
	 * One statement, so two submissions arriving together cannot create two rows. Blank
	 * profile fields are filled, filled ones are kept. With `$reopen`, a lead that was
	 * replied to or closed goes back to "needs reply" (a new message arrived); `spam`
	 * leads stay as they are.
	 *
	 * @param array<string,string> $details   Output of `Field_Map::resolve()`, with an email.
	 * @param string               $seen_at   UTC datetime of the submission.
	 * @param bool                 $reopen    Whether this submission reopens a finished lead.
	 * @return int Lead ID, or 0 on failure.
	 */
	public static function upsert( array $details, $seen_at, $reopen ) {
		global $wpdb;

		/**
		 * Filters a lead's details just before they are written.
		 *
		 * For a new lead and for an existing one, from live capture and the backfill. Return the
		 * array with what you changed. The result is cleaned like `cf7sub_lead_field_map`. An
		 * email you blank is ignored: a lead that cannot be written looks like a failed write
		 * and would be retried. To make no lead from a submission, use `cf7sub_lead_field_map`.
		 *
		 * @param array{email:string,first_name:string,last_name:string,phone:string,company:string} $details The details.
		 * @param string $context `upsert`.
		 */
		$filtered = Field_Map::sanitize_details( apply_filters( 'cf7sub_lead_before_save', $details, 'upsert' ), $details );

		if ( '' === $filtered['email'] ) {
			$filtered['email'] = $details['email'];
		}

		$details = $filtered;

		if ( '' === $details['email'] ) {
			return 0;
		}

		$table = self::table();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$sql = $wpdb->prepare(
			"INSERT INTO {$table}
				(email, first_name, last_name, phone, company, status, source, consent, consent_source, consent_at,
				 email_status, unsubscribe_token, submissions_count, first_seen_at, last_seen_at, created_at, updated_at)
			VALUES
				(%s, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), 'needs_reply', 'cf7', 'enquiry', 'cf7_form', %s,
				 'active', %s, 0, %s, %s, %s, %s)
			ON DUPLICATE KEY UPDATE
				id          = LAST_INSERT_ID(id),
				first_name  = IF(first_name IS NULL OR first_name = '', NULLIF(%s, ''), first_name),
				last_name   = IF(last_name IS NULL OR last_name = '', NULLIF(%s, ''), last_name),
				phone       = IF(phone IS NULL OR phone = '', NULLIF(%s, ''), phone),
				company     = IF(company IS NULL OR company = '', NULLIF(%s, ''), company),
				first_seen_at = LEAST(first_seen_at, %s),
				last_seen_at  = GREATEST(last_seen_at, %s),
				status      = IF(%d = 1 AND status IN ('replied', 'closed'), 'needs_reply', status),
				updated_at  = %s",
			$details['email'],
			$details['first_name'],
			$details['last_name'],
			$details['phone'],
			$details['company'],
			$now,
			bin2hex( random_bytes( 16 ) ),
			$seen_at,
			$seen_at,
			$now,
			$now,
			$details['first_name'],
			$details['last_name'],
			$details['phone'],
			$details['company'],
			$seen_at,
			$seen_at,
			$reopen ? 1 : 0,
			$now
		);

		if ( false === $wpdb->query( $sql ) ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes leads with their notes and activity. Their submissions are kept, unlinked.
	 *
	 * A later submission from the same address starts a fresh lead. Writes one audit entry.
	 *
	 * @param int[] $ids Lead IDs.
	 * @return int Leads deleted.
	 */
	public static function delete_many( array $ids ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );

		if ( ! $ids ) {
			return 0;
		}

		$list = implode( ',', $ids );

		// What the leads were, for anyone told afterwards: the rows are gone by then.
		$gone = (array) $wpdb->get_results( 'SELECT * FROM ' . self::table() . " WHERE id IN ({$list})", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.

		// lead_id 0 means "unlinked on purpose": linking submissions to leads again skips it (NULL means "not done yet").
		$wpdb->query( 'UPDATE ' . self::table( 'submissions' ) . " SET lead_id = 0 WHERE lead_id IN ({$list})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.
		$wpdb->query( 'DELETE FROM ' . self::table( 'lead_notes' ) . " WHERE lead_id IN ({$list})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'DELETE FROM ' . self::table( 'lead_events' ) . " WHERE lead_id IN ({$list})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$deleted = (int) $wpdb->query( 'DELETE FROM ' . self::table() . " WHERE id IN ({$list})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		Audit::log( 'bulk_delete', 'lead', null, 'ok', array( 'leads' => $deleted ) );

		// Tell listeners only about leads that are really gone.
		$left = array_map( 'intval', (array) $wpdb->get_col( 'SELECT id FROM ' . self::table() . " WHERE id IN ({$list})" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- IDs are cast to integers.

		foreach ( $gone as $lead ) {
			if ( in_array( (int) $lead['id'], $left, true ) ) {
				continue;
			}

			/**
			 * Fires after a lead, its notes and its activity were deleted. Its submissions are kept.
			 *
			 * @param int   $lead_id The deleted lead's ID.
			 * @param array $lead    The lead as it was just before it was deleted.
			 */
			do_action( 'cf7sub_lead_deleted', (int) $lead['id'], $lead );
		}

		return $deleted;
	}

	/**
	 * Recomputes the submission count of every lead. Backs the "Recount" tool.
	 *
	 * @return int Leads whose count changed.
	 */
	public static function recount_all() {
		global $wpdb;

		$leads       = self::table();
		$submissions = self::table( 'submissions' );

		$changed = $wpdb->query( "UPDATE {$leads} c SET c.submissions_count = (SELECT COUNT(*) FROM {$submissions} s WHERE s.lead_id = c.id)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.

		return (int) $changed;
	}

	/**
	 * Recomputes the submission count of leads from the submissions themselves.
	 *
	 * Counted, never incremented, so a retry or a crash cannot double count.
	 *
	 * @param int[] $lead_ids Lead IDs.
	 * @return void
	 */
	public static function recount( array $lead_ids ) {
		global $wpdb;

		$ids = array_filter( array_map( 'absint', $lead_ids ) );

		if ( ! $ids ) {
			return;
		}

		$leads       = self::table();
		$submissions = self::table( 'submissions' );

		$wpdb->query(
			"UPDATE {$leads} c
			SET c.submissions_count = (SELECT COUNT(*) FROM {$submissions} s WHERE s.lead_id = c.id)
			WHERE c.id IN (" . implode( ',', $ids ) . ')'
		);
	}

	/**
	 * Links a stored submission to a lead, for a submission that was just saved.
	 *
	 * Never throws: a lead problem must not lose the submission.
	 *
	 * @param int                 $submission_id Submission ID.
	 * @param array<string,mixed> $fields        Submitted field values.
	 * @param int                 $time          The submission's stored time.
	 * @param int                 $form_id       The form it came from, for its lead settings.
	 * @return int Lead ID, or 0 when the submission has no email or the write failed.
	 */
	public static function capture( $submission_id, array $fields, $time, $form_id = 0 ) {
		global $wpdb;

		try {
			$details = Field_Map::resolve( $fields, Form_Settings::get( $form_id ) );

			if ( '' === $details['email'] ) {
				return 0;
			}

			$lead_id = self::upsert( $details, self::utc_from_site_time( $time ), true );

			if ( ! $lead_id ) {
				// The write failed (a deadlock, a lock wait): have the backfill link it a minute from now.
				Backfill::catch_up( $submission_id );

				return 0;
			}

			$wpdb->update( self::table( 'submissions' ), array( 'lead_id' => $lead_id ), array( 'id' => (int) $submission_id ) );
			self::recount( array( $lead_id ) );

			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT submissions_count FROM ' . self::table() . ' WHERE id = %d', $lead_id ) );

			/**
			 * Fires after a submission is linked to a lead.
			 *
			 * @param int $lead_id    Lead ID.
			 * @param int $submission_id Submission ID.
			 */
			do_action( $count > 1 ? 'cf7sub_lead_updated' : 'cf7sub_lead_created', $lead_id, (int) $submission_id );

			return $lead_id;
		} catch ( \Throwable $e ) {
			Backfill::catch_up( $submission_id );

			return 0;
		}
	}

	/**
	 * One lead by ID.
	 *
	 * @param int $id Lead ID.
	 * @return array<string,mixed>|null
	 */
	public static function find( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ), ARRAY_A );

		return $row ? $row : null;
	}

	/**
	 * Finds a lead by its address.
	 *
	 * @param string $email Address, in any case.
	 * @return array|null The lead row, or null when the address is not valid or unknown.
	 */
	public static function find_by_email( $email ) {
		global $wpdb;

		$email = Field_Map::normalise_email( $email );

		if ( '' === $email ) {
			return null;
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE email = %s', $email ), ARRAY_A );

		return $row ? $row : null;
	}

	/**
	 * A safe mailto: link for an address that came from a public form.
	 *
	 * `is_email()` accepts `?`, `&` and `=` in the local part, so `x?bcc=evil@example.com` is a
	 * valid address that, in a bare mailto: link, adds a recipient or a body. Encoding every
	 * character but the `@` keeps the link to one recipient.
	 *
	 * @param string $email Address.
	 * @return string URL, already safe to print in an href.
	 */
	public static function mailto( $email ) {
		return esc_url( 'mailto:' . str_replace( '%40', '@', rawurlencode( (string) $email ) ) );
	}

	/**
	 * Admin URL of a lead's screen.
	 *
	 * @param int                 $id   Lead ID.
	 * @param array<string,mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( $id, array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'cf7-submissions-leads',
					'lead' => (int) $id,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Saves the editable profile fields. Blank values clear the field.
	 *
	 * @param int                 $id      Lead ID.
	 * @param array<string,mixed> $profile Posted values: first_name, last_name, phone, company, job_title.
	 * @return bool True when the lead exists and the write ran.
	 */
	public static function update_profile( $id, array $profile ) {
		global $wpdb;

		/**
		 * Filters the profile fields an admin saved, before they are cleaned and written.
		 *
		 * @param array<string,mixed> $profile first_name, last_name, phone, company and job_title.
		 * @param string              $context `profile`.
		 */
		$profile = Utility::array_or( apply_filters( 'cf7sub_lead_before_save', $profile, 'profile' ), $profile );

		$limits = array(
			'first_name' => 100,
			'last_name'  => 100,
			'phone'      => 50,
			'company'    => 190,
			'job_title'  => 150,
		);
		$data   = array();

		foreach ( $limits as $field => $limit ) {
			// A value that is not text (an array posted by hand) is ignored, not turned into the word "Array".
			if ( ! isset( $profile[ $field ] ) || ! is_scalar( $profile[ $field ] ) ) {
				continue;
			}

			$value          = trim( sanitize_text_field( (string) $profile[ $field ] ) );
			$value          = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit, 'UTF-8' ) : substr( $value, 0, $limit );
			$data[ $field ] = '' === $value ? null : $value;
		}

		if ( ! $data || ! self::find( $id ) ) {
			return false;
		}

		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Blocks or unblocks a lead's address.
	 *
	 * Blocking is separate from the workflow status (D8): it stops replies from the plugin
	 * and, later, any sending, whatever the status says. Unblocking puts back `unsubscribed`
	 * for someone who had unsubscribed, never `active`, so it cannot undo their choice.
	 *
	 * @param int    $id     Lead ID.
	 * @param string $status `blocked` or `active`.
	 * @param int    $actor  User who made the change. Defaults to the current user.
	 * @return bool True when the setting changed.
	 */
	public static function set_email_status( $id, $status, $actor = 0 ) {
		global $wpdb;

		$lead = self::find( $id );

		if ( ! $lead || ! in_array( $status, array( 'blocked', 'active' ), true ) ) {
			return false;
		}

		if ( 'blocked' === $status && 'blocked' === $lead['email_status'] ) {
			return false;
		}

		if ( 'active' === $status ) {
			// Only a blocked address is unblocked; any other state is not ours to reset.
			if ( 'blocked' !== $lead['email_status'] ) {
				return false;
			}

			$status = $lead['unsubscribed_at'] ? 'unsubscribed' : 'active';
		}

		$updated = $wpdb->update(
			self::table(),
			array(
				'email_status' => $status,
				'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $id )
		);

		if ( false === $updated ) {
			return false;
		}

		Timeline::log(
			$id,
			'email_status',
			null,
			null,
			array(
				'from' => $lead['email_status'],
				'to'   => $status,
			),
			$actor ? $actor : null
		);

		return true;
	}

	/**
	 * Changes a lead's status and notes it on the timeline.
	 *
	 * @param int    $id     Lead ID.
	 * @param string $status One of `statuses()`.
	 * @param int    $actor  User who made the change. Defaults to the current user.
	 * @return bool True when the status changed.
	 */
	public static function set_status( $id, $status, $actor = 0 ) {
		global $wpdb;

		$lead = self::find( $id );

		if ( ! $lead || ! isset( self::statuses()[ $status ] ) || $lead['status'] === $status ) {
			return false;
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array(
			'status'     => $status,
			'updated_at' => $now,
		);

		if ( 'replied' === $status ) {
			$data['last_replied_at'] = $now;
		}

		if ( false === $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) ) ) {
			return false;
		}

		Timeline::log(
			$id,
			'status',
			null,
			null,
			array(
				'from' => $lead['status'],
				'to'   => $status,
			),
			$actor ? $actor : null
		);

		return true;
	}

	/**
	 * Notes that an email was sent to an address, if it belongs to a lead.
	 *
	 * Marks the lead replied and logs the subject and the start of the message.
	 *
	 * @param string $email   Recipient.
	 * @param string $subject Subject sent.
	 * @param string $message Body sent.
	 * @param int    $actor   User who sent it. Defaults to the current user.
	 * @return int Lead ID, or 0 when the address is not a lead.
	 */
	public static function record_reply( $email, $subject, $message, $actor = 0 ) {
		global $wpdb;

		$email = Field_Map::normalise_email( $email );

		if ( '' === $email ) {
			return 0;
		}

		$lead = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM ' . self::table() . ' WHERE email = %s', $email ), ARRAY_A );

		if ( ! $lead ) {
			return 0;
		}

		$id = (int) $lead['id'];

		$now = gmdate( 'Y-m-d H:i:s' );

		$wpdb->update(
			self::table(),
			array(
				'status'            => 'spam' === $lead['status'] ? 'spam' : 'replied',
				'last_replied_at'   => $now,
				'last_contacted_at' => $now,
				'updated_at'        => $now,
			),
			array( 'id' => $id )
		);

		$excerpt = trim( sanitize_text_field( $message ) );

		Timeline::log(
			$id,
			'reply',
			null,
			null,
			array(
				'subject' => sanitize_text_field( $subject ),
				'excerpt' => function_exists( 'mb_substr' ) ? mb_substr( $excerpt, 0, 200, 'UTF-8' ) : substr( $excerpt, 0, 200 ),
			),
			$actor ? $actor : null
		);

		return $id;
	}

	/**
	 * One page of a lead's submissions, newest first.
	 *
	 * @param int $id    Lead ID.
	 * @param int $paged Page number, from 1.
	 * @param int $per   Rows per page.
	 * @return array{items:array<int,array>,total:int}
	 */
	public static function submissions( $id, $paged = 1, $per = 10 ) {
		global $wpdb;

		$table = self::table( 'submissions' );
		$paged = max( 1, (int) $paged );

		return array(
			'total' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE lead_id = %d", $id ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'items' => (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, form_id, seen, time FROM {$table} WHERE lead_id = %d ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$id,
					$per,
					( $paged - 1 ) * $per
				),
				ARRAY_A
			),
		);
	}
}
