<?php
namespace CF7_Submissions\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Utility class with static helper functions for general use throughout the plugin.
 */
class Utility {

	/**
	 * Whether the current admin request is on a screen the plugin's assets belong on.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! isset( $screen->base ) ) {
			return false;
		}

		// Our own screens, plus Contact Form 7's forms list where the submission counts show up.
		return false !== strpos( $screen->base, 'cf7-submissions' ) || false !== strpos( $screen->base, 'wpcf7' );
	}

	/**
	 * Includes a template file from the 'view' directory.
	 *
	 * @param string $template The template file name.
	 * @param array  $args     Optional. An associative array of variables to pass to the template file.
	 * @return string The rendered template, or an empty string when it does not exist.
	 */
	public static function get_template( $template, $args = array() ) {

		$extension = pathinfo( $template, PATHINFO_EXTENSION );
		if ( 'php' !== $extension ) {
			$template .= '.php';
		}

		// Never let the template name escape the views directory.
		$template = ltrim( str_replace( array( '..', "\0" ), '', $template ), '/' );
		$path     = CF7_SUBMISSIONS_PLUGIN_DIR . 'views/' . $template;

		/**
		 * Filters the theme directory searched for template overrides.
		 *
		 * A theme overrides `views/submissions/single.php` by providing `cf7-submissions/single.php`
		 * (the `submissions/` folder is left out, as it always was) and any other view by its
		 * path below `views/`, for example `cf7-submissions/leads/single.php` or
		 * `cf7-submissions/partials/reply-box.php`. Two views named `single.php` no longer
		 * replace each other.
		 *
		 * @param string $dir      Directory, with trailing slash.
		 * @param string $template Template path relative to the views directory.
		 * @param array  $args     Variables passed to the template.
		 */
		$override_dir = apply_filters( 'cf7sub_template_overwrite_dir', get_stylesheet_directory() . '/cf7-submissions/', $template, $args );
		$override     = trailingslashit( $override_dir ) . ( 0 === strpos( $template, 'submissions/' ) ? basename( $template ) : $template );

		if ( file_exists( $override ) ) {
			$path = $override;
		}

		if ( ! file_exists( $path ) ) {
			error_log( 'Template file not found: ' . $path );
			return '';
		}

		if ( ! empty( $args ) && is_array( $args ) ) {
			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		}

		ob_start();

		include $path;

		return ob_get_clean();
	}

	/**
	 * An array a filter returned, or the fallback when a callback returned something else.
	 *
	 * Takes the value as mixed on purpose: a third-party callback can return anything, and a
	 * list of columns or actions must stay a list.
	 *
	 * @param mixed $value    What the filter returned.
	 * @param array $fallback What it was given.
	 * @return array
	 */
	public static function array_or( $value, array $fallback ) {
		return is_array( $value ) ? $value : $fallback;
	}

	/**
	 * Returns a post ID => title map for use in select fields.
	 *
	 * @param array $args         Optional. WP_Query arguments.
	 * @param bool  $show_heading Optional. Whether to prepend a placeholder choice.
	 * @param bool  $show_cached  Optional. Whether to use the cached list. If enabled,
	 *                            call wp_cache_delete() on the `save_post` hook.
	 * @return array
	 */
	public static function get_posts( $args = array(), $show_heading = false, $show_cached = false ) {

		$defaults = array(
			'post_type'      => 'post',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		);

		$_args = wp_parse_args( $args, $defaults );

		$cached_posts = true === $show_cached ? wp_cache_get( "cf7-submissions_{$_args['post_type']}", 'cf7-submissions' ) : false;

		if ( false !== $cached_posts ) {
			// Use the cached list.
			$posts = $cached_posts;
		} else {
			// Build the list and prime the cache.
			$queried = new \WP_Query( $_args );

			$posts = array();
			foreach ( $queried->posts as $post ) :
				$posts[ $post->ID ] = $post->post_title;
			endforeach;

			wp_cache_add( "cf7-submissions_{$_args['post_type']}", $posts, 'cf7-submissions', 3600 );
		}

		if ( $show_heading ) {
			$posts = array(
				/* translators: %s: post type name. */
				'' => sprintf( __( '- Choose a %s -', 'cf7-submissions' ), $_args['post_type'] ),
			) + $posts;
		}

		return apply_filters( 'cf7-submissions_get_posts', $posts, $_args );
	}
}
