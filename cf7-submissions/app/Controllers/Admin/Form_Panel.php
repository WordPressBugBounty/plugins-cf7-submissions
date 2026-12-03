<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Leads\Form_Settings;
use CF7_Submissions\Traits\Hook;

/**
 * The "Leads" tab in Contact Form 7's form editor, next to Additional Settings.
 */
class Form_Panel {

	use Hook;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		$this->filter( 'wpcf7_pre_construct_contact_form_properties', array( $this, 'register_property' ), 10, 2 );
		$this->filter( 'wpcf7_editor_panels', array( $this, 'add_panel' ) );
		$this->action( 'wpcf7_save_contact_form', array( $this, 'save' ), 10, 3 );
	}

	/**
	 * Registers the form property CF7 saves with the form.
	 *
	 * @param array $properties Form properties.
	 * @return array
	 */
	public function register_property( $properties ) {
		return $properties + array( Form_Settings::PROP => array() );
	}

	/**
	 * Adds the tab after Additional Settings.
	 *
	 * @param array $panels Editor panels.
	 * @return array
	 */
	public function add_panel( $panels ) {
		$panels['cf7sub-leads'] = array(
			'title'    => __( 'Leads', 'cf7-submissions' ),
			'callback' => array( $this, 'render' ),
		);

		return $panels;
	}

	/**
	 * Renders the tab.
	 *
	 * @param \WPCF7_ContactForm $form The form being edited.
	 * @return void
	 */
	public function render( $form ) {
		$settings = Form_Settings::get( (int) $form->id() );
		$names    = array();
		$emails   = array();

		foreach ( (array) $form->scan_form_tags() as $tag ) {
			if ( empty( $tag->name ) ) {
				continue;
			}

			$names[] = $tag->name;

			if ( 'email' === $tag->basetype ) {
				$emails[] = $tag->name;
			}
		}

		echo '<h2>' . esc_html__( 'Leads', 'cf7-submissions' ) . '</h2>';
		echo '<fieldset><legend>' . esc_html__( 'Every submission with an email address becomes a lead. Choose which field holds the sender\'s address when a form has more than one.', 'cf7-submissions' ) . '</legend>';

		$this->radio( 'auto', $settings['mode'], esc_html__( 'Automatic: use the first field named like "email", or the first value that is an email address.', 'cf7-submissions' ) );

		echo '<p><label><input type="radio" name="cf7sub-lead-mode" value="field"' . checked( 'field', $settings['mode'], false ) . ' /> ';
		echo esc_html__( 'Use this field:', 'cf7-submissions' ) . ' ';
		printf(
			'<input type="text" name="cf7sub-lead-email" value="%1$s" list="cf7sub-lead-emails" class="regular-text code" placeholder="your-email" /></label>',
			esc_attr( $settings['email_field'] )
		);
		echo '<datalist id="cf7sub-lead-emails">';

		foreach ( $emails as $name ) {
			echo '<option value="' . esc_attr( $name ) . '"></option>';
		}

		echo '</datalist></p>';

		if ( 'field' === $settings['mode'] && ! in_array( $settings['email_field'], $names, true ) ) {
			printf(
				'<p class="description" style="color:#b32d2e">%s</p>',
				esc_html__( 'This form has no field with that name, so its submissions will not create leads. Check the name.', 'cf7-submissions' )
			);
		}

		$this->radio( 'none', $settings['mode'], esc_html__( 'Do not create leads from this form.', 'cf7-submissions' ) );

		echo '<p class="description">' . esc_html__( 'A chosen field is used as it is: if a visitor leaves it empty or types something that is not an email address, that submission is stored but creates no lead. Changing this affects new submissions only.', 'cf7-submissions' ) . '</p>';
		echo '</fieldset>';
	}

	/**
	 * Prints one radio option.
	 *
	 * @param string $value   Option value.
	 * @param string $current Saved value.
	 * @param string $label   Already escaped label.
	 * @return void
	 */
	private function radio( $value, $current, $label ) {
		printf(
			'<p><label><input type="radio" name="cf7sub-lead-mode" value="%1$s"%2$s /> %3$s</label></p>',
			esc_attr( $value ),
			checked( $value, $current, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns a fixed attribute.
			$label // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		);
	}

	/**
	 * Saves the tab's values onto the form before CF7 stores it.
	 *
	 * @param \WPCF7_ContactForm $contact_form The form being saved.
	 * @param array              $data         Submitted data.
	 * @return void
	 */
	public function save( $contact_form, $data = array() ) {
		// Saved from somewhere that does not show the tab (an import, another plugin): leave the setting alone.
		if ( ! is_array( $data ) || ! isset( $data['cf7sub-lead-mode'] ) ) {
			return;
		}

		$id = (int) $contact_form->id();

		if ( ( $id && ! current_user_can( 'wpcf7_edit_contact_form', $id ) ) || ( ! $id && ! current_user_can( 'wpcf7_edit_contact_forms' ) ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- capabilities registered by Contact Form 7.
			return;
		}

		$contact_form->set_properties(
			array(
				Form_Settings::PROP => Form_Settings::sanitize(
					array(
						'mode'        => sanitize_key( wp_unslash( $data['cf7sub-lead-mode'] ) ),
						'email_field' => isset( $data['cf7sub-lead-email'] ) ? wp_unslash( $data['cf7sub-lead-email'] ) : '',
					)
				),
			)
		);
	}
}
