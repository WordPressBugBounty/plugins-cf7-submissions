<?php
namespace CF7_Submissions\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Per-form choice of which field identifies the lead.
 *
 * Stored as a Contact Form 7 form property, so it is kept in the form's own post meta
 * (`_cf7sub_lead`) and travels with the form when it is duplicated.
 */
class Form_Settings {

	/**
	 * Name of the form property, and of the post meta key without its underscore.
	 */
	const PROP = 'cf7sub_lead';

	/**
	 * `auto`: detect the email. `field`: use one named field only. `none`: this form creates no leads.
	 */
	const MODES = array( 'auto', 'field', 'none' );

	/**
	 * Settings of a form.
	 *
	 * @param int $form_id Contact Form 7 form ID.
	 * @return array{mode:string,email_field:string}
	 */
	public static function get( $form_id ) {
		$form_id = (int) $form_id;
		$raw     = $form_id > 0 ? get_post_meta( $form_id, '_' . self::PROP, true ) : array();

		return self::sanitize( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * Cleans submitted settings.
	 *
	 * A field name keeps only the characters CF7 allows in one. "Use a field" with no
	 * name means nothing, so it falls back to automatic detection.
	 *
	 * @param array $input Raw settings: `mode` and `email_field`.
	 * @return array{mode:string,email_field:string}
	 */
	public static function sanitize( array $input ) {
		$mode = isset( $input['mode'] ) && in_array( $input['mode'], self::MODES, true ) ? $input['mode'] : 'auto';
		// The characters Contact Form 7 allows in a field name.
		$field = isset( $input['email_field'] ) && is_scalar( $input['email_field'] ) ? preg_replace( '/[^A-Za-z0-9_:.\-]/', '', (string) $input['email_field'] ) : '';

		if ( 'field' === $mode && '' === $field ) {
			$mode = 'auto';
		}

		return array(
			'mode'        => $mode,
			'email_field' => 'field' === $mode ? $field : '',
		);
	}
}
