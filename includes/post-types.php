<?php
/**
 * Rules post type (wpedpcampaign) and the rules list screen.
 *
 * The post type key, its meta and its capabilities do not change (the Pro
 * add-on depends on them); only the labels say "Rule" and "Duplicate Posts".
 *
 * @package     wpedpc
 * @subpackage  Functions
 * @copyright   Copyright (c) 2015, Esteban Truelsegaard
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       5.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'post_type_campaign' ) ) :

	/**
	 * Post type and list screen.
	 */
	class post_type_campaign {

		/**
		 * Hooks.
		 */
		public function __construct() {
			add_action( 'init', array( __CLASS__, 'setup' ), 1 );
			add_filter( 'enter_title_here', array( __CLASS__, 'wpedpc_change_default_title' ) );
			add_filter( 'post_updated_messages', array( __CLASS__, 'wpedpc_updated_messages' ) );
			add_filter( 'bulk_post_updated_messages', array( __CLASS__, 'wpedpc_bulk_updated_messages' ), 10, 2 );
			add_action( 'admin_init', array( __CLASS__, 'wpedpcampaigns_init' ) );
			add_action( 'admin_post_wpedpc_quick_scan', array( __CLASS__, 'quick_scan' ) );
		}

		/**
		 * Registers the post type.
		 */
		public static function setup() {
			$labels = apply_filters( 'wpedpc_wpedpcampaign_labels', array(
				'name'               => __( 'Rules', 'etruel-del-post-copies' ),
				'singular_name'      => __( 'Rule', 'etruel-del-post-copies' ),
				'add_new'            => __( 'Add New Rule', 'etruel-del-post-copies' ),
				'add_new_item'       => __( 'Add New Rule', 'etruel-del-post-copies' ),
				'edit_item'          => __( 'Edit Rule', 'etruel-del-post-copies' ),
				'new_item'           => __( 'New Rule', 'etruel-del-post-copies' ),
				'all_items'          => __( 'Rules', 'etruel-del-post-copies' ),
				'view_item'          => __( 'View Rule', 'etruel-del-post-copies' ),
				'search_items'       => __( 'Search Rules', 'etruel-del-post-copies' ),
				'not_found'          => __( 'No rules found', 'etruel-del-post-copies' ),
				'not_found_in_trash' => __( 'No rules found in Trash', 'etruel-del-post-copies' ),
				'parent_item_colon'  => '',
				'menu_name'          => __( 'Duplicate Posts', 'etruel-del-post-copies' ),
			) );

			$args = array(
				'labels'               => $labels,
				'public'               => false,
				'exclude_from_search'  => true,
				'publicly_queryable'   => false,
				'show_ui'              => true,
				'show_in_menu'         => true,
				'query_var'            => false,
				'rewrite'              => false,
				// Rules delete content: only administrators (manage_options) may see or edit them.
				'capability_type'      => 'post',
				'capabilities'         => array_fill_keys( array(
					'edit_post', 'read_post', 'delete_post',
					'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts',
					'publish_posts', 'read_private_posts', 'create_posts',
					'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts',
				), 'manage_options' ),
				'map_meta_cap'         => false,
				'has_archive'          => false,
				'hierarchical'         => false,
				'supports'             => apply_filters( 'wpedpc_wpedpcampaign_supports', array( 'title' ) ),
				'menu_icon'            => esc_url( plugins_url( '/images/wpedpc.ico.png', __FILE__ ) ),
				'register_meta_box_cb' => array( 'meta_boxes_campaign', 'register_meta_boxes' ),
			);
			register_post_type( 'wpedpcampaign', apply_filters( 'wpedpc_wpedpcampaign_post_type_args', $args ) );
		}

		/**
		 * Kept for add-ons that use them.
		 *
		 * @return array
		 */
		public static function wpedpc_get_default_labels() {
			return apply_filters( 'wpedpc_default_wpedpcampaigns_name', array(
				'singular' => __( 'Rule', 'etruel-del-post-copies' ),
				'plural'   => __( 'Rules', 'etruel-del-post-copies' ),
			) );
		}

		/**
		 * Singular label.
		 *
		 * @param bool $lowercase Lowercase.
		 * @return string
		 */
		public static function wpedpc_get_label_singular( $lowercase = false ) {
			$defaults = self::wpedpc_get_default_labels();
			return $lowercase ? strtolower( $defaults['singular'] ) : $defaults['singular'];
		}

		/**
		 * Plural label.
		 *
		 * @param bool $lowercase Lowercase.
		 * @return string
		 */
		public static function wpedpc_get_label_plural( $lowercase = false ) {
			$defaults = self::wpedpc_get_default_labels();
			return $lowercase ? strtolower( $defaults['plural'] ) : $defaults['plural'];
		}

		/**
		 * Placeholder of the name field.
		 *
		 * @param string $title Placeholder.
		 * @return string
		 */
		public static function wpedpc_change_default_title( $title ) {
			$screen = get_current_screen();
			if ( $screen && 'wpedpcampaign' === $screen->post_type ) {
				$title = __( 'For example: News duplicates', 'etruel-del-post-copies' );
			}
			return $title;
		}

		/**
		 * Messages after saving.
		 *
		 * @param array $messages Messages.
		 * @return array
		 */
		public static function wpedpc_updated_messages( $messages ) {
			$saved                     = __( 'Rule saved.', 'etruel-del-post-copies' );
			$messages['wpedpcampaign'] = array( 1 => $saved, 4 => $saved, 6 => $saved, 7 => $saved, 8 => $saved );
			return $messages;
		}

		/**
		 * Bulk messages.
		 *
		 * @param array $bulk_messages Messages.
		 * @param array $bulk_counts   Counts.
		 * @return array
		 */
		public static function wpedpc_bulk_updated_messages( $bulk_messages, $bulk_counts ) {
			$bulk_messages['wpedpcampaign'] = array(
				/* translators: %s: number of rules. */
				'updated'   => _n( '%s rule updated.', '%s rules updated.', $bulk_counts['updated'], 'etruel-del-post-copies' ),
				/* translators: %s: number of rules. */
				'locked'    => _n( '%s rule not updated, somebody is editing it.', '%s rules not updated, somebody is editing them.', $bulk_counts['locked'], 'etruel-del-post-copies' ),
				/* translators: %s: number of rules. */
				'deleted'   => _n( '%s rule permanently deleted.', '%s rules permanently deleted.', $bulk_counts['deleted'], 'etruel-del-post-copies' ),
				/* translators: %s: number of rules. */
				'trashed'   => _n( '%s rule moved to the Trash.', '%s rules moved to the Trash.', $bulk_counts['trashed'], 'etruel-del-post-copies' ),
				/* translators: %s: number of rules. */
				'untrashed' => _n( '%s rule restored from the Trash.', '%s rules restored from the Trash.', $bulk_counts['untrashed'], 'etruel-del-post-copies' ),
			);
			foreach ( $bulk_messages['wpedpcampaign'] as $key => $message ) {
				$bulk_messages['wpedpcampaign'][ $key ] = sprintf( $message, number_format_i18n( $bulk_counts[ $key ] ) );
			}
			return $bulk_messages;
		}

		/**
		 * List screen hooks.
		 */
		public static function wpedpcampaigns_init() {
			global $pagenow;
			add_action( 'admin_action_wpedpc_toggle_campaign', array( __CLASS__, 'wpedpc_toggle_campaign' ) );
			add_action( 'admin_action_wpedpc_reset_campaign', array( __CLASS__, 'wpedpc_reset_campaign' ) );

			if ( 'edit.php' === $pagenow && isset( $_GET['post_type'] ) && 'wpedpcampaign' === $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification
				add_filter( 'post_row_actions', array( __CLASS__, 'wpedpc_quick_actions' ), 10, 2 );
				add_filter( 'disable_months_dropdown', '__return_true', 999 );
				add_filter( 'manage_wpedpcampaign_posts_columns', array( __CLASS__, 'columns' ) );
				add_action( 'manage_wpedpcampaign_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
				add_filter( 'views_edit-wpedpcampaign', array( __CLASS__, 'summary' ) );
				add_filter( 'bulk_actions-edit-wpedpcampaign', array( __CLASS__, 'bulk_actions' ) );
				add_filter( 'handle_bulk_actions-edit-wpedpcampaign', array( __CLASS__, 'handle_bulk_scan' ), 10, 3 );
				add_filter( 'admin_body_class', array( __CLASS__, 'list_body_class' ) );
				add_action( 'admin_enqueue_scripts', array( __CLASS__, 'list_assets' ) );
			}
		}

		/**
		 * Number of rules (not counting Trash and auto-drafts).
		 *
		 * @return int
		 */
		public static function count_rules() {
			$counts = wp_count_posts( 'wpedpcampaign' );
			$total  = 0;
			foreach ( (array) $counts as $status => $n ) {
				if ( ! in_array( $status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
					$total += (int) $n;
				}
			}
			return $total;
		}

		/**
		 * Body class: the empty state hides the list table.
		 *
		 * @param string $classes Classes.
		 * @return string
		 */
		public static function list_body_class( $classes ) {
			$status = isset( $_GET['post_status'] ) ? sanitize_key( $_GET['post_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			return ( 0 === self::count_rules() && 'trash' !== $status ) ? $classes . ' wpedpc-no-rules' : $classes;
		}

		/**
		 * Styles and script of the list: "Scan" checks a rule and cleans it up in a
		 * row under it, and "Last run" opens a summary of that run.
		 */
		public static function list_assets() {
			if ( class_exists( 'meta_boxes_campaign' ) ) {
				meta_boxes_campaign::assets();
			} else {
				wp_enqueue_style( 'wpedpc-admin', WPEDPC_PLUGIN_URL . 'includes/css/wpedpc-admin.css', array(), WPEDPC_VERSION . '.' . filemtime( WPEDPC_PLUGIN_DIR . 'includes/css/wpedpc-admin.css' ) );
			}
			wp_add_inline_style( 'wpedpc-admin', '.wpedpc-no-rules .wp-list-table, .wpedpc-no-rules .tablenav, .wpedpc-no-rules .search-box, .wpedpc-no-rules .subsubsub { display: none; }' );
		}

		/**
		 * Columns of the rules list.
		 *
		 * @return array
		 */
		public static function columns() {
			return array(
				'cb'               => '<input type="checkbox" />',
				'wpedpc_schedule'  => __( 'Schedule', 'etruel-del-post-copies' ),
				'title'            => __( 'Name', 'etruel-del-post-copies' ),
				'wpedpc_actions'   => __( 'Actions', 'etruel-del-post-copies' ),
				'wpedpc_compares'  => __( 'Compares', 'etruel-del-post-copies' ),
				'wpedpc_scope'     => __( 'Looks in', 'etruel-del-post-copies' ),
				'wpedpc_action'    => __( 'Copies go to', 'etruel-del-post-copies' ),
				'wpedpc_lastrun'   => __( 'Last run', 'etruel-del-post-copies' ),
				'wpedpc_nextrun'   => __( 'Next run', 'etruel-del-post-copies' ),
			);
		}

		/**
		 * Last run of a rule, from its history.
		 *
		 * @param int $post_id Rule.
		 * @return array|null
		 */
		public static function last_run( $post_id ) {
			$runs = WPEDPC_Cleaner::runs( $post_id );
			return $runs ? end( $runs ) : null;
		}

		/**
		 * One cell of the rules list.
		 *
		 * @param string $column  Column.
		 * @param int    $post_id Rule.
		 */
		public static function column( $column, $post_id ) {
			$c = new WPEDPC_Campaign( $post_id );
			switch ( $column ) {
				case 'wpedpc_schedule':
					$on    = ! empty( $c->active );
					$label = $on ? __( 'On', 'etruel-del-post-copies' ) : __( 'Off', 'etruel-del-post-copies' );
					printf(
						'<a href="%1$s" class="wpedpc-list-switch%2$s" role="switch" aria-checked="%3$s" aria-label="%4$s"><span class="wpedpc-switch-ui" aria-hidden="true"></span>%5$s</a>',
						esc_url( self::wpedpc_action_link( $post_id, 'raw', 'toggle' ) ),
						$on ? ' is-on' : '',
						$on ? 'true' : 'false',
						/* translators: %s: rule name. */
						esc_attr( sprintf( __( 'Run “%s” automatically', 'etruel-del-post-copies' ), get_the_title( $post_id ) ) ),
						esc_html( $label )
					);
					if ( $on ) {
						echo '<span class="wpedpc-sub">' . esc_html( self::schedule_text( array(), $c->period ) ) . '</span>';
					}
					break;
				case 'wpedpc_compares':
					$rule_type = WPEDPC_Finder::rule_type( $c );
					if ( 'unavailable' === $rule_type ) {
						echo '<span class="wpedpc-chip is-warn">' . esc_html__( 'Add-on not active', 'etruel-del-post-copies' ) . '</span>';
						echo '<span class="wpedpc-sub">' . esc_html__( 'Removes nothing until the add-on is active', 'etruel-del-post-copies' ) . '</span>';
						break;
					}
					if ( 'duplicates' !== $rule_type ) {
						$rule_types = WPEDPC_Finder::rule_types();
						echo esc_html( $rule_types[ $rule_type ]['label'] );
						/**
						 * Short description of a rule of an add-on type for the Rules list
						 * (for example, "Older than 6 months").
						 *
						 * @param string $text      Text.
						 * @param string $rule_type Rule type.
						 * @param object $campaign  Campaign.
						 */
						$describe = (string) apply_filters( 'wpedpc_rule_type_describe', '', $rule_type, $c );
						if ( '' !== $describe ) {
							echo '<span class="wpedpc-sub">' . esc_html( $describe ) . '</span>';
						}
						break;
					}
					$both = ! empty( $c->titledel ) && ! empty( $c->contentdel );
					echo esc_html( $both ? __( 'Title and content', 'etruel-del-post-copies' ) : ( ! empty( $c->contentdel ) ? __( 'Content', 'etruel-del-post-copies' ) : __( 'Title', 'etruel-del-post-copies' ) ) );
					$keep = WPEDPC_Finder::campaign_keep_rule( $c );
					$rules = WPEDPC_Finder::keep_rules();
					$keep_label = isset( $rules[ $keep ] ) ? $rules[ $keep ] : ( 'MAX' === $keep ? $rules['newest'] : $rules['oldest'] );
					/* translators: %s: which copy is kept, e.g. "The oldest post". */
					echo '<span class="wpedpc-sub">' . esc_html( sprintf( __( 'Keeps: %s', 'etruel-del-post-copies' ), strtolower( $keep_label ) ) ) . '</span>';
					break;
				case 'wpedpc_scope':
					$types = array();
					foreach ( array_keys( array_filter( (array) $c->cpostypes ) ) as $type ) {
						$obj     = get_post_type_object( $type );
						$types[] = $obj ? $obj->labels->name : $type;
					}
					$stati = array();
					foreach ( array_keys( array_filter( (array) $c->cposstatuses ) ) as $status ) {
						$obj     = get_post_status_object( $status );
						$stati[] = $obj ? $obj->label : $status;
					}
					echo esc_html( implode( ', ', $types ) );
					echo '<span class="wpedpc-sub">' . esc_html( implode( ', ', $stati ) . ( empty( $c->allcat ) ? ', ' . __( 'some categories', 'etruel-del-post-copies' ) : '' ) ) . '</span>';
					break;
				case 'wpedpc_action':
					if ( empty( $c->movetotrash ) ) {
						echo '<span class="wpedpc-chip is-error">' . esc_html__( 'Deleted permanently', 'etruel-del-post-copies' ) . '</span>';
					} else {
						echo '<span class="wpedpc-chip is-idle">' . esc_html__( 'Trash', 'etruel-del-post-copies' ) . '</span>';
					}
					break;
				case 'wpedpc_lastrun':
					$run = self::last_run( $post_id );
					if ( ! $run ) {
						echo '<span class="wpedpc-sub">' . esc_html__( 'Never', 'etruel-del-post-copies' ) . '</span>';
						break;
					}
					$errors = isset( $run['status'] ) ? (int) $run['status'] : 0;
					if ( $errors ) {
						/* translators: %s: number of errors. */
						$chip = array( 'is-error', sprintf( _n( '%s error', '%s errors', $errors, 'etruel-del-post-copies' ), number_format_i18n( $errors ) ) );
					} elseif ( ! empty( $run['stopped'] ) ) {
						$chip = array( 'is-warn', __( 'Stopped', 'etruel-del-post-copies' ) );
					} else {
						$chip = array( 'is-ok', __( 'Completed', 'etruel-del-post-copies' ) );
					}
					$removed = isset( $run['removed'] ) ? (int) $run['removed'] : 0;
					// The chip opens a summary of this run (wpedpc-admin.js); without JS, the History tab.
					printf(
						'<a href="%1$s" class="wpedpc-last-run" data-id="%2$d" aria-haspopup="dialog"><span class="wpedpc-chip %3$s">%4$s</span></a>',
						esc_url( get_edit_post_link( $post_id, 'raw' ) . '#history' ),
						(int) $post_id,
						esc_attr( $chip[0] ),
						esc_html( $chip[1] )
					);
					/* translators: 1: number of posts, 2: time ago. */
					echo '<span class="wpedpc-sub">' . esc_html( sprintf( __( '%1$s removed, %2$s ago', 'etruel-del-post-copies' ), number_format_i18n( $removed ), human_time_diff( (int) $run['started'] ) ) ) . '</span>';
					break;
				case 'wpedpc_actions':
					if ( 'trash' === get_post_status( $post_id ) ) {
						break;
					}
					$edit = get_edit_post_link( $post_id, 'raw' );
					// With JS, "Scan" checks the rule in a row under it (wpedpc-admin.js) with
					// the rule's own settings; without JS, it opens the Review step.
					$rule = array(
						'id'     => (int) $post_id,
						'name'   => WPEDPC_Cleaner::plain_title( $post_id ),
						'trash'  => empty( $c->movetotrash ) ? 0 : 1,
						'media'  => empty( $c->deletemedia ) ? 0 : 1,
						'images' => empty( $c->delimgcontent ) ? 0 : 1,
						'keep'   => WPEDPC_Finder::campaign_keep_rule( $c ),
						'edit'   => $edit,
					);
					echo '<span class="wpedpc-row-buttons">';
					printf(
						'<a href="%1$s" class="button wpedpc-row-scan" data-rule="%2$s" aria-expanded="false"><svg class="wpedpc-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="7" cy="7" r="4.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M10.4 10.4 14 14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>%3$s</a>',
						esc_url( add_query_arg( 'wpedpc_step', 'review', $edit ) ),
						esc_attr( wp_json_encode( $rule ) ),
						esc_html__( 'Scan', 'etruel-del-post-copies' )
					);
					printf(
						'<a href="%1$s" class="button wpedpc-row-history"><svg class="wpedpc-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="6" fill="none" stroke="currentColor" stroke-width="1.75"/><path d="M8 4.75V8l2.25 1.5" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>%2$s</a>',
						esc_url( $edit . '#history' ),
						esc_html__( 'History', 'etruel-del-post-copies' )
					);
					echo '</span>';
					break;
				case 'wpedpc_nextrun':
					if ( ! empty( $c->active ) && ! empty( $c->schedule ) ) {
						echo esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) $c->schedule ) );
					} else {
						echo '<span class="wpedpc-sub">' . esc_html__( 'Runs when you start it', 'etruel-del-post-copies' ) . '</span>';
					}
					break;
			}
		}

		/**
		 * Human text of a schedule.
		 *
		 * @param array  $s      Not used (kept for compatibility).
		 * @param string $period Cron expression.
		 * @return string
		 */
		public static function schedule_text( $s, $period ) {
			$text = WPEDPC_Schedule::describe( $period ? $period : WPEDPC_Schedule::DEFAULT_PERIOD );
			/* translators: %s: cron expression. */
			return $text ? $text : sprintf( __( 'Cron: %s', 'etruel-del-post-copies' ), $period );
		}

		/**
		 * Summary strip above the list, or the empty state when there are no rules.
		 *
		 * @param array $views Views.
		 * @return array
		 */
		public static function summary( $views ) {
			$status = isset( $_GET['post_status'] ) ? sanitize_key( $_GET['post_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			if ( 'trash' === $status ) {
				return $views;
			}
			if ( 0 === self::count_rules() ) {
				self::empty_state();
				return $views;
			}

			$removed = 0;
			$errors  = 0;
			$since   = time() - 30 * DAY_IN_SECONDS;
			foreach ( WPEDPC_Cleaner::all_runs() as $run ) {
				if ( (int) $run['started'] >= $since ) {
					$removed += isset( $run['removed'] ) ? (int) $run['removed'] : 0;
					$errors  += ! empty( $run['status'] ) ? 1 : 0;
				}
			}
			$ids    = get_posts( array( 'post_type' => 'wpedpcampaign', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) );
			$active = 0;
			$next   = 0;
			$next_n = '';
			foreach ( $ids as $id ) {
				if ( get_post_meta( $id, 'active', true ) ) {
					$active++;
					$when = (int) get_post_meta( $id, 'schedule', true );
					if ( $when && ( ! $next || $when < $next ) ) {
						$next   = $when;
						$next_n = get_the_title( $id );
					}
				}
			}
			?>
			<dl class="wpedpc-strip">
				<div><dt><?php esc_html_e( 'Copies removed, last 30 days', 'etruel-del-post-copies' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $removed ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Runs with errors, last 30 days', 'etruel-del-post-copies' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $errors ) ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Next scheduled run', 'etruel-del-post-copies' ); ?></dt><dd><?php echo $next ? esc_html( wp_date( 'D H:i', $next ) ) . '<small>' . esc_html( $next_n ) . '</small>' : esc_html__( 'None', 'etruel-del-post-copies' ); ?></dd></div>
				<div><dt><?php esc_html_e( 'Rules running automatically', 'etruel-del-post-copies' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $active ) ); ?><small>
				<?php
				/* translators: %s: number of rules. */
				echo esc_html( sprintf( __( 'of %s', 'etruel-del-post-copies' ), number_format_i18n( count( $ids ) ) ) );
				?>
				</small></dd></div>
			</dl>
			<?php
			return $views;
		}

		/**
		 * First use: two clear ways to start.
		 */
		public static function empty_state() {
			?>
			<div class="wpedpc-empty-intro">
				<h2><?php esc_html_e( 'No clean-up rules yet', 'etruel-del-post-copies' ); ?></h2>
				<p><?php esc_html_e( 'Find posts with the same title or content and decide which copy to keep. Nothing is removed until you review the results.', 'etruel-del-post-copies' ); ?></p>
			</div>
			<div class="wpedpc-start">
				<div class="wpedpc-card">
					<h3><?php esc_html_e( 'Quick scan', 'etruel-del-post-copies' ); ?></h3>
					<p><?php esc_html_e( 'Checks published posts for the same title and keeps the oldest copy. You see the results first; copies go to the Trash.', 'etruel-del-post-copies' ); ?></p>
					<a class="button button-primary button-large" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wpedpc_quick_scan' ), 'wpedpc_quick_scan' ) ); ?>"><?php esc_html_e( 'Run a quick scan', 'etruel-del-post-copies' ); ?></a>
				</div>
				<div class="wpedpc-card">
					<h3><?php esc_html_e( 'Create a rule', 'etruel-del-post-copies' ); ?></h3>
					<p><?php esc_html_e( 'Choose the post types, what counts as a duplicate, which copy stays and whether it runs on a schedule.', 'etruel-del-post-copies' ); ?></p>
					<a class="button button-large" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=wpedpcampaign' ) ); ?>"><?php esc_html_e( 'Create a rule', 'etruel-del-post-copies' ); ?></a>
				</div>
			</div>
			<?php
		}

		/**
		 * admin-post: creates a rule with safe values and opens its review (F13).
		 */
		public static function quick_scan() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You are not allowed to do this.', 'etruel-del-post-copies' ), 403 );
			}
			check_admin_referer( 'wpedpc_quick_scan' );
			$id = wp_insert_post( array(
				'post_type'   => 'wpedpcampaign',
				'post_status' => 'publish',
				'post_title'  => __( 'Quick scan', 'etruel-del-post-copies' ),
			), true );
			if ( is_wp_error( $id ) ) {
				wp_die( esc_html( $id->get_error_message() ) );
			}
			$defaults = array(
				'movetotrash'  => 1,
				'titledel'     => 1,
				'normalize'    => 1,
				'keeprule'     => 'oldest',
				'minmax'       => 'MIN',
				'allcat'       => 1,
				'cpostypes'    => array( 'post' => 1 ),
				'cposstatuses' => array( 'publish' => 1 ),
				'wpedpc_limit' => 100,
				'period'       => '0 3 * * *',
			);
			foreach ( $defaults as $key => $value ) {
				update_post_meta( $id, $key, $value );
			}
			delete_post_meta( $id, 'active' );
			wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit&wpedpc_step=review' ) );
			exit;
		}

		/**
		 * Bulk "Scan" without JS: opens the Review step of the first selected rule.
		 *
		 * @param string $redirect Redirect URL.
		 * @param string $action   Bulk action.
		 * @param int[]  $ids      Selected rules.
		 * @return string
		 */
		public static function handle_bulk_scan( $redirect, $action, $ids ) {
			if ( 'wpedpc_scan' !== $action || empty( $ids ) || ! current_user_can( 'manage_options' ) ) {
				return $redirect;
			}
			$id = (int) reset( $ids );
			return 'wpedpcampaign' === get_post_type( $id ) ? add_query_arg( 'wpedpc_step', 'review', get_edit_post_link( $id, 'raw' ) ) : $redirect;
		}

		/**
		 * No bulk "Edit" (Quick Edit has nothing to edit for a rule).
		 *
		 * @param array $actions Bulk actions.
		 * @return array
		 */
		public static function bulk_actions( $actions ) {
			unset( $actions['edit'] );
			if ( isset( $actions['untrash'] ) ) {
				return $actions; // Rules in the Trash are not scanned.
			}
			// With JS each selected rule is scanned in its row; see handle_bulk_scan().
			return array( 'wpedpc_scan' => __( 'Scan', 'etruel-del-post-copies' ) ) + $actions;
		}

		/**
		 * Validates a list action request: nonce, capability and rule ID.
		 *
		 * @param string $action_name The admin action name (also the nonce action prefix).
		 * @return int The rule ID. Dies on failure.
		 */
		public static function wpedpc_validate_quick_action( $action_name ) {
			$id = isset( $_REQUEST['post'] ) ? absint( $_REQUEST['post'] ) : 0;
			if ( ! $id ) {
				wp_die( esc_html__( 'No rule ID has been supplied.', 'etruel-del-post-copies' ) );
			}
			check_admin_referer( $action_name . '_' . $id );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'etruel-del-post-copies' ), 403 );
			}
			if ( 'wpedpcampaign' !== get_post_type( $id ) ) {
				wp_die( esc_html__( 'The supplied ID is not a rule.', 'etruel-del-post-copies' ) );
			}
			return $id;
		}

		/**
		 * Turns the schedule of a rule on or off.
		 */
		public static function wpedpc_toggle_campaign() {
			$id     = self::wpedpc_validate_quick_action( 'wpedpc_toggle_campaign' );
			$active = get_post_meta( $id, 'active', true );

			if ( ! empty( $active ) ) {
				// Off: remove the meta so every reader sees it as inactive.
				$ok     = delete_post_meta( $id, 'active' );
				$notice = __( 'Automatic runs turned off for', 'etruel-del-post-copies' );
			} else {
				$ok     = (bool) update_post_meta( $id, 'active', 1 );
				$period = get_post_meta( $id, 'period', true );
				$period = ! empty( $period ) ? $period : '0 3 * * *';
				update_post_meta( $id, 'schedule', edel_post_copies::wpedpc_cron_next( $period ) );
				$notice = __( 'Automatic runs turned on for', 'etruel-del-post-copies' );
			}
			if ( ! $ok ) {
				$notice = __( 'The schedule could not be changed. Reload the page and try again:', 'etruel-del-post-copies' );
			}
			wpedpc_add_admin_notice( array( 'text' => esc_html( $notice ) . ' <b>' . esc_html( get_the_title( $id ) ) . '</b>', 'below-h2' => false, 'error' => ! $ok ) );
			wp_safe_redirect( admin_url( 'edit.php?post_type=wpedpcampaign' ) );
			exit;
		}

		/**
		 * "Clear history" of a rule.
		 */
		public static function wpedpc_reset_campaign() {
			$id = self::wpedpc_validate_quick_action( 'wpedpc_reset_campaign' );
			WPEDPC_Cleaner::clear( $id );
			wpedpc_add_admin_notice( array( 'text' => esc_html__( 'History cleared for', 'etruel-del-post-copies' ) . ' <b>' . esc_html( get_the_title( $id ) ) . '</b>', 'below-h2' => false ) );
			wp_safe_redirect( admin_url( 'edit.php?post_type=wpedpcampaign' ) );
			exit;
		}

		/**
		 * URL of a list action, with its nonce.
		 *
		 * @param int    $id         Rule ID.
		 * @param string $context    'display' (escaped) or 'raw'.
		 * @param string $actionslug toggle|reset.
		 * @return string|void
		 */
		public static function wpedpc_action_link( $id, $context = 'display', $actionslug = '' ) {
			$actions = array( 'toggle' => 'wpedpc_toggle_campaign', 'reset' => 'wpedpc_reset_campaign' );
			if ( ! isset( $actions[ $actionslug ] ) || 'wpedpcampaign' !== get_post_type( $id ) ) {
				return;
			}
			$action_name = $actions[ $actionslug ];
			$url         = add_query_arg( array(
				'action'   => $action_name,
				'post'     => (int) $id,
				'_wpnonce' => wp_create_nonce( $action_name . '_' . (int) $id ),
			), admin_url( 'admin.php' ) );
			if ( 'display' === $context ) {
				$url = esc_url( $url );
			}
			return apply_filters( 'wpedpc_action_link', $url, $id, $context );
		}

		/**
		 * Row actions: Edit, History, Clear history, Trash (Scan is in the Actions column).
		 *
		 * @param array   $actions Actions.
		 * @param WP_Post $post    Rule.
		 * @return array
		 */
		public static function wpedpc_quick_actions( $actions, $post ) {
			if ( 'wpedpcampaign' !== $post->post_type ) {
				return $actions;
			}
			$edit = get_edit_post_link( $post->ID, 'raw' );
			$new  = array();
			if ( 'trash' !== $post->post_status ) {
				// "Scan" and "History" are also buttons in the Actions column.
				$new['edit']           = '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'etruel-del-post-copies' ) . '</a>';
				$new['wpedpc_history'] = '<a href="' . esc_url( $edit . '#history' ) . '">' . esc_html__( 'History', 'etruel-del-post-copies' ) . '</a>';
				$new['reset']          = '<a href="' . self::wpedpc_action_link( $post->ID, 'display', 'reset' ) . '" onclick="return confirm(\'' . esc_attr( esc_js( __( 'Clear the history of this rule? This cannot be undone. The copies in the Trash stay there.', 'etruel-del-post-copies' ) ) ) . '\');">' . esc_html__( 'Clear history', 'etruel-del-post-copies' ) . '</a>';
			}
			foreach ( array( 'trash', 'untrash', 'delete' ) as $keep ) {
				if ( isset( $actions[ $keep ] ) ) {
					$new[ $keep ] = $actions[ $keep ];
				}
			}
			return $new;
		}
	}

endif;

$post_type_campaign = new post_type_campaign();
