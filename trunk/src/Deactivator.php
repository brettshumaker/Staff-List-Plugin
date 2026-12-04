<?php
/**
 * Fired during plugin deactivation
 *
 * @link       http://www.brettshumaker.com
 * @since      1.17
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 * @since      1.17
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 * @author     Brett Shumaker <brettshumaker@gmail.com>
 */
class Deactivator {

	/**
	 * Runs on plugin deactivation.
	 *
	 * Nothing but flushing rewrite rules right now.
	 *
	 * @since    1.17
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

}
