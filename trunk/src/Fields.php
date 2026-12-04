<?php
/**
 * The staff member fields.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * One definition per staff member field (the `_staff_member_*` post meta).
 *
 * Saving, the Staff Member Info meta box, the list-table columns, the CSV export and the
 * shortcode's tag values all read their fields from here, so a field is described once.
 *
 * Not a public API: the shape of the definitions may change in 3.x. Use the documented
 * hooks to add fields.
 *
 * @internal
 *
 * @since      3.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Fields {

	/**
	 * The shortcode's unformatted tags.
	 *
	 * The values passed to `sslp_replace_single_values_filter` are in this order, and callbacks
	 * read them by index, so it never changes. New tags go at the end.
	 *
	 * @since 3.0
	 */
	const SINGLE_TAGS = array(
		'[staff-name]',
		'[staff-name-slug]',
		'[staff-photo-url]',
		'[staff-position]',
		'[staff-email]',
		'[staff-phone]',
		'[staff-bio]',
		'[staff-facebook]',
		'[staff-twitter]',
	);

	/**
	 * The shortcode's formatted tags, in the order of the values passed to
	 * `sslp_replace_formatted_values_filter`. Like SINGLE_TAGS, it never changes.
	 *
	 * @since 3.0
	 */
	const FORMATTED_TAGS = array(
		'[staff-name-formatted]',
		'[staff-position-formatted]',
		'[staff-photo]',
		'[staff-email-link]',
		'[staff-bio-formatted]',
	);

	/**
	 * The order fields are saved in, which is also the export's column order.
	 *
	 * 2.x saved the bio first, so that's the order the meta was stored in and the order
	 * exports have always listed it.
	 *
	 * @since 3.0
	 */
	const SAVE_ORDER = array(
		'_staff_member_bio',
		'_staff_member_title',
		'_staff_member_email',
		'_staff_member_phone',
		'_staff_member_fb',
		'_staff_member_tw',
	);

	/**
	 * Every field, keyed by meta key, in display order.
	 *
	 * Each field has:
	 *
	 * - `label`: its label in the Staff Member Info meta box, or null if it isn't there
	 *   (the bio has its own meta box).
	 * - `placeholder`: the input's placeholder, or null.
	 * - `input`: the meta box input, or null. `type` is the input type, or a callback that
	 *   gets the saved value and returns one. `inputmode` is optional. `value` is a callback
	 *   that gets the saved value and returns it escaped for the value attribute.
	 * - `column`: its list-table column, or null. `label` is the heading; `display` is how
	 *   the value is shown: `text`, `email` (a mailto link) or `excerpt` (the bio's first words).
	 * - `sanitize`: a callback that gets the posted value and returns the value to save.
	 * - `tag` / `tag_value`: its unformatted shortcode tag, and a callback that gets the saved
	 *   value and returns the escaped replacement.
	 * - `formatted_tag` / `formatted_value`: its formatted shortcode tag, and a callback that
	 *   gets the saved value and the staff member's name and returns the markup. Null if none.
	 * - `export_header`: its CSV export column heading.
	 *
	 * @since 3.0
	 *
	 * @return array[]
	 */
	public static function all() {

		$escape_attribute = 'esc_attr';

		return array(
			'_staff_member_title' => array(
				'label'           => __( 'Position:', 'simple-staff-list' ),
				'placeholder'     => __( 'Staff Member\'s Position', 'simple-staff-list' ),
				'input'           => array(
					'type'  => 'text',
					'value' => $escape_attribute,
				),
				'column'          => array(
					'label'   => __( 'Position', 'simple-staff-list' ),
					'display' => 'text',
				),
				'sanitize'        => 'sanitize_text_field',
				'tag'             => '[staff-position]',
				'tag_value'       => 'esc_html',
				'formatted_tag'   => '[staff-position-formatted]',
				'formatted_value' => function ( $value ) {
					return '' !== $value ? '<h4 class="staff-member-position">' . esc_html( $value ) . '</h4>' : '';
				},
				'export_header'   => 'Staff Member Title',
			),
			'_staff_member_email' => array(
				'label'           => __( 'Email:', 'simple-staff-list' ),
				'placeholder'     => __( 'Staff Member\'s Email', 'simple-staff-list' ),
				'input'           => array(
					// An older saved value that isn't a valid email would fail the email field's validation and block saving, so keep a text field for it.
					'type'  => function ( $value ) {
						return ( '' === $value || is_email( $value ) ) ? 'email' : 'text';
					},
					'value' => $escape_attribute,
				),
				'column'          => array(
					'label'   => __( 'Email', 'simple-staff-list' ),
					'display' => 'email',
				),
				'sanitize'        => 'sanitize_email',
				'tag'             => '[staff-email]',
				'tag_value'       => function ( $value ) {
					return esc_html( '' !== $value ? antispambot( $value ) : '' );
				},
				'formatted_tag'   => '[staff-email-link]',
				'formatted_value' => function ( $value, $name ) {
					return '' !== $value ? '<a class="staff-member-email" href="mailto:' . esc_attr( antispambot( $value ) ) . '" title="Email ' . esc_attr( $name ) . '">' . esc_html( antispambot( $value ) ) . '</a>' : '';
				},
				'export_header'   => 'Staff Member Email',
			),
			'_staff_member_phone' => array(
				'label'           => __( 'Phone:', 'simple-staff-list' ),
				'placeholder'     => __( 'Staff Member\'s Phone', 'simple-staff-list' ),
				'input'           => array(
					'type'  => 'tel',
					'value' => $escape_attribute,
				),
				'column'          => array(
					'label'   => __( 'Phone', 'simple-staff-list' ),
					'display' => 'text',
				),
				'sanitize'        => 'sanitize_text_field',
				'tag'             => '[staff-phone]',
				'tag_value'       => 'esc_html',
				'formatted_tag'   => null,
				'formatted_value' => null,
				'export_header'   => 'Staff Member Phone',
			),
			'_staff_member_bio'   => array(
				'label'           => null,
				'placeholder'     => null,
				'input'           => null,
				'column'          => array(
					'label'   => __( 'Bio', 'simple-staff-list' ),
					'display' => 'excerpt',
				),
				'sanitize'        => function ( $value ) {
					return wp_kses( $value, apply_filters( 'sslp_staff_member_bio_kses_allowed_html', 'post' ) );
				},
				'tag'             => '[staff-bio]',
				'tag_value'       => function ( $value ) {
					return wp_kses( $value, apply_filters( 'sslp_staff_member_bio_kses_allowed_html', 'post' ) );
				},
				'formatted_tag'   => '[staff-bio-formatted]',
				'formatted_value' => function ( $value ) {
					return '' !== $value ? '<div class="staff-member-bio">' . wp_kses( wpautop( $value ), apply_filters( 'sslp_staff_member_bio_kses_allowed_html', 'post' ) ) . '</div>' : '';
				},
				'export_header'   => 'Staff Member Bio',
			),
			'_staff_member_fb'    => array(
				'label'           => __( 'Facebook URL:', 'simple-staff-list' ),
				'placeholder'     => __( 'Staff Member\'s Facebook URL', 'simple-staff-list' ),
				'input'           => array(
					// A text field with the URL keyboard, not type="url": "facebook.com/name" is accepted and saved with https:// added.
					'type'      => 'text',
					'inputmode' => 'url',
					'value'     => function ( $value ) {
						return esc_url( sslp_add_url_scheme( $value ) );
					},
				),
				'column'          => null,
				'sanitize'        => function ( $value ) {
					return esc_url_raw( sslp_add_url_scheme( $value ) );
				},
				'tag'             => '[staff-facebook]',
				'tag_value'       => function ( $value ) {
					return esc_url( sslp_add_url_scheme( $value ) );
				},
				'formatted_tag'   => null,
				'formatted_value' => null,
				'export_header'   => 'Staff Member Fb',
			),
			'_staff_member_tw'    => array(
				'label'           => __( 'Twitter Username:', 'simple-staff-list' ),
				'placeholder'     => __( 'Staff Member\'s Twitter Name', 'simple-staff-list' ),
				'input'           => array(
					'type'  => 'text',
					'value' => $escape_attribute,
				),
				'column'          => null,
				'sanitize'        => 'sanitize_text_field',
				'tag'             => '[staff-twitter]',
				'tag_value'       => function ( $value ) {
					return esc_url( '' !== $value ? 'https://twitter.com/' . $value : '' );
				},
				'formatted_tag'   => null,
				'formatted_value' => null,
				'export_header'   => 'Staff Member Tw',
			),
		);

	}

	/**
	 * The fields in the order they're saved and exported.
	 *
	 * @since 3.0
	 *
	 * @return array[] Fields keyed by meta key.
	 */
	public static function in_save_order() {

		$fields  = self::all();
		$ordered = array();

		foreach ( self::SAVE_ORDER as $key ) {
			$ordered[ $key ] = $fields[ $key ];
		}

		return $ordered;

	}

	/**
	 * Get a staff member's saved field values.
	 *
	 * @since 3.0
	 *
	 * @param array $custom The staff member's meta, from get_post_custom().
	 *
	 * @return string[] Values keyed by meta key; '' for a field that isn't saved.
	 */
	public static function values( $custom ) {

		$values = array();

		foreach ( array_keys( self::all() ) as $key ) {
			$values[ $key ] = isset( $custom[ $key ][0] ) ? $custom[ $key ][0] : '';
		}

		return $values;

	}
}
