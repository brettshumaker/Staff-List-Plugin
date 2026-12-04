<?php
/**
 * Simple Staff List Core Functions
 *
 * General core functions available everywhere. Each one wraps a method in the
 * SimpleStaffList namespace; the function names are public API and stay.
 *
 * @since      2.1
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/public
 * @author     Brett Shumaker <brettshumaker@gmail.com>
 */

/**
 * Add https:// to a URL entered without a scheme, such as "facebook.com/name".
 *
 * @since 2.2.7
 * @see SimpleStaffList\Formatting::add_url_scheme()
 *
 * @param string $url The URL.
 *
 * @return string
 */
function sslp_add_url_scheme( $url ) {
	return SimpleStaffList\Formatting::add_url_scheme( $url );
}

/**
 * Load a template part, letting the theme override it.
 *
 * @since 2.1
 * @see SimpleStaffList\Templates::get_template_part()
 *
 * @param string $slug Template slug, such as 'single-staff-member/staff-name'.
 */
function sslp_get_template_part( $slug = '' ) {
	SimpleStaffList\Templates::get_template_part( $slug );
}

/**
 * Use the plugin's single-staff-member.php template unless the theme has one.
 *
 * @since 2.1
 * @see SimpleStaffList\Templates::template_include()
 *
 * @param string $template Path to the template WordPress chose.
 *
 * @return string
 */
function sslp_template_include( $template ) {
	return SimpleStaffList\Templates::template_include( $template );
}
add_filter( 'template_include', 'sslp_template_include' );
