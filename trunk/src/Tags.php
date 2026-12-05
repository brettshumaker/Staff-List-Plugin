<?php
/**
 * The staff list template tags.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * One definition per `[staff_loop]` template tag: where its value comes from and how it's
 * escaped for output.
 *
 * The built-in name and photo tags are defined here; every field's tags come from the field
 * registry (Fields). The shortcode still replaces the tags listed in the stored
 * `_staff_listing_default_tags` options, by position, as 2.x did.
 *
 * Not a public API: the shape of the definitions may change in 3.x.
 *
 * @internal
 *
 * @since      3.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Tags {

	/**
	 * Every tag, keyed by the tag as it's written in templates.
	 *
	 * The order is the order the values are worked out in: the name and photo tags, then each
	 * field's formatted tag and its single tag, in field order. For the field tags that's the
	 * order 2.x used, which matters because escaping them has side effects: the bio's kses
	 * filter runs, and antispambot() draws random numbers.
	 *
	 * Each tag has:
	 *
	 * - `type`: `single` (a plain value) or `formatted` (markup).
	 * - `value`: a callback that gets the staff member (see Shortcode::staff_member()) and
	 *   returns the tag's raw, unescaped value.
	 * - `render`: a callback that gets that raw value and the staff member and returns the
	 *   escaped replacement for the tag.
	 *
	 * @since 3.0
	 *
	 * @return array[]
	 */
	public static function all() {

		$tags = array(
			'[staff-name]'           => array(
				'type'   => 'single',
				'value'  => self::member_value( 'name' ),
				'render' => function ( $value ) {
					return esc_html( $value );
				},
			),
			'[staff-name-slug]'      => array(
				'type'   => 'single',
				'value'  => self::member_value( 'name_slug' ),
				'render' => function ( $value ) {
					return esc_attr( $value );
				},
			),
			'[staff-photo-url]'      => array(
				'type'   => 'single',
				'value'  => self::member_value( 'photo_url' ),
				'render' => function ( $value ) {
					return esc_url( $value );
				},
			),
			'[staff-name-formatted]' => array(
				'type'   => 'formatted',
				'value'  => self::member_value( 'name' ),
				'render' => function ( $value ) {
					return '<h3 class="staff-member-name">' . esc_html( $value ) . '</h3>';
				},
			),
			'[staff-photo]'          => array(
				'type'   => 'formatted',
				'value'  => self::member_value( 'photo_url' ),
				'render' => function ( $value, $member ) {
					// No URL means no img element. 2.x printed one with an empty src whenever there
					// was a featured image, even one whose file is missing, so that stays. (If the
					// image's URL itself is '', a filter returning '' can't be told apart from no
					// change, so that img stays too.)
					if ( '' === $value && ( ! $member['has_photo'] || '' !== $member['photo_url'] ) ) {
						return '';
					}
					return '<img class="staff-member-photo" src="' . esc_url( $value ) . '" alt = "' . esc_attr( $member['name'] ) . '">';
				},
			),
		);

		foreach ( Fields::all() as $key => $field ) {
			$value = function ( $member ) use ( $key ) {
				return isset( $member['custom'][ $key ][0] ) ? $member['custom'][ $key ][0] : '';
			};

			if ( null !== $field['formatted_tag'] ) {
				$tags[ $field['formatted_tag'] ] = array(
					'type'   => 'formatted',
					'value'  => $value,
					'render' => function ( $value, $member ) use ( $field ) {
						return call_user_func( $field['formatted_value'], $value, $member['name'] );
					},
				);
			}
			if ( null !== $field['tag'] ) {
				$tags[ $field['tag'] ] = array(
					'type'   => 'single',
					'value'  => $value,
					'render' => function ( $value ) use ( $field ) {
						return call_user_func( $field['tag_value'], $value );
					},
				);
			}
		}

		return $tags;

	}

	/**
	 * A `value` callback that reads one of the staff member's values.
	 *
	 * @since 3.0
	 *
	 * @param string $name Key in the staff member array.
	 *
	 * @return \Closure
	 */
	private static function member_value( $name ) {
		return function ( $member ) use ( $name ) {
			return $member[ $name ];
		};
	}
}
