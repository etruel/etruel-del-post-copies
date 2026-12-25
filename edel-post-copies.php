<?php
/**
 * Plugin Name: WP Delete Post Copies
 * Plugin URI: https://etruel.com/downloads/wp-delete-post-copies/
 * Description: Delete duplicate posts by title or content, including attachments, with powerful filters. Supports manual and scheduled cleanups.
 * Author: Etruel Developments LLC
 * Author URI: https://etruel.com 
 * Version: 7.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: etruel-del-post-copies
 * Domain Path: /languages
 *
 * @package WPEDPC
 * @category Core
 * @author Esteban Truelsegaard
 */
// Exit if accessed directly
if (!defined('ABSPATH'))
	exit;
// Plugin version
if (!defined('WPEDPC_VERSION'))
	define('WPEDPC_VERSION', '7.0.0');


if (!class_exists('edel_post_copies')) :

	/**
	 * Main WP delete post copies Class

	 */
	class edel_post_copies {

		private static $instance   = null;
		public static $prorequired = '4.0';

		public static function get_instance() {
			if (is_null(self::$instance)) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		function __construct() {
			$this->setup_globals();
			$this->register_autoloader();
			$this->includes();
			$this->setup_actions();
			//$this->load_textdomain();
		}

		private function setup_actions() {
			add_action('admin_menu', array($this, 'add_submenu_page'), 10);
			add_action('wpedpc_func_event', array($this, 'wpedpc_cron_callback'));
			add_filter('cron_schedules', array($this, 'wpedpc_cron_recurrence'));
			// Here and not in the class file, which is only loaded when it is used.
			add_action('before_delete_post', array('WPEDPC_Cleaner', 'on_delete'));
			add_action('init', array($this, 'wpedpc_custom_cron'));
			// Before the post type labels, which are translated on init 1.
			add_action('init', array($this, 'load_textdomain'), -1);
			add_filter('wpedpc_env_checks', array($this, 'wpedpc_env_checks'));
			do_action('wpedpc_setup_actions');
			add_action('admin_head', array(__CLASS__, 'admin_icon_style'));
		}

		public function __clone() {
			// Cloning instances of the class is forbidden
			_doing_it_wrong(__FUNCTION__, esc_html__('Cheatin&#8217; huh?', 'etruel-del-post-copies'), '1.6');
		}

		public function __wakeup() {
			// Unserializing instances of the class is forbidden
			_doing_it_wrong(__FUNCTION__, esc_html__('Cheatin&#8217; huh?', 'etruel-del-post-copies'), '1.6');
		}

		private function setup_globals() {

			// Plugin Folder Path
			if (!defined('WPEDPC_PLUGIN_DIR'))
				define('WPEDPC_PLUGIN_DIR', plugin_dir_path(__FILE__));

			// Plugin Folder URL
			if (!defined('WPEDPC_PLUGIN_URL'))
				define('WPEDPC_PLUGIN_URL', plugin_dir_url(__FILE__));

			// Plugin Root File
			if (!defined('WPEDPC_PLUGIN_FILE'))
				define('WPEDPC_PLUGIN_FILE', __FILE__);

			// Make sure CAL_GREGORIAN is defined
			if (!defined('CAL_GREGORIAN'))
				define('CAL_GREGORIAN', 1);
		}

		private function includes() {
			global $wpedpc_options;
			require_once WPEDPC_PLUGIN_DIR . 'includes/post-types.php';
			if (file_exists(WPEDPC_PLUGIN_DIR . 'includes/deprecated-functions.php')) {
				require_once WPEDPC_PLUGIN_DIR . 'includes/deprecated-functions.php';
			}
			require_once WPEDPC_PLUGIN_DIR . 'includes/settings/display-settings.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/class-wpedpc-campaign.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/class-wpedpc-schedule.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/class-wpedpc-media-usage.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/run-campaign.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/update-gate.php';
			require_once WPEDPC_PLUGIN_DIR . 'includes/paused-rules.php';
			do_action('wpedpc_include_files');

			if (is_admin()) {
				require_once WPEDPC_PLUGIN_DIR . 'includes/admin-actions.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/review-actions.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/notices.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/admin-footer.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/plugins.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/meta-boxes-campaign.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/class-wpedpc-select2.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/class-wpedpc-help.php';
				$wpedpc_options = wpedpc_get_settings();
				require_once WPEDPC_PLUGIN_DIR . 'includes/settings/wpedpc_settings.php';
				require_once WPEDPC_PLUGIN_DIR . 'includes/settings/licenses-settings.php';
				do_action('wpedpc_include_admin_files');
			}
			require_once WPEDPC_PLUGIN_DIR . 'includes/install.php';
		}

		/**
		 * Register the built-in autoloader
		 * 
		 * @codeCoverageIgnore
		 */
		public static function register_autoloader() {
			spl_autoload_register(array('edel_post_copies', 'autoloader'));
		}

		/**
		 * Register autoloader.
		 * 
		 * @param String $class_name Class to load
		 */
		public static function autoloader($class_name) {
			$class = strtolower(str_replace('_', '-', $class_name));
			$file  = plugin_dir_path(__FILE__) . '/includes/class-' . $class . '.php';
			if (file_exists($file)) {
				require_once $file;
			}
		}

		public function load_textdomain() {
			// textdomain directory
			$lang_dir = dirname(plugin_basename(__FILE__)) . '/languages/';
			// Load the default language files
			load_plugin_textdomain('etruel-del-post-copies', false, $lang_dir);
		}

		static function admin_icon_style() {
			?><style type="text/css">
				#adminmenu .menu-icon-wpedpcampaign .wp-menu-image img {
					padding-top: 3px;
				}
			</style><?php
		}

		public function add_submenu_page() {
			global $edpc_opt_page;
			$history = add_submenu_page(
					'edit.php?post_type=wpedpcampaign',
					__('History', 'etruel-del-post-copies'),
					__('History', 'etruel-del-post-copies'),
					'manage_options',
					'wpedpc_history',
					array($this, 'history_page')
			);
			add_action('admin_print_styles-' . $history, array('meta_boxes_campaign', 'assets'));
			$edpc_opt_page = add_submenu_page(
					'edit.php?post_type=wpedpcampaign',
					__('Settings', 'etruel-del-post-copies'),
					__('Settings', 'etruel-del-post-copies'),
					'manage_options',
					'edpc_options',
					'wpedpc_options_page'
			);
			add_action('admin_print_styles-' . $edpc_opt_page, array($this, 'admin_css'));
		}

		function wpedpc_cron_recurrence($schedules) {
			$schedules['wpedpc_interval'] = array(
				'display'  => __('Every Five Minutes', 'etruel-del-post-copies'),
				'interval' => 300,
			);
			return $schedules;
		}

		function wpedpc_custom_cron() {

			if (!wp_next_scheduled('wpedpc_func_event')) {
				// WP-Cron expects a real UTC timestamp.
				wp_schedule_event(time(), 'wpedpc_interval', 'wpedpc_func_event');
			}
		}

		function wpedpc_cron_callback() {
			// Nothing runs unattended until the data upgrade has finished.
			if ((int) get_option('wpedpc_db_upgrade', 0) < WPEDPC_DB_UPGRADE) {
				return;
			}

			// The stored time decides: a loaded campaign has its next run recalculated in the admin.
			$ids = get_posts(array('post_type' => 'wpedpcampaign', 'orderby' => 'ID', 'order' => 'ASC', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'active'));
			foreach ($ids as $id) {
				if (get_post_meta($id, 'active', true) && (int) get_post_meta($id, 'schedule', true) <= time()) {
					apply_filters('wpedpc_run_campaign', $id, 'WPdpc_auto');
				}
			}
		}

		/**
		 * Next run of a cron expression (site time zone), as a real Unix timestamp.
		 * Kept for compatibility: the work is done by WPEDPC_Schedule.
		 *
		 * @param string $cronstring Cron expression.
		 * @return int|false
		 */
		static function wpedpc_cron_next($cronstring) {
			return WPEDPC_Schedule::next($cronstring);
		}

		public function admin_css() {
			$active_tab = isset($_GET['tab']) && array_key_exists($_GET['tab'], wpedpc_get_settings_tabs()) ? sanitize_key($_GET['tab']) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification
			if ($active_tab == 'licenses') {
				wp_enqueue_script('jquery-ui-tabs');
				wp_enqueue_style('jquery-style', WPEDPC_PLUGIN_URL . 'includes/css/tabs-style.css');
			} else {
				meta_boxes_campaign::assets();
			}
		}

		/**
		 * History of every rule (F4): runs, the posts each one removed, Restore and CSV.
		 */
		public function history_page() {
			$rules = get_posts(array('post_type' => 'wpedpcampaign', 'post_status' => array('publish', 'draft', 'private'), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC'));
			?>
			<div class="wrap">
				<h1 class="wp-heading-inline"><?php esc_html_e('History', 'etruel-del-post-copies'); ?></h1>
				<a class="page-title-action" href="<?php echo esc_url(WPEDPC_Review_Actions::csv_url(0)); ?>"><?php esc_html_e('Download CSV', 'etruel-del-post-copies'); ?></a>
				<hr class="wp-header-end">
				<p><?php esc_html_e('Every run of every rule. Copies still in the Trash can be restored from here.', 'etruel-del-post-copies'); ?></p>
				<div class="wpedpc-history-filters">
					<label for="wpedpc-hf-rule" class="screen-reader-text"><?php esc_html_e('Filter by rule', 'etruel-del-post-copies'); ?></label>
					<select id="wpedpc-hf-rule">
						<option value=""><?php esc_html_e('All rules', 'etruel-del-post-copies'); ?></option>
						<?php foreach ($rules as $rule) : ?>
							<option value="<?php echo (int) $rule->ID; ?>"><?php echo esc_html($rule->post_title); ?></option>
						<?php endforeach; ?>
					</select>
					<label for="wpedpc-hf-result" class="screen-reader-text"><?php esc_html_e('Filter by result', 'etruel-del-post-copies'); ?></label>
					<select id="wpedpc-hf-result">
						<option value=""><?php esc_html_e('All results', 'etruel-del-post-copies'); ?></option>
						<option value="ok"><?php esc_html_e('Completed', 'etruel-del-post-copies'); ?></option>
						<option value="empty"><?php esc_html_e('Nothing to clean up', 'etruel-del-post-copies'); ?></option>
						<option value="stopped"><?php esc_html_e('Stopped', 'etruel-del-post-copies'); ?></option>
						<option value="error"><?php esc_html_e('With errors', 'etruel-del-post-copies'); ?></option>
					</select>
				</div>
				<div id="wpedpc-global-history" aria-live="polite"></div>
			</div>
			<?php
		}

		static function wpedpc_env_checks($checks) {
			global $wp_version, $user_ID, $wpedpc_admin_message;
			$message = $wpedpc_admin_message = '';
			if (!is_admin()) {
				return false;
			}
			if (version_compare($wp_version, '6.2', '<')) { // check WP Version
				$message .= __('- WordPress 6.2 or higher needed!', 'etruel-del-post-copies') . '<br />';
				$checks	 = false;
			}
			if (version_compare(phpversion(), '7.4', '<')) { // check PHP Version
				$message .= __('- PHP 7.4 or higher needed!', 'etruel-del-post-copies') . '<br />';
				$checks	 = false;
			}
			//put massage if one
			if (!empty($message)) {
				$wpedpc_admin_message = '<div id="message" class="error fade"><strong>WP Deletes Post Copies:</strong><br />' . $message . '</div>';
				add_action('admin_notices', array(__CLASS__, 'wpedpc_env_checks_notice'));
			}
			return $checks;
		}

		static function wpedpc_env_checks_notice() {
			global $wpedpc_admin_message;
			echo wp_kses_post($wpedpc_admin_message);
		}
	}

	endif; // End if class_exists check

function WPEDPC() {
	//if( !apply_filters('wpedpc_env_checks', true) ) {
	//return false;
	//}
	return edel_post_copies::get_instance();
}

// Get WPEDPC Running
WPEDPC();
?>
