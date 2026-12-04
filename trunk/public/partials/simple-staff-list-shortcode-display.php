<?php
/**
 * Provide a public-facing view for the plugin
 *
 * This file is used to markup the public-facing aspects of the plugin.
 *
 * @link       http://www.brettshumaker.com
 * @since      1.17
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/public/partials
 */

	global $sslp_sc_output;

	$atts       = $this->simple_staff_list_shortcode_atts;
	$staff_id   = $atts['id'];
	$group      = $atts['group'];
	$wrap_class = $atts['wrap_class'];
	$order      = $atts['order'];

	// Get Template and CSS.
	$custom_html            = stripslashes_deep( SimpleStaffList\Settings::legacy_value( 'template' ) );
	$custom_css             = stripslashes_deep( SimpleStaffList\Settings::legacy_value( 'css' ) );
	$default_tags           = get_option( '_staff_listing_default_tags' );
	$default_formatted_tags = get_option( '_staff_listing_default_formatted_tags' );
	$output                 = '';
	$group                  = strtolower( $group );
	$order                  = strtoupper( $order );
	$staff                  = '';

	$use_external_css = SimpleStaffList\Settings::legacy_value( 'css_output' );

	$fields = SimpleStaffList\Fields::all();

	/**
	 * Set up our WP_Query
	 */

	$args = array(
		'posts_per_page' => 100,
		'orderby'        => 'menu_order',
		'post_status'    => 'publish',
	);

	// Check user's 'order' value.
	if ( 'ASC' !== $order && 'DESC' !== $order ) {
		$order = 'ASC';
	}

	// Set 'order' in our query args.
	$args['order']              = $order;

	if ( '' !== $atts['group'] ) {
		$args['staff-member-group'] = $group;
	}

	// With an id, list only that staff member. An id that isn't a published staff member lists
	// nobody; it used to be ignored, which listed everyone. The query is limited to the
	// staff-member post type and published posts, so 'p' alone covers other post types and drafts.
	// WP_Query ignores 'p' => 0, so a non-numeric id needs an ID list that matches nothing.
	if ( '' !== $staff_id ) {
		if ( intval( $staff_id ) > 0 ) {
			$args['p'] = intval( $staff_id );
		} else {
			$args['post__in'] = array( 0 );
		}
	}

	/**
	 * sslp_query_args filter.
	 * 
	 * Filters the args used to query the staff members.
	 * 
	 * @since 2.2.0
	 * 
	 * @param $args array The existing args to be used.
	 * @param $context string The context in which this filter is being run.
	 */
	$filtered_args = apply_filters( 'sslp_query_args', $args, 'shortcode' );

	// If we don't get an array back, reset $args back to the default.
	$args = is_array( $filtered_args ) ? $filtered_args : $args;

	// Make sure this gets set back to staff-member - no reason to be querying anything else here.
	$args['post_type'] = 'staff-member';

	// Query the staff members.
	$staff = new WP_Query( $args );

	/**
	 * Set up our loop_markup
	 */

	$loop_markup_reset = str_replace( '[staff_loop]', '', substr( $custom_html, strpos( $custom_html, '[staff_loop]' ), strpos( $custom_html, '[/staff_loop]' ) - strpos( $custom_html, '[staff_loop]' ) ) );
	$loop_markup       = $loop_markup_reset;


	// Doing this so I can concatenate class names for current and possibly future use.
	$staff_member_classes = $wrap_class;

	// Prepare to output styles if not using external style sheet.
	if ( 'no' === $use_external_css ) {
		// CSS isn't HTML, so esc_html() broke quotes and child selectors (e.g. content: ""; and >).
		// Inside <style> the only thing that can end the element is "</style", so escape just that.
		// Stripping tags would also eat CSS such as the default CSS's "/* Clearfix for <= IE7 */" comment.
		$style_output = '<style>' . preg_replace( '#</(style)#i', '<\\/$1', $custom_css ) . '</style>';
	} else {
		$style_output = ''; }

	$i = 0;

	if ( $staff->have_posts() ) :

		$output .= '<div class="staff-member-listing ' . esc_attr( $group ) . '">';

		while ( $staff->have_posts() ) :
			$staff->the_post();

			global $post;

			// post_count is the number shown here; found_posts counts every match, even past the 100 limit.
			if ( $staff->post_count - 1 === $i ) {
				$staff_member_classes .= ' last';
			}

			if ( $i % 2 ) {
				$output .= '<div class="staff-member odd ' . esc_attr( $staff_member_classes ) . '">';
			} else {
				$output .= '<div class="staff-member even ' . esc_attr( $staff_member_classes ) . '">';
			}

			global $post;

			$custom          = get_post_custom();
			$name            = get_the_title();
			$name_formatted  = '<h3 class="staff-member-name">' . esc_html( $name ) . '</h3>';
			$name_slug       = basename( get_permalink() );
			if ( has_post_thumbnail() ) {

				$image_size = apply_filters( 'sslp_set_staff_image_size', $atts['image_size'], $post->ID );

				$image_obj = wp_get_attachment_image_src( get_post_thumbnail_id(), $image_size, false );
				$src       = $image_obj[0];

				$photo_url = $src;
				$photo     = '<img class="staff-member-photo" src="' . esc_url( $photo_url ) . '" alt = "' . esc_attr( $name ) . '">';

			} else {

				$photo_url = '';
				$photo     = '';

			}

			// Each tag's value, by tag. The built-in name and photo tags first, then each field's.
			$single_values    = array(
				'[staff-name]'      => esc_html( $name ),
				'[staff-name-slug]' => esc_attr( $name_slug ),
				'[staff-photo-url]' => esc_url( $photo_url ),
			);
			$formatted_values = array(
				'[staff-name-formatted]' => $name_formatted,
				'[staff-photo]'          => $photo,
			);

			foreach ( $fields as $key => $field ) {
				$value = isset( $custom[ $key ][0] ) ? $custom[ $key ][0] : '';

				if ( null !== $field['formatted_tag'] ) {
					$formatted_values[ $field['formatted_tag'] ] = call_user_func( $field['formatted_value'], $value, $name );
				}
				if ( null !== $field['tag'] ) {
					$single_values[ $field['tag'] ] = call_user_func( $field['tag_value'], $value );
				}
			}

			// The filters get the values as a list, in the fixed tag order (callbacks read them by index).
			$replace_single_values = array();
			foreach ( SimpleStaffList\Fields::SINGLE_TAGS as $tag ) {
				$replace_single_values[] = $single_values[ $tag ];
			}
			$replace_formatted_values = array();
			foreach ( SimpleStaffList\Fields::FORMATTED_TAGS as $tag ) {
				$replace_formatted_values[] = $formatted_values[ $tag ];
			}

			$accepted_single_tags  = $default_tags;
			$replace_single_values = apply_filters( 'sslp_replace_single_values_filter', $replace_single_values, $post->ID );

			$accepted_formatted_tags  = $default_formatted_tags;
			$replace_formatted_values = apply_filters( 'sslp_replace_formatted_values_filter', $replace_formatted_values, $post->ID );

			$loop_markup = str_replace( $accepted_single_tags, $replace_single_values, $loop_markup );
			$loop_markup = str_replace( $accepted_formatted_tags, $replace_formatted_values, $loop_markup );

			$output .= apply_filters( 'sslp_single_loop_markup_filter', $loop_markup, $post->ID );

			$loop_markup = $loop_markup_reset;



			$output .= '</div> <!-- Close staff-member -->';
			$i++;


		endwhile;

		$output .= '</div> <!-- Close staff-member-listing -->';

		wp_reset_postdata();

	endif;

	$output = $style_output . $output;

	$sslp_sc_output = do_shortcode( $output );
