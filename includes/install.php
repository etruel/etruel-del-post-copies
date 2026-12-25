<?php
/**
 * Install Function
 *
 * @package     WPEDPC
 * @subpackage  Functions/Install
 * @copyright   Copyright (c) 2015, Esteban Truelsegaard
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       5.0
*/

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Install
 *
 * Runs on plugin install by setting up the post types,
 * flushing rewrite rules to initiate the new 'wpedpcampaigns' slug and also
 * creates the plugin and populates the settings fields for those plugin
 * pages. After successful install, the user is redirected to the WPEDPC Welcome
 * screen.
 *
 * @since 5.0
 * @global $wpdb
 * @global $wpedpc_options
 * @global $wp_version
 * @return void
 */
function wpedpc_install() {    // on activate
	global $wpdb, $wpedpc_options, $wp_version;

	// Clear the permalinks
	flush_rewrite_rules( false );

	// Add Upgraded From Option
	$current_version = get_option( 'wpedpc_version' );
	if ( $current_version ) {
		update_option( 'wpedpc_version_upgraded_from', $current_version );
	}

	// Setup some default options
	$options = array();


	// Populate some default values
/*	foreach( wpedpc_get_registered_settings() as $tab => $settings ) {

		foreach ( $settings as $option ) {

			if( 'checkbox' == $option['type'] && ! empty( $option['std'] ) ) {
				$options[ $option['id'] ] = '1';
			}

		}

	}*/
//	update_option( 'wpedpc_settings', array_merge( $wpedpc_options, $options ) );
	update_option( 'wpedpc_version', WPEDPC_VERSION );

	//wp_clear_scheduled_hook('wpedpc_cron');
	wp_clear_scheduled_hook('wpedpc_cron_callback');
//	wp_schedule_event( 0, 'wpedpcint', 'wpedpc_cron_callback' );
		
	// Add a temporary option to note that WPEDPC pages have been created
//	set_transient( '_wpedpc_installed', $options, 30 );

	// Add the transient to redirect
//	set_transient( '_wpedpc_activation_redirect', true, 30 );
}
register_activation_hook( WPEDPC_PLUGIN_FILE, 'wpedpc_install' );


/**
 * Deactivate
 *
 *  *
 * @since 5.0
 * @return void
 */
function wpedpc_deactivate() {
	// The real event is wpedpc_func_event; it is scheduled again on init after reactivation (B13).
	wp_clear_scheduled_hook('wpedpc_func_event');
	wp_clear_scheduled_hook('wpedpc_cron_callback'); // Old hook name, kept for old installs.
	// NO borro opciones ni campañas
}
register_deactivation_hook( WPEDPC_PLUGIN_FILE, 'wpedpc_deactivate' );



// Last step of wpedpc_maybe_upgrade_data().
define( 'WPEDPC_DB_UPGRADE', 3 );

/**
 * One-time data upgrades, tracked in the wpedpc_db_upgrade option.
 *
 * 1: remove the old 'doingcron' meta. The run lock is now a transient
 *    (wpedpc_lock_<ID>), and a stale meta used to block campaigns forever.
 * 2: times are now real UTC timestamps (they were "local time as if UTC",
 *    from current_time('timestamp')): recalculate each campaign 'schedule'
 *    and shift the 'started' time of the stored logs by the site offset.
 * 3: pause the scheduled rules until an administrator reviews them.
 *
 * @return void
 */
function wpedpc_maybe_upgrade_data() {
	$done = (int) get_option( 'wpedpc_db_upgrade', 0 );
	if ( $done >= WPEDPC_DB_UPGRADE ) {
		return;
	}
	// add_option() is an INSERT on a unique key: only one concurrent request gets it.
	if ( ! add_option( 'wpedpc_upgrade_lock', time(), '', 'no' ) ) {
		if ( (int) get_option( 'wpedpc_upgrade_lock' ) > time() - 5 * MINUTE_IN_SECONDS ) {
			return; // Another request is upgrading.
		}
		update_option( 'wpedpc_upgrade_lock', time(), 'no' ); // Stale lock: take it over.
	}
	wp_cache_delete( 'wpedpc_db_upgrade', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	$done = (int) get_option( 'wpedpc_db_upgrade', 0 ); // Re-read: it may have just finished.
	if ( $done >= WPEDPC_DB_UPGRADE ) {
		delete_option( 'wpedpc_upgrade_lock' );
		return;
	}
	if ( $done < 1 ) {
		delete_post_meta_by_key( 'doingcron' );
		update_option( 'wpedpc_db_upgrade', 1 );
	}
	if ( $done < 2 ) {
		$offset    = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$campaigns = get_posts( array( 'post_type' => 'wpedpcampaign', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
		foreach ( $campaigns as $campaign_id ) {
			$period = get_post_meta( $campaign_id, 'period', true );
			$next   = edel_post_copies::wpedpc_cron_next( ! empty( $period ) ? $period : '0 3 * * *' );
			if ( $next ) {
				update_post_meta( $campaign_id, 'schedule', $next );
			}
			$logs = get_post_meta( $campaign_id, 'logs', true );
			if ( $offset && is_array( $logs ) ) {
				foreach ( $logs as $i => $log ) {
					if ( isset( $log['started'] ) ) {
						$logs[ $i ]['started'] = (int) $log['started'] - $offset;
					}
				}
				update_post_meta( $campaign_id, 'logs', $logs );
			}
		}
		update_option( 'wpedpc_db_upgrade', 2 );
	}
	if ( $done < 3 ) {
		WPEDPC_Paused_Rules::pause_all();
		update_option( 'wpedpc_db_upgrade', 3 );
	}
	delete_option( 'wpedpc_upgrade_lock' );
}
add_action( 'init', 'wpedpc_maybe_upgrade_data', 20 );


/**
 * Post-installation
 *
 * Runs just after plugin installation and exposes the
 * wpedpc_after_install hook.
 *
 * @since 1.7
 * @return void
 */

/*function wpedpc_after_install() {

	if ( ! is_admin() ) {
		return;
	}

	$wpedpc_options = get_transient( '_wpedpc_installed' );

	// Exit if not in admin or the transient doesn't exist
	if ( false === $wpedpc_options ) {
		return;
	}

	// Delete the transient
	delete_transient( '_wpedpc_installed' );

	do_action( 'wpedpc_after_install', $wpedpc_options );
}
add_action( 'admin_init', 'wpedpc_after_install' );

*/ 

?>