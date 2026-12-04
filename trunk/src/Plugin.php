<?php
/**
 * The file that defines the core plugin class
 *
 * @link       http://www.brettshumaker.com
 * @since      1.17
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 */

namespace SimpleStaffList;

/**
 * The core plugin class.
 *
 * Loads the global functions, creates the admin, public and translation objects,
 * and hooks them into WordPress.
 *
 * @since      1.17
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/src
 * @author     Brett Shumaker <brettshumaker@gmail.com>
 */
class Plugin {

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.17
	 * @access   protected
	 * @var      string $plugin_name The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.17
	 * @access   protected
	 * @var      string $version The current version of the plugin.
	 */
	protected $version;

	/**
	 * Translations.
	 *
	 * @since    3.0
	 * @var      I18n
	 */
	private $i18n;

	/**
	 * Admin area functionality.
	 *
	 * @since    3.0
	 * @var      Admin
	 */
	private $admin;

	/**
	 * Upgrade steps that run when the plugin is updated.
	 *
	 * @since    3.0
	 * @var      Upgrader
	 */
	private $upgrader;

	/**
	 * Keeps sslp_settings in step with the old options.
	 *
	 * @since    3.0
	 * @var      Settings
	 */
	private $settings;

	/**
	 * Public-facing functionality.
	 *
	 * @since    3.0
	 * @var      Frontend
	 */
	private $frontend;

	/**
	 * Set up the plugin.
	 *
	 * Loads the global functions and template hooks, and creates the objects whose
	 * methods run on WordPress hooks. Call run() to add those hooks.
	 *
	 * @since    1.17
	 */
	public function __construct() {

		$this->plugin_name = 'simple-staff-list';
		$this->version     = '2.2.8';

		$this->load_dependencies();

		$this->i18n = new I18n();
		$this->i18n->set_domain( $this->get_plugin_name() );

		$this->admin = new Admin( $this->get_plugin_name(), $this->get_version() );

		// Activation doesn't run on plugin updates, so run upgrade steps on admin_init.
		$this->upgrader = new Upgrader( $this->get_version() );

		$this->settings = new Settings();

		$this->frontend = new Frontend( $this->get_plugin_name(), $this->get_version() );

	}

	/**
	 * The main plugin file.
	 *
	 * @since    3.0
	 * @return   string Absolute path to simple-staff-list.php.
	 */
	public static function file() {
		return dirname( __DIR__ ) . '/simple-staff-list.php';
	}

	/**
	 * Load the global functions: core functions, template functions and template hooks.
	 *
	 * @since    1.17
	 * @access   private
	 */
	private function load_dependencies() {

		$dir = dirname( __DIR__ ) . '/includes/';

		/**
		 * General core functions available everywhere.
		 */
		require_once $dir . 'sslp-core-functions.php';

		/**
		 * Templating functions.
		 */
		require_once $dir . 'sslp-template-functions.php';

		/**
		 * Templating hooks.
		 */
		require_once $dir . 'sslp-template-hooks.php';

	}

	/**
	 * Add the plugin's hooks.
	 *
	 * Hook names, priorities and accepted arguments are part of the public API: themes and
	 * plugins remove or re-prioritize these callbacks. Filters are added before actions, in
	 * the same order as before 3.0.
	 *
	 * @since    1.17
	 */
	public function run() {

		// Admin filters.
		add_filter( 'default_hidden_meta_boxes', array( $this->admin, 'hide_meta_boxes' ), 10, 2 );
		add_filter( 'enter_title_here', array( $this->admin, 'staff_member_change_title' ) );
		add_filter( 'manage_staff-member_posts_columns', array( $this->admin, 'staff_member_custom_columns' ) );

		// Translations.
		add_action( 'plugins_loaded', array( $this->i18n, 'load_plugin_textdomain' ) );

		// Upgrades.
		add_action( 'admin_init', array( $this->upgrader, 'maybe_upgrade' ) );

		// Settings: copy every change to the old options into sslp_settings, including changes
		// made while the site ran 2.2.x (synced on the next admin page load).
		add_action( 'admin_init', array( $this->settings, 'sync_legacy_options' ) );
		add_action( 'added_option', array( $this->settings, 'mirror_added_option' ), 10, 2 );
		add_action( 'updated_option', array( $this->settings, 'mirror_updated_option' ), 10, 3 );
		add_action( 'deleted_option', array( $this->settings, 'mirror_deleted_option' ) );

		// Admin actions.
		add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_scripts' ) );
		add_action( 'admin_menu', array( $this->admin, 'register_menu' ) );

		// Maybe flush rewrite rules after staff_member_init.
		add_action( 'wp_ajax_sslp_flush_rewrite_rules', array( $this->admin, 'ajax_flush_rewrite_rules' ), 20 );

		add_action( 'after_setup_theme', array( $this->admin, 'add_featured_image_support' ), 10 );
		add_action( 'do_meta_boxes', array( $this->admin, 'staff_member_add_meta_boxes' ) );
		add_action( 'manage_staff-member_posts_custom_column', array( $this->admin, 'staff_member_display_custom_columns' ) );
		add_action( 'save_post', array( $this->admin, 'save_staff_member_details' ) );
		add_action( 'wp_ajax_staff_member_update_post_order', array( $this->admin, 'update_staff_member_order' ) );
		add_action( 'wp_ajax_staff_member_export', array( $this->admin, 'staff_member_export' ) );

		// Public actions.
		add_action( 'wp_enqueue_scripts', array( $this->frontend, 'enqueue_styles' ) );
		add_action( 'init', array( $this->frontend, 'staff_member_init' ), 10 );
		add_action( 'init', array( $this->frontend, 'maybe_flush_rewrite_rules' ), 20 );

	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     1.17
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.17
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

}
