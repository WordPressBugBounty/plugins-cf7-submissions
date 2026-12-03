<?php
namespace CF7_Submissions\Models;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Helpers\Filesystem;

/**
 * A stored Contact Form 7 submission: its row, field values and attachments.
 */
class Submission {

	/**
	 * Submissions table.
	 *
	 * @var Database
	 */
	private $submissions;

	/**
	 * Field values table.
	 *
	 * @var Database
	 */
	private $data;

	/**
	 * Attachments table.
	 *
	 * @var Database
	 */
	private $files;

	/**
	 * Filesystem used for attachments.
	 *
	 * @var Filesystem
	 */
	private $fs;

	/**
	 * Sets up the table handles.
	 */
	public function __construct() {
		$this->submissions = new Database( 'submissions' );
		$this->data        = new Database( 'submission_data' );
		$this->files       = new Database( 'submission_files' );
		$this->fs          = new Filesystem();
	}

	/**
	 * Stores a submission with its field values and attachments.
	 *
	 * @param array $meta           `form_id`, `post_id`, `user_id`, `ip` and `time` of the submission.
	 * @param array $posted_data    Field name => value, as posted.
	 * @param array $uploaded_files Field name => list of temporary file paths.
	 * @return int|null The new submission ID, or null if the row could not be written.
	 */
	public function store( array $meta, array $posted_data, array $uploaded_files ) {

		$submission_id = $this->submissions->insert_row(
			array(
				'form_id' => (int) $meta['form_id'],
				'post_id' => (int) $meta['post_id'],
				'user_id' => (int) $meta['user_id'],
				'ip'      => $this->storable_ip( $meta['ip'] ),
				'fields'  => count( $posted_data ),
				'files'   => count( $uploaded_files ),
				'time'    => (int) $meta['time'],
			)
		);

		// Without a row there is nothing to attach the fields to — writing them would leave orphans.
		if ( ! $submission_id ) {
			return null;
		}

		$hidden = array_flip( cf7sub_hidden_field_names() );

		foreach ( $posted_data as $key => $value ) {

			// Files go in their own table and our hidden fields are plumbing, not user data.
			if ( array_key_exists( $key, $hidden ) || array_key_exists( $key, $uploaded_files ) ) {
				continue;
			}

			// Checkbox, radio and select fields post an array of values.
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}

			$this->data->insert_row(
				array(
					'submission_id' => $submission_id,
					'field'         => $key,
					'value'         => $value,
				)
			);
		}

		$this->store_files( $submission_id, $uploaded_files );

		// Link the entry to a lead. Skipped until the leads schema is in place; the backfill catches up.
		if ( Installer::schema_ready() ) {
			Lead::capture( $submission_id, array_diff_key( $posted_data, $hidden, $uploaded_files ), (int) $meta['time'], (int) $meta['form_id'] );
		}

		return $submission_id;
	}

	/**
	 * The IP to write, safe for the column as it is right now.
	 *
	 * Until the schema upgrade has run on a site (it runs in wp-admin), the column is still
	 * 15 characters wide. An IPv6 address would make the insert fail and lose the whole
	 * submission, so it is stored as `0.0.0.0` instead.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	private function storable_ip( $ip ) {
		$ip = (string) $ip;

		if ( strlen( $ip ) > 15 && version_compare( (string) get_option( 'cf7-submissions_db_version', '0' ), '1.0.1', '<' ) ) {
			return '0.0.0.0';
		}

		return $ip;
	}

	/**
	 * Copies uploaded files out of CF7's temporary folder and records them.
	 *
	 * @param int   $submission_id  Submission ID.
	 * @param array $uploaded_files Field name => list of temporary file paths.
	 * @return void
	 */
	private function store_files( $submission_id, array $uploaded_files ) {

		$dir = trailingslashit( cf7sub_upload_dir() );

		$this->fs->prepare_dir( $dir );

		foreach ( $uploaded_files as $field => $files ) {

			// A list per field keeps multi-file fields working.
			foreach ( (array) $files as $file ) {

				$filename     = basename( $file );
				$new_filename = $filename;

				if ( file_exists( $dir . $new_filename ) ) {
					$new_filename = wp_rand() . $filename;
				}

				if ( $this->fs->copy( $file, $dir . $new_filename, true ) ) {
					$this->files->insert_row(
						array(
							'submission_id' => $submission_id,
							'field'         => $field,
							'name'          => $filename,
							'path'          => $new_filename,
							'type'          => function_exists( 'mime_content_type' ) ? (string) mime_content_type( $file ) : 'application/octet-stream',
							'size'          => $this->fs->size( $file ),
						)
					);
				}
			}
		}
	}

	/**
	 * Deletes a submission along with its field values and attachment files.
	 *
	 * @param int $submission_id Submission ID.
	 * @return void
	 */
	public function delete( $submission_id ) {

		$submission_id = (int) $submission_id;
		$dir           = trailingslashit( cf7sub_upload_dir() );

		// Remember whose it was, so that lead's count can be fixed afterwards.
		$row     = Installer::schema_ready() ? $this->submissions->get_by_id( $submission_id ) : null;
		$lead_id = $row && ! empty( $row->lead_id ) ? (int) $row->lead_id : 0;

		// Files first, while the rows that name them still exist.
		$files = $this->files->get_rows( array( array( 'submission_id' => $submission_id ) ) );

		foreach ( $files as $file ) {
			$this->fs->delete( $dir . $file->path );
		}

		$this->submissions->delete_row( $submission_id );
		$this->data->delete_where( array( 'submission_id' => $submission_id ) );
		$this->files->delete_where( array( 'submission_id' => $submission_id ) );

		if ( $lead_id ) {
			Lead::recount( array( $lead_id ) );
		}
	}

	/**
	 * Marks a submission as read or unread.
	 *
	 * @param int  $submission_id Submission ID.
	 * @param bool $seen          True for read, false for unread.
	 * @return void
	 */
	public function set_seen( $submission_id, $seen ) {
		$this->submissions->update_row( (int) $submission_id, array( 'seen' => $seen ? 1 : 0 ) );
	}
}
