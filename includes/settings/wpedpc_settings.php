<?php
/**
 * @package WordPress_Plugins
 * @subpackage WP-eDel post copies
 * @file Admin settings: sanitized and escaped version
 */

// Exit if not in WP Admin context
if ( ! defined( 'WP_ADMIN' ) ) {
	header( 'Status: 403 Forbidden' );
	header( 'HTTP/1.1 403 Forbidden' );
	exit();
}

/**
 * Hook to render settings tab
 */
add_action( 'wpedpc_settings_tab_settings', 'wpedpc_settings' );
function wpedpc_settings() {
	global $wpedpc_options;
	$wpedpc_options = get_option( 'wpedpc_settings', array() );
	$ids            = array_filter( array_map( 'absint', explode( ',', (string) ( $wpedpc_options['excluded_ids'] ?? '' ) ) ) );
	?>
	<form method="post" id="edpcsettings" action="" class="wpedpc-settings">
		<?php wp_nonce_field( 'wpedpc-settings' ); ?>
		<div class="wpedpc-card">
			<div class="wpedpc-settings-row">
				<div>
					<h2><label for="excluded_posts"><?php esc_html_e( 'Posts no rule may touch', 'etruel-del-post-copies' ); ?></label></h2>
					<p class="description"><?php esc_html_e( 'Use this for pages and posts that must never be removed, like your home page or legal notices.', 'etruel-del-post-copies' ); ?></p>
				</div>
				<div>
					<select id="excluded_posts" name="excluded_ids[]" multiple="multiple" class="wpedpc-select2" data-placeholder="<?php esc_attr_e( 'Search posts by title', 'etruel-del-post-copies' ); ?>">
						<?php foreach ( $ids as $id ) : ?>
							<option value="<?php echo (int) $id; ?>" selected="selected"><?php echo esc_html( '#' . $id . ' ' . get_the_title( $id ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php
					// Front page, posts page, privacy page...: always protected, not editable here.
					$always = class_exists( 'WPEDPC_Finder' ) ? WPEDPC_Finder::core_protected_ids() : array();
					$names  = array();
					foreach ( $always as $always_id ) {
						if ( get_post( $always_id ) ) {
							$names[] = esc_html( '#' . $always_id . ' ' . get_the_title( $always_id ) );
						}
					}
					?>
					<p class="description wpedpc-always-protected">
						<?php
						if ( $names ) {
							/* translators: %s: list of pages. */
							echo wp_kses_post( sprintf( __( 'Always protected, without adding them here: %s (front page, posts page, privacy policy and shop pages).', 'etruel-del-post-copies' ), implode( ', ', $names ) ) );
						} else {
							esc_html_e( 'The front page, the posts page and the privacy policy page are always protected, once they are set in Settings › Reading and Settings › Privacy.', 'etruel-del-post-copies' );
						}
						?>
					</p>
				</div>
			</div>
		</div>

		<?php do_action( 'wpedpc_global_settings_form' ); ?>

		<div class="wpedpc-card">
			<div class="wpedpc-settings-row">
				<div>
					<h2><?php esc_html_e( 'When the plugin is deleted', 'etruel-del-post-copies' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Deactivating the plugin always keeps your rules and history.', 'etruel-del-post-copies' ); ?></p>
				</div>
				<div>
					<label class="wpedpc-check">
						<input type="checkbox" value="1" name="delete_data_on_uninstall" <?php checked( ! empty( $wpedpc_options['delete_data_on_uninstall'] ) ); ?>>
						<?php esc_html_e( 'Delete all rules, history and settings', 'etruel-del-post-copies' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Takes effect only when you delete the plugin from the Plugins screen. Nothing is removed when you save this page.', 'etruel-del-post-copies' ); ?></p>
				</div>
			</div>
		</div>

		<input type="hidden" name="wpedpc_action" value="save_settings" />
		<input type="hidden" name="do" value="WPdpc_setup" />
		<p class="submit"><input id="submit" type="submit" name="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'etruel-del-post-copies' ); ?>" /></p>
	</form>

	<?php if ( ! defined( 'WPEDPC_OP_VER' ) ) : ?>
		<aside class="wpedpc-pro-card" aria-label="<?php esc_attr_e( 'PRO add-on', 'etruel-del-post-copies' ); ?>">
			<div>
				<h2><?php esc_html_e( 'Delete posts by date', 'etruel-del-post-copies' ); ?></h2>
				<p><?php esc_html_e( 'The PRO add-on adds rules for old posts: remove what was published or last edited before a date, or keep only the last few months.', 'etruel-del-post-copies' ); ?></p>
			</div>
			<a class="button" href="https://etruel.com/downloads/etruel-del-post-copies-pro/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'etruel-del-post-copies' ); ?></a>
		</aside>
	<?php endif; ?>
	<p class="wpedpc-muted">
		<?php
		printf(
			/* translators: %s: link to the reviews page. */
			esc_html__( 'Does this plugin help you? %s', 'etruel-del-post-copies' ),
			'<a href="https://wordpress.org/support/plugin/etruel-del-post-copies/reviews/#new-post" target="_blank" rel="noopener">' . esc_html__( 'Leave a review on WordPress.org', 'etruel-del-post-copies' ) . '</a>'
		);
		?>
	</p>
	<?php
}

/**
 * Hook to save settings (existing hook in your plugin)
 * Ensure capability + nonce and proper sanitization
 */
add_action( 'wpedpc_save_settings', 'wpedpc_settings_save' );
function wpedpc_settings_save() {
	// Capability check
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to perform this action.', 'etruel-del-post-copies' ) );
	}

	// Nonce check
	if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_REQUEST['_wpnonce'] ), 'wpedpc-settings' ) ) {
		wp_die( esc_html__( 'The link has expired. Go back, reload the page and try again.', 'etruel-del-post-copies' ) );
	}

	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {

		// The old "delete everything now" checkbox is gone: data is only removed by
		// uninstall.php when "Delete all plugin data when uninstalling" is checked.

		// Allow other filters to process/clean the settings. We added a filter below to sanitize excluded_ids.
		$cfg = apply_filters( 'wpedpc_clean_settings', wp_unslash( $_POST ) );

		// Update settings through your update function (preserve your function)
		if ( function_exists( 'wpedpc_update_settings' ) ) {
			if ( wpedpc_update_settings( $cfg ) ) {
				wpedpc_add_admin_notice( array( 'text' => __( 'Settings saved.', 'etruel-del-post-copies' ), 'below-h2' => false ) );
			}
		} else {
			// Fallback: directly update option (sanitized by filter)
			update_option( 'wpedpc_settings', $cfg );
			wpedpc_add_admin_notice( array( 'text' => __( 'Settings saved.', 'etruel-del-post-copies' ), 'below-h2' => false ) );
		}
	}
}

/**
 * Sanitize settings via filter - specifically sanitize excluded_ids field.
 * This is hooked into 'wpedpc_clean_settings' so your existing save flow can use it.
 */
add_filter( 'wpedpc_clean_settings', 'wpedpc_sanitize_excluded_ids_field' );
function wpedpc_sanitize_excluded_ids_field( $settings ) {
	// Only sanitize the expected field, leave other fields intact (or sanitize them here)
	if ( isset( $settings['excluded_ids'] ) ) {
		$settings['excluded_ids'] = wpedpc_sanitize_excluded_ids( $settings['excluded_ids'] );
	}
	return $settings;
}

/**
 * Convert a raw string into a canonical comma-separated list of positive integers.
 *
 * @param string|array $raw Raw input (string or array). Strings like "<script>..." will be removed.
 * @return string Comma-separated integers or empty string.
 */
function wpedpc_sanitize_excluded_ids( $raw ) {
	// If it's an array (unlikely for this field), join with commas first
	if ( is_array( $raw ) ) {
		$raw = implode( ',', $raw );
	}

	$raw = trim( (string) $raw );
	if ( $raw === '' ) {
		return '';
	}

	// Split by commas and whitespace
	$parts = preg_split( '/[\s,]+/', $raw );

	$ids = array();
	foreach ( $parts as $p ) {
		$id = absint( trim( $p ) );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}

	// Unique and sorted
	$ids = array_values( array_unique( $ids ) );
	sort( $ids, SORT_NUMERIC );

	return empty( $ids ) ? '' : implode( ',', $ids );
}

/**
 * Optional admin-time cleanup: sanitize already-saved option values (fix stored payloads)
 * This will run on admin_init; it is safe and idempotent.
 */
add_action( 'admin_init', 'wpedpc_clean_existing_options_on_admin_init' );
function wpedpc_clean_existing_options_on_admin_init() {
	// Only run for users who can manage options (avoid unnecessary DB writes for other users)
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$opts = get_option( 'wpedpc_settings' );

	// Only continue if option array exists and has excluded_ids
	if ( is_array( $opts ) && isset( $opts['excluded_ids'] ) ) {
		$clean = wpedpc_sanitize_excluded_ids( $opts['excluded_ids'] );
		if ( $clean !== $opts['excluded_ids'] ) {
			$opts['excluded_ids'] = $clean;
			update_option( 'wpedpc_settings', $opts );
		}
	}
}

