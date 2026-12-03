<?php
/**
 * A single lead: profile, status, notes, timeline and submissions.
 *
 * Variables: $lead, $timeline, $submissions, $paged, $message, $message_type (`success` or `warning`),
 * $locked (statuses are locked while leads are being built), $reply (the reply box HTML, or empty).
 *
 * @package CF7_Submissions
 */

use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Leads\Notes;

defined( 'ABSPATH' ) || exit;

$locked       = ! empty( $locked );
$message_type = isset( $message_type ) && 'warning' === $message_type ? 'warning' : 'success';
// Editing needs more than looking. The handlers check this too; this only keeps the controls out of sight.
$can_manage = cf7sub_user_can( Caps::MANAGE_LEADS );
$lead_id  = (int) $lead['id'];
$statuses = Lead::statuses();
$name     = trim( $lead['first_name'] . ' ' . $lead['last_name'] );
$action   = admin_url( 'admin-post.php' );
$nonce    = wp_nonce_field( 'cf7sub_lead_' . $lead_id, '_wpnonce', true, false );
$date     = static function ( $utc ) {
	return $utc ? get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '';
};
$pages    = max( 1, (int) ceil( $timeline['total'] / \CF7_Submissions\Leads\Timeline::PER_PAGE ) );
?>
<?php if ( ! empty( $message ) ) : ?>
	<div class="notice notice-<?php echo esc_attr( $message_type ); ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
<?php endif; ?>

<div id="cf7s-lead-wrap" style="display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:20px;align-items:start;">
	<div>
		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Profile', 'cf7-submissions' ); ?></h2></div>
			<div class="inside">
				<form method="post" action="<?php echo esc_url( $action ); ?>">
					<input type="hidden" name="action" value="cf7sub_lead_save" />
					<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
					<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
					<table class="form-table" role="presentation">
						<tr><th scope="row"><?php esc_html_e( 'Email', 'cf7-submissions' ); ?></th><td><a href="<?php echo Lead::mailto( $lead['email'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by esc_url() inside. ?>"><?php echo esc_html( $lead['email'] ); ?></a></td></tr>
						<?php
						$fields = array(
							'first_name' => __( 'First name', 'cf7-submissions' ),
							'last_name'  => __( 'Last name', 'cf7-submissions' ),
							'phone'      => __( 'Phone', 'cf7-submissions' ),
							'company'    => __( 'Company', 'cf7-submissions' ),
							'job_title'  => __( 'Job title', 'cf7-submissions' ),
						);
						foreach ( $fields as $key => $label ) :
							?>
							<tr>
								<th scope="row"><label for="cf7s-lead-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
								<td><input type="text" class="regular-text" id="cf7s-lead-<?php echo esc_attr( $key ); ?>" name="profile[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $lead[ $key ] ); ?>" <?php wp_readonly( ! $can_manage ); ?> /></td>
							</tr>
						<?php endforeach; ?>
					</table>
					<?php if ( $can_manage ) : ?>
						<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save profile', 'cf7-submissions' ); ?></button></p>
					<?php endif; ?>
				</form>
			</div>
		</div>

		<?php echo ! empty( $reply ) ? $reply : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the reply box escapes its own output. ?>

		<?php if ( $can_manage ) : ?>
		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Add a note', 'cf7-submissions' ); ?></h2></div>
			<div class="inside">
				<form method="post" action="<?php echo esc_url( $action ); ?>">
					<input type="hidden" name="action" value="cf7sub_note_add" />
					<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
					<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
					<p>
						<select name="note_type" aria-label="<?php esc_attr_e( 'Note type', 'cf7-submissions' ); ?>">
							<?php foreach ( Notes::types() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p><textarea name="note_body" rows="4" class="large-text" required aria-label="<?php esc_attr_e( 'Note', 'cf7-submissions' ); ?>"></textarea></p>
					<p><button type="submit" class="button"><?php esc_html_e( 'Add note', 'cf7-submissions' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php endif; ?>

		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Activity', 'cf7-submissions' ); ?></h2></div>
			<div class="inside">
				<?php if ( empty( $timeline['items'] ) ) : ?>
					<p><?php esc_html_e( 'Nothing yet. Notes, replies and status changes show up here.', 'cf7-submissions' ); ?></p>
				<?php else : ?>
					<ul style="margin:0">
						<?php
						foreach ( $timeline['items'] as $event ) :
							$actor = $event['actor_user_id'] ? get_userdata( (int) $event['actor_user_id'] ) : false;
							$who   = $actor ? $actor->display_name : __( 'Someone', 'cf7-submissions' );
							?>
							<li style="padding:8px 0;border-bottom:1px solid #f0f0f1">
								<?php if ( 'status' === $event['type'] ) : ?>
									<?php
									$from = isset( $event['data']['from'], $statuses[ $event['data']['from'] ] ) ? $statuses[ $event['data']['from'] ] : '';
									$to   = isset( $event['data']['to'], $statuses[ $event['data']['to'] ] ) ? $statuses[ $event['data']['to'] ] : '';
									/* translators: 1: person, 2: old status, 3: new status. */
									echo esc_html( sprintf( __( '%1$s changed the status from %2$s to %3$s.', 'cf7-submissions' ), $who, $from, $to ) );
									?>
								<?php elseif ( 'email_status' === $event['type'] ) : ?>
									<?php
									/* translators: %s: person. */
									echo esc_html( sprintf( 'blocked' === ( isset( $event['data']['to'] ) ? $event['data']['to'] : '' ) ? __( '%s blocked this address.', 'cf7-submissions' ) : __( '%s unblocked this address.', 'cf7-submissions' ), $who ) );
									?>
								<?php elseif ( 'reply' === $event['type'] ) : ?>
									<?php
									/* translators: 1: person, 2: email subject. */
									echo esc_html( sprintf( __( '%1$s emailed this lead: %2$s', 'cf7-submissions' ), $who, isset( $event['data']['subject'] ) ? $event['data']['subject'] : '' ) );
									?>
									<?php if ( ! empty( $event['data']['excerpt'] ) ) : ?>
										<br /><span class="description"><?php echo esc_html( $event['data']['excerpt'] ); ?></span>
									<?php endif; ?>
								<?php elseif ( 'note' === $event['type'] ) : ?>
									<?php $types = Notes::types(); ?>
									<strong><?php echo esc_html( $event['note'] && isset( $types[ $event['note']['type'] ] ) ? $types[ $event['note']['type'] ] : __( 'Note', 'cf7-submissions' ) ); ?></strong>
									<?php echo esc_html( sprintf( /* translators: %s: person. */ __( 'by %s', 'cf7-submissions' ), $who ) ); ?><br />
									<?php echo $event['note'] ? nl2br( esc_html( $event['note']['body'] ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped, then line breaks added. ?>
									<?php if ( $event['note'] && $event['note']['updated_at'] > $event['note']['created_at'] ) : ?>
										<span class="description">(<?php esc_html_e( 'edited', 'cf7-submissions' ); ?>)</span>
									<?php endif; ?>
									<?php if ( $event['note'] && $can_manage ) : ?>
										<details style="display:inline">
											<summary style="display:inline;cursor:pointer;color:#2271b1"><?php esc_html_e( 'Edit', 'cf7-submissions' ); ?></summary>
											<form method="post" action="<?php echo esc_url( $action ); ?>">
												<input type="hidden" name="action" value="cf7sub_note_edit" />
												<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
												<input type="hidden" name="note_id" value="<?php echo esc_attr( (int) $event['object_id'] ); ?>" />
												<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
												<p>
													<select name="note_type" aria-label="<?php esc_attr_e( 'Note type', 'cf7-submissions' ); ?>">
														<?php foreach ( Notes::types() as $value => $label ) : ?>
															<option value="<?php echo esc_attr( $value ); ?>"<?php selected( $value, $event['note']['type'] ); ?>><?php echo esc_html( $label ); ?></option>
														<?php endforeach; ?>
													</select>
												</p>
												<p><textarea name="note_body" rows="4" class="large-text" required aria-label="<?php esc_attr_e( 'Note', 'cf7-submissions' ); ?>"><?php echo esc_textarea( $event['note']['body'] ); ?></textarea></p>
												<p><button type="submit" class="button"><?php esc_html_e( 'Save note', 'cf7-submissions' ); ?></button></p>
											</form>
										</details>
									<?php endif; ?>
									<?php if ( $event['note'] && $can_manage ) : ?>
										<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this note?', 'cf7-submissions' ) ); ?>');">
											<input type="hidden" name="action" value="cf7sub_note_delete" />
											<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
											<input type="hidden" name="note_id" value="<?php echo esc_attr( (int) $event['object_id'] ); ?>" />
											<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
											<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'cf7-submissions' ); ?></button>
										</form>
									<?php endif; ?>
								<?php else : ?>
									<?php echo esc_html( $event['type'] ); ?>
								<?php endif; ?>
								<br /><span class="description"><?php echo esc_html( $date( $event['created_at'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( $pages > 1 ) : ?>
						<p>
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'      => add_query_arg( 'tl', '%#%', Lead::url( $lead_id ) ),
										'format'    => '',
										'current'   => $paged,
										'total'     => $pages,
										'prev_text' => '&laquo;',
										'next_text' => '&raquo;',
									)
								)
							);
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<div>
		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Status', 'cf7-submissions' ); ?></h2></div>
			<div class="inside">
				<p><strong><?php echo esc_html( isset( $statuses[ $lead['status'] ] ) ? $statuses[ $lead['status'] ] : $lead['status'] ); ?></strong></p>
				<?php if ( $can_manage && $locked ) : ?>
					<p class="description"><?php esc_html_e( 'Statuses are locked while leads are being built from your existing submissions.', 'cf7-submissions' ); ?></p>
				<?php elseif ( $can_manage ) : ?>
				<form method="post" action="<?php echo esc_url( $action ); ?>">
					<input type="hidden" name="action" value="cf7sub_lead_status" />
					<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
					<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
					<p>
						<?php foreach ( $statuses as $value => $label ) : ?>
							<button type="submit" name="status" value="<?php echo esc_attr( $value ); ?>" class="button" <?php disabled( $value, $lead['status'] ); ?>><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</p>
				</form>
				<?php endif; ?>
				<div>
					<?php esc_html_e( 'Email:', 'cf7-submissions' ); ?>
					<strong><?php echo 'blocked' === $lead['email_status'] ? esc_html__( 'Blocked', 'cf7-submissions' ) : esc_html( ucfirst( (string) $lead['email_status'] ) ); ?></strong>
					<?php if ( $can_manage ) : ?>
						<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline">
							<input type="hidden" name="action" value="cf7sub_lead_email" />
							<input type="hidden" name="lead_id" value="<?php echo esc_attr( $lead_id ); ?>" />
							<?php echo $nonce; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core nonce field. ?>
							<?php if ( 'blocked' === $lead['email_status'] ) : ?>
								<button type="submit" name="email_status" value="active" class="button-link"><?php esc_html_e( 'Unblock', 'cf7-submissions' ); ?></button>
							<?php else : ?>
								<button type="submit" name="email_status" value="blocked" class="button-link button-link-delete"><?php esc_html_e( 'Block', 'cf7-submissions' ); ?></button>
							<?php endif; ?>
						</form>
					<?php endif; ?>
				</div>
				<ul>
					<li><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'First seen: %s', 'cf7-submissions' ), $date( $lead['first_seen_at'] ) ) ); ?></li>
					<li><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'Last activity: %s', 'cf7-submissions' ), $date( $lead['last_seen_at'] ) ) ); ?></li>
					<?php if ( $lead['last_replied_at'] ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: date. */ __( 'Last replied: %s', 'cf7-submissions' ), $date( $lead['last_replied_at'] ) ) ); ?></li>
					<?php endif; ?>
				</ul>
			</div>
		</div>

		<div class="postbox">
			<div class="postbox-header"><h2 class="hndle">
				<?php echo esc_html( sprintf( /* translators: %s: number of submissions. */ __( 'Submissions (%s)', 'cf7-submissions' ), number_format_i18n( $submissions['total'] ) ) ); ?>
			</h2></div>
			<div class="inside">
				<?php if ( empty( $submissions['items'] ) ) : ?>
					<p><?php esc_html_e( 'No submissions.', 'cf7-submissions' ); ?></p>
				<?php else : ?>
					<ul style="margin:0">
						<?php
						foreach ( $submissions['items'] as $submission ) :
							$form  = get_the_title( (int) $submission['form_id'] );
							$label = $form ? $form : sprintf( /* translators: %d: form ID. */ __( 'Form #%d', 'cf7-submissions' ), (int) $submission['form_id'] );
							$link  = add_query_arg(
								array(
									'page'         => 'cf7-submissions',
									'view'         => (int) $submission['id'],
									'cf7sub_nonce' => wp_create_nonce( 'cf7-submissions' ),
								),
								admin_url( 'admin.php' )
							);
							?>
							<li style="padding:4px 0">
								<a href="<?php echo esc_url( $link ); ?>">#<?php echo esc_html( (int) $submission['id'] ); ?> &middot; <?php echo esc_html( $label ); ?></a>
								<?php if ( ! (int) $submission['seen'] ) : ?><strong class="dashicons dashicons-marker" title="<?php esc_attr_e( 'Unread', 'cf7-submissions' ); ?>"></strong><?php endif; ?>
								<br /><span class="description"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $submission['time'], new DateTimeZone( 'UTC' ) ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
