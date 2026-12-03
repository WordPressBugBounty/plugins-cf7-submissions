<?php
namespace CF7_Submissions\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's capabilities.
 *
 * Nothing is written to the roles table. Anyone who can `manage_options` is given every
 * capability below at check time, so administrators keep working before, during and after
 * an upgrade. A site that wants a narrower role adds the capabilities it needs to that
 * role (with a role editor plugin or `WP_Role::add_cap()`).
 */
class Caps {

	const VIEW_LEADS      = 'cf7sub_view_leads';
	const MANAGE_LEADS    = 'cf7sub_manage_leads';
	const DELETE_LEADS    = 'cf7sub_delete_leads';
	const EXPORT_LEADS    = 'cf7sub_export_leads';
	const MANAGE_SETTINGS = 'cf7sub_manage_settings';

	/**
	 * Every capability the plugin defines.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array(
			self::VIEW_LEADS,
			self::MANAGE_LEADS,
			self::DELETE_LEADS,
			self::EXPORT_LEADS,
			self::MANAGE_SETTINGS,
		);
	}

	/**
	 * Hooks the grant for administrators.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_administrators' ) );
	}

	/**
	 * Gives every plugin capability to users who can manage options.
	 *
	 * @param array $allcaps Capabilities of the user being checked.
	 * @return array
	 */
	public static function grant_administrators( $allcaps ) {
		if ( empty( $allcaps['manage_options'] ) ) {
			return $allcaps;
		}

		foreach ( self::all() as $cap ) {
			$allcaps[ $cap ] = true;
		}

		return $allcaps;
	}
}
