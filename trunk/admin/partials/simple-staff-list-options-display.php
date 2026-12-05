<?php
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       http://www.brettshumaker.com
 * @since      1.17
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/admin/partials
 */

// Get existing options.
$default_slug          = get_option( '_staff_listing_default_slug' );
$default_name_singular = get_option( '_staff_listing_default_name_singular' );
$default_name_plural   = get_option( '_staff_listing_default_name_plural' );

// Check Nonce and then update options.
if ( ! empty( $_POST ) && check_admin_referer( 'staff-member-options', 'staff-list-options' ) ) {
	// sanitize_text_field() strips tags but keeps case, so saving an unchanged slug keeps the
	// same URL. wp_unique_term_slug() was being passed a string where it expects a term
	// object, which raises warnings on PHP 8; it returned the slug unchanged.
	// The values are unslashed here, once; Settings::save() stores them in both formats.
	// 2.x sanitized the slashed value instead. Both read back the same, but for a rare input
	// (a lone "<" plus a quote, which esc_html() encodes) the old option's bytes can differ.
	SimpleStaffList\Settings::save( 'slug', isset( $_POST['staff-listing-slug'] ) ? sanitize_text_field( wp_unslash( $_POST['staff-listing-slug'] ) ) : '' );
	SimpleStaffList\Settings::save( 'name_singular', isset( $_POST['staff-listing-name-singular'] ) ? sanitize_text_field( wp_unslash( $_POST['staff-listing-name-singular'] ) ) : '' );
	SimpleStaffList\Settings::save( 'name_plural', isset( $_POST['staff-listing-name-plural'] ) ? sanitize_text_field( wp_unslash( $_POST['staff-listing-name-plural'] ) ) : '' );

	// Only 'classic' or 'updated' is saved. A form without the field (or with any other
	// value) keeps the current output.
	if ( isset( $_POST['staff-listing-output'] ) && is_string( $_POST['staff-listing-output'] ) ) {
		SimpleStaffList\Settings::set_output( wp_unslash( $_POST['staff-listing-output'] ) );
	}

	$custom_slug          = SimpleStaffList\Settings::get( 'slug' );
	$custom_name_singular = SimpleStaffList\Settings::get( 'name_singular' );
	$custom_name_plural   = SimpleStaffList\Settings::get( 'name_plural' );

	// We've updated the options, send off an AJAX request to flush the rewrite rules.
	// TODO# Should move these options to use the Settings API instead of our own custom thing - or maybe just make it all AJAX - no need for a page refresh.
	?>
	<script type="text/javascript">
	jQuery(document).ready(function($) {
		var data = {
			'action': 'sslp_flush_rewrite_rules',
			'security': '<?php echo esc_attr( wp_create_nonce( 'sslp_flush_rewrite_rules' ) ); ?>'
		}

		$.post( "<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>", data, function(response){});
	});
	</script>
<?php

} else {
	$custom_slug          = SimpleStaffList\Settings::get( 'slug' );
	$custom_name_singular = SimpleStaffList\Settings::get( 'name_singular' );
	$custom_name_plural   = SimpleStaffList\Settings::get( 'name_plural' );
}

// The output switch. The checkbox works without JavaScript; the toggle script shows WordPress's
// toggle control in its place. The hidden field sends 'classic' when the box is unchecked.
$output_is_updated = SimpleStaffList\Settings::OUTPUT_UPDATED === SimpleStaffList\Settings::output();
$show_output_panel = ! $output_is_updated && ! $this->output_panel_is_hidden( get_current_user_id() );

$output_field  = '<fieldset id="staff-listing-field-output" class="sslp-fieldset sslp-output-field">';
$output_field .= '<legend class="sslp-field-label">' . esc_html__( 'Staff list design', 'simple-staff-list' ) . '</legend>';
$output_field .= '<input type="hidden" name="staff-listing-output" value="' . esc_attr( SimpleStaffList\Settings::OUTPUT_CLASSIC ) . '">';
$output_field .= '<label for="staff-listing-output"><input type="checkbox" name="staff-listing-output" id="staff-listing-output" value="' . esc_attr( SimpleStaffList\Settings::OUTPUT_UPDATED ) . '" aria-describedby="staff-listing-output-help"' . checked( $output_is_updated, true, false ) . '> ' . esc_html__( 'Use the updated design', 'simple-staff-list' ) . '</label>';
$output_field .= '<p class="description" id="staff-listing-output-help">' . esc_html__( 'When this is off, your staff list keeps the classic look it has always had. Click "Save ALL Changes" to apply. You can switch back at any time.', 'simple-staff-list' ) . '</p>';
$output_field .= '</fieldset>';

$output      = '<div class="wrap sslp-options">';
	$output .= '<div id="icon-edit" class="icon32 icon32-posts-staff-member"><br></div>';
	$output .= '<h2>' . __( 'Simple Staff List', 'simple-staff-list' ) . '</h2>';
	$output .= '<h2>' . __( 'Options', 'simple-staff-list' ) . '</h2>';

	$output         .= '<div class="sslp-content sslp-column">';
		$output     .= '<form method="post" action="">';

		if ( $show_output_panel ) {
			$hide_url = wp_nonce_url( add_query_arg( 'sslp-hide-output-panel', '1', admin_url( 'edit.php?post_type=staff-member&page=staff-member-options' ) ), 'sslp-hide-output-panel' );

			$output .= '<section class="sslp-output-panel" aria-labelledby="sslp-output-panel-title">';
			$output .= '<h3 id="sslp-output-panel-title">' . esc_html__( 'Try the updated design', 'simple-staff-list' ) . '</h3>';
			$output .= '<p>' . esc_html__( 'Your staff list uses the classic design from earlier versions of Simple Staff List. The updated design is more modern.', 'simple-staff-list' ) . '</p>';
			$output .= $output_field;
			$output .= '<p class="sslp-output-panel-hide"><a href="' . esc_url( $hide_url ) . '">' . esc_html__( 'Hide this message', 'simple-staff-list' ) . '</a></p>';
			$output .= '</section>';
		}
			$output .= '<fieldset id="staff-listing-field-slug" class="sslp-fieldset">';
			$output .= '<legend class="sslp-field-label">' . __( 'Staff Members URL Slug', 'simple-staff-list' ) . '</legend>';
			$output .= '<input type="text" name="staff-listing-slug" value="' . esc_attr( $custom_slug ) . '"></fieldset>';
			$output .= '<p>' . __( 'The slug used for building the staff members URL. The current URL is: ', 'simple-staff-list' );
			// The staff archive is under the site's home URL, at the slug the post type is
			// registered with (see Frontend::archive_slug()): the saved slug, passed through
			// esc_html(), or the default, or a working one if the saved slug's URLs can't work.
			// (This used to pass the slug through esc_url(), which added a scheme:
			// http://example.com/http://staff-members/.) A slug with a quote or an ampersand has
			// an entity such as &quot; in its URL, so escape it fully to show that as it is.
			$output .= _wp_specialchars( home_url( '/' . trim( SimpleStaffList\Frontend::archive_slug(), '/' ) . '/' ), ENT_QUOTES, false, true );
			$output .= '</p>';
			$output .= '<fieldset id="staff-listing-field-name-plural" class="sslp-fieldset">';
			$output .= '<legend class="sslp-field-label">' . __( 'Staff Member title', 'simple-staff-list' ) . '</legend>';
			$output .= '<input type="text" name="staff-listing-name-plural" value="' . esc_attr( $custom_name_plural ) . '"></fieldset>';
			$output .= '<p>' . __( 'The title that displays on the Staff Member archive page. Default is "Staff Members"', 'simple-staff-list' ) . '</p>';
			$output .= '<fieldset id="staff-listing-field-name-singular" class="sslp-fieldset">';
			$output .= '<legend class="sslp-field-label">' . __( 'Staff Member singular title', 'simple-staff-list' ) . '</legend>';
			$output .= '<input type="text" name="staff-listing-name-singular" value="' . esc_attr( $custom_name_singular ) . '"></fieldset>';
			$output .= '<p>' . __( 'The Staff Member taxonomy singular name. No need to change this unless you need to use the singular_name field in your theme. Default is "Staff Member"', 'simple-staff-list' ) . '</p>';

			// While the panel shows, the switch is in the panel; otherwise it's here.
			if ( ! $show_output_panel ) {
				$output .= $output_field;
			}

			$output .= '<p><input type="submit" value="' . __( 'Save ALL Changes', 'simple-staff-list' ) . '" class="button button-primary button-large"></p><br /><br />';

			$output .= wp_nonce_field( 'staff-member-options', 'staff-list-options' );
		$output     .= '</form>';
	$output         .= '</div>';
	$output         .= '<div class="sslp-sidebar sslp-column last">';
		// Get the sidebar.
		ob_start();
		require_once 'simple-staff-list-admin-sidebar.php';
		$output .= ob_get_clean();
	$output     .= '</div>';
$output         .= '</div>';

// @codingStandardsIgnoreLine
echo $output;
