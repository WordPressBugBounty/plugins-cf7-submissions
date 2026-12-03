<?php
/**
 * Global helper functions.
 *
 * No ABSPATH guard on purpose: Composer autoloads this file before WordPress loads
 * (PHPUnit, PHPStan), and it only declares functions.
 *
 * Kept as global, `cf7sub_` prefixed functions because third-party code and
 * theme templates may already call them.
 *
 * @package CF7_Submissions
 */

use CF7_Submissions\Helpers\Utility;
use CF7_Submissions\Models\Database;

if ( ! function_exists( 'cf7sub_user_can' ) ) {
	/**
	 * Whether the current user holds one of the plugin's capabilities.
	 *
	 * Anyone who can manage options passes as well, so an administrator is never locked out.
	 *
	 * @param string $capability One of the `Caps` constants.
	 * @return bool
	 */
	function cf7sub_user_can( $capability ) {
		return current_user_can( $capability ) || current_user_can( 'manage_options' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- registered by this plugin.
	}
}

if ( ! function_exists( 'cf7sub_upload_dir' ) ) {
	/**
	 * Absolute path of the directory submission attachments are stored in.
	 *
	 * @return string
	 */
	function cf7sub_upload_dir() {
		return trailingslashit( wp_upload_dir()['basedir'] ) . 'cf7-submissions';
	}
}

if ( ! function_exists( 'cf7sub_secret' ) ) {
	/**
	 * Site secret used to sign the hidden user-id field.
	 *
	 * Created lazily with `add_option()` (atomic), so two requests racing on a fresh
	 * site end up with the same value. If it cannot be stored, a key derived from the
	 * WordPress salts is used instead, so the signature never falls back to a key
	 * anybody could compute.
	 *
	 * @return string
	 */
	function cf7sub_secret() {
		$secret = get_option( 'cf7-submissions_secret' );

		if ( ! is_string( $secret ) || '' === $secret ) {
			try {
				add_option( 'cf7-submissions_secret', bin2hex( random_bytes( 32 ) ), '', false );
			} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// No source of randomness: use the salt-derived key below.
			}

			$secret = get_option( 'cf7-submissions_secret' );
		}

		if ( ! is_string( $secret ) || '' === $secret ) {
			$secret = hash_hmac( 'sha256', 'cf7-submissions', wp_salt( 'auth' ) );
		}

		return $secret;
	}
}

if ( ! function_exists( 'cf7sub_sign_user_id' ) ) {
	/**
	 * Signs a user ID: `{id}.{hmac}`. Guests (0) stay a bare `0`.
	 *
	 * The value is not bound to a form. The signature only has to prove the ID was
	 * issued by this site, and tying it to Contact Form 7's "current form" would drop
	 * the user whenever that guess is wrong.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	function cf7sub_sign_user_id( $user_id ) {
		$user_id = absint( $user_id );

		if ( ! $user_id ) {
			return '0';
		}

		return $user_id . '.' . hash_hmac( 'sha256', 'user|' . $user_id, cf7sub_secret() );
	}
}

if ( ! function_exists( 'cf7sub_verify_user_id' ) ) {
	/**
	 * Returns the user ID in a signed value, or 0 when it is missing, malformed or forged.
	 *
	 * @param mixed $value The posted `cf7s-user_id`.
	 * @return int
	 */
	function cf7sub_verify_user_id( $value ) {
		if ( ! is_string( $value ) || false === strpos( $value, '.' ) ) {
			return 0;
		}

		list( $user_id, $mac ) = explode( '.', $value, 2 );

		// Canonical digits only: no sign, no leading zeros, no overflow.
		if ( ! ctype_digit( $user_id ) || (string) (int) $user_id !== $user_id || (int) $user_id < 1 ) {
			return 0;
		}

		return hash_equals( hash_hmac( 'sha256', 'user|' . $user_id, cf7sub_secret() ), $mac ) ? (int) $user_id : 0;
	}
}

if ( ! function_exists( 'cf7sub_hidden_field_names' ) ) {
	/**
	 * Names of the hidden fields this plugin adds. They are plumbing, never stored as data.
	 *
	 * @return string[]
	 */
	function cf7sub_hidden_field_names() {
		return array( 'cf7s-user_id', 'cf7sub_nonce' );
	}
}

if ( ! function_exists( 'cf7sub_hidden_fields' ) ) {
	/**
	 * Hidden fields appended to every Contact Form 7 form.
	 *
	 * @return array
	 */
	function cf7sub_hidden_fields() {
		return array(
			'cf7s-user_id' => cf7sub_sign_user_id( get_current_user_id() ),
			'cf7sub_nonce' => wp_create_nonce( 'cf7-submissions' ),
		);
	}
}

if ( ! function_exists( 'cf7sub_submission_counts' ) ) {
	/**
	 * "N submissions" links for every Contact Form 7 form, keyed by form ID.
	 *
	 * @return array
	 */
	function cf7sub_submission_counts() {
		$db     = new Database( 'submissions' );
		$counts = array();
		$list   = array();

		foreach ( $db->get_distinct( 'form_id' ) as $form_id ) {
			$counts[ (int) $form_id ] = $db->get_count( array( array( 'form_id' => (int) $form_id ) ) );
		}

		foreach ( Utility::get_posts( array( 'post_type' => 'wpcf7_contact_form' ) ) as $form_id => $title ) {
			$count = isset( $counts[ $form_id ] ) ? $counts[ $form_id ] : 0;

			$list[ $form_id ] = sprintf(
				'<a href="%3$s">%1$d %2$s</a>',
				$count,
				esc_html( _n( 'submission', 'submissions', $count, 'cf7-submissions' ) ),
				esc_url(
					add_query_arg(
						array(
							'page' => 'cf7-submissions',
							'form' => $form_id,
						),
						admin_url( 'admin.php' )
					)
				)
			);
		}

		return $list;
	}
}

if ( ! function_exists( 'cf7sub_user_ip' ) ) {
	/**
	 * IP address of the visitor.
	 *
	 * Always a single valid IPv4 or IPv6 address (45 characters at most), so it fits
	 * the `ip` column. `X-Forwarded-For` holds a "client, proxy, proxy" list: the first
	 * entry is the client. Falls back to `0.0.0.0` when no valid address is found.
	 *
	 * Those headers are set by the client, so a visitor can write anything in them. Sites
	 * that are not behind a proxy should return false from `cf7sub_trust_proxy_headers`
	 * to record `REMOTE_ADDR` only.
	 *
	 * @return string
	 */
	function cf7sub_user_ip() {
		/**
		 * Whether `HTTP_CLIENT_IP` and `HTTP_X_FORWARDED_FOR` may be used as the visitor's IP.
		 *
		 * Defaults to true, as in earlier releases.
		 *
		 * @param bool $trust True to read the proxy headers before `REMOTE_ADDR`.
		 */
		$trust_proxy = (bool) apply_filters( 'cf7sub_trust_proxy_headers', true );
		$keys        = $trust_proxy ? array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) : array( 'REMOTE_ADDR' );

		foreach ( $keys as $key ) {
			if ( empty( $_SERVER[ $key ] ) ) {
				continue;
			}

			$candidates = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
			$candidate  = trim( $candidates[0] );

			if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				return $candidate;
			}
		}

		return '0.0.0.0';
	}
}

if ( ! function_exists( 'cf7sub_size_format' ) ) {
	/**
	 * Converts a byte value to a human readable format.
	 *
	 * @link https://stackoverflow.com/a/11860664
	 *
	 * @param int $size Size in bytes.
	 * @return string
	 */
	function cf7sub_size_format( $size ) {
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB' );
		$power = $size > 0 ? floor( log( $size, 1024 ) ) : 0;

		return number_format( $size / pow( 1024, $power ), 2, '.', ',' ) . ' ' . $units[ $power ];
	}
}

if ( ! function_exists( 'cf7sub_prev_submission' ) ) {
	/**
	 * ID of the submission before the given one.
	 *
	 * @param int $current_id Current submission ID.
	 * @return int|bool The ID, or false if there is none.
	 */
	function cf7sub_prev_submission( $current_id ) {
		$db    = new Database( 'submissions' );
		$query = $db->exec( "SELECT MAX(id) AS prev FROM {$db->get_table()} WHERE id < %d", (int) $current_id );

		return isset( $query[0]->prev ) ? (int) $query[0]->prev : false;
	}
}

if ( ! function_exists( 'cf7sub_next_submission' ) ) {
	/**
	 * ID of the submission after the given one.
	 *
	 * @param int $current_id Current submission ID.
	 * @return int|bool The ID, or false if there is none.
	 */
	function cf7sub_next_submission( $current_id ) {
		$db    = new Database( 'submissions' );
		$query = $db->exec( "SELECT MIN(id) AS next FROM {$db->get_table()} WHERE id > %d", (int) $current_id );

		return isset( $query[0]->next ) ? (int) $query[0]->next : false;
	}
}
