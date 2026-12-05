<?php
/**
 * Runs one-time upgrade steps when the plugin is updated.
 *
 * Activation hooks don't run on plugin updates, so upgrade steps run on
 * admin_init instead. Each step must be safe to run more than once and must
 * never delete user data that a later release still needs.
 *
 * @link       http://www.brettshumaker.com
 * @since      2.2.6
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * Runs one-time upgrade steps when the plugin is updated.
 *
 * @since      2.2.6
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */
class Upgrader {

	/**
	 * Option that stores the last plugin version whose upgrade steps ran.
	 *
	 * @since 2.2.6
	 * @var string
	 */
	const VERSION_OPTION = '_simple_staff_list_version';

	/**
	 * The current version of the plugin.
	 *
	 * @since 2.2.6
	 * @var string
	 */
	private $version;

	/**
	 * Initialize the class.
	 *
	 * @since 2.2.6
	 * @param string $version The current version of the plugin.
	 */
	public function __construct( $version ) {
		$this->version = $version;
	}

	/**
	 * The upgrade steps, oldest first: the version that added each step, and its method.
	 *
	 * A step runs once, on the first update from a version older than its own to a version at or
	 * after it. Steps must be idempotent: a step can run again if its version is stored lower
	 * (for example after an import), and must give the same result.
	 *
	 * @since 3.0
	 * @return array<string, string> Method names keyed by version.
	 */
	protected function steps() {
		return array(
			'2.2.6' => 'upgrade_2_2_6',
			'3.0'   => 'upgrade_3_0',
		);
	}

	/**
	 * Run any upgrade steps newer than the stored version, then store the current version.
	 *
	 * A stored version newer than the plugin (after a rollback) is left as it is.
	 *
	 * @since 2.2.6
	 */
	public function maybe_upgrade() {
		$stored_version = get_option( self::VERSION_OPTION, '0' );

		if ( version_compare( $stored_version, $this->version, '>=' ) ) {
			return;
		}

		foreach ( $this->steps() as $step_version => $method ) {
			if ( version_compare( $stored_version, $step_version, '<' ) && version_compare( $step_version, $this->version, '<=' ) ) {
				$this->$method();
			}
		}

		update_option( self::VERSION_OPTION, $this->version );
	}

	/**
	 * 2.2.6: Remove export files written by older versions.
	 *
	 * Exports are now sent straight to the browser, so these files are no
	 * longer needed. Only files this plugin created are removed.
	 *
	 * @since 2.2.6
	 */
	private function upgrade_2_2_6() {
		$uploads = wp_upload_dir( null, false );

		if ( empty( $uploads['basedir'] ) ) {
			return;
		}

		$dir = trailingslashit( $uploads['basedir'] ) . 'sslp';

		if ( ! is_dir( $dir ) ) {
			return;
		}

		$exports = glob( $dir . '/staff-member-export-*.csv' );

		if ( is_array( $exports ) ) {
			foreach ( $exports as $file ) {
				$this->delete_file( $file );
			}
		}

		// Remove the empty index.php the export created, then the folder if nothing else is in it.
		$index = $dir . '/index.php';
		if ( is_file( $index ) && 0 === filesize( $index ) ) {
			$this->delete_file( $index );
		}

		$remaining = glob( $dir . '/*' );
		if ( is_array( $remaining ) && 0 === count( $remaining ) ) {
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best effort; the folder is empty.
		}
	}

	/**
	 * 3.0: Copy the settings into sslp_settings, and keep existing sites on the classic output.
	 *
	 * The old options are kept, unchanged. sslp_settings gets each text setting's real value,
	 * unslashed from the old option (Settings::from_legacy()). The values are always converted
	 * from the old options, never from what sslp_settings already holds, so running the step
	 * again gives the same result and never unslashes a value twice.
	 *
	 * A site updating from 2.x has no output mode stored, so it gets classic; a mode already
	 * stored (a new install, or one chosen on the Options page) is kept.
	 *
	 * Sites with a staff URL slug that never worked get their rewrite rules flushed once.
	 *
	 * @since 3.0
	 */
	private function upgrade_3_0() {
		( new Settings() )->sync_legacy_options();

		if ( ! Settings::has_output() ) {
			Settings::set_output( Settings::OUTPUT_CLASSIC );
		}

		// A saved slug whose staff URLs never worked now gets working ones (see
		// Frontend::url_slugs()). The stored rewrite rules are still the old ones, so flush
		// them on the next page load.
		if ( Frontend::saved_slug_is_broken() ) {
			update_option( '_staff_listing_flush_rewrite_rules_flag', true );
		}
	}

	/**
	 * Delete a file.
	 *
	 * @since 2.2.6
	 * @param string $file Absolute path to the file.
	 */
	private function delete_file( $file ) {
		wp_delete_file( $file );
	}
}
