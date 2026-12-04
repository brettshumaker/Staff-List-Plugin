<?php
/**
 * The plugin's settings, stored in the sslp_settings option.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * The plugin's settings, stored in the sslp_settings option.
 *
 * Before 3.0 each setting had its own `_staff_listing_*` option. Through 3.x those options stay
 * where they are, and they win:
 *
 * - Reads use the old option when it exists, so the plugin gives the same results whether or
 *   not the 3.0 upgrade has run. sslp_settings is only read when the old option is missing.
 * - Every change to an old option while this plugin is loaded, by this plugin or anything else,
 *   is copied into sslp_settings: added, updated or deleted (the mirror_*() methods).
 * - A site rolled back to 2.2.x can change the old options while this code isn't loaded. Those
 *   changes are copied into sslp_settings on the next admin page load (sync_legacy_options()).
 *   An old option that went missing while this code wasn't loaded is the one case where
 *   sslp_settings is read.
 *
 * The old options are never deleted, so a rollback to 2.2.x shows the current settings.
 *
 * Stored keys:
 *
 * - output:        'classic' (the 2.x output) or 'updated'. Missing or invalid means classic.
 * - slug, name_singular, name_plural: exactly as the old options store them (slashed).
 * - template, css: unslashed. The old options store them slashed and every read unslashes them.
 * - css_output:    'external', 'inline' or 'none', from the old option's 'yes', 'no' or
 *                  anything else (never saved, on sites from before 2.2.7).
 *
 * @since      3.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Settings {

	/**
	 * The option that holds the settings.
	 *
	 * @since 3.0
	 * @var string
	 */
	const OPTION = 'sslp_settings';

	/**
	 * Output mode: the list looks the way it did in 2.x.
	 *
	 * @since 3.0
	 * @var string
	 */
	const OUTPUT_CLASSIC = 'classic';

	/**
	 * Output mode: the updated 3.0 output.
	 *
	 * @since 3.0
	 * @var string
	 */
	const OUTPUT_UPDATED = 'updated';

	/**
	 * The old option behind each setting.
	 *
	 * @since 3.0
	 * @var array<string, string>
	 */
	const LEGACY_OPTIONS = array(
		'slug'          => '_staff_listing_custom_slug',
		'name_singular' => '_staff_listing_custom_name_singular',
		'name_plural'   => '_staff_listing_custom_name_plural',
		'template'      => '_staff_listing_custom_html',
		'css'           => '_staff_listing_custom_css',
		'css_output'    => '_staff_listing_write_external_css',
	);

	/**
	 * css_output values, keyed by the old option's value.
	 *
	 * @since 3.0
	 * @var array<string, string>
	 */
	const CSS_OUTPUT_VALUES = array(
		'yes' => 'external',
		'no'  => 'inline',
	);

	/**
	 * The stored settings.
	 *
	 * @since 3.0
	 * @return array
	 */
	public static function stored() {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * The output mode: 'classic' or 'updated'.
	 *
	 * Anything other than a stored 'updated' is classic, so a site never ends up on the updated
	 * output by accident.
	 *
	 * @since 3.0
	 * @return string
	 */
	public static function output() {
		$settings = self::stored();

		return isset( $settings['output'] ) && self::OUTPUT_UPDATED === $settings['output'] ? self::OUTPUT_UPDATED : self::OUTPUT_CLASSIC;
	}

	/**
	 * Whether a value is a valid output mode.
	 *
	 * @since 3.0
	 * @param mixed $mode Value.
	 * @return bool
	 */
	public static function is_valid_output( $mode ) {
		return self::OUTPUT_CLASSIC === $mode || self::OUTPUT_UPDATED === $mode;
	}

	/**
	 * Whether a valid output mode is stored.
	 *
	 * @since 3.0
	 * @return bool
	 */
	public static function has_output() {
		$settings = self::stored();

		return isset( $settings['output'] ) && self::is_valid_output( $settings['output'] );
	}

	/**
	 * Store the output mode. Invalid values are ignored.
	 *
	 * @since 3.0
	 * @param string $mode 'classic' or 'updated'.
	 * @return bool Whether the value was valid.
	 */
	public static function set_output( $mode ) {
		if ( ! self::is_valid_output( $mode ) ) {
			return false;
		}

		self::update( array( 'output' => $mode ) );

		return true;
	}

	/**
	 * A setting in the form its old option stores it.
	 *
	 * Returns exactly what get_option() returns for the old option when that exists, so callers
	 * that read the old option before 3.0 give the same results. Otherwise it's built from
	 * sslp_settings, or false (as get_option() returns for a missing option).
	 *
	 * @since 3.0
	 * @param string $key A key of LEGACY_OPTIONS.
	 * @return mixed
	 */
	public static function legacy_value( $key ) {
		if ( ! isset( self::LEGACY_OPTIONS[ $key ] ) ) {
			return false;
		}

		$value = get_option( self::LEGACY_OPTIONS[ $key ] );
		if ( false !== $value ) {
			return $value;
		}

		$settings = self::stored();
		if ( ! isset( $settings[ $key ] ) ) {
			return false;
		}

		switch ( $key ) {
			case 'template':
			case 'css':
				return wp_slash( $settings[ $key ] );

			case 'css_output':
				$old_value = array_search( $settings[ $key ], self::CSS_OUTPUT_VALUES, true );
				return false === $old_value ? false : $old_value;

			default:
				return $settings[ $key ];
		}
	}

	/**
	 * Convert an old option's value to its sslp_settings form.
	 *
	 * @since 3.0
	 * @param string $key   A key of LEGACY_OPTIONS.
	 * @param mixed  $value The old option's value.
	 * @return mixed
	 */
	public static function from_legacy( $key, $value ) {
		switch ( $key ) {
			case 'template':
			case 'css':
				return stripslashes_deep( $value );

			case 'css_output':
				return is_string( $value ) && isset( self::CSS_OUTPUT_VALUES[ $value ] ) ? self::CSS_OUTPUT_VALUES[ $value ] : 'none';

			default:
				return $value;
		}
	}

	/**
	 * Copy the old options that exist into sslp_settings, where they differ.
	 *
	 * Old options that don't exist are left out, so sslp_settings never holds a value the old
	 * options don't. Runs on admin_init, and as part of the 3.0 upgrade.
	 *
	 * @since 3.0
	 */
	public function sync_legacy_options() {
		$settings = self::stored();
		$changes  = array();

		foreach ( self::LEGACY_OPTIONS as $key => $option ) {
			$value = get_option( $option );
			if ( false === $value ) {
				continue;
			}

			$value = self::from_legacy( $key, $value );
			if ( ! array_key_exists( $key, $settings ) || $settings[ $key ] !== $value ) {
				$changes[ $key ] = $value;
			}
		}

		if ( $changes ) {
			self::update( $changes );
		}
	}

	/**
	 * Copy a newly added old option into sslp_settings.
	 *
	 * Hooked to added_option.
	 *
	 * @since 3.0
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	public function mirror_added_option( $option, $value ) {
		$this->mirror( $option, $value );
	}

	/**
	 * Copy an updated old option into sslp_settings.
	 *
	 * Hooked to updated_option.
	 *
	 * @since 3.0
	 * @param string $option    Option name.
	 * @param mixed  $old_value Previous value.
	 * @param mixed  $value     New value.
	 */
	public function mirror_updated_option( $option, $old_value, $value ) {
		$this->mirror( $option, $value );
	}

	/**
	 * Remove a deleted old option's value from sslp_settings.
	 *
	 * Hooked to deleted_option. Reads then give what they give for a missing old option.
	 *
	 * @since 3.0
	 * @param string $option Option name.
	 */
	public function mirror_deleted_option( $option ) {
		$key = array_search( $option, self::LEGACY_OPTIONS, true );
		if ( false === $key ) {
			return;
		}

		$settings = self::stored();
		if ( array_key_exists( $key, $settings ) ) {
			unset( $settings[ $key ] );
			update_option( self::OPTION, $settings );
		}
	}

	/**
	 * Copy an old option's new value into sslp_settings, if it's one of the settings.
	 *
	 * @since 3.0
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	private function mirror( $option, $value ) {
		$key = array_search( $option, self::LEGACY_OPTIONS, true );
		if ( false === $key ) {
			return;
		}

		self::update( array( $key => self::from_legacy( $key, $value ) ) );
	}

	/**
	 * Merge values into sslp_settings.
	 *
	 * @since 3.0
	 * @param array $values Values by key.
	 */
	private static function update( $values ) {
		update_option( self::OPTION, array_merge( self::stored(), $values ) );
	}
}
