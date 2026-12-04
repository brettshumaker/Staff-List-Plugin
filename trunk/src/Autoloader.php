<?php
/**
 * Autoloader for the plugin's classes.
 *
 * @link       http://www.brettshumaker.com
 * @since      3.0.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * Loads SimpleStaffList\ classes from src/, following PSR-4.
 *
 * SimpleStaffList\Foo\Bar is loaded from src/Foo/Bar.php. The plugin ships without
 * Composer, so this file is required directly by the main plugin file.
 *
 * @since      3.0.0
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Autoloader {

	/**
	 * Namespace prefix handled by this autoloader.
	 *
	 * @since 3.0.0
	 * @var string
	 */
	const PREFIX = 'SimpleStaffList\\';

	/**
	 * Register the autoloader. Safe to call more than once.
	 *
	 * @since 3.0.0
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a class, if it's in the plugin's namespace and its file exists.
	 *
	 * @since 3.0.0
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( $class_name ) {
		$file = self::file_for( $class_name );

		if ( '' !== $file && is_file( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * The file a class would be loaded from.
	 *
	 * @since 3.0.0
	 *
	 * @param string $class_name Fully qualified class name.
	 *
	 * @return string Absolute path, or an empty string for classes outside the plugin's namespace.
	 */
	public static function file_for( $class_name ) {
		$class_name = ltrim( $class_name, '\\' );

		// Only plain class names, so a name can never add path segments.
		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $class_name ) || 0 !== strpos( $class_name, self::PREFIX ) ) {
			return '';
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );

		return __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
	}
}
