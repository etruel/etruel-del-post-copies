<?php
/**
 * Rule editor (post.php for the wpedpcampaign post type).
 *
 * The screen is a 3-step editor: 1 What to compare, 2 Review, 3 Clean up, plus
 * a History tab. It stays on post.php and keeps do_meta_boxes() running, so the
 * Pro add-on still adds its box (hook wpedpc_campaign_metaboxes) and saves its
 * fields (filter wpedpc_before_save).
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

if ( ! class_exists( 'meta_boxes_campaign' ) ) :

	/**
	 * Rule editor.
	 */
	class meta_boxes_campaign {

		/**
		 * Hooks.
		 */
		public function __construct() {
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_action( 'edit_form_after_title', array( __CLASS__, 'render_editor' ) );
			add_action( 'transition_post_status', array( __CLASS__, 'default_fields' ), 10, 3 );
			add_filter( 'wpedpc_clean_campaign_fields', array( __CLASS__, 'metabox_fields' ), 10, 1 );
			add_action( 'save_post', array( __CLASS__, 'meta_box_save' ), 10, 2 );
			add_filter( 'redirect_post_location', array( __CLASS__, 'redirect_after_save' ), 10, 2 );
			add_action( 'admin_notices', array( __CLASS__, 'saved_notice' ) );
			add_action( 'wp_ajax_wpedpc_schedule_preview', array( __CLASS__, 'ajax_schedule_preview' ) );
			add_filter( 'get_user_option_screen_layout_wpedpcampaign', array( __CLASS__, 'one_column' ) );
			add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		}

		/**
		 * True on the add/edit screen of a rule.
		 *
		 * @return bool
		 */
		public static function is_editor() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			return $screen && 'post' === $screen->base && 'wpedpcampaign' === $screen->post_type;
		}

		/**
		 * The old boxes are gone; the hook stays for add-ons (the Pro adds its box here).
		 */
		public static function register_meta_boxes() {
			do_action( 'wpedpc_campaign_metaboxes' );
		}

		/**
		 * The editor uses the whole width.
		 *
		 * @return int
		 */
		public static function one_column() {
			return 1;
		}

		/**
		 * Body class to scope the editor styles.
		 *
		 * @param string $classes Classes.
		 * @return string
		 */
		public static function body_class( $classes ) {
			return self::is_editor() ? $classes . ' wpedpc-rule-editor' : $classes;
		}

		/**
		 * Assets, only on the rule editor (P1, E12).
		 *
		 * @param string $hook Screen hook.
		 */
		public static function enqueue( $hook ) {
			if ( ! self::is_editor() ) {
				return;
			}
			global $post;
			wp_dequeue_script( 'autosave' );
			self::assets( $post ? (int) $post->ID : 0, ( 'post-new.php' === $hook || ( $post && 'auto-draft' === $post->post_status ) ) );
		}

		/**
		 * Styles, scripts and settings of the plugin screens (editor, History, Settings).
		 *
		 * @param int  $campaign_id Rule being edited, or 0.
		 * @param bool $is_new      New rule not saved yet.
		 */
		public static function assets( $campaign_id = 0, $is_new = false ) {
			wp_enqueue_style( 'wpedpc-select2', WPEDPC_PLUGIN_URL . 'includes/css/select2.min.css', array(), '4' );
			wp_enqueue_script( 'wpedpc-select2', WPEDPC_PLUGIN_URL . 'includes/js/select2.min.js', array( 'jquery' ), '4', true );
			// The file time in the version makes browsers load the new files after an update.
			wp_enqueue_style( 'wpedpc-admin', WPEDPC_PLUGIN_URL . 'includes/css/wpedpc-admin.css', array(), WPEDPC_VERSION . '.' . filemtime( WPEDPC_PLUGIN_DIR . 'includes/css/wpedpc-admin.css' ) );
			wp_enqueue_script( 'wpedpc-admin', WPEDPC_PLUGIN_URL . 'includes/js/wpedpc-admin.js', array( 'jquery', 'wpedpc-select2', 'wp-a11y' ), WPEDPC_VERSION . '.' . filemtime( WPEDPC_PLUGIN_DIR . 'includes/js/wpedpc-admin.js' ), true );
			wp_localize_script( 'wpedpc-admin', 'wpedpcEditor', array(
				'ajaxurl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wpedpc_review' ),
				'select2Nonce' => wp_create_nonce( 'wpedpc_request_excluded_posts' ),
				'campaignId'   => (int) $campaign_id,
				'isNew'        => (bool) $is_new,
				'trashUrl'     => admin_url( 'edit.php?post_status=trash&post_type=post' ),
				'listUrl'      => admin_url( 'edit.php?post_type=wpedpcampaign' ),
				'csvUrl'       => WPEDPC_Review_Actions::csv_url( $campaign_id ),
				'csvRunUrl'    => WPEDPC_Review_Actions::csv_url( $campaign_id, 0 ),
				'keepRules'    => WPEDPC_Finder::keep_rules(),
				'perPage'      => 25,
				'maxTimes'     => WPEDPC_Schedule::MAX_TIMES,
				'ruleTypes'    => WPEDPC_Finder::rule_types(),
				'i18n'         => self::strings(),
				'plurals'      => implode( ',', self::plural_map()['index'] ),
			) );
		}

		/**
		 * Which plural form each number uses in the language of the plugin.
		 *
		 * @return array 'index': form for the numbers 0 to 199 (above that it repeats every 100).
		 *               'sample': a number that uses each form.
		 */
		private static function plural_map() {
			static $map = array();
			$locale = determine_locale();
			if ( isset( $map[ $locale ] ) ) {
				return $map[ $locale ];
			}
			$headers = get_translations_for_domain( 'etruel-del-post-copies' )->headers;
			$rule    = null;
			if ( ! empty( $headers['Plural-Forms'] ) && preg_match( '/^\s*nplurals\s*=\s*(\d+)\s*;\s*plural\s*=\s*(.+)$/', $headers['Plural-Forms'], $m ) ) {
				try {
					$rule = new Plural_Forms( '(' . rtrim( trim( $m[2] ), ';' ) . ')' );
				} catch ( Exception $e ) {
					$rule = null;
				}
			}
			$index  = array();
			$sample = array();
			for ( $n = 0; $n < 200; $n++ ) {
				$form        = $rule ? (int) $rule->get( $n ) : (int) ( 1 !== $n );
				$index[ $n ] = $form;
				if ( ! isset( $sample[ $form ] ) || 1 === $n ) {
					$sample[ $form ] = $n;
				}
			}
			ksort( $sample );
			$map[ $locale ] = array( 'index' => $index, 'sample' => $sample );
			return $map[ $locale ];
		}

		/**
		 * All the plural forms of a text, for the JS (it picks one by count).
		 *
		 * @param array $noop Result of _n_noop().
		 * @return string[] One text per form.
		 */
		private static function plural( $noop ) {
			$forms = array();
			foreach ( self::plural_map()['sample'] as $form => $n ) {
				$forms[ $form ] = translate_nooped_plural( $noop, $n, 'etruel-del-post-copies' );
			}
			return $forms;
		}

		/**
		 * Texts used by wpedpc-admin.js. Arrays hold the plural forms.
		 *
		 * @return array
		 */
		public static function strings() {
			return array(
				/* translators: %s: number of posts. */
				'scanning'        => __( 'Scanning %s posts…', 'etruel-del-post-copies' ),
				'scanFailed'      => __( 'The scan could not finish.', 'etruel-del-post-copies' ),
				'tryAgain'        => __( 'Try again', 'etruel-del-post-copies' ),
				'groups'          => self::plural( _n_noop( 'duplicate group', 'duplicate groups', 'etruel-del-post-copies' ) ),
				'copies'          => self::plural( _n_noop( 'extra copy', 'extra copies', 'etruel-del-post-copies' ) ),
				'files'           => self::plural( _n_noop( 'attached file', 'attached files', 'etruel-del-post-copies' ) ),
				'toRemove'        => self::plural( _n_noop( 'copy to remove', 'copies to remove', 'etruel-del-post-copies' ) ),
				'toRemovePosts'   => self::plural( _n_noop( 'post to remove', 'posts to remove', 'etruel-del-post-copies' ) ),
				'copiesPosts'     => self::plural( _n_noop( 'post to remove', 'posts to remove', 'etruel-del-post-copies' ) ),
				'keptWord'        => self::plural( _n_noop( 'post kept', 'posts kept', 'etruel-del-post-copies' ) ),
				'oneFile'         => __( '1 file', 'etruel-del-post-copies' ),
				/* translators: %s: number of files. */
				'nFiles'          => __( '%s files', 'etruel-del-post-copies' ),
				/* translators: 1: number of posts, 2: compared fields, 3: seconds. */
				'scannedLine'     => __( 'Scanned %1$s posts by %2$s in %3$s s.', 'etruel-del-post-copies' ),
				'byTitle'         => __( 'title', 'etruel-del-post-copies' ),
				'byContent'       => __( 'content', 'etruel-del-post-copies' ),
				'byBoth'          => __( 'title and content', 'etruel-del-post-copies' ),
				'scanAgain'       => __( 'Scan again', 'etruel-del-post-copies' ),
				'selectAll'       => __( 'Select all', 'etruel-del-post-copies' ),
				'keep'            => __( 'Keep', 'etruel-del-post-copies' ),
				'remove'          => __( 'Remove', 'etruel-del-post-copies' ),
				'skipped'         => __( 'Skipped', 'etruel-del-post-copies' ),
				'skip'            => __( 'Skip', 'etruel-del-post-copies' ),
				'unskip'          => __( 'Undo skip', 'etruel-del-post-copies' ),
				'keepThis'        => __( 'Keep this one', 'etruel-del-post-copies' ),
				'view'            => __( 'View', 'etruel-del-post-copies' ),
				'filter'          => __( 'Filter by title', 'etruel-del-post-copies' ),
				'expandAll'       => __( 'Expand all', 'etruel-del-post-copies' ),
				'collapseAll'     => __( 'Collapse all', 'etruel-del-post-copies' ),
				/* translators: %s: number of copies. */
				'nCopies'         => self::plural( _n_noop( '%s copy', '%s copies', 'etruel-del-post-copies' ) ),
				/* translators: 1: kept, 2: removed. */
				'keepRemove'      => __( 'keep %1$s, remove %2$s', 'etruel-del-post-copies' ),
				'noDupes'         => __( 'No duplicates found with these settings.', 'etruel-del-post-copies' ),
				'noDupesHelp'     => __( 'Try comparing by title only, or include more post types or statuses.', 'etruel-del-post-copies' ),
				'changeSettings'  => __( 'Change settings', 'etruel-del-post-copies' ),
				'noMatch'         => __( 'No groups match this filter.', 'etruel-del-post-copies' ),
				'copiesSelected'  => self::plural( _n_noop( 'copy selected', 'copies selected', 'etruel-del-post-copies' ) ),
				'copiesSelectedPosts' => self::plural( _n_noop( 'post selected', 'posts selected', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of groups. */
				'fromGroups'      => self::plural( _n_noop( 'from %s group', 'from %s groups', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of copies. */
				'cleanUpN'        => self::plural( _n_noop( 'Clean up %s copy', 'Clean up %s copies', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'cleanUpNPosts'   => self::plural( _n_noop( 'Clean up %s post', 'Clean up %s posts', 'etruel-del-post-copies' ) ),
				/* translators: 1: number of posts, 2: compared fields (not used), 3: seconds. */
				'scannedLinePosts' => __( 'Checked %1$s posts in %3$s s.', 'etruel-del-post-copies' ),
				'noDupesPosts'    => __( 'No posts match this rule.', 'etruel-del-post-copies' ),
				'noDupesHelpPosts' => __( 'Try another date, or include more post types, statuses or categories.', 'etruel-del-post-copies' ),
				'byDate'          => __( 'Posts selected by date (PRO)', 'etruel-del-post-copies' ),
				'byDateHelp'      => __( 'These posts were chosen by their date: there is no kept copy.', 'etruel-del-post-copies' ),
				'truncated'       => __( 'These are the first 1,000 posts to remove. Clean them up and scan again to continue with the rest.', 'etruel-del-post-copies' ),
				'page'            => __( 'Page', 'etruel-del-post-copies' ),
				'of'              => __( 'of', 'etruel-del-post-copies' ),
				'prev'            => __( 'Previous page', 'etruel-del-post-copies' ),
				'next'            => __( 'Next page', 'etruel-del-post-copies' ),
				/* translators: 1: done, 2: total. */
				'progress'        => __( '%1$s of %2$s', 'etruel-del-post-copies' ),
				'movingToTrash'   => __( 'Moving copies to the Trash…', 'etruel-del-post-copies' ),
				'deleting'        => __( 'Deleting copies permanently…', 'etruel-del-post-copies' ),
				'checkingFiles'   => __( 'Checking which files other posts use…', 'etruel-del-post-copies' ),
				'stop'            => __( 'Stop', 'etruel-del-post-copies' ),
				'stopping'        => __( 'Stopping after this batch…', 'etruel-del-post-copies' ),
				/* translators: %s: number of copies. */
				'doneTrash'       => self::plural( _n_noop( '%s copy moved to Trash', '%s copies moved to Trash', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'doneTrashPosts'  => self::plural( _n_noop( '%s post moved to Trash', '%s posts moved to Trash', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'doneDeletePosts' => self::plural( _n_noop( '%s post deleted permanently', '%s posts deleted permanently', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'doneStoppedPosts' => self::plural( _n_noop( 'Stopped. %s post was removed before stopping.', 'Stopped. %s posts were removed before stopping.', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of copies. */
				'doneDelete'      => self::plural( _n_noop( '%s copy deleted permanently', '%s copies deleted permanently', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of copies. */
				'doneStopped'     => self::plural( _n_noop( 'Stopped. %s copy was removed before stopping.', 'Stopped. %s copies were removed before stopping.', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of errors. */
				'errorsN'         => self::plural( _n_noop( '%s error', '%s errors', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'keptN'           => self::plural( _n_noop( '%s post kept', '%s posts kept', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of seconds. */
				'tookN'           => self::plural( _n_noop( 'took %s second', 'took %s seconds', 'etruel-del-post-copies' ) ),
				'viewTrash'       => __( 'View Trash', 'etruel-del-post-copies' ),
				'csv'             => __( 'Download report (CSV)', 'etruel-del-post-copies' ),
				'seeHistory'      => __( 'See history', 'etruel-del-post-copies' ),
				'confirmTitle'    => __( 'Delete copies permanently?', 'etruel-del-post-copies' ),
				/* translators: %s: number of copies. */
				'confirmText'     => self::plural( _n_noop( '%s post will be deleted with its comments and custom fields. This cannot be undone.', '%s posts will be deleted with their comments and custom fields. This cannot be undone.', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of files. */
				'confirmFiles'    => self::plural( _n_noop( 'Files used only by these copies will be deleted too: up to %s file.', 'Files used only by these copies will be deleted too: up to %s files.', 'etruel-del-post-copies' ) ),
				/* translators: %s: number to type. */
				'confirmType'     => __( 'Type %s to confirm', 'etruel-del-post-copies' ),
				'cancel'          => __( 'Cancel', 'etruel-del-post-copies' ),
				/* translators: %s: number of copies. */
				'deleteN'         => self::plural( _n_noop( 'Delete %s copy permanently', 'Delete %s copies permanently', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of copies. */
				'trashN'          => self::plural( _n_noop( 'Move %s copy to Trash', 'Move %s copies to Trash', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'trashNPosts'     => self::plural( _n_noop( 'Move %s post to Trash', 'Move %s posts to Trash', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'deleteNPosts'    => self::plural( _n_noop( 'Delete %s post permanently', 'Delete %s posts permanently', 'etruel-del-post-copies' ) ),
				'confirmTitlePosts' => __( 'Delete posts permanently?', 'etruel-del-post-copies' ),
				'unsaved'         => __( 'Unsaved changes', 'etruel-del-post-copies' ),
				'saved'           => __( 'All changes saved', 'etruel-del-post-copies' ),
				'saveClose'       => __( 'Save and close', 'etruel-del-post-copies' ),
				'backToRules'     => __( 'Back to Rules', 'etruel-del-post-copies' ),
				// Rules list: "Scan" row and "Last run" dialog.
				'nothingToRemove'      => __( 'No duplicates to remove right now.', 'etruel-del-post-copies' ),
				'nothingToRemovePosts' => __( 'No posts to remove right now.', 'etruel-del-post-copies' ),
				/* translators: %s: number of copies. */
				'wouldRemoveN'    => self::plural( _n_noop( '%s copy would be removed', '%s copies would be removed', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'wouldRemoveNPosts' => self::plural( _n_noop( '%s post would be removed', '%s posts would be removed', 'etruel-del-post-copies' ) ),
				'checkingRule'    => __( 'Checking what this rule would remove…', 'etruel-del-post-copies' ),
				'seeList'         => __( 'See the list', 'etruel-del-post-copies' ),
				'reviewInEditor'  => __( 'Review and choose in the editor', 'etruel-del-post-copies' ),
				'close'           => __( 'Close', 'etruel-del-post-copies' ),
				/* translators: %s: rule name. */
				'listTitle'       => __( 'What “%s” would remove', 'etruel-del-post-copies' ),
				'listHelp'        => __( 'One line per group of duplicates: the post that stays and the copies that go.', 'etruel-del-post-copies' ),
				/* translators: 1: ID of the post kept, 2: IDs of the copies removed. */
				'groupLine'       => __( 'Keeps #%1$s · removes %2$s', 'etruel-del-post-copies' ),
				/* translators: %s: number of lines not shown. */
				'andMore'         => __( 'And %s more. The editor shows them all.', 'etruel-del-post-copies' ),
				/* translators: %s: rule name. */
				'lastRunTitle'    => __( 'Last run of “%s”', 'etruel-del-post-copies' ),
				'openHistory'     => __( 'Open the full history', 'etruel-del-post-copies' ),
				/* translators: %s: number of posts. */
				'removedJustNow'  => self::plural( _n_noop( '%s removed, just now', '%s removed, just now', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of files. */
				'filesDeletedN'   => self::plural( _n_noop( '%s file deleted', '%s files deleted', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of files. */
				'filesKeptN'      => self::plural( _n_noop( '%s file kept (another post uses it)', '%s files kept (another post uses them)', 'etruel-del-post-copies' ) ),
				'schedHint'       => __( 'This rule also runs on its schedule. You do not have to clean up now: “Save and close” leaves the copies to the next automatic run.', 'etruel-del-post-copies' ),
				'schedHintPosts'  => __( 'This rule also runs on its schedule. You do not have to clean up now: “Save and close” leaves these posts to the next automatic run.', 'etruel-del-post-copies' ),
				'leaveTitle'      => __( 'Automatic runs do not use the choices you made here', 'etruel-del-post-copies' ),
				/* translators: %s: number of posts. */
				'leaveText'       => self::plural( _n_noop( 'You chose to keep %s post that the rule removes. The next automatic run would remove it.', 'You chose to keep %s posts that the rule removes. The next automatic run would remove them.', 'etruel-del-post-copies' ) ),
				/* translators: %s: number of posts. */
				'leaveProtect'    => self::plural( _n_noop( 'Add %s post to “Never touch these posts” so this rule always keeps it', 'Add these %s posts to “Never touch these posts” so this rule always keeps them', 'etruel-del-post-copies' ) ),
				'modeTrashTitle'  => __( 'The copies go to the Trash', 'etruel-del-post-copies' ),
				'modeTrash'       => __( 'You can restore them from the Trash or from the History of this rule.', 'etruel-del-post-copies' ),
				'modePermTitle'   => __( 'The copies are deleted permanently', 'etruel-del-post-copies' ),
				'modeTrashTitlePosts' => __( 'The posts go to the Trash', 'etruel-del-post-copies' ),
				'modePermTitlePosts'  => __( 'The posts are deleted permanently', 'etruel-del-post-copies' ),
				'modePermanent'   => __( 'Their comments and custom fields are deleted too. This cannot be undone.', 'etruel-del-post-copies' ),
				'modeFiles'       => __( 'Files attached only to them are deleted too.', 'etruel-del-post-copies' ),
				'modeImages'      => __( 'Images found in their text are deleted too.', 'etruel-del-post-copies' ),
				'nextRuns'        => __( 'Next runs:', 'etruel-del-post-copies' ),
				/* translators: %s: number of the time. */
				'timeN'           => __( 'Time %s', 'etruel-del-post-copies' ),
				'schedInvalid'    => __( 'The schedule is not valid. Fix it before saving.', 'etruel-del-post-copies' ),
				'leaveRunning'    => __( 'A clean-up is running. If you leave, it stops after the current batch.', 'etruel-del-post-copies' ),
				'historyEmpty'    => __( 'No runs yet. They appear here after the first clean-up.', 'etruel-del-post-copies' ),
				'when'            => __( 'When', 'etruel-del-post-copies' ),
				'startedBy'       => __( 'Started by', 'etruel-del-post-copies' ),
				'result'          => __( 'Result', 'etruel-del-post-copies' ),
				'removed'         => __( 'Removed', 'etruel-del-post-copies' ),
				'took'            => __( 'Took', 'etruel-del-post-copies' ),
				'rule'            => __( 'Rule', 'etruel-del-post-copies' ),
				'resultOk'        => __( 'Completed', 'etruel-del-post-copies' ),
				'resultEmpty'     => __( 'Nothing to clean up', 'etruel-del-post-copies' ),
				'resultStopped'   => __( 'Stopped', 'etruel-del-post-copies' ),
				/* translators: %s: number of errors. */
				'resultErrors'    => self::plural( _n_noop( '%s error', '%s errors', 'etruel-del-post-copies' ) ),
				'toTrash'         => __( 'to Trash', 'etruel-del-post-copies' ),
				'deletedWord'     => __( 'deleted', 'etruel-del-post-copies' ),
				'inTrash'         => __( 'In Trash', 'etruel-del-post-copies' ),
				'restore'         => __( 'Restore', 'etruel-del-post-copies' ),
				'restored'        => __( 'Restored', 'etruel-del-post-copies' ),
				'emptied'         => __( 'Trash emptied', 'etruel-del-post-copies' ),
				'deleted'         => __( 'Deleted', 'etruel-del-post-copies' ),
				'error'           => __( 'Error', 'etruel-del-post-copies' ),
				/* translators: %s: post ID. */
				'duplicateOf'     => __( 'duplicate of #%s', 'etruel-del-post-copies' ),
				'noItems'         => __( 'The list of posts is only kept for the last 30 runs.', 'etruel-del-post-copies' ),
				'requestFailed'   => __( 'The server did not answer. Check your connection and try again.', 'etruel-del-post-copies' ),
				'seconds'         => __( 's', 'etruel-del-post-copies' ),
			);
		}

		/**
		 * Default values of a new rule: safe ones (F2). The schedule is off.
		 *
		 * @param string  $new_status New status.
		 * @param string  $old_status Old status.
		 * @param WP_Post $post       Post.
		 */
		public static function default_fields( $new_status, $old_status, $post ) {
			if ( 'wpedpcampaign' !== $post->post_type || 'new' !== $old_status ) {
				return;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$fields = apply_filters( 'wpedpc_clean_campaign_fields', array(
				'active'       => 0,
				'movetotrash'  => 1,
				'titledel'     => 1,
				'normalize'    => 1,
				'keeprule'     => 'oldest',
				'allcat'       => 1,
				'cpostypes'    => array( 'post' => 1 ),
				'cposstatuses' => array( 'publish' => 1 ),
				'wpedpc_limit' => 100,
				'period'       => '0 3 * * *',
			) );
			foreach ( $fields as $field => $value ) {
				if ( ! empty( $value ) ) {
					update_post_meta( $post->ID, $field, apply_filters( 'wpedpc_metabox_save_' . $field, $value ) );
				}
			}
		}

		/**
		 * Error of the last schedule read from the form, if any.
		 *
		 * @var WP_Error|null
		 */
		public static $schedule_error = null;

		/**
		 * Sanitizes one field of a cron expression (kept for compatibility).
		 *
		 * @param string $value Field value.
		 * @param int    $min   Not used: WPEDPC_Schedule knows the ranges.
		 * @param int    $max   Not used.
		 * @return string|false Sanitized field, or false when invalid.
		 */
		public static function sanitize_cron_field( $value, $min, $max ) {
			$value = strtolower( trim( (string) $value ) );
			return preg_match( '/^[0-9a-z*\/,-]+$/', $value ) ? $value : false;
		}

		/**
		 * Sanitizes a full 5-field cron expression. Invalid input returns the default.
		 *
		 * @param string $period Cron expression.
		 * @return string
		 */
		public static function sanitize_cron_period( $period ) {
			$clean = WPEDPC_Schedule::validate( $period );
			return is_wp_error( $clean ) ? WPEDPC_Schedule::DEFAULT_PERIOD : $clean;
		}

		/**
		 * Simple schedule read from a cron expression.
		 *
		 * @param string $period Cron expression.
		 * @return array See WPEDPC_Schedule::from_period().
		 */
		public static function schedule_from_period( $period ) {
			return WPEDPC_Schedule::from_period( $period );
		}

		/**
		 * Cron expression built from the schedule fields of the editor.
		 *
		 * @param array $f Fields: sched_mode, sched_every, sched_days, sched_times, sched_mday, period.
		 * @return string|WP_Error
		 */
		public static function period_from_schedule( $f ) {
			return WPEDPC_Schedule::to_period( $f );
		}

		/**
		 * AJAX: live preview of the schedule (text, next runs or the error).
		 */
		public static function ajax_schedule_preview() {
			if ( ! check_ajax_referer( 'wpedpc_review', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'etruel-del-post-copies' ) ), 403 );
			}
			$fields = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated by WPEDPC_Schedule.
			wp_send_json_success( WPEDPC_Schedule::preview( WPEDPC_Schedule::to_period( $fields ) ) );
		}

		/**
		 * array_filter() callback: positive integers only (absint() would turn -3 into 3).
		 *
		 * @param int $id Value.
		 * @return bool
		 */
		public static function is_positive_id( $id ) {
			return $id > 0;
		}

		/**
		 * Keeps only the keys of $values that are in $allowed, with value 1.
		 *
		 * @param mixed $values  Array like array( 'post' => 1 ).
		 * @param array $allowed Registered names.
		 * @return array
		 */
		public static function sanitize_name_keys( $values, $allowed ) {
			$clean = array();
			foreach ( (array) $values as $key => $value ) {
				$key = sanitize_key( $key );
				if ( ! empty( $value ) && in_array( $key, $allowed, true ) ) {
					$clean[ $key ] = 1;
				}
			}
			return $clean;
		}

		/**
		 * Normalizes the rule fields, both from the edit form ($_POST, unslashed)
		 * and from the stored post meta when a WPEDPC_Campaign is loaded in admin.
		 * Every value is sanitized here (S7).
		 *
		 * @param array $postfields Raw fields.
		 * @return array
		 */
		public static function metabox_fields( $postfields = array() ) {
			$postfields = (array) $postfields;

			$fields['active']        = ! empty( $postfields['active'] ) ? 1 : 0;
			$fields['movetotrash']   = ! empty( $postfields['movetotrash'] );
			// Files are only ever deleted together with the post (permanent mode).
			$fields['deletemedia']   = ! $fields['movetotrash'] && ! empty( $postfields['deletemedia'] );
			$fields['delimgcontent'] = ! $fields['movetotrash'] && ! empty( $postfields['delimgcontent'] );

			// Schedule: simple fields from the editor, or the stored cron expression.
			if ( isset( $postfields['sched_mode'] ) ) {
				$period = self::period_from_schedule( $postfields );
				if ( is_wp_error( $period ) ) {
					// Never replace the schedule with something the user did not choose:
					// keep the saved one and tell the user (notice after the redirect).
					self::$schedule_error = $period;
					$post_id              = isset( $postfields['post_ID'] ) ? absint( $postfields['post_ID'] ) : 0;
					$saved                = $post_id ? get_post_meta( $post_id, 'period', true ) : '';
					$period               = $saved ? self::sanitize_cron_period( $saved ) : WPEDPC_Schedule::DEFAULT_PERIOD;
				}
				$fields['period'] = $period;
			} elseif ( ! empty( $postfields['period'] ) && is_string( $postfields['period'] ) ) {
				$fields['period'] = self::sanitize_cron_period( $postfields['period'] );
			} else {
				$fields['period'] = '0 3 * * *';
			}

			// Copies removed per run: 1 to 1000.
			$limit                  = isset( $postfields['wpedpc_limit'] ) ? absint( $postfields['wpedpc_limit'] ) : 0;
			$fields['wpedpc_limit'] = $limit ? min( $limit, 1000 ) : 100;

			// What counts as a duplicate.
			if ( isset( $postfields['wpedpc_match'] ) ) {
				$match                = (string) $postfields['wpedpc_match'];
				$fields['titledel']   = in_array( $match, array( 'title', 'both' ), true ) ? 1 : false;
				$fields['contentdel'] = in_array( $match, array( 'content', 'both' ), true ) ? 1 : false;
			} else {
				$fields['titledel']   = ! empty( $postfields['titledel'] ) ? 1 : false;
				$fields['contentdel'] = ! empty( $postfields['contentdel'] ) ? 1 : false;
			}
			if ( ! $fields['titledel'] && ! $fields['contentdel'] ) {
				$fields['titledel'] = 1;
			}
			$fields['normalize'] = ! empty( $postfields['normalize'] ) ? 1 : 0;
			// Validated by WPEDPC_Finder::rule_type() when used: an add-on type stays
			// stored even while the add-on is inactive.
			$fields['rule_type'] = ( isset( $postfields['rule_type'] ) && is_string( $postfields['rule_type'] ) ) ? sanitize_key( $postfields['rule_type'] ) : '';

			// Which copy stays. "minmax" stays in sync for the Pro add-on and old versions.
			$rules = WPEDPC_Finder::keep_rules();
			if ( isset( $postfields['keeprule'] ) && isset( $rules[ $postfields['keeprule'] ] ) ) {
				$fields['keeprule'] = $postfields['keeprule'];
				$fields['minmax']   = 'newest' === $fields['keeprule'] ? 'MAX' : 'MIN';
			} else {
				$fields['keeprule'] = '';
				$fields['minmax']   = ( isset( $postfields['minmax'] ) && 'MAX' === $postfields['minmax'] ) ? 'MAX' : 'MIN';
			}

			$fields['allcat'] = ! empty( $postfields['allcat'] ) ? 1 : 0;
			if ( isset( $postfields['logs'] ) ) {
				// Logs are written by the plugin; here they are only passed through.
				$fields['logs'] = is_array( $postfields['logs'] ) ? $postfields['logs'] : array();
			}

			if ( isset( $postfields['categories'] ) && is_array( $postfields['categories'] ) ) {
				$categories = $postfields['categories'];
			} elseif ( isset( $postfields['post_category'] ) && is_array( $postfields['post_category'] ) ) {
				$categories = $postfields['post_category'];
			} else {
				$categories = array();
			}
			$fields['categories'] = array_values( array_unique( array_filter( array_map( 'intval', $categories ), array( __CLASS__, 'is_positive_id' ) ) ) );

			// Only registered post types and statuses (their keys reach SQL in the Pro add-on).
			$post_types          = array_diff( get_post_types(), array( 'attachment', 'wpedpcampaign' ) );
			$fields['cpostypes'] = isset( $postfields['cpostypes'] ) ? self::sanitize_name_keys( $postfields['cpostypes'], array_values( $post_types ) ) : array();
			if ( empty( $fields['cpostypes'] ) ) {
				$fields['cpostypes'] = array( 'post' => 1 );
			}
			$fields['cposstatuses'] = isset( $postfields['cposstatuses'] ) ? self::sanitize_name_keys( $postfields['cposstatuses'], array_values( get_post_stati() ) ) : array();
			if ( empty( $fields['cposstatuses'] ) ) {
				$fields['cposstatuses'] = array( 'publish' => 1 );
			}

			if ( isset( $postfields['excluded_ids'] ) && is_scalar( $postfields['excluded_ids'] ) ) {
				$ids                    = array_filter( array_map( 'intval', preg_split( '/[\s,]+/', (string) $postfields['excluded_ids'] ) ), array( __CLASS__, 'is_positive_id' ) );
				$fields['excluded_ids'] = implode( ',', array_unique( $ids ) );
			} else {
				$fields['excluded_ids'] = '';
			}
			if ( isset( $postfields['excluded_posts'] ) && is_array( $postfields['excluded_posts'] ) ) {
				$fields['excluded_posts'] = array_values( array_unique( array_filter( array_map( 'intval', $postfields['excluded_posts'] ), array( __CLASS__, 'is_positive_id' ) ) ) );
			} else {
				$fields['excluded_posts'] = array();
			}

			$fields['schedule'] = edel_post_copies::wpedpc_cron_next( $fields['period'] );

			return apply_filters( 'wpedpc_metabox_fields', $fields );
		}

		/**
		 * Saves the rule.
		 *
		 * @param int     $post_id Post ID.
		 * @param WP_Post $post    Post.
		 * @return void|false
		 */
		public static function meta_box_save( $post_id, $post ) {
			if ( ! isset( $_POST['wpedpc_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpedpc_meta_box_nonce'] ) ), 'wpedpc_save_campaign_' . $post_id ) ) {
				return false;
			}
			if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || isset( $_REQUEST['bulk_edit'] ) ) {
				return false;
			}
			if ( isset( $post->post_type ) && 'revision' === $post->post_type ) {
				return false;
			}
			if ( ! current_user_can( 'manage_options' ) ) {
				return false;
			}
			$fields = apply_filters( 'wpedpc_clean_campaign_fields', wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized by metabox_fields().
			unset( $fields['logs'] ); // Never written from the form.
			$fields = apply_filters( 'wpedpc_before_save', $fields );

			foreach ( $fields as $field => $value ) {
				if ( ! empty( $value ) ) {
					update_post_meta( $post_id, $field, apply_filters( 'wpedpc_metabox_save_' . $field, $value ) );
				} else {
					delete_post_meta( $post_id, $field );
				}
			}
			do_action( 'wpedpc_save_campaign', $post_id, $post );
		}

		/**
		 * "Scan": saves the rule if it changed, then opens the Review step.
		 *
		 * @param string $location Redirect URL.
		 * @param int    $post_id  Post ID.
		 * @return string
		 */
		public static function redirect_after_save( $location, $post_id ) {
			if ( 'wpedpcampaign' !== get_post_type( $post_id ) ) {
				return $location;
			}
			$next = isset( $_POST['wpedpc_next'] ) ? sanitize_key( wp_unslash( $_POST['wpedpc_next'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- core verified the edit form.
			if ( self::$schedule_error ) {
				// Stay on the rule so the schedule can be fixed.
				return remove_query_arg( 'wpedpc_step', add_query_arg( 'wpedpc_sched_error', rawurlencode( self::$schedule_error->get_error_code() ), $location ) );
			}
			if ( 'review' === $next ) {
				$location = add_query_arg( 'wpedpc_step', 'review', $location );
			}
			if ( 'list' === $next ) {
				// "Save and close": back to the list of rules, which shows the next run.
				$location = add_query_arg( array( 'post_type' => 'wpedpcampaign', 'wpedpc_saved' => (int) $post_id ), admin_url( 'edit.php' ) );
			}
			return $location;
		}

		/**
		 * Notice on the list of rules after "Save and close".
		 */
		public static function saved_notice() {
			$screen = get_current_screen();
			if ( ! $screen || 'edit-wpedpcampaign' !== $screen->id || empty( $_GET['wpedpc_saved'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only shows a message.
				return;
			}
			$id = absint( $_GET['wpedpc_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification -- only shows a message.
			if ( 'wpedpcampaign' !== get_post_type( $id ) ) {
				return;
			}
			$c    = new WPEDPC_Campaign( $id );
			$name = get_the_title( $id );
			if ( ! empty( $c->active ) && ! empty( $c->schedule ) ) {
				/* translators: 1: rule name, 2: date and time of the next run. */
				$text = sprintf( __( 'Rule “%1$s” saved. Next automatic run: %2$s.', 'etruel-del-post-copies' ), $name, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $c->schedule ) );
			} else {
				/* translators: %s: rule name. */
				$text = sprintf( __( 'Rule “%s” saved. It runs only when you start it.', 'etruel-del-post-copies' ), $name );
			}
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}

		/**
		 * Status chip shown next to the rule name.
		 *
		 * @param WPEDPC_Campaign $campaign Rule.
		 * @return array { class, text }
		 */
		public static function status_chip( $campaign ) {
			if ( ! empty( $campaign->active ) && ! empty( $campaign->schedule ) ) {
				return array(
					'class' => 'is-scheduled',
					/* translators: %s: date and time of the next run. */
					'text'  => sprintf( __( 'Scheduled, next run %s', 'etruel-del-post-copies' ), wp_date( 'D H:i', (int) $campaign->schedule ) ),
				);
			}
			return array( 'class' => 'is-manual', 'text' => __( 'Runs when you start it', 'etruel-del-post-copies' ) );
		}

		/**
		 * The 3-step editor, printed right after the title field.
		 *
		 * @param WP_Post $post Post.
		 */
		public static function render_editor( $post ) {
			if ( 'wpedpcampaign' !== $post->post_type || ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$c       = new WPEDPC_Campaign( $post->ID );
			$is_new  = 'auto-draft' === $post->post_status;
			$chip    = self::status_chip( $c );
			$match   = ( ! empty( $c->titledel ) && ! empty( $c->contentdel ) ) ? 'both' : ( ! empty( $c->contentdel ) ? 'content' : 'title' );
			$keep    = WPEDPC_Finder::campaign_keep_rule( $c );
			$keep    = 'MAX' === $keep ? 'newest' : ( 'MIN' === $keep ? 'oldest' : $keep );
			$sched   = self::schedule_from_period( $c->period ? $c->period : WPEDPC_Schedule::DEFAULT_PERIOD );
			$types   = array_keys( array_filter( (array) $c->cpostypes ) );
			$stati   = array_keys( array_filter( (array) $c->cposstatuses ) );
			// Rule type: cards of other types start hidden (wpedpc-admin.js switches them).
			$rule_types  = WPEDPC_Finder::rule_types();
			$rule_type   = WPEDPC_Finder::rule_type( $c );
			$unavailable = 'unavailable' === $rule_type;
			if ( $unavailable ) {
				$rule_type = 'duplicates'; // Shown as a duplicates rule, with a warning.
			}
			$dup_hidden = 'duplicates' === $rule_type ? '' : ' hidden';
			$oth_hidden = 'duplicates' === $rule_type ? ' hidden' : '';
			$name    = $is_new ? '' : $post->post_title;

			wp_nonce_field( 'wpedpc_save_campaign_' . $post->ID, 'wpedpc_meta_box_nonce' );
			?>
			<input type="hidden" name="wpedpc_next" id="wpedpc_next" value="">
			<div class="wpedpc-head">
				<p class="wpedpc-crumbs"><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpedpcampaign' ) ); ?>"><?php esc_html_e( 'Rules', 'etruel-del-post-copies' ); ?></a> / <span class="wpedpc-crumb-name"><?php echo esc_html( $name ? $name : __( 'New rule', 'etruel-del-post-copies' ) ); ?></span></p>
				<div class="wpedpc-title-row">
					<h2 class="wpedpc-rule-title"><?php echo esc_html( $name ? $name : __( 'New rule', 'etruel-del-post-copies' ) ); ?></h2>
					<?php if ( ! $is_new ) : ?>
						<span class="wpedpc-chip <?php echo esc_attr( $chip['class'] ); ?>"><?php echo esc_html( $chip['text'] ); ?></span>
					<?php endif; ?>
				</div>
				<nav class="nav-tab-wrapper wpedpc-tabs" aria-label="<?php esc_attr_e( 'Rule sections', 'etruel-del-post-copies' ); ?>">
					<a href="#rule" class="nav-tab nav-tab-active" data-tab="rule" aria-current="page"><?php esc_html_e( 'Rule', 'etruel-del-post-copies' ); ?></a>
					<?php if ( ! $is_new ) : ?>
						<a href="#history" class="nav-tab" data-tab="history"><?php esc_html_e( 'History', 'etruel-del-post-copies' ); ?></a>
					<?php endif; ?>
				</nav>
			</div>

			<div class="wpedpc-tab-panel" data-panel="rule">
				<ol class="wpedpc-stepper" aria-label="<?php esc_attr_e( 'Steps', 'etruel-del-post-copies' ); ?>">
					<li data-step="1" class="is-current"><span class="wpedpc-step-num">1</span><span class="wpedpc-step-label"><span data-rule-type="duplicates"<?php echo $dup_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>><?php esc_html_e( 'What to compare', 'etruel-del-post-copies' ); ?></span><span data-rule-type="other"<?php echo $oth_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>><?php esc_html_e( 'What to remove', 'etruel-del-post-copies' ); ?></span></span></li>
					<li data-step="2"><span class="wpedpc-step-num">2</span><span class="wpedpc-step-label"><?php esc_html_e( 'Review', 'etruel-del-post-copies' ); ?></span></li>
					<li data-step="3"><span class="wpedpc-step-num">3</span><span class="wpedpc-step-label"><?php esc_html_e( 'Clean up', 'etruel-del-post-copies' ); ?></span></li>
				</ol>
				<div class="wpedpc-live screen-reader-text" aria-live="polite"></div>

				<!-- Step 1 -->
				<section class="wpedpc-step" data-step="1" aria-label="<?php esc_attr_e( 'Step 1: What to compare', 'etruel-del-post-copies' ); ?>">
					<div class="wpedpc-card">
						<h3><label for="title"><?php esc_html_e( 'Rule name', 'etruel-del-post-copies' ); ?></label></h3>
						<div class="wpedpc-title-slot"></div>
						<p class="description"><?php esc_html_e( 'Only you see this name. Pick something that says what the rule cleans.', 'etruel-del-post-copies' ); ?></p>
					</div>

					<?php if ( $unavailable ) : ?>
						<div class="notice notice-warning inline wpedpc-notice"><p><?php esc_html_e( 'This rule was made with an add-on that is not active (for example, WP Delete Post Copies PRO), so it removes nothing for now. Activate the add-on to use it as it was. If you save it here, it becomes a duplicates rule.', 'etruel-del-post-copies' ); ?></p></div>
					<?php endif; ?>
					<?php if ( count( $rule_types ) > 1 ) : ?>
						<div class="wpedpc-card wpedpc-rule-types">
							<fieldset>
								<legend><h3><?php esc_html_e( 'What should this rule remove?', 'etruel-del-post-copies' ); ?></h3></legend>
								<div class="wpedpc-type-list">
									<?php foreach ( $rule_types as $key => $type ) : ?>
										<label class="wpedpc-option">
											<input type="radio" name="rule_type" value="<?php echo esc_attr( $key ); ?>" <?php checked( $rule_type, $key ); ?>>
											<span class="wpedpc-option-title"><?php echo esc_html( $type['label'] ); ?></span>
											<span class="wpedpc-option-desc"><?php echo esc_html( $type['description'] ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</fieldset>
						</div>
					<?php else : ?>
						<input type="hidden" name="rule_type" value="duplicates">
					<?php endif; ?>
					<?php
					/**
					 * Fields of add-on rule types, right after the type card. Print
					 * cards with data-rule-type="<type>" and the hidden attribute when
					 * $rule_type is another type.
					 *
					 * @param WPEDPC_Campaign $c         Rule.
					 * @param string          $rule_type Current type.
					 */
					do_action( 'wpedpc_rule_type_fields', $c, $rule_type );
					?>

					<div class="wpedpc-card">
						<h3><?php esc_html_e( 'Where to look', 'etruel-del-post-copies' ); ?></h3>
						<?php self::render_types( $types ); ?>
						<?php self::render_statuses( $stati ); ?>
						<?php self::render_categories( $c ); ?>
					</div>

					<div class="wpedpc-card" data-rule-type="duplicates"<?php echo $dup_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>>
						<fieldset>
							<legend><h3><?php esc_html_e( 'What counts as a duplicate', 'etruel-del-post-copies' ); ?></h3></legend>
							<div class="wpedpc-match">
								<?php
								$options = array(
									'title'   => array( __( 'Same title', 'etruel-del-post-copies' ), __( 'Posts with the same title, even if the text differs. The most common case with feeds.', 'etruel-del-post-copies' ) ),
									'content' => array( __( 'Same content', 'etruel-del-post-copies' ), __( 'Posts with exactly the same text, even with different titles.', 'etruel-del-post-copies' ) ),
									'both'    => array( __( 'Same title and content', 'etruel-del-post-copies' ), __( 'Only exact copies. The safest choice.', 'etruel-del-post-copies' ) ),
								);
								foreach ( $options as $value => $o ) :
									?>
									<label class="wpedpc-option">
										<input type="radio" name="wpedpc_match" value="<?php echo esc_attr( $value ); ?>" <?php checked( $match, $value ); ?>>
										<span class="wpedpc-option-title"><?php echo esc_html( $o[0] ); ?></span>
										<span class="wpedpc-option-desc"><?php echo esc_html( $o[1] ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</fieldset>
						<label class="wpedpc-check"><input type="checkbox" name="normalize" value="1" <?php checked( ! empty( $c->normalize ) ); ?>> <?php esc_html_e( 'Ignore capitalization and extra spaces', 'etruel-del-post-copies' ); ?></label>
					</div>

					<div class="wpedpc-card" data-rule-type="duplicates"<?php echo $dup_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>>
						<h3><label for="wpedpc-keeprule"><?php esc_html_e( 'Which copy stays', 'etruel-del-post-copies' ); ?></label></h3>
						<select name="keeprule" id="wpedpc-keeprule">
							<?php foreach ( WPEDPC_Finder::keep_rules() as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $keep, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'You can still pick a different copy in any group when you review the results.', 'etruel-del-post-copies' ); ?></p>
					</div>

					<div class="wpedpc-card">
						<h3><label for="excluded_posts"><?php esc_html_e( 'Never touch these posts', 'etruel-del-post-copies' ); ?></label></h3>
						<?php self::render_excluded( $c ); ?>
					</div>

					<div class="wpedpc-card" id="wpedpc-cleanup-card">
						<fieldset>
							<legend><h3><span data-rule-type="duplicates"<?php echo $dup_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>><?php esc_html_e( 'What happens to the copies', 'etruel-del-post-copies' ); ?></span><span data-rule-type="other"<?php echo $oth_hidden; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed string. ?>><?php esc_html_e( 'What happens to the removed posts', 'etruel-del-post-copies' ); ?></span></h3></legend>
							<p class="description"><?php esc_html_e( 'Used when you clean up from step 3 and by the automatic runs of this rule.', 'etruel-del-post-copies' ); ?></p>
							<label class="wpedpc-option">
								<input type="radio" name="movetotrash" value="1" <?php checked( ! empty( $c->movetotrash ) ); ?>>
								<span class="wpedpc-option-title"><?php esc_html_e( 'Move to Trash', 'etruel-del-post-copies' ); ?> <span class="wpedpc-badge"><?php esc_html_e( 'Recommended', 'etruel-del-post-copies' ); ?></span></span>
								<span class="wpedpc-option-desc"><?php esc_html_e( 'You can restore them from the Trash or from the History of this rule. WordPress empties the Trash after 30 days.', 'etruel-del-post-copies' ); ?></span>
							</label>
							<label class="wpedpc-option is-danger">
								<input type="radio" name="movetotrash" value="0" <?php checked( empty( $c->movetotrash ) ); ?>>
								<span class="wpedpc-option-title"><?php esc_html_e( 'Delete permanently', 'etruel-del-post-copies' ); ?></span>
								<span class="wpedpc-option-desc"><?php esc_html_e( 'The posts, their comments and custom fields are erased. This cannot be undone.', 'etruel-del-post-copies' ); ?></span>
							</label>
						</fieldset>
					</div>
					<div class="wpedpc-card wpedpc-files">
						<fieldset>
							<legend><h3><?php esc_html_e( 'Attached files', 'etruel-del-post-copies' ); ?></h3></legend>
							<label class="wpedpc-option">
								<input type="radio" name="deletemedia" value="0" <?php checked( empty( $c->deletemedia ) ); ?>>
								<span class="wpedpc-option-title"><?php esc_html_e( 'Keep files', 'etruel-del-post-copies' ); ?></span>
								<span class="wpedpc-option-desc"><?php esc_html_e( 'Images and documents stay in the Media Library.', 'etruel-del-post-copies' ); ?></span>
							</label>
							<label class="wpedpc-option is-danger">
								<input type="radio" name="deletemedia" value="1" <?php checked( ! empty( $c->deletemedia ) ); ?>>
								<span class="wpedpc-option-title"><?php esc_html_e( 'Delete files attached only to the removed posts', 'etruel-del-post-copies' ); ?></span>
								<span class="wpedpc-option-desc"><?php esc_html_e( 'Only with “Delete permanently”. Files also used by a kept post are never deleted.', 'etruel-del-post-copies' ); ?></span>
							</label>
						</fieldset>
						<details class="wpedpc-advanced">
							<summary><?php esc_html_e( 'Advanced', 'etruel-del-post-copies' ); ?></summary>
							<label class="wpedpc-check"><input type="checkbox" name="delimgcontent" value="1" <?php checked( ! empty( $c->delimgcontent ) ); ?>> <?php esc_html_e( 'Also delete images found in the text of the removed posts', 'etruel-del-post-copies' ); ?></label>
							<p class="description"><?php esc_html_e( 'Only with “Delete permanently”, only files inside your uploads folder, and only if no other post uses them.', 'etruel-del-post-copies' ); ?></p>
						</details>
					</div>
					<p class="wpedpc-back-clean" hidden><button type="button" class="button" data-action="back-clean"><?php esc_html_e( 'Back to Clean up', 'etruel-del-post-copies' ); ?></button></p>

					<div class="wpedpc-card">
						<?php self::render_schedule( $c, $sched ); ?>
					</div>

					<div class="wpedpc-card wpedpc-pro-slot" hidden>
						<h3><?php esc_html_e( 'Delete by date (PRO)', 'etruel-del-post-copies' ); ?></h3>
						<div class="wpedpc-pro-boxes"></div>
					</div>

					<div class="wpedpc-footer">
						<span class="wpedpc-save-state"><span class="wpedpc-dot" aria-hidden="true"></span><span class="wpedpc-save-text"><?php echo $is_new ? esc_html__( 'Not saved yet', 'etruel-del-post-copies' ) : esc_html__( 'All changes saved', 'etruel-del-post-copies' ); ?></span></span>
						<span class="wpedpc-footer-actions">
							<button type="button" class="button" data-action="save"><?php esc_html_e( 'Save', 'etruel-del-post-copies' ); ?></button>
							<button type="button" class="button button-primary" data-action="save-scan"><?php esc_html_e( 'Scan', 'etruel-del-post-copies' ); ?></button>
						</span>
					</div>
				</section>

				<!-- Step 2 (filled by wpedpc-admin.js) -->
				<section class="wpedpc-step" data-step="2" hidden aria-label="<?php esc_attr_e( 'Step 2: Review', 'etruel-del-post-copies' ); ?>">
					<div class="wpedpc-review"></div>
				</section>

				<!-- Step 3 -->
				<section class="wpedpc-step" data-step="3" hidden aria-label="<?php esc_attr_e( 'Step 3: Clean up', 'etruel-del-post-copies' ); ?>">
					<div class="wpedpc-cleanup-options">
						<div class="wpedpc-card wpedpc-cleanup-summary">
							<h3><?php esc_html_e( 'Ready to clean up', 'etruel-del-post-copies' ); ?></h3>
							<div class="wpedpc-numbers wpedpc-cleanup-numbers"></div>
							<div class="wpedpc-cleanup-mode-box">
								<div>
									<p class="wpedpc-cleanup-mode"></p>
									<p class="wpedpc-cleanup-mode-desc"></p>
								</div>
								<button type="button" class="button" data-action="change-cleanup"><?php esc_html_e( 'Change', 'etruel-del-post-copies' ); ?></button>
							</div>
							<p class="description wpedpc-now-note"><?php esc_html_e( 'The button below removes the selected posts right away. It does not wait for the automatic schedule and does not change it.', 'etruel-del-post-copies' ); ?></p>
						</div>
						<div class="wpedpc-footer">
							<button type="button" class="button" data-action="back-review"><?php esc_html_e( 'Back', 'etruel-del-post-copies' ); ?></button>
							<span class="wpedpc-footer-actions">
								<button type="button" class="button" data-action="save-close"><?php esc_html_e( 'Save and close', 'etruel-del-post-copies' ); ?></button>
								<button type="button" class="button button-primary" data-action="clean"><?php esc_html_e( 'Clean up now', 'etruel-del-post-copies' ); ?></button>
							</span>
						</div>
					</div>
					<div class="wpedpc-run" hidden></div>
				</section>
			</div>

			<div class="wpedpc-tab-panel" data-panel="history" hidden>
				<div class="wpedpc-history"></div>
			</div>

			<div class="wpedpc-modal" hidden>
				<div class="wpedpc-modal-box" role="dialog" aria-modal="true" aria-labelledby="wpedpc-modal-title" aria-describedby="wpedpc-modal-body">
					<div class="wpedpc-modal-head">
						<span class="wpedpc-modal-icon" aria-hidden="true">!</span>
						<h2 id="wpedpc-modal-title"></h2>
					</div>
					<div class="wpedpc-modal-body" id="wpedpc-modal-body"></div>
					<p class="wpedpc-confirm-field"><label for="wpedpc-confirm" class="wpedpc-confirm-label"></label><input type="text" id="wpedpc-confirm" inputmode="numeric" autocomplete="off"></p>
					<div class="wpedpc-modal-actions">
						<button type="button" class="button" data-action="modal-cancel"><?php esc_html_e( 'Cancel', 'etruel-del-post-copies' ); ?></button>
						<button type="button" class="button wpedpc-button-danger" data-action="modal-ok" disabled></button>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * Post type chips (F14: internal types hidden by default).
		 *
		 * @param string[] $selected Selected types.
		 */
		public static function render_types( $selected ) {
			$all      = get_post_types( array(), 'objects' );
			$public   = array();
			$internal = array();
			foreach ( $all as $name => $obj ) {
				if ( in_array( $name, array( 'attachment', 'wpedpcampaign' ), true ) ) {
					continue;
				}
				if ( $obj->public ) {
					$public[ $name ] = $obj;
				} else {
					$internal[ $name ] = $obj;
				}
			}
			$show_internal = (bool) array_intersect( $selected, array_keys( $internal ) );
			echo '<fieldset class="wpedpc-field"><legend>' . esc_html__( 'Post types', 'etruel-del-post-copies' ) . '</legend><div class="wpedpc-chips">';
			foreach ( $public as $name => $obj ) {
				self::chip( 'cpostypes[' . $name . ']', $obj->labels->name, in_array( $name, $selected, true ), self::count_published( $name ) );
			}
			echo '</div>';
			echo '<details class="wpedpc-internal"' . ( $show_internal ? ' open' : '' ) . '><summary>' . esc_html__( 'Show internal types', 'etruel-del-post-copies' ) . '</summary>';
			echo '<p class="wpedpc-warn">' . esc_html__( 'Removing copies of these can break menus, templates or other plugins. Use them only if you know what they are.', 'etruel-del-post-copies' ) . '</p><div class="wpedpc-chips">';
			foreach ( $internal as $name => $obj ) {
				self::chip( 'cpostypes[' . $name . ']', $obj->labels->name . ' (' . $name . ')', in_array( $name, $selected, true ), null );
			}
			echo '</div></details></fieldset>';
		}

		/**
		 * Published posts of a type, for the chip counter.
		 *
		 * @param string $type Post type.
		 * @return int
		 */
		private static function count_published( $type ) {
			$counts = wp_count_posts( $type );
			return isset( $counts->publish ) ? (int) $counts->publish : 0;
		}

		/**
		 * One selectable chip.
		 *
		 * @param string   $name    Input name.
		 * @param string   $label   Label.
		 * @param bool     $checked Checked.
		 * @param int|null $count   Counter or null.
		 */
		private static function chip( $name, $label, $checked, $count ) {
			printf(
				'<label class="wpedpc-chip-select"><input type="checkbox" name="%1$s" value="1" %2$s> %3$s%4$s</label>',
				esc_attr( $name ),
				checked( $checked, true, false ),
				esc_html( $label ),
				null === $count ? '' : ' <span class="wpedpc-count">' . esc_html( number_format_i18n( $count ) ) . '</span>'
			);
		}

		/**
		 * Status chips: Published first, the rest behind "More statuses".
		 *
		 * @param string[] $selected Selected statuses.
		 */
		public static function render_statuses( $selected ) {
			$stati = get_post_stati( array( 'internal' => false ), 'objects' );
			unset( $stati['publish'], $stati['trash'], $stati['auto-draft'], $stati['inherit'] );
			foreach ( $selected as $name ) {
				// Keep showing statuses an old rule uses, even internal ones.
				$obj = get_post_status_object( $name );
				if ( $obj && 'publish' !== $name && ! isset( $stati[ $name ] ) ) {
					$stati[ $name ] = $obj;
				}
			}
			$more_open = (bool) array_diff( $selected, array( 'publish' ) );
			echo '<fieldset class="wpedpc-field"><legend>' . esc_html__( 'Post status', 'etruel-del-post-copies' ) . '</legend><div class="wpedpc-chips">';
			self::chip( 'cposstatuses[publish]', __( 'Published', 'etruel-del-post-copies' ), in_array( 'publish', $selected, true ), null );
			echo '</div><details' . ( $more_open ? ' open' : '' ) . '><summary>' . esc_html__( 'More statuses', 'etruel-del-post-copies' ) . '</summary><div class="wpedpc-chips">';
			foreach ( $stati as $name => $obj ) {
				self::chip( 'cposstatuses[' . $name . ']', $obj->label, in_array( $name, $selected, true ), null );
			}
			echo '</div></details></fieldset>';
		}

		/**
		 * Categories: all of them, or only some (no more inverted "Ignore Categories").
		 *
		 * @param WPEDPC_Campaign $c Rule.
		 */
		public static function render_categories( $c ) {
			$all = ! empty( $c->allcat );
			?>
			<fieldset class="wpedpc-field wpedpc-cats">
				<legend><?php esc_html_e( 'Categories', 'etruel-del-post-copies' ); ?></legend>
				<label class="wpedpc-check"><input type="radio" name="allcat" value="1" <?php checked( $all ); ?>> <?php esc_html_e( 'All categories', 'etruel-del-post-copies' ); ?></label>
				<label class="wpedpc-check"><input type="radio" name="allcat" value="0" <?php checked( ! $all ); ?>> <?php esc_html_e( 'Only posts in these categories', 'etruel-del-post-copies' ); ?></label>
				<div class="wpedpc-cat-list" <?php echo $all ? 'hidden' : ''; ?>>
					<ul>
						<?php
						wp_terms_checklist( 0, array(
							'selected_cats' => (array) $c->categories,
							'taxonomy'      => 'category',
							'checked_ontop' => false,
						) );
						?>
					</ul>
				</div>
			</fieldset>
			<?php
		}

		/**
		 * Protected posts: one search by title, plus IDs under "Advanced".
		 *
		 * @param WPEDPC_Campaign $c Rule.
		 */
		public static function render_excluded( $c ) {
			echo '<select id="excluded_posts" name="excluded_posts[]" multiple="multiple" class="wpedpc-select2" data-placeholder="' . esc_attr__( 'Search posts by title', 'etruel-del-post-copies' ) . '">';
			foreach ( (array) $c->excluded_posts as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					printf( '<option value="%1$d" selected="selected">%2$s</option>', (int) $id, esc_html( '#' . $id . ' ' . get_the_title( $id ) ) );
				}
			}
			echo '</select>';
			echo '<p class="description">' . wp_kses_post( sprintf(
				/* translators: %s: link to the Settings screen. */
				__( 'These posts are never removed by this rule. Posts protected in %s are skipped by every rule, and so are the front page, the posts page and the privacy policy page.', 'etruel-del-post-copies' ),
				'<a href="' . esc_url( admin_url( 'edit.php?post_type=wpedpcampaign&page=edpc_options' ) ) . '">' . esc_html__( 'Settings', 'etruel-del-post-copies' ) . '</a>'
			) ) . '</p>';
			echo '<details class="wpedpc-advanced"' . ( $c->excluded_ids ? ' open' : '' ) . '><summary>' . esc_html__( 'Advanced: protect by ID', 'etruel-del-post-copies' ) . '</summary>';
			echo '<label for="wpedpc-excluded-ids">' . esc_html__( 'Post IDs separated by commas', 'etruel-del-post-copies' ) . '</label><br>';
			echo '<input type="text" id="wpedpc-excluded-ids" class="regular-text" name="excluded_ids" value="' . esc_attr( $c->excluded_ids ) . '" inputmode="numeric"></details>';
		}

		/**
		 * Simple schedule (F8) with the raw cron expression as a fallback.
		 *
		 * @param WPEDPC_Campaign $c     Rule.
		 * @param array           $sched Result of schedule_from_period().
		 */
		public static function render_schedule( $c, $sched ) {
			global $wp_locale;
			$active  = ! empty( $c->active );
			$period  = $c->period ? $c->period : WPEDPC_Schedule::DEFAULT_PERIOD;
			$times   = $sched['times'] ? $sched['times'] : array( '03:00' );
			$tz      = wp_timezone_string();
			$sched_e = isset( $_GET['wpedpc_sched_error'] ); // phpcs:ignore WordPress.Security.NonceVerification -- only shows a notice.
			?>
			<div class="wpedpc-schedule-head">
				<h3 id="wpedpc-sched-title"><?php esc_html_e( 'Run automatically', 'etruel-del-post-copies' ); ?></h3>
				<label class="wpedpc-switch">
					<input type="checkbox" name="active" value="1" <?php checked( $active ); ?> aria-labelledby="wpedpc-sched-title" role="switch">
					<span class="wpedpc-switch-ui" aria-hidden="true"></span>
				</label>
			</div>
			<p class="description"><?php esc_html_e( 'Optional. Automatic runs skip the review step and do what you chose above for the removed posts.', 'etruel-del-post-copies' ); ?></p>
			<?php if ( $sched_e ) : ?>
				<div class="notice notice-error inline wpedpc-notice" role="alert"><p><?php esc_html_e( 'The new schedule was not valid, so it was not saved. The rule keeps its previous schedule, shown below.', 'etruel-del-post-copies' ); ?></p></div>
			<?php endif; ?>
			<div class="wpedpc-schedule" <?php echo $active ? '' : 'hidden'; ?>>
				<p class="wpedpc-inline">
					<label for="wpedpc-sched-mode" class="wpedpc-sched-label"><?php esc_html_e( 'How often', 'etruel-del-post-copies' ); ?></label>
					<select name="sched_mode" id="wpedpc-sched-mode">
						<option value="interval" <?php selected( $sched['mode'], 'interval' ); ?>><?php esc_html_e( 'At regular intervals', 'etruel-del-post-copies' ); ?></option>
						<option value="days" <?php selected( $sched['mode'], 'days' ); ?>><?php esc_html_e( 'On certain days of the week', 'etruel-del-post-copies' ); ?></option>
						<option value="month" <?php selected( $sched['mode'], 'month' ); ?>><?php esc_html_e( 'Once a month', 'etruel-del-post-copies' ); ?></option>
						<option value="custom" <?php selected( $sched['mode'], 'custom' ); ?>><?php esc_html_e( 'Advanced: cron expression', 'etruel-del-post-copies' ); ?></option>
					</select>
					<span class="wpedpc-sched-part" data-modes="interval">
						<label for="wpedpc-sched-every" class="screen-reader-text"><?php esc_html_e( 'Interval', 'etruel-del-post-copies' ); ?></label>
						<select name="sched_every" id="wpedpc-sched-every">
							<?php foreach ( array_keys( WPEDPC_Schedule::intervals() ) as $key ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $sched['every'], $key ); ?>><?php echo esc_html( WPEDPC_Schedule::interval_label( $key ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</span>
					<span class="wpedpc-sched-part" data-modes="month">
						<label for="wpedpc-sched-mday"><?php esc_html_e( 'on day', 'etruel-del-post-copies' ); ?></label>
						<select name="sched_mday" id="wpedpc-sched-mday">
							<?php for ( $d = 1; $d <= 28; $d++ ) : ?>
								<option value="<?php echo (int) $d; ?>" <?php selected( (int) $sched['mday'], $d ); ?>><?php echo (int) $d; ?></option>
							<?php endfor; ?>
						</select>
						<?php esc_html_e( 'of every month', 'etruel-del-post-copies' ); ?>
					</span>
				</p>
				<fieldset class="wpedpc-sched-part wpedpc-days" data-modes="days">
					<legend class="wpedpc-sched-label"><?php esc_html_e( 'Days', 'etruel-del-post-copies' ); ?></legend>
					<span class="wpedpc-day-list">
						<?php foreach ( WPEDPC_Schedule::week_order() as $d ) : ?>
							<label class="wpedpc-day"><input type="checkbox" name="sched_days[]" value="<?php echo (int) $d; ?>" <?php checked( in_array( $d, $sched['days'], true ) ); ?>><span title="<?php echo esc_attr( $wp_locale->get_weekday( $d ) ); ?>"><?php echo esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $d ) ) ); ?></span></label>
						<?php endforeach; ?>
					</span>
					<span class="wpedpc-day-presets">
						<button type="button" class="button-link" data-days="0,1,2,3,4,5,6"><?php esc_html_e( 'Every day', 'etruel-del-post-copies' ); ?></button>
						<button type="button" class="button-link" data-days="1,2,3,4,5"><?php esc_html_e( 'Weekdays', 'etruel-del-post-copies' ); ?></button>
						<button type="button" class="button-link" data-days="0,6"><?php esc_html_e( 'Weekends', 'etruel-del-post-copies' ); ?></button>
					</span>
				</fieldset>
				<div class="wpedpc-sched-part wpedpc-times" data-modes="days month" role="group" aria-labelledby="wpedpc-times-label">
					<span id="wpedpc-times-label" class="wpedpc-sched-label"><?php echo esc_html_x( 'At', 'time of the day', 'etruel-del-post-copies' ); ?></span>
					<span class="wpedpc-time-list">
						<?php foreach ( $times as $i => $time ) : ?>
							<span class="wpedpc-time">
								<input type="time" name="sched_times[]" value="<?php echo esc_attr( $time ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: number of the time. */ __( 'Time %s', 'etruel-del-post-copies' ), $i + 1 ) ); ?>">
								<button type="button" class="button-link wpedpc-time-remove" aria-label="<?php esc_attr_e( 'Remove this time', 'etruel-del-post-copies' ); ?>" <?php echo count( $times ) > 1 ? '' : 'hidden'; ?>>&times;</button>
							</span>
						<?php endforeach; ?>
					</span>
					<button type="button" class="button-link" data-action="add-time" <?php echo count( $times ) >= WPEDPC_Schedule::MAX_TIMES ? 'hidden' : ''; ?>><?php esc_html_e( '+ Add a time', 'etruel-del-post-copies' ); ?></button>
				</div>
				<div class="wpedpc-sched-part wpedpc-cron" data-modes="custom">
					<label for="wpedpc-period" class="wpedpc-sched-label"><?php esc_html_e( 'Cron expression', 'etruel-del-post-copies' ); ?></label>
					<input type="text" name="period" id="wpedpc-period" value="<?php echo esc_attr( $period ); ?>" class="code regular-text" spellcheck="false" autocomplete="off" aria-describedby="wpedpc-period-help wpedpc-sched-preview">
					<p id="wpedpc-period-help" class="description">
						<?php
						echo wp_kses(
							/* translators: 1, 2: examples of cron expressions. */
							sprintf( __( 'Five parts separated by spaces: minute, hour, day of the month, month and day of the week. For example, %1$s runs every Monday at 02:30 and %2$s runs on the 1st and 15th of every month at 06:00.', 'etruel-del-post-copies' ), '<code>30 2 * * 1</code>', '<code>0 6 1,15 * *</code>' ),
							array( 'code' => array() )
						);
						?>
					</p>
				</div>
				<div class="wpedpc-sched-preview" id="wpedpc-sched-preview" aria-live="polite"><?php self::render_schedule_preview( WPEDPC_Schedule::preview( WPEDPC_Schedule::validate( $period ) ) ); ?></div>
				<p class="description wpedpc-sched-tz">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: time zone name; 2: link to Settings > General. */
							__( 'Times use the site time zone (%1$s). %2$s', 'etruel-del-post-copies' ),
							esc_html( $tz ),
							'<a href="' . esc_url( admin_url( 'options-general.php#timezone_string' ) ) . '">' . esc_html__( 'Change it', 'etruel-del-post-copies' ) . '</a>'
						),
						array( 'a' => array( 'href' => array() ) )
					);
					?>
				</p>
				<p class="wpedpc-inline">
					<label for="wpedpc-limit" class="wpedpc-sched-label"><?php esc_html_e( 'Up to', 'etruel-del-post-copies' ); ?></label>
					<input type="number" name="wpedpc_limit" id="wpedpc-limit" min="1" max="1000" value="<?php echo (int) ( $c->wpedpc_limit ? $c->wpedpc_limit : 100 ); ?>" class="small-text">
					<?php esc_html_e( 'copies per run', 'etruel-del-post-copies' ); ?>
				</p>
			</div>
			<?php
		}

		/**
		 * Preview box of the schedule: plain text, next runs, notes or the error.
		 * The JS builds the same markup after each change.
		 *
		 * @param array $data WPEDPC_Schedule::preview() result.
		 */
		public static function render_schedule_preview( $data ) {
			if ( empty( $data['valid'] ) ) {
				echo '<p class="wpedpc-sched-error">' . esc_html( $data['message'] ) . '</p>';
				return;
			}
			echo '<p class="wpedpc-sched-summary">' . esc_html( $data['summary'] ) . '</p>';
			if ( $data['next'] ) {
				echo '<p class="wpedpc-sched-next-title">' . esc_html__( 'Next runs:', 'etruel-del-post-copies' ) . '</p><ul class="wpedpc-sched-next">';
				foreach ( $data['next'] as $when ) {
					echo '<li>' . esc_html( $when ) . '</li>';
				}
				echo '</ul>';
			}
			foreach ( $data['notes'] as $note ) {
				echo '<p class="wpedpc-sched-note">' . esc_html( $note ) . '</p>';
			}
		}
	}

endif;

$wpedpc_meta_boxes_campaign = new meta_boxes_campaign();
