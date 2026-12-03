<?php
use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Helpers\Utility;
use CF7_Submissions\Leads\Field_Map;
use CF7_Submissions\Leads\Form_Settings;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Models\Database;

defined( 'ABSPATH' ) || exit;

if(
	! isset( $_REQUEST['cf7sub_nonce'] )
	|| ! wp_verify_nonce( sanitize_text_field( $_REQUEST['cf7sub_nonce'] ), 'cf7-submissions' )
	|| ! isset( $_GET['view'] )
	|| '' == ( $submission_id = (int) sanitize_text_field( $_GET['view'] ) )
) return;

$cf7sub_nonce = wp_create_nonce( 'cf7-submissions' );

$submissions_db = new Database( 'submissions' );

// Mark it as seen.
$submissions_db->update_row( $submission_id, array( 'seen' => 1 ) );

$submission = $submissions_db->get_by_id( $submission_id );

if ( ! $submission ) {
	return;
}

$submission = (array) $submission;
$fields     = array_map( function ( $row ) { return (array) $row; }, ( new Database( 'submission_data' ) )->get_rows( array( array( 'submission_id' => $submission_id ) ), 0, 0, 'ASC' ) );
$_files     = array_map( function ( $row ) { return (array) $row; }, ( new Database( 'submission_files' ) )->get_rows( array( array( 'submission_id' => $submission_id ) ), 0, 0, 'ASC' ) );

$files = array();
foreach ( $_files as $row ) {
	$files[ $row['field'] ][] = $row;
}

$format = get_option( 'links_updated_date_format' );
$admin_url = admin_url( 'admin.php' );
?>
<div id="cf7s-single-wrap">

	<div id="cf7s-left-col">

		<div id="cf7s-fields-wrap" class="cf7s-wrap postbox">
			<div class="postbox-header">
				<h2 class="hndle"><?php esc_html_e( 'Form Data', 'cf7-submissions' ); ?></h2>
			</div>
			<div class="inside">
				<?php if( ! empty( $fields ) ) : ?>
				<table class="cf7s-table cf7s-fields-table widefat striped">
					<thead>
						<tr>
							<th class="cf7s-field-name"><?php esc_html_e( 'Field', 'cf7-submissions' ); ?></th>
							<th class="cf7s-field-value"><?php esc_html_e( 'Value', 'cf7-submissions' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $fields as $row ) {
							$value = trim( (string) $row['value'] );
							printf(
								'<tr>
									<th scope="row" class="cf7s-field-name">%1$s</th>
									<td class="cf7s-field-value%3$s">%2$s</td>
								</tr>',
								esc_html( $row['field'] ),
								'' === $value ? '&mdash;' : wpautop( esc_html( $value ) ),
								'' === $value ? ' is-empty' : ''
							);
						}
						?>
					</tbody>
				</table>
				<?php else :
					printf( '<p>%1$s</p>', esc_html__( 'No data found!', 'cf7-submissions' ) );
				endif; ?>
			</div>
		</div><!-- #cf7s-fields-wrap -->

		<?php if( ! empty( $files ) ) : ?>
		<div id="cf7s-files-wrap" class="cf7s-wrap postbox">
			<div class="postbox-header">
				<h2 class="hndle"><?php esc_html_e( 'Uploaded Files', 'cf7-submissions' ); ?></h2>
			</div>
			<div class="inside">
				<table class="cf7s-table widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Field', 'cf7-submissions' ); ?></th>
							<th><?php esc_html_e( 'File Name', 'cf7-submissions' ); ?></th>
							<th><?php esc_html_e( 'Mime Type', 'cf7-submissions' ); ?></th>
							<th><?php esc_html_e( 'File Size', 'cf7-submissions' ); ?></th>
							<th><?php esc_html_e( 'Download', 'cf7-submissions' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $files as $field => $row ) {
						foreach ( $row as $file ) {
							printf(
								'<tr>
									<td>%1$s</td>
									<td><a href="%5$s">%2$s</a></td>
									<td>%3$s</td>
									<td>%4$s</td>
									<td><a href="%5$s" class="dashicons dashicons-download"></a></td>
								</tr>',
								esc_html( $field ),
								esc_html( $file['name'] ),
								esc_html( $file['type'] ),
								esc_html( cf7sub_size_format( $file['size'] ) ),
								esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'download' => $file['id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
							);
						}
					}
					?>
					</tbody>
				</table>
			</div>
		</div><!-- #cf7s-files-wrap -->
		<?php endif; ?>

		<div id="cf7s-pagination">
			<p>
				<?php
				$prev_id = cf7sub_prev_submission( $submission_id );
				$next_id = cf7sub_next_submission( $submission_id );

				printf(
					'<a href="%1$s" class="button" %3$s>%2$s</a>',
					( ! $prev_id ? '#' : esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'view' => $prev_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ) ),
					esc_html__( 'Older Submission', 'cf7-submissions' ),
					( ! $prev_id ? 'disabled' : '' )
				);

				printf(
					'<a href="%1$s" class="button" %3$s>%2$s</a>',
					( ! $next_id ? '#' : esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'view' => $next_id, 'cf7sub_nonce' => $cf7sub_nonce ] ) ) ),
					esc_html__( 'Newer Submission', 'cf7-submissions' ),
					( ! $next_id ? 'disabled' : '' )
				);
				?>
			</p>
		</div>

	</div><!-- #cf7s-left-col -->

	<div id="cf7s-right-col">
		<div id="cf7s-actions-wrap" class="cf7s-wrap postbox">
			<div class="postbox-header">
				<h2 class="hndle"><?php esc_html_e( 'Meta Data', 'cf7-submissions' ); ?></h2>
			</div>
			<div class="inside">
				<p>
					<span class="dashicons dashicons-clock"></span>
					<label><?php esc_html_e( 'Submission ID:', 'cf7-submissions' ); ?></label>
					<?php echo esc_html( $submission_id ); ?>
				</p>
				<?php if ( Installer::schema_ready() ) : ?>
				<p>
					<span class="dashicons dashicons-id"></span>
					<label><?php esc_html_e( 'Lead:', 'cf7-submissions' ); ?></label>
					<?php
					$lead = ! empty( $submission['lead_id'] ) ? Lead::find( (int) $submission['lead_id'] ) : null;

					if ( $lead ) {
						// The name, or the email when the lead has none.
						$lead_name  = trim( $lead['first_name'] . ' ' . $lead['last_name'] );
						$lead_label = '' !== $lead_name ? $lead_name : $lead['email'];

						if ( Installer::schema_ready( Installer::ACTIVITY_VERSION ) ) {
							printf( '<a href="%2$s">%1$s</a>', esc_html( $lead_label ), esc_url( Lead::url( (int) $lead['id'] ) ) );
						} else {
							echo esc_html( $lead_label );
						}
					} else {
						printf( '<span title="%2$s">%1$s</span>', esc_html__( 'None', 'cf7-submissions' ), esc_attr__( 'No email address was found in this submission, or it is not linked yet.', 'cf7-submissions' ) );
					}
					?>
				</p>
				<?php endif; ?>
				<p>
					<span class="dashicons dashicons-media-document"></span>
					<label><?php esc_html_e( 'Form Name:', 'cf7-submissions' ); ?></label>
					<?php printf(
						'<a href="%2$s">%1$s</a>',
						esc_html( get_the_title( $submission['form_id'] ) ),
						esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'form' => $submission['form_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
					); ?>
				</p>
				<p>
					<span class="dashicons dashicons-admin-page"></span>
					<label><?php esc_html_e( 'Container Page:', 'cf7-submissions' ); ?></label>
					<?php printf(
						'<a href="%2$s">%1$s</a>',
						esc_html( get_the_title( $submission['post_id'] ) ),
						esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'container' => $submission['post_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
					); ?>
				</p>
				<p>
					<span class="dashicons dashicons-businessman"></span>
					<label><?php esc_html_e( 'User:', 'cf7-submissions' ); ?></label>
					<?php $user_data = $submission['user_id'] == 0 ? false : get_userdata( $submission['user_id'] );
					if( $submission['user_id'] == 0 ) {
						esc_html_e( 'Guest', 'cf7-submissions' );
					}
					else {
						printf(
							'<a href="%2$s">%1$s</a>',
							$user_data ? esc_html( $user_data->display_name ) : esc_html__( 'Deleted User', 'cf7-submissions' ),
							esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'user' => $submission['user_id'], 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) )
						);
					} ?>
				</p>
				<p>
					<span class="dashicons dashicons-admin-site"></span>
					<label><?php esc_html_e( 'IP Address:', 'cf7-submissions' ); ?></label>
					<?php echo esc_html( $submission['ip'] ); ?>
				</p>
				<p>
					<span class="dashicons dashicons-clock"></span>
					<label><?php esc_html_e( 'Date &amp; Time:', 'cf7-submissions' ); ?></label>
					<?php echo esc_html( date_i18n( $format, $submission['time'] ) ); ?>
				</p>
			</div>
			<div class="handle-actions">
				<p id="cf7s-action-buttons">
					<a href="<?php echo esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'unread' => $submission_id, 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) ); ?>" class="button button-small">
						<span class="dashicons dashicons-hidden"></span> <?php esc_html_e( 'Mark Unread', 'cf7-submissions' ); ?>
					</a>
					<a href="<?php echo esc_url( add_query_arg( [ 'page' => 'cf7-submissions', 'delete' => $submission_id, 'cf7sub_nonce' => $cf7sub_nonce ], $admin_url ) ); ?>" class="button button-small cf7s-delete">
						<span class="dashicons dashicons-no"></span> <?php esc_html_e( 'Delete Submission', 'cf7-submissions' ); ?>
					</a>
				</p>
			</div>
		</div>

		<?php
		// The reply box is shared with the lead screen. It draws nothing when the submission holds no address.
		echo Utility::get_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the partial escapes its own output.
			'partials/reply-box.php',
			array(
				'recipients'    => Field_Map::recipients( wp_list_pluck( $fields, 'value', 'field' ), Form_Settings::get( (int) $submission['form_id'] ) ),
				'submission_id' => $submission_id,
			)
		);
		?>

	</div><!-- #cf7s-right-col -->
</div>