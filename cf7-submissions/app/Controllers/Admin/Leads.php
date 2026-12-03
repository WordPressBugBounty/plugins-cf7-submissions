<?php
namespace CF7_Submissions\Controllers\Admin;

defined( 'ABSPATH' ) || exit;

use CF7_Submissions\Bootstrap\Installer;
use CF7_Submissions\Helpers\Caps;
use CF7_Submissions\Helpers\Utility;
use CF7_Submissions\Leads\Audit;
use CF7_Submissions\Leads\Backfill;
use CF7_Submissions\Leads\Export;
use CF7_Submissions\Leads\Lead;
use CF7_Submissions\Leads\Lead_Query;
use CF7_Submissions\Leads\List_Table;
use CF7_Submissions\Leads\Notes;
use CF7_Submissions\Leads\Timeline;
use CF7_Submissions\Traits\Hook;
use CF7_Submissions\Traits\Menu as Menu_Trait;

/**
 * The Leads screens, a submenu of Submissions: the list, and one lead.
 */
class Leads {

	use Hook;
	use Menu_Trait;

	/**
	 * Constructor to add all hooks.
	 */
	public function __construct() {
		// After `Menu`, which creates the parent menu this hangs under.
		$this->action( 'admin_menu', array( $this, 'register' ), 11 );

		$this->action( 'admin_init', array( $this, 'handle_bulk' ) );
		$this->action( 'admin_post_cf7sub_leads_export', array( $this, 'export' ) );

		$this->action( 'admin_post_cf7sub_lead_save', array( $this, 'save_profile' ) );
		$this->action( 'admin_post_cf7sub_lead_status', array( $this, 'save_status' ) );
		$this->action( 'admin_post_cf7sub_lead_email', array( $this, 'save_email_status' ) );
		$this->action( 'admin_post_cf7sub_note_add', array( $this, 'add_note' ) );
		$this->action( 'admin_post_cf7sub_note_edit', array( $this, 'edit_note' ) );
		$this->action( 'admin_post_cf7sub_note_delete', array( $this, 'delete_note' ) );

		$this->action( 'admin_post_cf7sub_backfill_start', array( $this, 'start_backfill' ) );
		$this->ajax_priv( 'cf7sub_backfill_step', array( $this, 'backfill_step' ) );
	}

	/**
	 * Adds Leads below the Submissions list.
	 *
	 * @return void
	 */
	public function register() {
		$this->add_submenu(
			'cf7-submissions',
			esc_html__( 'Leads', 'cf7-submissions' ),
			esc_html__( 'Leads', 'cf7-submissions' ),
			Caps::VIEW_LEADS,
			'cf7-submissions-leads',
			array( $this, 'render' )
		);
	}

	/**
	 * Applies a bulk action chosen on the Leads list, then returns to the list.
	 *
	 * Runs on `admin_init`, before any output, so it can redirect. Nothing happens unless
	 * the request carries the list's own nonce and the user may manage leads.
	 *
	 * @return void
	 */
	public function handle_bulk() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is checked below, once an action is known.
		if ( ! isset( $_REQUEST['page'] ) || 'cf7-submissions-leads' !== $_REQUEST['page'] ) {
			return;
		}

		$action = isset( $_REQUEST['action'] ) && '-1' !== $_REQUEST['action'] ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		if ( '' === $action && isset( $_REQUEST['action2'] ) && '-1' !== $_REQUEST['action2'] ) {
			$action = sanitize_key( wp_unslash( $_REQUEST['action2'] ) );
		}

		if ( '' === $action || empty( $_REQUEST['lead'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		check_admin_referer( 'bulk-leads' );

		if ( ! cf7sub_user_can( 'delete' === $action ? Caps::DELETE_LEADS : Caps::MANAGE_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}

		$ids   = array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above and cast to integers.
		$count = 0;

		if ( 'delete' === $action ) {
			$count = Lead::delete_many( $ids );
			$code  = 'bulk_deleted';
		} elseif ( 0 === strpos( $action, 'status_' ) && isset( Lead::statuses()[ substr( $action, 7 ) ] ) ) {
			// Statuses are locked while leads are being built, so the settling pass cannot undo a person's choice.
			if ( Backfill::is_running() ) {
				$this->redirect_to_list( 'bulk_busy', 0 );
			}

			foreach ( $ids as $id ) {
				$count += Lead::set_status( $id, substr( $action, 7 ), get_current_user_id() ) ? 1 : 0;
			}

			$code = 'bulk_status';
		} elseif ( 'block_email' === $action || 'unblock_email' === $action ) {
			$status = 'block_email' === $action ? 'blocked' : 'active';

			foreach ( $ids as $id ) {
				$count += Lead::set_email_status( $id, $status, get_current_user_id() ) ? 1 : 0;
			}

			if ( $count ) {
				Audit::log( $action, 'lead', null, 'ok', array( 'leads' => $count ) );
			}

			$code = 'bulk_email';
		} else {
			/**
			 * Fires for a bulk action this plugin does not know, one added with `cf7sub_leads_bulk_actions`.
			 *
			 * The nonce and `cf7sub_manage_leads` are already checked. Redirect yourself when done,
			 * or return to show the list as it is.
			 *
			 * @param string $action The action chosen.
			 * @param int[]  $ids    The selected lead IDs.
			 */
			do_action( 'cf7sub_leads_bulk_action', $action, $ids );

			return;
		}

		$this->redirect_to_list( $code, $count );
	}

	/**
	 * Returns to the Leads list with a message.
	 *
	 * @param string $code  Message code.
	 * @param int    $count Number of leads it applies to.
	 * @return void
	 */
	private function redirect_to_list( $code, $count ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'cf7-submissions-leads',
					'message' => $code,
					'n'       => $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Downloads the leads the list is showing, as CSV.
	 *
	 * @return void
	 */
	public function export() {
		check_admin_referer( 'cf7sub_leads_export' );

		if ( ! cf7sub_user_can( Caps::EXPORT_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}

		$filters = Lead_Query::filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above; every value is cleaned in filters().
		$count   = Export::stream( $filters );

		Audit::log(
			'export_leads',
			'lead',
			null,
			'ok',
			array( 'rows' => $count ) + array_filter(
				array(
					'status' => $filters['status'],
					'form'   => $filters['form'],
					'search' => '' !== $filters['search'] ? 1 : 0,
				)
			)
		);

		exit;
	}

	/**
	 * Renders one lead when `lead` is in the URL, the list otherwise.
	 *
	 * @return void
	 */
	public function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which screen to show.
		$lead_id = isset( $_GET['lead'] ) ? absint( $_GET['lead'] ) : 0;

		if ( $lead_id && Installer::schema_ready( Installer::ACTIVITY_VERSION ) ) {
			$lead = Lead::find( $lead_id );

			if ( $lead ) {
				$this->render_lead( $lead );
				return;
			}
		}

		$this->render_list();
	}

	/**
	 * Renders one lead.
	 *
	 * @param array<string,mixed> $lead Lead row.
	 * @return void
	 */
	private function render_lead( array $lead ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$paged = isset( $_GET['tl'] ) ? max( 1, absint( $_GET['tl'] ) ) : 1;
		$code  = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$name        = trim( $lead['first_name'] . ' ' . $lead['last_name'] );
		$submissions = Lead::submissions( (int) $lead['id'], 1, 10 );

		printf(
			'<div class="wrap metabox-holder"><h1 class="wp-heading-inline">%1$s</h1> <a class="page-title-action" href="%2$s">%3$s</a><hr class="wp-header-end" />',
			esc_html( '' !== $name ? $name : $lead['email'] ),
			esc_url( add_query_arg( 'page', 'cf7-submissions-leads', admin_url( 'admin.php' ) ) ),
			esc_html__( 'All leads', 'cf7-submissions' )
		);

		$html = Utility::get_template(
			'leads/single.php',
			array(
				'lead'         => $lead,
				'timeline'     => Timeline::page( (int) $lead['id'], $paged ),
				'submissions'  => $submissions,
				'paged'        => $paged,
				'message'      => $this->message( $code ),
				'message_type' => in_array( $code, array( 'busy', 'note_empty' ), true ) ? 'warning' : 'success',
				'locked'       => Backfill::is_running(),
				'reply'        => $this->reply_box( $lead, $name, $submissions ),
			)
		);

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the view escapes its own output.

		echo '</div>';
	}

	/**
	 * The reply box for a lead, or an empty string when the user may not send or the address is blocked.
	 *
	 * It goes to the lead's address only. The newest submission is named so the mail leaves
	 * with the From settings of the form it came from.
	 *
	 * @param array  $lead        Lead row.
	 * @param string $name        The lead's name, or an empty string.
	 * @param array  $submissions The lead's submissions, newest first.
	 * @return string HTML.
	 */
	private function reply_box( array $lead, $name, array $submissions ) {
		if ( ! cf7sub_user_can( Caps::MANAGE_LEADS ) || 'blocked' === $lead['email_status'] ) {
			return '';
		}

		return Utility::get_template(
			'partials/reply-box.php',
			array(
				'recipients'    => array(
					array(
						'email' => $lead['email'],
						'label' => '' !== $name ? $name : $lead['email'],
					),
				),
				'submission_id' => ! empty( $submissions['items'] ) ? (int) $submissions['items'][0]['id'] : 0,
				'selected'      => true,
				'reload'        => true,
			)
		);
	}

	/**
	 * Renders the Leads list, and moves the backfill along while it is running.
	 *
	 * @return void
	 */
	private function render_list() {
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Leads', 'cf7-submissions' ) . '</h1><hr class="wp-header-end" />';

		if ( ! Installer::schema_ready() ) {
			printf(
				'<div class="notice notice-info"><p>%s</p></div></div>',
				esc_html__( 'The database is being upgraded. Reload this page in a minute.', 'cf7-submissions' )
			);
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['message'], $_GET['n'] ) ) {
			$count = absint( $_GET['n'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			if ( 'bulk_deleted' === $_GET['message'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/* translators: %s: number of leads. */
				$text = _n( '%s lead deleted. Its submissions were kept.', '%s leads deleted. Their submissions were kept.', $count, 'cf7-submissions' );
			} elseif ( 'bulk_status' === $_GET['message'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/* translators: %s: number of leads. */
				$text = _n( '%s lead updated.', '%s leads updated.', $count, 'cf7-submissions' );
			} elseif ( 'bulk_email' === $_GET['message'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				/* translators: %s: number of leads. */
				$text = _n( 'The email setting of %s lead was changed.', 'The email setting of %s leads was changed.', $count, 'cf7-submissions' );
			} elseif ( 'bulk_busy' === $_GET['message'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $this->busy_text() ) );
			}

			if ( isset( $text ) ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( $text, number_format_i18n( $count ) ) ) );
			}
		}

		$state = Backfill::state();

		if ( 'idle' === $state['state'] ) {
			if ( Backfill::pending() > 0 ) {
				$this->render_backfill_start( Backfill::pending() );
			} else {
				// Nothing to link: mark it done so there is nothing to ask.
				Backfill::maybe_start();
			}
		}

		$state = Backfill::run( 8 );

		if ( Backfill::is_running() ) {
			$this->render_backfill_progress( $state );
		} elseif ( 'error' === $state['state'] ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Building leads stopped because of a database error. Nothing was lost; reload to try again.', 'cf7-submissions' )
			);
			Backfill::restart( $state['mode'] );
		}

		$table = new List_Table();
		$table->prepare_items();
		$table->views();

		echo '<form method="get"><input type="hidden" name="page" value="cf7-submissions-leads" />';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['status'] ) && '' !== $_GET['status'] ) {
			printf( '<input type="hidden" name="status" value="%s" />', esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$table->search_box( esc_html__( 'Search leads', 'cf7-submissions' ), 'cf7-submissions-lead' );
		$table->display();

		echo '</form></div>';
	}

	/**
	 * The card that asks how to build leads from submissions saved before leads existed.
	 *
	 * @param int $pending Submissions not linked yet.
	 * @return void
	 */
	private function render_backfill_start( $pending ) {
		if ( ! cf7sub_user_can( Caps::MANAGE_LEADS ) ) {
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html__( 'Leads have not been built from your existing submissions yet. Someone who can manage leads needs to start it.', 'cf7-submissions' ) );
			return;
		}

		$modes = array(
			'recommended' => array(
				__( 'Recommended', 'cf7-submissions' ),
				__( 'Leads stay "Needs reply" if they have an unread submission or one from the last 14 days. The rest are closed.', 'cf7-submissions' ),
			),
			'needs_reply' => array(
				__( 'Everything needs a reply', 'cf7-submissions' ),
				__( 'Every lead starts as "Needs reply".', 'cf7-submissions' ),
			),
			'closed'      => array(
				__( 'Everything is closed', 'cf7-submissions' ),
				__( 'Every lead starts as "Closed". A lead is reopened when that person writes again.', 'cf7-submissions' ),
			),
		);

		echo '<div class="notice notice-info" style="padding:12px 16px"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cf7sub_backfill_start" />';
		wp_nonce_field( 'cf7sub_backfill' );
		printf(
			'<p><strong>%1$s</strong></p><p>%2$s</p><p>%3$s</p>',
			esc_html__( 'Build leads from your existing submissions', 'cf7-submissions' ),
			esc_html(
				sprintf(
					/* translators: %s: number of submissions. */
					_n(
						'%s submission was saved before leads existed. Building gives each sender a lead with a profile, status and timeline. What your submissions contain is not changed or deleted.',
						'%s submissions were saved before leads existed. Building gives each sender a lead with a profile, status and timeline. What your submissions contain is not changed or deleted.',
						$pending,
						'cf7-submissions'
					),
					number_format_i18n( $pending )
				)
			),
			esc_html__( 'Choose the status the new leads start with:', 'cf7-submissions' )
		);

		foreach ( $modes as $value => $text ) {
			printf(
				'<p><label><input type="radio" name="mode" value="%1$s"%2$s /> <strong>%3$s</strong> &mdash; %4$s</label></p>',
				esc_attr( $value ),
				checked( 'recommended', $value, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core returns a fixed attribute.
				esc_html( $text[0] ),
				esc_html( $text[1] )
			);
		}

		submit_button( __( 'Build leads', 'cf7-submissions' ), 'primary', 'submit', false );
		echo '</form></div>';
	}

	/**
	 * The progress notice, driven by `backfill.js`. Without JavaScript the page reloads itself.
	 *
	 * @param array $state Backfill progress.
	 * @return void
	 */
	private function render_backfill_progress( array $state ) {
		wp_enqueue_script( 'cf7-submissions_backfill', CF7_SUBMISSIONS_ASSETS_URL . 'admin/js/backfill.js', array(), CF7_SUBMISSIONS_VERSION, true );

		printf(
			'<div id="cf7s-backfill" class="notice notice-info" data-ajax="%1$s" data-nonce="%2$s" style="padding:10px 16px"><p id="cf7s-backfill-text">%3$s</p><progress id="cf7s-backfill-bar" max="100" value="%4$d" style="width:100%%"></progress><p id="cf7s-backfill-error" class="description" style="display:none">%5$s</p></div>',
			esc_url( admin_url( 'admin-ajax.php' ) ),
			esc_attr( wp_create_nonce( 'cf7-submissions' ) ),
			esc_html( $this->progress_text( $state ) ),
			(int) $this->progress_percent( $state ),
			esc_html__( 'Something went wrong while building. Reload the page to continue.', 'cf7-submissions' )
		);

		echo '<noscript><meta http-equiv="refresh" content="3" /></noscript>';
	}

	/**
	 * What to tell the admin about the build.
	 *
	 * @param array $state Backfill progress.
	 * @return string
	 */
	private function progress_text( array $state ) {
		if ( 'finalising' === $state['state'] ) {
			return __( 'Building leads from your existing submissions: setting the status of the new leads.', 'cf7-submissions' );
		}

		return sprintf(
			/* translators: 1: submissions checked so far, 2: total to check. */
			__( 'Building leads from your existing submissions: %1$s of %2$s checked.', 'cf7-submissions' ),
			number_format_i18n( $state['scanned'] ),
			number_format_i18n( $state['total'] )
		);
	}

	/**
	 * How far along the build is, as a percentage.
	 *
	 * @param array $state Backfill progress.
	 * @return int
	 */
	private function progress_percent( array $state ) {
		if ( 'done' === $state['state'] ) {
			return 100;
		}

		if ( 'finalising' === $state['state'] ) {
			return 100;
		}

		return $state['total'] > 0 ? (int) min( 99, floor( 100 * $state['scanned'] / $state['total'] ) ) : 0;
	}

	/**
	 * Why a status cannot be changed right now.
	 *
	 * @return string
	 */
	private function busy_text() {
		return __( 'Statuses are locked while leads are being built from your existing submissions. Try again when it finishes.', 'cf7-submissions' );
	}

	/**
	 * Starts building leads from the existing submissions, with the mode the admin chose.
	 *
	 * @return void
	 */
	public function start_backfill() {
		check_admin_referer( 'cf7sub_backfill' );

		if ( ! cf7sub_user_can( Caps::MANAGE_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}

		Backfill::maybe_start( isset( $_POST['mode'] ) ? Backfill::sanitize_mode( sanitize_key( wp_unslash( $_POST['mode'] ) ) ) : 'recommended' );

		wp_safe_redirect( add_query_arg( 'page', 'cf7-submissions-leads', admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * One step of the "Build now" loop: works for a few seconds and reports progress.
	 *
	 * @return void
	 */
	public function backfill_step() {
		if (
			! isset( $_REQUEST['cf7sub_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['cf7sub_nonce'] ) ), 'cf7-submissions' )
			|| ! cf7sub_user_can( Caps::MANAGE_LEADS )
		) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'cf7-submissions' ) ), 401 );
		}

		$state = Backfill::run( 8 );

		wp_send_json_success(
			array(
				'state'   => $state['state'],
				'text'    => $this->progress_text( $state ),
				'percent' => $this->progress_percent( $state ),
			)
		);
	}

	/**
	 * Text for the notice shown after an action.
	 *
	 * @param string $code Message code from the redirect.
	 * @return string
	 */
	private function message( $code ) {
		$messages = array(
			'saved'        => __( 'Profile saved.', 'cf7-submissions' ),
			'status'       => __( 'Status updated.', 'cf7-submissions' ),
			'email_status' => __( 'Email setting updated.', 'cf7-submissions' ),
			'note_added'   => __( 'Note added.', 'cf7-submissions' ),
			'note_saved'   => __( 'Note saved.', 'cf7-submissions' ),
			'note_empty'   => __( 'The note was not saved. It may be empty, or it was deleted in the meantime.', 'cf7-submissions' ),
			'note_deleted' => __( 'Note deleted.', 'cf7-submissions' ),
			'busy'         => $this->busy_text(),
		);

		return isset( $messages[ $code ] ) ? $messages[ $code ] : '';
	}

	/**
	 * Checks the request is allowed and names an existing lead.
	 *
	 * @return int Lead ID. Stops the request itself when something is wrong.
	 */
	private function authorise() {
		$lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line.

		check_admin_referer( 'cf7sub_lead_' . $lead_id );

		if ( ! cf7sub_user_can( Caps::MANAGE_LEADS ) || ! $lead_id || ! Lead::find( $lead_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cf7-submissions' ), '', array( 'response' => 403 ) );
		}

		return $lead_id;
	}

	/**
	 * Sends the admin back to the lead.
	 *
	 * @param int    $lead_id Lead ID.
	 * @param string $message Message code.
	 * @return void
	 */
	private function back( $lead_id, $message ) {
		wp_safe_redirect( Lead::url( $lead_id, array( 'message' => $message ) ) );
		exit;
	}

	/**
	 * Saves the profile form.
	 *
	 * @return void
	 */
	public function save_profile() {
		$lead_id = $this->authorise();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in authorise(); each value is sanitised in update_profile().
		Lead::update_profile( $lead_id, isset( $_POST['profile'] ) ? (array) wp_unslash( $_POST['profile'] ) : array() );

		$this->back( $lead_id, 'saved' );
	}

	/**
	 * Changes the status.
	 *
	 * @return void
	 */
	public function save_status() {
		$lead_id = $this->authorise();

		if ( Backfill::is_running() ) {
			$this->back( $lead_id, 'busy' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorise().
		Lead::set_status( $lead_id, isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '', get_current_user_id() );

		$this->back( $lead_id, 'status' );
	}

	/**
	 * Blocks or unblocks the lead's address.
	 *
	 * @return void
	 */
	public function save_email_status() {
		$lead_id = $this->authorise();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorise().
		$block = isset( $_POST['email_status'] ) && 'blocked' === sanitize_key( wp_unslash( $_POST['email_status'] ) );

		if ( Lead::set_email_status( $lead_id, $block ? 'blocked' : 'active', get_current_user_id() ) ) {
			Audit::log( $block ? 'block_email' : 'unblock_email', 'lead', $lead_id );
		}

		$this->back( $lead_id, 'email_status' );
	}

	/**
	 * Adds a note.
	 *
	 * @return void
	 */
	public function add_note() {
		$lead_id = $this->authorise();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorise().
		Notes::add(
			$lead_id,
			isset( $_POST['note_body'] ) ? wp_unslash( $_POST['note_body'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in Notes::add().
			isset( $_POST['note_type'] ) ? sanitize_key( wp_unslash( $_POST['note_type'] ) ) : 'note'
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$this->back( $lead_id, 'note_added' );
	}

	/**
	 * Saves an edited note.
	 *
	 * @return void
	 */
	public function edit_note() {
		$lead_id = $this->authorise();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in authorise().
		$saved = Notes::update(
			isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0,
			$lead_id,
			isset( $_POST['note_body'] ) ? wp_unslash( $_POST['note_body'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in Notes::update().
			isset( $_POST['note_type'] ) ? sanitize_key( wp_unslash( $_POST['note_type'] ) ) : 'note'
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$this->back( $lead_id, $saved ? 'note_saved' : 'note_empty' );
	}

	/**
	 * Deletes a note.
	 *
	 * @return void
	 */
	public function delete_note() {
		$lead_id = $this->authorise();

		Notes::delete( isset( $_POST['note_id'] ) ? absint( $_POST['note_id'] ) : 0, $lead_id ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorise().

		$this->back( $lead_id, 'note_deleted' );
	}
}
