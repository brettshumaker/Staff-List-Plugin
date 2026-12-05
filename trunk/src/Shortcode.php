<?php
/**
 * The [simple-staff-list] shortcode output.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * Builds the staff list for [simple-staff-list] and returns it as a string.
 *
 * The output is the same as 2.x's: the saved template's `[staff_loop]` part is repeated for
 * each staff member, with the tags in the stored `_staff_listing_default_tags` and
 * `_staff_listing_default_formatted_tags` options replaced by position. Each tag's value comes
 * from the tag registry (Tags) and is escaped when it's rendered.
 *
 * @internal
 *
 * @since      3.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Shortcode {

	/**
	 * Build the staff list.
	 *
	 * @since 3.0
	 *
	 * @param array $atts The shortcode attributes, after shortcode_atts().
	 *
	 * @return string The output, with shortcodes in it already run.
	 */
	public function render( $atts ) {

		$staff_id   = $atts['id'];
		$group      = $atts['group'];
		$wrap_class = $atts['wrap_class'];
		$order      = $atts['order'];

		// Get Template and CSS.
		$custom_html            = stripslashes_deep( Settings::legacy_value( 'template' ) );
		$custom_css             = stripslashes_deep( Settings::legacy_value( 'css' ) );
		$default_tags           = get_option( '_staff_listing_default_tags' );
		$default_formatted_tags = get_option( '_staff_listing_default_formatted_tags' );
		$output                 = '';
		$group                  = strtolower( $group );
		$order                  = strtoupper( $order );

		$use_external_css = Settings::legacy_value( 'css_output' );

		$tags = Tags::all();

		$staff = new \WP_Query( $this->query_args( $atts, $staff_id, $group, $order ) );

		$loop_markup_reset = str_replace( '[staff_loop]', '', substr( $custom_html, strpos( $custom_html, '[staff_loop]' ), strpos( $custom_html, '[/staff_loop]' ) - strpos( $custom_html, '[staff_loop]' ) ) );

		// Doing this so I can concatenate class names for current and possibly future use.
		$staff_member_classes = $wrap_class;

		// Prepare to output styles if not using external style sheet.
		if ( 'no' === $use_external_css ) {
			// CSS isn't HTML, so esc_html() broke quotes and child selectors (e.g. content: ""; and >).
			// Inside <style> the only thing that can end the element is "</style", so escape just that.
			// Stripping tags would also eat CSS such as the default CSS's "/* Clearfix for <= IE7 */" comment.
			$style_output = '<style>' . preg_replace( '#</(style)#i', '<\\/$1', $custom_css ) . '</style>';
		} else {
			$style_output = '';
		}

		$i = 0;

		if ( $staff->have_posts() ) {

			$output .= '<div class="staff-member-listing ' . esc_attr( $group ) . '">';

			while ( $staff->have_posts() ) {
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

				$values = $this->tag_values( $tags, $this->staff_member( $post, $atts['image_size'] ) );

				$output .= $this->loop_markup( $loop_markup_reset, $values, $default_tags, $default_formatted_tags, $post->ID );

				$output .= '</div> <!-- Close staff-member -->';
				$i++;
			}

			$output .= '</div> <!-- Close staff-member-listing -->';

			wp_reset_postdata();

		}

		$output = $style_output . $output;

		return do_shortcode( $output );

	}

	/**
	 * The staff query's arguments, after the `sslp_query_args` filter.
	 *
	 * @since 3.0
	 *
	 * @param array  $atts     The shortcode attributes.
	 * @param mixed  $staff_id The `id` attribute.
	 * @param string $group    The `group` attribute, lowercased.
	 * @param string $order    The `order` attribute, uppercased.
	 *
	 * @return array
	 */
	private function query_args( $atts, $staff_id, $group, $order ) {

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
		$args['order'] = $order;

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
		 * Filters the args used to query the staff members.
		 *
		 * @since 2.2.0
		 *
		 * @param array  $args    The existing args to be used.
		 * @param string $context The context in which this filter is being run.
		 */
		$filtered_args = apply_filters( 'sslp_query_args', $args, 'shortcode' );

		// If we don't get an array back, reset $args back to the default.
		$args = is_array( $filtered_args ) ? $filtered_args : $args;

		// Make sure this gets set back to staff-member - no reason to be querying anything else here.
		$args['post_type'] = 'staff-member';

		return $args;

	}

	/**
	 * The current staff member's raw values, unescaped. The tags' `value` callbacks read these.
	 *
	 * @since 3.0
	 *
	 * @param \WP_Post $post       The staff member (the current post in the loop).
	 * @param string   $image_size The `image_size` attribute.
	 *
	 * @return array {
	 *     @type \WP_Post    $post      The staff member.
	 *     @type string      $name      The post title, as get_the_title() returns it.
	 *     @type string      $name_slug The last part of the permalink.
	 *     @type bool        $has_photo Whether there's a featured image.
	 *     @type string|null $photo_url The featured image URL at the image size; '' without one.
	 *     @type array       $custom    The post meta, from get_post_custom().
	 * }
	 */
	private function staff_member( $post, $image_size ) {

		$custom    = get_post_custom();
		$name      = get_the_title();
		$name_slug = basename( get_permalink() );
		$has_photo = has_post_thumbnail();
		$photo_url = '';

		if ( $has_photo ) {

			$image_size = apply_filters( 'sslp_set_staff_image_size', $image_size, $post->ID );

			$image_obj = wp_get_attachment_image_src( get_post_thumbnail_id(), $image_size, false );
			$photo_url = $image_obj[0];

		}

		return array(
			'post'      => $post,
			'name'      => $name,
			'name_slug' => $name_slug,
			'has_photo' => $has_photo,
			'photo_url' => $photo_url,
			'custom'    => $custom,
		);

	}

	/**
	 * Every tag's escaped replacement for a staff member, keyed by tag.
	 *
	 * @since 3.0
	 *
	 * @param array[] $tags   The tags, from Tags::all().
	 * @param array   $member The staff member, from staff_member().
	 *
	 * @return string[]
	 */
	private function tag_values( $tags, $member ) {

		$values = array();

		foreach ( $tags as $tag => $definition ) {
			$value = call_user_func( $definition['value'], $member );

			/**
			 * Filters a staff list tag's raw value for one staff member, before it's escaped.
			 *
			 * Runs once for each tag for each staff member. Return the value unescaped: the
			 * plugin escapes and formats it afterwards, as it does the saved value (for
			 * example, `staff-position-formatted` wraps it in an h4, and the bio tags run it
			 * through the bio's allowed HTML).
			 *
			 * The value is what the tag's output is built from: the post title as
			 * get_the_title() returns it for the name tags, the last part of the permalink for
			 * `staff-name-slug`, the featured image URL for `staff-photo-url` and `staff-photo`
			 * ('' without a photo), and the saved field for the others ('' if it's empty).
			 * Return '' for no value; null, false and other non-scalar values count as ''.
			 *
			 * A plain tag and its formatted tag are filtered separately, so to change both,
			 * handle both names. Changing one tag doesn't change the others: the name in
			 * `staff-photo`'s alt text and `staff-email-link`'s title is the post title.
			 *
			 * The index-based `sslp_replace_single_values_filter` and
			 * `sslp_replace_formatted_values_filter` run afterwards, with the escaped results.
			 *
			 * @since 3.0
			 *
			 * @param string|null $value   The raw value.
			 * @param string      $tag     The tag name, without brackets, e.g. 'staff-position'.
			 * @param int         $post_id The staff member's post ID.
			 */
			$filtered = apply_filters( 'sslp_staff_loop_tag_value', $value, trim( $tag, '[]' ), $member['post']->ID );

			// Only a value a callback changed is normalized, so unfiltered values render as in 2.x.
			if ( $filtered !== $value ) {
				$filtered = is_scalar( $filtered ) ? (string) $filtered : '';
			}

			$values[ $tag ] = call_user_func( $definition['render'], $filtered, $member );
		}

		return $values;

	}

	/**
	 * One staff member's markup: the loop template with its tags replaced.
	 *
	 * @since 3.0
	 *
	 * @param string   $loop_markup            The template between [staff_loop] and [/staff_loop].
	 * @param string[] $values                 Escaped replacements, keyed by tag.
	 * @param mixed    $default_tags           The stored single tags (_staff_listing_default_tags).
	 * @param mixed    $default_formatted_tags The stored formatted tags.
	 * @param int      $post_id                The staff member's post ID.
	 *
	 * @return string
	 */
	private function loop_markup( $loop_markup, $values, $default_tags, $default_formatted_tags, $post_id ) {

		// The filters get the values as a list, in the fixed tag order (callbacks read them by index).
		$replace_single_values = array();
		foreach ( Fields::SINGLE_TAGS as $tag ) {
			$replace_single_values[] = $values[ $tag ];
		}
		$replace_formatted_values = array();
		foreach ( Fields::FORMATTED_TAGS as $tag ) {
			$replace_formatted_values[] = $values[ $tag ];
		}

		$replace_single_values    = apply_filters( 'sslp_replace_single_values_filter', $replace_single_values, $post_id );
		$replace_formatted_values = apply_filters( 'sslp_replace_formatted_values_filter', $replace_formatted_values, $post_id );

		// The stored tag lists are replaced, by position, as in 2.x.
		$loop_markup = str_replace( $default_tags, $replace_single_values, $loop_markup );
		$loop_markup = str_replace( $default_formatted_tags, $replace_formatted_values, $loop_markup );

		return apply_filters( 'sslp_single_loop_markup_filter', $loop_markup, $post_id );

	}
}
