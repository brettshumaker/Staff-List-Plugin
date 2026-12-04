<?php
/**
 * Template loading.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * Finds and loads the plugin's templates, letting the theme override them.
 *
 * The global sslp_get_template_part() and sslp_template_include() wrap these methods.
 *
 * @since      3.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Templates {

	/**
	 * Load a template part: yourtheme/sslp-templates/{slug}.php, then yourtheme/{slug}.php,
	 * then the plugin's public/templates/{slug}.php.
	 *
	 * @since 2.1
	 *
	 * @param string $slug Template slug, such as 'single-staff-member/staff-name'.
	 */
	public static function get_template_part( $slug = '' ) {

		$template = '';

		// Look in yourtheme/sslp-templates/slug.php.
		if ( '' !== $slug ) {
			$template = locate_template( array( "sslp-templates/{$slug}.php" ) );
		}

		// Look in yourtheme/slug.php.
		if ( ! $template && '' !== $slug ) {
			$template = locate_template( array( "{$slug}.php" ) );
		}

		// Get default slug.php.
		if ( ! $template && '' !== $slug && file_exists( STAFFLIST_PATH . "/public/templates/{$slug}.php" ) ) {
			$template = STAFFLIST_PATH . "/public/templates/{$slug}.php";
		}

		// Allow 3rd party plugins to filter template file from their plugin.
		$template = apply_filters( 'sslp_get_template_part', $template, $slug );

		if ( $template ) {
			load_template( $template, false );
		}

	}

	/**
	 * This is loading the single-staff-member.php template from the plugin's templates folder
	 * UNLESS single-staff-member.php is present in the stylesheet directory/sslp-templates.
	 * theme root > theme/sslp-templates > plugin/public/templates
	 *
	 * @since 2.1
	 *
	 * @param string $template Path to the template WordPress chose.
	 *
	 * @return string
	 */
	public static function template_include( $template ) {

		if ( ! is_singular( 'staff-member' ) ) {
			return $template;
		}

		// Check in the folder we've told users to add the template to.
		$template = locate_template( array( '/sslp-templates/single-staff-member.php' ) );

		// If it's not found, look in the theme root.
		if ( ! $template ) {
			$template = locate_template( array( 'single-staff-member.php' ) );
		}

		// Still not found? Just use the one we included in the plugin.
		if ( ! $template ) {
			$template = STAFFLIST_PATH . 'public/templates/single-staff-member.php';
		}

		return $template;

	}
}
