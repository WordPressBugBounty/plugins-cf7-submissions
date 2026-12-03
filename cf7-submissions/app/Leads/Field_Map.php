<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the lead details inside a submission's fields.
 *
 * One resolver serves both live capture and the backfill, so a submission links to the
 * same lead whichever path sees it. It works on stored values, not on the form's
 * current definition, which may have changed since the entry was sent.
 */
class Field_Map {

	/**
	 * Longest email the leads table accepts (the unique key is 190 characters).
	 */
	const EMAIL_MAX = 190;

	/**
	 * Reads the lead details out of a submission.
	 *
	 * @param array<string,mixed> $fields   Field name => submitted value.
	 * @param array               $settings The form's `Form_Settings`. Automatic detection when empty.
	 * @return array{email:string,first_name:string,last_name:string,phone:string,company:string}
	 *         `email` is empty when the submission has no usable address.
	 */
	public static function resolve( array $fields, array $settings = array() ) {
		$fields = self::flatten( $fields );
		$mode   = isset( $settings['mode'] ) ? $settings['mode'] : 'auto';

		$first = self::pick( $fields, '/^(first[-_ ]?name|fname|given[-_ ]?name|your[-_ ]?first[-_ ]?name)$/i' );
		$last  = self::pick( $fields, '/^(last[-_ ]?name|lname|surname|family[-_ ]?name|your[-_ ]?last[-_ ]?name)$/i' );

		if ( '' === $first && '' === $last ) {
			$full = self::pick( $fields, '/^(your[-_ ]?name|name|full[-_ ]?name|fullname|your[-_ ]?fullname)$/i' );
			$bits = preg_split( '/\s+/', $full, 2 );

			$first = isset( $bits[0] ) ? $bits[0] : '';
			$last  = isset( $bits[1] ) ? $bits[1] : '';
		}

		$details = array(
			'email'      => self::email( $fields, $mode, isset( $settings['email_field'] ) ? $settings['email_field'] : '' ),
			'first_name' => self::cut( $first, 100 ),
			'last_name'  => self::cut( $last, 100 ),
			'phone'      => self::cut( self::pick( $fields, '/phone|(^|[^a-z])(tel|mobile|cell)([^a-z]|$)/i' ), 50 ),
			'company'    => self::cut( self::pick( $fields, '/(company|organi[sz]ation|business)/i' ), 190 ),
		);

		/**
		 * Filters the lead details read from a submission.
		 *
		 * Runs for live capture and for the backfill, so both link a submission to the same
		 * lead. Return an empty `email` to make no lead from this submission. Whatever comes
		 * back is cleaned: unknown keys are dropped, text is sanitised and cut to the column
		 * size, and an email that is not valid is ignored.
		 *
		 * @param array{email:string,first_name:string,last_name:string,phone:string,company:string} $details  What was found.
		 * @param array<string,string> $fields   The submission's fields, flattened.
		 * @param array                $settings The form's `Form_Settings`.
		 */
		return self::sanitize_details( apply_filters( 'cf7sub_lead_field_map', $details, $fields, $settings ), $details );
	}

	/**
	 * Cleans lead details that came back from a filter.
	 *
	 * @param mixed $candidate What the filter returned.
	 * @param array $fallback  The details to keep for anything that is missing or not usable.
	 * @return array{email:string,first_name:string,last_name:string,phone:string,company:string}
	 */
	public static function sanitize_details( $candidate, array $fallback ) {
		if ( ! is_array( $candidate ) ) {
			return $fallback;
		}

		$clean = $fallback;

		foreach ( array(
			'first_name' => 100,
			'last_name'  => 100,
			'phone'      => 50,
			'company'    => 190,
		) as $key => $limit ) {
			if ( isset( $candidate[ $key ] ) && is_scalar( $candidate[ $key ] ) ) {
				$clean[ $key ] = self::cut( trim( sanitize_text_field( (string) $candidate[ $key ] ) ), $limit );
			}
		}

		if ( isset( $candidate['email'] ) && is_scalar( $candidate['email'] ) ) {
			$email = trim( (string) $candidate['email'] );

			if ( '' === $email ) {
				$clean['email'] = '';
			} elseif ( '' !== self::normalise_email( $email ) ) {
				$clean['email'] = self::normalise_email( $email );
			}
		}

		return $clean;
	}

	/**
	 * The addresses in a submission that a reply can go to, labelled for a picker.
	 *
	 * The address the lead resolver picked is the submitter's, so it is labelled with the
	 * submitter's name when the form has one. Any other address (a friend, a CC) keeps its
	 * field name: it belongs to someone else, and the submitter's name would be wrong.
	 *
	 * @param array<string,mixed> $fields   Field name => submitted value.
	 * @param array               $settings The form's `Form_Settings`. Automatic detection when empty.
	 * @return array<int,array{field:string,email:string,label:string}>
	 */
	public static function recipients( array $fields, array $settings = array() ) {
		$found = self::resolve( $fields, $settings );
		$name  = trim( $found['first_name'] . ' ' . $found['last_name'] );
		$list  = array();

		foreach ( $fields as $field => $value ) {
			$value = is_array( $value ) ? '' : trim( (string) $value );

			if ( ! is_email( $value ) ) {
				continue;
			}

			$is_submitter = '' !== $name && '' !== $found['email'] && self::normalise_email( $value ) === $found['email'];

			$list[] = array(
				'field' => (string) $field,
				'email' => $value,
				'label' => $is_submitter ? $name : (string) $field,
			);
		}

		return $list;
	}

	/**
	 * Turns an address into the form that is stored and compared.
	 *
	 * Trimmed and lower-cased; plus-tags are kept. Anything that is not an address, or
	 * is too long for the unique key, becomes an empty string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalise_email( $value ) {
		$value = trim( (string) $value );
		$value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );

		if ( strlen( $value ) > self::EMAIL_MAX || ! is_email( $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * The submission's email.
	 *
	 * Automatic: a field named like email first, then any value that is one. With a chosen
	 * field, only that field counts, so a friend's or a CC address is never picked instead.
	 * With `none`, the form makes no leads.
	 *
	 * @param array<string,string> $fields Flattened fields.
	 * @param string               $mode   `auto`, `field` or `none`.
	 * @param string               $field  The chosen field name, for `field`.
	 * @return string
	 */
	private static function email( array $fields, $mode = 'auto', $field = '' ) {
		if ( 'none' === $mode ) {
			return '';
		}

		if ( 'field' === $mode ) {
			// PHP turns a dot in a posted field name into an underscore, so a name with a dot arrives with one.
			$posted = isset( $fields[ $field ] ) ? $fields[ $field ] : ( isset( $fields[ str_replace( '.', '_', $field ) ] ) ? $fields[ str_replace( '.', '_', $field ) ] : '' );

			return self::normalise_email( $posted );
		}
		foreach ( $fields as $name => $value ) {
			if ( preg_match( '/e[-_ ]?mail/i', (string) $name ) && '' !== self::normalise_email( $value ) ) {
				return self::normalise_email( $value );
			}
		}

		foreach ( $fields as $value ) {
			if ( '' !== self::normalise_email( $value ) ) {
				return self::normalise_email( $value );
			}
		}

		return '';
	}

	/**
	 * First non-empty value whose field name matches, skipping values that are addresses.
	 *
	 * @param array<string,string> $fields  Flattened fields.
	 * @param string               $pattern Regular expression for the field name.
	 * @return string
	 */
	private static function pick( array $fields, $pattern ) {
		foreach ( $fields as $name => $value ) {
			if ( preg_match( $pattern, (string) $name ) && '' !== $value && '' === self::normalise_email( $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Makes every value a trimmed string; multi-value fields are joined.
	 *
	 * @param array<string,mixed> $fields Fields.
	 * @return array<string,string>
	 */
	private static function flatten( array $fields ) {
		$flat = array();

		foreach ( $fields as $name => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( ', ', array_map( 'strval', $value ) );
			}

			$flat[ (string) $name ] = trim( sanitize_text_field( (string) $value ) );
		}

		return $flat;
	}

	/**
	 * Cuts a string to a length, without splitting a multibyte character.
	 *
	 * @param string $value  Value.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	private static function cut( $value, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length, 'UTF-8' ) : substr( $value, 0, $length );
	}
}
