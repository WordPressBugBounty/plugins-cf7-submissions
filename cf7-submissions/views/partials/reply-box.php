<?php
/**
 * The reply box, shared by the submission screen and the lead screen.
 *
 * Variables:
 * - $recipients    List of `array( 'email' => ..., 'label' => ... )`. Nothing is drawn when it is empty.
 * - $submission_id Submission the reply is about. It decides which form's From settings are used. 0 when unknown.
 * - $selected      Optional. True to preselect the first recipient.
 * - $reload        Optional. True to reload the page after a reply is sent, so the timeline shows it.
 *
 * @package CF7_Submissions
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $recipients ) ) {
	return;
}

$selected = ! empty( $selected );
$reload   = ! empty( $reload );
?>
<div id="cf7s-contact-wrap" class="cf7s-wrap postbox">
	<form id="cf7s-contact-form"<?php echo $reload ? ' data-reload="1"' : ''; ?>>
		<?php wp_nonce_field( 'cf7-submissions', 'cf7sub_nonce' ); ?>
		<input type="hidden" name="action" value="cf7s-contact">
		<input type="hidden" name="submission_id" value="<?php echo esc_attr( (int) $submission_id ); ?>">
		<div class="postbox-header">
			<h2 class="hndle"><?php esc_html_e( 'Contact Sender', 'cf7-submissions' ); ?></h2>
		</div>
		<div class="inside">
			<p>
				<label><?php esc_html_e( 'Recipient(s)', 'cf7-submissions' ); ?></label>
				<select name="to[]" class="cf7s-contact-to chosen" multiple>
					<?php
					foreach ( $recipients as $index => $recipient ) {
						printf(
							'<option value="%2$s"%3$s>%1$s &lt;%2$s&gt;</option>',
							esc_html( $recipient['label'] ),
							esc_attr( $recipient['email'] ),
							selected( $selected && 0 === $index, true, false ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns a fixed attribute.
						);
					}
					?>
				</select>
				<small><?php esc_html_e( 'Based on the email address(es) collected in the form submission', 'cf7-submissions' ); ?></small>
			</p>
			<p>
				<label><?php esc_html_e( 'Subject', 'cf7-submissions' ); ?></label>
				<input type="text" name="subject" placeholder="<?php esc_attr_e( 'Mail subject line', 'cf7-submissions' ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Message', 'cf7-submissions' ); ?></label>
				<textarea name="message" placeholder="<?php esc_attr_e( 'Main message body', 'cf7-submissions' ); ?>" rows="5"></textarea>
			</p>
		</div>
		<div class="handle-contact">
			<p id="cf7s-contact-buttons">
				<span id="cf7s-contact-msg"></span>
				<button type="submit" class="button button-small button-primary cf7s-send">
					<span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Send Email', 'cf7-submissions' ); ?>
				</button>
			</p>
		</div>
	</form>
</div><!-- #cf7s-contact-wrap -->
