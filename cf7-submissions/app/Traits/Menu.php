<?php
namespace CF7_Submissions\Traits;

defined( 'ABSPATH' ) || exit;

/**
 * Trait Menu
 *
 * This trait provides methods to add menu and submenu pages in the WordPress admin dashboard.
 *
 * @package CF7_Submissions
 */
trait Menu {

	/**
	 * Add a submenu page to a parent menu in the WordPress admin dashboard.
	 *
	 * @param string          $parent_slug The slug name for the parent menu (or the file name of a standard WordPress admin page).
	 * @param string          $page_title  The text to be displayed in the title tags of the page when the submenu is selected.
	 * @param string          $menu_title  The text to be used for the submenu.
	 * @param string          $capability  The capability required for this menu to be displayed to the user.
	 * @param string          $menu_slug   The slug name to refer to this submenu by (should be unique for this submenu).
	 * @param callable|string $callback    Optional. The function to be called to output the content for this page.
	 * @param int             $position    Optional. The position in the menu order this item should appear.
	 */
	public function add_submenu( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '', $position = null ) {

		add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback, $position );
	}

	/**
	 * Add a top-level menu page in the WordPress admin dashboard.
	 *
	 * @param string          $page_title Title tag text of the page.
	 * @param string          $menu_title Text shown in the menu.
	 * @param string          $capability Capability required to see the menu.
	 * @param string          $menu_slug  Unique slug of the page.
	 * @param callable|string $callback   Function that outputs the page.
	 * @param string          $icon       Dashicons class or URL of the menu icon.
	 * @param float|int|null  $position   Position in the menu order.
	 */
	public function add_menu( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon = '', $position = null ) {

		add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback, $icon, $position );
	}
}
