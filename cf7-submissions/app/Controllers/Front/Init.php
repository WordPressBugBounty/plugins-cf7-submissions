<?php
namespace CF7_Submissions\Controllers\Front;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Traits\Hook;

/**
 * Public-facing hooks.
 */
class Init {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->filter( 'wpcf7_form_hidden_fields', array( $this, 'add_hidden_fields' ) );
	}

	/**
	 * Adds the submitting user and the capture marker to every Contact Form 7 form.
	 *
	 * @param array $hidden_fields Hidden fields CF7 renders.
	 * @return array
	 */
	public function add_hidden_fields( $hidden_fields ) {
		return array_merge( $hidden_fields, cf7sub_hidden_fields() );
	}
}
