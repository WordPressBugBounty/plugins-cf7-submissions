<?php
namespace CF7_Submissions\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Mail headers for a reply, taken from the sender settings of the Contact Form 7 form
 * the submission came from.
 *
 * Without them a reply leaves with WordPress's default From name and address, which is
 * not what the site owner set up for that form. A value that is missing, still holds an
 * unexpanded mail-tag, or is not a valid address is skipped, so the reply falls back to
 * the WordPress default instead of failing.
 */
class Reply_Headers {

	/**
	 * Headers for a reply to a submission of a form.
	 *
	 * @param int $form_id Contact Form 7 form ID. 0 when unknown.
	 * @return string[] Header lines for `wp_mail()`. Empty when the form gives nothing usable.
	 */
	public static function for_form( $form_id ) {
		$form_id = absint( $form_id );

		if ( ! $form_id || ! class_exists( '\WPCF7_ContactForm' ) ) {
			return array();
		}

		$form = \WPCF7_ContactForm::get_instance( $form_id );

		return $form ? self::from_mail( (array) $form->prop( 'mail' ) ) : array();
	}

	/**
	 * Headers for a form's `mail` property.
	 *
	 * `From` comes from the sender field. `Reply-To` only when the form's additional
	 * headers name one that resolves to a real address without a submission, which a
	 * `[your-email]` tag does not.
	 *
	 * @param array $mail The form's `mail` property.
	 * @return string[]
	 */
	public static function from_mail( array $mail ) {
		$headers = array();

		$from = isset( $mail['sender'] ) ? self::resolve( (string) $mail['sender'] ) : null;

		if ( $from ) {
			$headers[] = 'From: ' . self::format( $from );
		}

		if ( isset( $mail['additional_headers'] ) && preg_match( '/^\s*Reply-To:[ \t]*(.+)$/im', (string) $mail['additional_headers'], $match ) ) {
			$reply_to = self::resolve( $match[1] );

			if ( $reply_to ) {
				$headers[] = 'Reply-To: ' . self::format( $reply_to );
			}
		}

		return $headers;
	}

	/**
	 * Splits `Name <address>` or a bare address.
	 *
	 * Control characters, quotes, backslashes and angle brackets are removed from the name,
	 * so a value can never add a header or break out of the one it is in.
	 *
	 * @param string $value Raw value.
	 * @return array{name:string,email:string}|null Null when it is not a usable address.
	 */
	public static function parse_address( $value ) {
		$value = trim( preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $value ) );

		if ( '' === $value ) {
			return null;
		}

		$name  = '';
		$email = $value;

		if ( preg_match( '/^(.*)<([^<>]*)>$/', $value, $match ) ) {
			$name  = $match[1];
			$email = $match[2];
		}

		$email = trim( $email );

		if ( ! is_email( $email ) ) {
			return null;
		}

		return array(
			'name'  => trim( str_replace( array( '"', '\\', '<', '>' ), '', $name ) ),
			'email' => $email,
		);
	}

	/**
	 * Expands a configured value and parses it as an address.
	 *
	 * A value is rejected when a mail-tag it started with is still there afterwards, such
	 * as `[your-email]`, which only has a value inside a submission. Brackets that came from
	 * a replaced tag are fine: a site called "Acme [beta]" is a valid name.
	 *
	 * @param string $text Configured value, which may hold mail-tags.
	 * @return array{name:string,email:string}|null
	 */
	private static function resolve( $text ) {
		preg_match_all( '/\[[^\[\]]+\]/', $text, $tags );

		$expanded = self::expand( $text );

		foreach ( $tags[0] as $tag ) {
			if ( false !== strpos( $expanded, $tag ) ) {
				return null;
			}
		}

		return self::parse_address( $expanded );
	}

	/**
	 * Writes an address as a header value.
	 *
	 * @param array{name:string,email:string} $address Parsed address.
	 * @return string
	 */
	private static function format( array $address ) {
		return '' !== $address['name'] ? $address['name'] . ' <' . $address['email'] . '>' : $address['email'];
	}

	/**
	 * Replaces the mail-tags Contact Form 7 can resolve outside a submission, such as `[_site_title]`.
	 *
	 * @param string $text Text that may hold mail-tags.
	 * @return string
	 */
	private static function expand( $text ) {
		if ( ! function_exists( 'wpcf7_mail_replace_tags' ) ) {
			return $text;
		}

		// A third-party mail-tag filter must not turn a reply into an error.
		try {
			return (string) wpcf7_mail_replace_tags( $text );
		} catch ( \Throwable $e ) {
			return $text;
		}
	}
}
