<?php
/**
 * Updates: the PRO add-on waits for this plugin.
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * While this plugin has an update pending, the update of the PRO is held back,
 * by hand and unattended alike. Never the other way round.
 */
class WPEDPC_Update_Gate {

	/** Main file of the PRO; its folder may have another name. */
	const PRO_FILE = 'etruel-del-post-copies-pro.php';

	/**
	 * Hooks. The unattended updates decide in cron, so this file loads everywhere.
	 */
	public static function hooks() {
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'hold_offer' ), 95 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'hold_auto_update' ), 20, 2 );
		add_action( 'admin_print_footer_scripts-update-core.php', array( __CLASS__, 'disable_checkbox' ) );
	}

	/**
	 * Whether a plugin file is the PRO add-on.
	 *
	 * @param string $file Plugin basename.
	 * @return bool
	 */
	private static function is_pro( $file ) {
		return self::PRO_FILE === basename( (string) $file );
	}

	/**
	 * Takes the package out of the PRO offer while this plugin has one pending.
	 *
	 * @param mixed $transient Update data.
	 * @return mixed
	 */
	public static function hold_offer( $transient ) {
		// In cron an empty package would fail and mail the administrator: see hold_auto_update().
		if ( wp_doing_cron() || ! is_object( $transient ) || empty( $transient->response ) || ! is_array( $transient->response ) ) {
			return $transient;
		}
		$free = plugin_basename( WPEDPC_PLUGIN_FILE );
		if ( empty( $transient->response[ $free ]->new_version ) || version_compare( WPEDPC_VERSION, $transient->response[ $free ]->new_version, '>=' ) ) {
			return $transient;
		}
		foreach ( $transient->response as $file => $offer ) {
			if ( ! self::is_pro( $file ) || ! is_object( $offer ) ) {
				continue;
			}
			// A copy: the stored offer keeps its package for when this plugin is up to date.
			$offer                        = clone $offer;
			$offer->package               = '';
			$offer->wpedpc_waiting        = $transient->response[ $free ]->new_version;
			$offer->upgrade_notice        = did_action( 'init' ) ? self::message( $offer->wpedpc_waiting ) : '';
			unset( $offer->unavailability_reason );
			$transient->response[ $file ] = $offer;
			if ( ! has_action( 'in_plugin_update_message-' . $file, array( __CLASS__, 'row_message' ) ) ) {
				add_action( 'in_plugin_update_message-' . $file, array( __CLASS__, 'row_message' ), 30, 2 );
			}
		}
		return $transient;
	}

	/**
	 * Unattended updates: the PRO waits for the next pass, silently.
	 *
	 * @param bool|null $update Whether to update.
	 * @param object    $item   Offer.
	 * @return bool|null
	 */
	public static function hold_auto_update( $update, $item ) {
		if ( ! $update || empty( $item->plugin ) || ! self::is_pro( $item->plugin ) ) {
			return $update;
		}
		$transient = get_site_transient( 'update_plugins' );
		$free      = plugin_basename( WPEDPC_PLUGIN_FILE );
		if ( ! is_object( $transient ) || empty( $transient->response[ $free ]->new_version ) ) {
			return $update;
		}
		// The offers are read once per pass; what was installed in this one is on disk.
		$on_disk = get_file_data( WPEDPC_PLUGIN_FILE, array( 'Version' => 'Version' ) );
		return version_compare( $on_disk['Version'], $transient->response[ $free ]->new_version, '<' ) ? false : $update;
	}

	/**
	 * Why the PRO waits.
	 *
	 * @param string $version Pending version of this plugin.
	 * @return string
	 */
	private static function message( $version ) {
		/* translators: %s: version number. */
		return sprintf( __( 'Update WP Delete Post Copies to %s first. The PRO update becomes available right after.', 'etruel-del-post-copies' ), $version );
	}

	/**
	 * Message in the row of the PRO in the Plugins screen.
	 *
	 * @param array  $plugin_data Plugin data.
	 * @param object $response    Offer.
	 */
	public static function row_message( $plugin_data, $response ) {
		if ( ! empty( $response->wpedpc_waiting ) && current_user_can( 'update_plugins' ) ) {
			echo ' <strong>' . esc_html( self::message( $response->wpedpc_waiting ) ) . '</strong>';
		}
	}

	/**
	 * Dashboard > Updates prints a checkbox for every offer: the one that waits is disabled.
	 */
	public static function disable_checkbox() {
		$transient = get_site_transient( 'update_plugins' );
		$waiting   = array();
		foreach ( ( is_object( $transient ) && ! empty( $transient->response ) ) ? (array) $transient->response : array() as $file => $offer ) {
			if ( ! empty( $offer->wpedpc_waiting ) ) {
				$waiting[] = $file;
			}
		}
		if ( ! $waiting ) {
			return;
		}
		?>
		<script>
		<?php echo wp_json_encode( $waiting ); ?>.forEach( function ( file ) {
			document.querySelectorAll( '#update-plugins-table input[name="checked[]"]' ).forEach( function ( box ) {
				if ( box.value === file ) { box.checked = false; box.disabled = true; }
			} );
		} );
		</script>
		<?php
	}
}

WPEDPC_Update_Gate::hooks();
