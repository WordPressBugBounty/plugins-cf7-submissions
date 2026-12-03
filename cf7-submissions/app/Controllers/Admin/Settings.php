<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Leads\Audit;
use CF7_Submissions\Helpers\Utility;
use CF7_Submissions\Leads\Backfill;
use CF7_Submissions\Leads\Form_Settings;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Leads\Retention;
use CF7_Submissions\Privacy\Eraser;
use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Traits\Menu as Menu_Trait;

/**
 * Submissions → Settings: privacy options, and tools to check and repair the data.
 */
class Settings {

	use Hook;
	use Menu_Trait;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		// After `Leads`, so Settings is the last item in the menu.
		$this->action( 'admin_menu', array( $this, 'register' ), 12 );
		$this->action( 'admin_post_cf7sub_settings_save', array( $this, 'save' ) );
		$this->action( 'admin_post_cf7sub_privacy_save', array( $this, 'save_privacy' ) );
		$this->action( 'admin_post_cf7sub_tool', array( $this, 'run_tool' ) );
	}

	/**
	 * Adds Settings below Leads.
	 *
	 * @return void
	 */
	public function register() {
		$this->add_submenu(
			'cf7-submissions',
			esc_html__( 'Settings', 'cf7-submissions' ),
			esc_html__( 'Settings', 'cf7-submissions' ),
			Caps::MANAGE_SETTINGS,
			'cf7-submissions-settings',
			array( $this, 'render' )
		);
	}

	/**
	 * Tabs of the page.
	 *
	 * @return array<string,string>
	 */
	private function tabs() {
		return array(
			'general' => __( 'General', 'cf7-submissions' ),
			'forms'   => __( 'Forms', 'cf7-submissions' ),
			'privacy' => __( 'Privacy', 'cf7-submissions' ),
			'tools'   => __( 'Tools', 'cf7-submissions' ),
		);
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$tab   = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tab   = isset( $this->tabs()[ $tab ] ) ? $tab : 'general';
		$saved = isset( $_GET['saved'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap"><h1>' . esc_html__( 'Settings', 'cf7-submissions' ) . '</h1>';

		if ( $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cf7-submissions' ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper">';

		foreach ( $this->tabs() as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s">%3$s</a>',
				esc_url(
					add_query_arg(
						array(
							'page' => 'cf7-submissions-settings',
							'tab'  => $slug,
						),
						admin_url( 'admin.php' )
					)
				),
				$slug === $tab ? ' nav-tab-active' : '',
				esc_html( $label )
			);
		}

		echo '</nav>';

		if ( 'tools' === $tab ) {
			$this->render_tools();
		} elseif ( 'forms' === $tab ) {
			$this->render_forms();
		} elseif ( 'privacy' === $tab ) {
			$this->render_privacy();
		} else {
			$this->render_general();
		}

		echo '</div>';
	}

	/**
	 * The General tab.
	 *
	 * @return void
	 */
	private function render_general() {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cf7sub_settings_save" />';
		wp_nonce_field( 'cf7sub_settings' );

		echo '<table class="form-table" role="presentation">';

		$this->checkbox(
			'erase_submissions',
			__( 'Erasing a person', 'cf7-submissions' ),
			__( 'Also delete their submissions when they are erased through WordPress\'s "Erase Personal Data" tool.', 'cf7-submissions' ),
			Eraser::erases_submissions(),
			__( 'Turn this off only if you must keep submissions as records. They are then kept without the link to the lead.', 'cf7-submissions' )
		);

		$this->checkbox(
			'delete_data',
			__( 'When the plugin is deleted', 'cf7-submissions' ),
			__( 'Delete all submissions, leads, notes and uploaded files.', 'cf7-submissions' ),
			(bool) get_option( 'cf7-submissions_delete_data', false ),
			__( 'Off by default, so deleting the plugin never loses your data. This cannot be undone.', 'cf7-submissions' )
		);

		echo '</table>';
		submit_button();
		echo '</form>';
	}

	/**
	 * The Forms tab: how each Contact Form 7 form makes leads. Changed in the form's own Leads tab.
	 *
	 * @return void
	 */
	private function render_forms() {
		$forms = Utility::get_posts( array( 'post_type' => 'wpcf7_contact_form' ) );

		echo '<p>' . esc_html__( 'Each form picks which field holds the sender\'s email in its own Leads tab, in the form editor.', 'cf7-submissions' ) . '</p>';

		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'There are no Contact Form 7 forms yet.', 'cf7-submissions' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped" style="max-width:800px"><thead><tr><th>' . esc_html__( 'Form', 'cf7-submissions' ) . '</th><th>' . esc_html__( 'Leads', 'cf7-submissions' ) . '</th><th></th></tr></thead><tbody>';

		foreach ( $forms as $id => $title ) {
			$setting = Form_Settings::get( (int) $id );

			if ( 'none' === $setting['mode'] ) {
				$what = __( 'Off: no leads from this form', 'cf7-submissions' );
			} elseif ( 'field' === $setting['mode'] ) {
				/* translators: %s: field name. */
				$what = sprintf( __( 'The email is in the field "%s"', 'cf7-submissions' ), $setting['email_field'] );
			} else {
				$what = __( 'Automatic: the email field is found for you', 'cf7-submissions' );
			}

			printf(
				'<tr><td>%1$s</td><td>%2$s</td><td><a href="%3$s">%4$s</a></td></tr>',
				esc_html( $title ? $title : sprintf( /* translators: %d: form ID. */ __( 'Form #%d', 'cf7-submissions' ), (int) $id ) ),
				esc_html( $what ),
				esc_url(
					add_query_arg(
						array(
							'page'   => 'wpcf7',
							'post'   => (int) $id,
							'action' => 'edit',
						),
						admin_url( 'admin.php' )
					)
				),
				esc_html__( 'Edit', 'cf7-submissions' )
			);
		}

		echo '</tbody></table>';
	}

	/**
	 * The Privacy tab: how long a lead's activity is kept.
	 *
	 * @return void
	 */
	private function render_privacy() {
		$days = Retention::days();

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cf7sub_privacy_save" />';
		wp_nonce_field( 'cf7sub_privacy' );

		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="cf7s-retention">' . esc_html__( 'Keep activity for', 'cf7-submissions' ) . '</label></th><td>';
		printf(
			'<input type="number" id="cf7s-retention" name="retention_days" min="0" max="%1$d" step="1" value="%2$d" class="small-text" /> %3$s',
			(int) Retention::MAX_DAYS,
			(int) $days,
			esc_html__( 'days', 'cf7-submissions' )
		);
		echo '<p class="description">' . esc_html__( 'Status changes, replies and blocking are deleted this many days after they happened, once a day. Notes, leads and submissions are never deleted by this. 0 keeps everything.', 'cf7-submissions' ) . '</p>';

		$next = wp_next_scheduled( Retention::HOOK );

		if ( $days > 0 && $next ) {
			/* translators: %s: date and time. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Next clean-up: %s.', 'cf7-submissions' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) ) . '</p>';
		}

		echo '</td></tr></table>';
		submit_button();
		echo '</form>';
	}

	/**
	 * One checkbox row.
	 *
	 * @param string $name        Field name.
	 * @param string $title       Row title.
	 * @param string $label       Checkbox label.
	 * @param bool   $checked     Current value.
	 * @param string $description Help text.
	 * @return void
	 */
	private function checkbox( $name, $title, $label, $checked, $description ) {
		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s" value="1"%3$s /> %4$s</label><p class="description">%5$s</p></td></tr>',
			esc_html( $title ),
			esc_attr( $name ),
			checked( $checked, true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns a fixed attribute.
			esc_html( $label ),
			esc_html( $description )
		);
	}

	/**
	 * The Tools tab.
	 *
	 * @return void
	 */
	private function render_tools() {
		$result = get_transient( $this->result_key() );

		if ( is_array( $result ) ) {
			delete_transient( $this->result_key() );

			$list = '';

			foreach ( $result['lines'] as $line ) {
				$list .= '<li>' . esc_html( $line ) . '</li>';
			}

			printf(
				'<div class="notice notice-%1$s"><p><strong>%2$s</strong></p>%3$s</div>',
				esc_attr( $result['ok'] ? 'success' : 'warning' ),
				esc_html( $result['title'] ),
				'' !== $list ? '<ul style="list-style:disc;margin-left:20px">' . wp_kses( $list, array( 'li' => array() ) ) . '</ul>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every line is escaped and the list passes wp_kses.
			);
		}

		$state = Backfill::state();

		echo '<table class="form-table" role="presentation">';

		$this->tool(
			'check',
			__( 'Check database', 'cf7-submissions' ),
			__( 'Lists any table, column or index the plugin expects and does not find. It changes nothing.', 'cf7-submissions' )
		);
		$this->tool(
			'repair',
			__( 'Repair database', 'cf7-submissions' ),
			__( 'Creates what is missing. Existing data is not touched.', 'cf7-submissions' )
		);
		$this->tool(
			'recount',
			__( 'Recount submissions', 'cf7-submissions' ),
			__( 'Recomputes each lead\'s submission count from the submissions themselves.', 'cf7-submissions' )
		);
		$this->tool(
			'purge',
			__( 'Delete old activity', 'cf7-submissions' ),
			__( 'Runs the clean-up from the Privacy tab now, instead of waiting for the daily run.', 'cf7-submissions' )
		);
		$this->tool(
			'rebuild',
			__( 'Link submissions to leads', 'cf7-submissions' ),
			sprintf(
				/* translators: 1: leads built so far, 2: submissions without an email. */
				__( 'Runs the build again for submissions that are not linked yet. Submissions of leads you deleted or erased stay unlinked. Last run: %1$s linked, %2$s without an email address.', 'cf7-submissions' ),
				number_format_i18n( (int) $state['linked'] ),
				number_format_i18n( (int) $state['unlinked'] )
			)
		);

		echo '</table>';
	}

	/**
	 * One tool row with its button.
	 *
	 * @param string $tool        Tool key.
	 * @param string $title       Row title.
	 * @param string $description Help text.
	 * @return void
	 */
	private function tool( $tool, $title, $description ) {
		echo '<tr><th scope="row">' . esc_html( $title ) . '</th><td>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cf7sub_tool" /><input type="hidden" name="tool" value="' . esc_attr( $tool ) . '" />';
		wp_nonce_field( 'cf7sub_tool' );
		submit_button( $title, 'secondary', 'submit', false );
		echo '</form><p class="description">' . esc_html( $description ) . '</p></td></tr>';
	}

	/**
	 * Transient that carries a tool's result across the redirect.
	 *
	 * @return string
	 */
	private function result_key() {
		return 'cf7-submissions_tool_' . get_current_user_id();
	}

	/**
	 * Stops the request unless the admin may change settings.
	 *
	 * @param string $nonce_action Nonce action.
	 * @return void
	 */
	private function authorise( $nonce_action ) {
		check_admin_referer( $nonce_action );

		if ( ! cf7sub_user_can( Caps::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Saves the General tab.
	 *
	 * @return void
	 */
	public function save() {
		$this->authorise( 'cf7sub_settings' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorise().
		update_option( 'cf7-submissions_erase_submissions', isset( $_POST['erase_submissions'] ) ? '1' : '0' );
		update_option( 'cf7-submissions_delete_data', isset( $_POST['delete_data'] ) ? '1' : '0' );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'cf7-submissions-settings',
					'saved' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Saves the Privacy tab.
	 *
	 * @return void
	 */
	public function save_privacy() {
		$this->authorise( 'cf7sub_privacy' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorise().
		$days = Retention::set_days( isset( $_POST['retention_days'] ) ? sanitize_text_field( wp_unslash( $_POST['retention_days'] ) ) : 0 );

		Audit::log( 'retention', 'settings', null, 'ok', array( 'days' => $days ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => 'cf7-submissions-settings',
					'tab'   => 'privacy',
					'saved' => 1,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Runs one tool and sends the admin back with its result.
	 *
	 * @return void
	 */
	public function run_tool() {
		$this->authorise( 'cf7sub_tool' );

		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorise().

		set_transient( $this->result_key(), $this->tool_result( $tool ), 5 * MINUTE_IN_SECONDS );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'cf7-submissions-settings',
					'tab'  => 'tools',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Runs a tool.
	 *
	 * @param string $tool `check`, `repair`, `recount`, `purge` or `rebuild`.
	 * @return array{ok:bool,title:string,lines:string[]}
	 */
	public function tool_result( $tool ) {
		switch ( $tool ) {
			case 'check':
				$problems = Installer::check();

				return array(
					'ok'    => ! $problems,
					'title' => $problems ? __( 'The database is missing some parts:', 'cf7-submissions' ) : __( 'The database is complete.', 'cf7-submissions' ),
					'lines' => $problems,
				);

			case 'repair':
				$problems = Installer::repair();
				Audit::log( 'repair', 'database', null, $problems ? 'partial' : 'ok', array( 'left' => count( $problems ) ) );

				return array(
					'ok'    => ! $problems,
					'title' => $problems ? __( 'Some parts could not be created:', 'cf7-submissions' ) : __( 'The database is complete.', 'cf7-submissions' ),
					'lines' => $problems,
				);

			case 'recount':
				$changed = Lead::recount_all();

				return array(
					'ok'    => true,
					/* translators: %s: number of leads. */
					'title' => sprintf( _n( 'Recounted. %s lead changed.', 'Recounted. %s leads changed.', $changed, 'cf7-submissions' ), number_format_i18n( $changed ) ),
					'lines' => array(),
				);

			case 'purge':
				if ( Retention::days() < 1 ) {
					return array(
						'ok'    => false,
						'title' => __( 'Nothing was deleted: the Privacy tab is set to keep activity for ever.', 'cf7-submissions' ),
						'lines' => array(),
					);
				}

				$deleted = Retention::purge( 10 );

				return array(
					'ok'    => true,
					/* translators: %s: number of events. */
					'title' => sprintf( _n( 'Deleted %s old activity entry.', 'Deleted %s old activity entries.', $deleted, 'cf7-submissions' ), number_format_i18n( $deleted ) ),
					'lines' => array(),
				);

			case 'rebuild':
				Backfill::restart();

				return array(
					'ok'    => true,
					'title' => __( 'Started. Open Leads to watch it run.', 'cf7-submissions' ),
					'lines' => array(),
				);
		}

		return array(
			'ok'    => false,
			'title' => __( 'Unknown tool.', 'cf7-submissions' ),
			'lines' => array(),
		);
	}
}
