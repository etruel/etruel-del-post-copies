<?php
/**
 * Rules whose automatic runs were paused by the update from 6.x.
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The search covers the whole site since 7.0, so a scheduled rule waits until
 * an administrator reviews it and turns it on again.
 */
class WPEDPC_Paused_Rules {

	/** IDs of the paused rules still waiting for the administrator. */
	const OPTION = 'wpedpc_paused_rules';

	/** Names listed in the notice. */
	const MAX_LISTED = 10;

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_wpedpc_paused_rules', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Pauses every scheduled rule, the ones in the Trash included. Runs once, from the data upgrade.
	 */
	public static function pause_all() {
		$ids    = get_posts( array( 'post_type' => 'wpedpcampaign', 'post_status' => array_values( get_post_stati() ), 'numberposts' => -1, 'fields' => 'ids' ) );
		$paused = (array) get_option( self::OPTION, array() );
		foreach ( $ids as $id ) {
			if ( get_post_meta( $id, 'active', true ) ) {
				// Listed before it is paused: an interrupted upgrade never leaves one out of the notice.
				$paused[] = (int) $id;
				update_option( self::OPTION, array_values( array_unique( $paused ) ) );
				delete_post_meta( $id, 'active' );
			}
		}
	}

	/**
	 * Paused rules that are still off. The ones already turned on, or gone, leave the list.
	 *
	 * @return int[]
	 */
	public static function pending() {
		$stored = get_option( self::OPTION, array() );
		if ( empty( $stored ) || ! is_array( $stored ) ) {
			return array();
		}
		$pending = array();
		foreach ( $stored as $id ) {
			if ( 'wpedpcampaign' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) && ! get_post_meta( $id, 'active', true ) ) {
				$pending[] = (int) $id;
			}
		}
		if ( ! $pending ) {
			delete_option( self::OPTION );
		} elseif ( $pending !== $stored ) {
			update_option( self::OPTION, $pending );
		}
		return $pending;
	}

	/**
	 * Turns the automatic runs of a rule on, from its next scheduled time.
	 *
	 * @param int $id Rule ID.
	 * @return bool
	 */
	public static function turn_on( $id ) {
		$period = get_post_meta( $id, 'period', true );
		update_post_meta( $id, 'schedule', edel_post_copies::wpedpc_cron_next( ! empty( $period ) ? $period : '0 3 * * *' ) );
		return (bool) update_post_meta( $id, 'active', 1 );
	}

	/**
	 * URL of a button of the notice.
	 *
	 * @param string $do resume|dismiss.
	 * @return string
	 */
	private static function url( $do ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=wpedpc_paused_rules&do=' . $do ), 'wpedpc_paused_rules' );
	}

	/**
	 * Stays until the administrator turns the rules on or chooses to leave them paused.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$ids = self::pending();
		if ( ! $ids ) {
			return;
		}
		$total = count( $ids );
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'WP Delete Post Copies: your automatic clean-ups are paused because of the update', 'etruel-del-post-copies' ); ?></strong></p>
			<p><?php esc_html_e( 'This version searches the whole site and may find more copies than before. Open each rule to review what it would remove, then turn the automatic runs back on.', 'etruel-del-post-copies' ); ?></p>
			<ul class="ul-disc">
				<?php
				foreach ( array_slice( $ids, 0, self::MAX_LISTED ) as $id ) :
					$title = get_the_title( $id );
					?>
					<li><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $id . '&action=edit&wpedpc_step=review' ) ); ?>"><?php echo esc_html( '' !== $title ? $title : '#' . $id ); ?></a></li>
				<?php endforeach; ?>
				<?php if ( $total > self::MAX_LISTED ) : ?>
					<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpedpcampaign' ) ); ?>"><?php esc_html_e( 'See all the rules', 'etruel-del-post-copies' ); ?></a></li>
				<?php endif; ?>
			</ul>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( self::url( 'resume' ) ); ?>">
					<?php
					/* translators: %s: number of rules. */
					echo esc_html( sprintf( _n( 'Turn on %s rule', 'Turn on all %s rules', $total, 'etruel-del-post-copies' ), number_format_i18n( $total ) ) );
					?>
				</a>
				<a class="button" href="<?php echo esc_url( self::url( 'dismiss' ) ); ?>"><?php esc_html_e( 'Leave them paused', 'etruel-del-post-copies' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Buttons of the notice.
	 */
	public static function handle() {
		check_admin_referer( 'wpedpc_paused_rules' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'etruel-del-post-copies' ), 403 );
		}
		$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
		if ( 'resume' === $do ) {
			$count = 0;
			foreach ( self::pending() as $id ) {
				$count += self::turn_on( $id ) ? 1 : 0;
			}
			if ( $count ) {
				wpedpc_add_admin_notice( array(
					/* translators: %s: number of rules. */
					'text'     => esc_html( sprintf( _n( 'Automatic runs turned on for %s rule.', 'Automatic runs turned on for %s rules.', $count, 'etruel-del-post-copies' ), number_format_i18n( $count ) ) ),
					'below-h2' => false,
				) );
			}
			self::pending(); // Clears the list once every rule is on.
		} elseif ( 'dismiss' === $do ) {
			delete_option( self::OPTION );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=wpedpcampaign' ) );
		exit;
	}
}

WPEDPC_Paused_Rules::hooks();
