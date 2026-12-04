<?php
/**
 * Old class names.
 *
 * Before 3.0 the classes had global names such as Simple_Staff_List_Admin. Code outside
 * the plugin may use those names (for example in instanceof checks when removing a
 * hook), so each one stays as an alias of the class that replaced it.
 *
 * @since      3.0
 *
 * @package    Simple_Staff_List
 * @subpackage Simple_Staff_List/includes
 */

class_alias( 'SimpleStaffList\Plugin', 'Simple_Staff_List' );
class_alias( 'SimpleStaffList\Activator', 'Simple_Staff_List_Activator' );
class_alias( 'SimpleStaffList\Deactivator', 'Simple_Staff_List_Deactivator' );
class_alias( 'SimpleStaffList\I18n', 'Simple_Staff_List_I18n' );
class_alias( 'SimpleStaffList\Admin', 'Simple_Staff_List_Admin' );
class_alias( 'SimpleStaffList\Upgrader', 'Simple_Staff_List_Upgrader' );
class_alias( 'SimpleStaffList\Frontend', 'Simple_Staff_List_Public' );
