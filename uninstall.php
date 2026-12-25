<?php
/**
 * Uninstall WP Delete Post Copies.
 *
 * Runs only when the plugin is deleted from the Plugins screen. Data is removed
 * only if "Delete all plugin data when uninstalling" is checked in Settings.
 * The options of the PRO add-on (edpcoldestposts_*) are never touched.
 *
 * @package WPEDPC
 */

// Exit if not called by WordPress while uninstalling.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the plugin data of the current site.
 *
 * @return void
 */
function wpedpc_uninstall_site_data() {
	global $wpdb;

	$settings = get_option( 'wpedpc_settings' );

	// The cron event is always removed: it belongs to the plugin code that is going away.
	wp_clear_scheduled_hook( 'wpedpc_func_event' );
	wp_clear_scheduled_hook( 'wpedpc_cron_callback' );

	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return; // Keep campaigns and settings.
	}

	// Campaigns in any status (trash included), with their meta.
	$campaign_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'wpedpcampaign' ) );
	foreach ( $campaign_ids as $campaign_id ) {
		wp_delete_post( (int) $campaign_id, true );
	}

	foreach ( array( 'wpedpc_settings', 'wpedpc_notices', 'wpedpc_version', 'wpedpc_version_upgraded_from', 'wpedpc_db_upgrade', 'wpedpc_upgrade_lock', 'wpedpc_paused_rules' ) as $option ) {
		delete_option( $option );
	}

	// Run locks, scans and clean-up jobs (transients wpedpc_lock_*, wpedpc_scan_*, wpedpc_job_*, wpedpc_media_*).
	foreach ( array( 'wpedpc_lock_', 'wpedpc_scan_', 'wpedpc_job_', 'wpedpc_media_' ) as $prefix ) {
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_' . $prefix ) . '%',
			$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
		) );
	}

	// Lists of posts of the history.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wpedpc_items_' ) . '%' ) );

	// Marks left on posts moved to the Trash (used by History to offer "Restore").
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( '_wpedpc_removed_by', '_wpedpc_kept_id' )" );
}

if ( is_multisite() ) {
	$wpedpc_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $wpedpc_site_ids as $wpedpc_site_id ) {
		switch_to_blog( $wpedpc_site_id );
		wpedpc_uninstall_site_data();
		restore_current_blog();
	}
} else {
	wpedpc_uninstall_site_data();
}
