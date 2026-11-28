<?php
/**
 * The "Help" tab (top right) of every screen of the plugin: the Rules list, the
 * rule editor, History and Settings. Plain words, short steps and examples.
 *
 * Add-ons can add their own tabs with the "wpedpc_help_tabs" action.
 *
 * @package WP Delete Post Copies
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEDPC_Help {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'current_screen', array( __CLASS__, 'add_tabs' ) );
	}

	/**
	 * Which plugin screen this is: 'list', 'editor', 'history', 'settings', 'license' or ''.
	 *
	 * @param WP_Screen $screen Screen.
	 * @return string
	 */
	public static function screen_key( $screen ) {
		if ( ! $screen ) {
			return '';
		}
		if ( 'edit-wpedpcampaign' === $screen->id ) {
			return 'list';
		}
		if ( 'post' === $screen->base && 'wpedpcampaign' === $screen->post_type ) {
			return 'editor';
		}
		if ( 'wpedpcampaign_page_wpedpc_history' === $screen->id ) {
			return 'history';
		}
		if ( 'wpedpcampaign_page_edpc_options' === $screen->id ) {
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification -- only picks the help text.
			return 'licenses' === $tab ? 'license' : 'settings';
		}
		return '';
	}

	/**
	 * Adds the tabs of the current screen.
	 *
	 * @param WP_Screen $screen Screen.
	 */
	public static function add_tabs( $screen ) {
		$key = self::screen_key( $screen );
		if ( '' === $key || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array();
		switch ( $key ) {
			case 'list':
				$tabs = array( self::tab_start(), self::tab_list(), self::tab_scan_row(), self::tab_safety(), self::tab_words() );
				break;
			case 'editor':
				$tabs = array( self::tab_editor_steps(), self::tab_compare(), self::tab_keep(), self::tab_where(), self::tab_cleanup(), self::tab_schedule(), self::tab_review(), self::tab_safety() );
				break;
			case 'history':
				$tabs = array( self::tab_history(), self::tab_restore(), self::tab_csv() );
				break;
			case 'settings':
				$tabs = array( self::tab_settings_protect(), self::tab_settings_uninstall(), self::tab_safety() );
				break;
			case 'license':
				$tabs = array( self::tab_license() );
				break;
		}
		foreach ( $tabs as $tab ) {
			$screen->add_help_tab( $tab );
		}
		/**
		 * Lets add-ons add help tabs to the plugin screens.
		 *
		 * @param WP_Screen $screen Screen.
		 * @param string    $key    'list', 'editor', 'history', 'settings' or 'license'.
		 */
		do_action( 'wpedpc_help_tabs', $screen, $key );
		$screen->set_help_sidebar( self::sidebar() );
	}

	/**
	 * Builds a tab from a title and an HTML body.
	 *
	 * @param string $id    Tab ID.
	 * @param string $title Title.
	 * @param string $html  Body (already escaped).
	 * @return array
	 */
	private static function tab( $id, $title, $html ) {
		return array( 'id' => 'wpedpc-help-' . $id, 'title' => $title, 'content' => '<div class="wpedpc-help">' . $html . '</div>' );
	}

	/** Paragraph. */
	private static function p( $text ) {
		return '<p>' . esc_html( $text ) . '</p>';
	}

	/** List (ordered if $ol). */
	private static function items( $list, $ol = false ) {
		$tag = $ol ? 'ol' : 'ul';
		$out = '<' . $tag . '>';
		foreach ( $list as $item ) {
			$out .= '<li>' . $item . '</li>';
		}
		return $out . '</' . $tag . '>';
	}

	/** "Bold: rest" list item. */
	private static function li( $strong, $text ) {
		return '<strong>' . esc_html( $strong ) . '</strong> ' . esc_html( $text );
	}

	/** Example box. */
	private static function example( $text ) {
		return '<p class="wpedpc-help-example"><strong>' . esc_html__( 'Example:', 'etruel-del-post-copies' ) . '</strong> ' . esc_html( $text ) . '</p>';
	}

	/** Tip box. */
	private static function tip( $text ) {
		return '<p class="wpedpc-help-tip"><strong>' . esc_html__( 'Tip:', 'etruel-del-post-copies' ) . '</strong> ' . esc_html( $text ) . '</p>';
	}

	/* ---------- Rules list ---------- */

	private static function tab_start() {
		return self::tab( 'start', __( 'Start here', 'etruel-del-post-copies' ),
			self::p( __( 'This plugin finds posts that are repeated on your site and removes the extra copies. You keep one, the others go away.', 'etruel-del-post-copies' ) )
			. self::p( __( 'You tell it what to look for with a “rule”. A rule is a short list of instructions, like a note you leave for the plugin: “look at my posts, find the ones with the same title, keep the oldest one and move the rest to the Trash”.', 'etruel-del-post-copies' ) )
			. '<h4>' . esc_html__( 'Your first clean-up in 4 steps', 'etruel-del-post-copies' ) . '</h4>'
			. self::items( array(
				esc_html__( 'Click “Add New Rule” at the top of this page.', 'etruel-del-post-copies' ),
				esc_html__( 'Give it a name you will recognize, for example “Repeated news from feeds”. Leave the other options as they are: they are the safest ones.', 'etruel-del-post-copies' ),
				esc_html__( 'Click “Scan”. Nothing is removed yet: you only see a list of what the rule found.', 'etruel-del-post-copies' ),
				esc_html__( 'Look at the list. If it looks right, go to step 3 and click the clean-up button. The copies go to the Trash, so you can get them back.', 'etruel-del-post-copies' ),
			), true )
			. self::example( __( 'You import news with a feed and the same story arrives three times. A rule that compares titles finds those three posts, keeps one and moves the other two to the Trash.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_list() {
		return self::tab( 'list', __( 'This list', 'etruel-del-post-copies' ),
			self::p( __( 'Each row is one rule. The columns tell you, at a glance, what each rule does:', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'Schedule:', 'etruel-del-post-copies' ), __( 'the On/Off switch. On means the rule runs by itself at the times you chose. Off means it only runs when you start it.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Name:', 'etruel-del-post-copies' ), __( 'click it to open the rule and change it.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Actions:', 'etruel-del-post-copies' ), __( '“Scan” checks the rule right here, under its row. “History” shows what the rule removed before.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Compares:', 'etruel-del-post-copies' ), __( 'what makes two posts “the same” (title, content or both) and which copy is kept.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Looks in:', 'etruel-del-post-copies' ), __( 'which kind of content the rule checks (posts, pages…) and in which state (published, draft…).', 'etruel-del-post-copies' ) ),
				self::li( __( 'Copies go to:', 'etruel-del-post-copies' ), __( '“Trash” (you can undo it) or “Deleted permanently” (red: it cannot be undone).', 'etruel-del-post-copies' ) ),
				self::li( __( 'Last run:', 'etruel-del-post-copies' ), __( 'how the last clean-up went. Click the colored label to see what it removed.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Next run:', 'etruel-del-post-copies' ), __( 'when the rule will run by itself, if its switch is On.', 'etruel-del-post-copies' ) ),
			) )
			. self::p( __( 'The boxes at the top add up every rule: how many copies were removed in the last 30 days, runs with errors, the next automatic run and how many rules are switched On.', 'etruel-del-post-copies' ) )
			. self::tip( __( 'To check several rules at once, tick their boxes, choose “Scan” in “Bulk actions” and click “Apply”.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_scan_row() {
		return self::tab( 'scan-row', __( 'Scan from the list', 'etruel-del-post-copies' ),
			self::p( __( 'The blue “Scan” button opens a small box under the rule. It tells you how many posts the rule would remove right now, without removing anything.', 'etruel-del-post-copies' ) )
			. self::p( __( 'In that box you can:', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'Clean up:', 'etruel-del-post-copies' ), __( 'the first button does what the rule says. If the rule deletes permanently, the button is red and you must type the number of posts to confirm.', 'etruel-del-post-copies' ) ),
				self::li( __( 'See the list:', 'etruel-del-post-copies' ), __( 'opens a window with every post that would go, so you can read it before deciding.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Review and choose in the editor:', 'etruel-del-post-copies' ), __( 'opens the rule at step 2, where you can untick posts or choose another copy to keep.', 'etruel-del-post-copies' ) ),
			) )
			. self::example( __( 'The box says “3 copies would be removed from 2 groups. The copies go to the Trash.” You click “See the list”, check the titles, close the window and click “Move 3 copies to Trash”. A green check tells you it is done.', 'etruel-del-post-copies' ) )
			. self::tip( __( 'If you want to keep one of those posts, do not clean up from the list: use “Review and choose in the editor”. The list always removes everything the rule found.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_safety() {
		return self::tab( 'safety', __( 'Stay safe', 'etruel-del-post-copies' ),
			self::p( __( 'The plugin is careful, but these habits keep you out of trouble:', 'etruel-del-post-copies' ) )
			. self::items( array(
				esc_html__( 'Use “Move to Trash”. If something goes wrong, you get the posts back from the Trash or from History. WordPress empties the Trash after 30 days.', 'etruel-del-post-copies' ),
				esc_html__( 'Always look at the list (Scan) before cleaning up, above all the first time you use a rule.', 'etruel-del-post-copies' ),
				esc_html__( 'Make a backup of your site before a big clean-up, above all with “Delete permanently”.', 'etruel-del-post-copies' ),
				esc_html__( 'Protect the posts that must never go: in the rule (“Never touch these posts”) or for every rule in Settings.', 'etruel-del-post-copies' ),
			) )
			. self::p( __( 'The plugin never touches: your front page, your posts page, your privacy policy page, the posts you protect, posts already in the Trash, and the copy that is kept in each group.', 'etruel-del-post-copies' ) )
			. self::example( __( 'Your “Contact” page has the same title as an old draft. Add “Contact” to the protected posts in Settings and no rule will ever remove it.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_words() {
		return self::tab( 'words', __( 'Words used here', 'etruel-del-post-copies' ),
			self::items( array(
				self::li( __( 'Rule:', 'etruel-del-post-copies' ), __( 'your instructions: what to compare, where to look and what to do with the copies.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Copy (or duplicate):', 'etruel-del-post-copies' ), __( 'a post that is the same as another one, by title, by content or by both.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Group:', 'etruel-del-post-copies' ), __( 'all the posts that are the same as each other. One stays, the rest are copies.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Scan:', 'etruel-del-post-copies' ), __( 'look for copies and show them. It never removes anything.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Clean up:', 'etruel-del-post-copies' ), __( 'remove the copies: to the Trash or permanently, as the rule says.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Run:', 'etruel-del-post-copies' ), __( 'one clean-up, started by you (Manual) or by the schedule (Scheduled).', 'etruel-del-post-copies' ) ),
				self::li( __( 'Trash:', 'etruel-del-post-copies' ), __( 'the WordPress recycle bin. Posts there can be restored.', 'etruel-del-post-copies' ) ),
			) )
		);
	}

	/* ---------- Rule editor ---------- */

	private static function tab_editor_steps() {
		return self::tab( 'steps', __( 'The 3 steps', 'etruel-del-post-copies' ),
			self::p( __( 'A rule is made in three steps. You can go back to any step at any time with the numbers at the top.', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( '1. What to compare:', 'etruel-del-post-copies' ), __( 'you choose what makes two posts “the same”, where to look, which copy stays and what happens to the others. Click “Save” to keep the rule, or “Scan” to save it and see the results.', 'etruel-del-post-copies' ) ),
				self::li( __( '2. Review:', 'etruel-del-post-copies' ), __( 'the list of what was found. Nothing has been removed yet. Here you can untick posts, keep a different copy or skip one.', 'etruel-del-post-copies' ) ),
				self::li( __( '3. Clean up:', 'etruel-del-post-copies' ), __( 'a summary and the button that removes the selected posts right away.', 'etruel-del-post-copies' ) ),
			), true )
			. self::p( __( 'If the rule has a schedule, you do not have to clean up now: “Save and close” saves the rule and goes back to the list, and the next automatic run does the work.', 'etruel-del-post-copies' ) )
			. self::example( __( 'You create “Repeated news”, compare by title, click “Scan”, see 12 copies in 5 groups, untick one you want to keep, go to step 3 and click “Move 11 copies to Trash”.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_compare() {
		$html = self::p( __( 'First choose what the rule removes. Without add-ons, it removes duplicate posts. With WP Delete Post Copies PRO you can also choose “Old posts”, which removes posts older than a date.', 'etruel-del-post-copies' ) )
			. '<h4>' . esc_html__( 'What counts as a duplicate', 'etruel-del-post-copies' ) . '</h4>'
			. self::items( array(
				self::li( __( 'Same title:', 'etruel-del-post-copies' ), __( 'posts with exactly the same title, even if the text is different. The most common choice for feeds.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Same content:', 'etruel-del-post-copies' ), __( 'posts with exactly the same text, even if the titles are different.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Same title and content:', 'etruel-del-post-copies' ), __( 'only exact copies. The safest choice: it finds fewer posts, but never two different posts.', 'etruel-del-post-copies' ) ),
			) )
			. self::p( __( '“Ignore capitalization and extra spaces” treats “Big News” and “big  news ” as the same title.', 'etruel-del-post-copies' ) )
			. self::example( __( '“Rain in Madrid” (Monday) and “Rain in Madrid” (Tuesday) with different text: “Same title” finds them, “Same title and content” does not.', 'etruel-del-post-copies' ) );
		return self::tab( 'compare', __( 'What to compare', 'etruel-del-post-copies' ), $html );
	}

	private static function tab_keep() {
		return self::tab( 'keep', __( 'Which copy stays', 'etruel-del-post-copies' ),
			self::p( __( 'In each group, one post stays and the others are removed. You choose which one stays:', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'The oldest post:', 'etruel-del-post-copies' ), __( 'the first one published. Good to keep the original link that Google already knows.', 'etruel-del-post-copies' ) ),
				self::li( __( 'The newest post:', 'etruel-del-post-copies' ), __( 'the last one published.', 'etruel-del-post-copies' ) ),
				self::li( __( 'The most recently edited post:', 'etruel-del-post-copies' ), __( 'the one someone changed last, probably the most up to date.', 'etruel-del-post-copies' ) ),
				self::li( __( 'The post with most comments:', 'etruel-del-post-copies' ), __( 'so you do not lose the conversation.', 'etruel-del-post-copies' ) ),
				self::li( __( 'The post with a featured image:', 'etruel-del-post-copies' ), __( 'keeps the copy that has a picture.', 'etruel-del-post-copies' ) ),
			) )
			. self::example( __( 'Three copies of “Summer sale”: one from May with 8 comments, two from June without comments. With “The post with most comments”, the May post stays and the two June posts go.', 'etruel-del-post-copies' ) )
			. self::tip( __( 'In step 2 you can still choose another copy in any group with “Keep this one”.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_where() {
		return self::tab( 'where', __( 'Where to look', 'etruel-del-post-copies' ),
			self::items( array(
				self::li( __( 'Post types:', 'etruel-del-post-copies' ), __( 'posts, pages, products… The number next to each one is how many are published. Internal types are hidden behind “Show internal types” because you rarely need them.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Statuses:', 'etruel-del-post-copies' ), __( 'published, drafts, scheduled, pending or private. Only posts in the ticked statuses are checked.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Categories:', 'etruel-del-post-copies' ), __( '“All categories” or only some. With “only some”, a post must be in one of them to be checked.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Never touch these posts:', 'etruel-del-post-copies' ), __( 'type a title and pick the post. This rule will never remove it.', 'etruel-del-post-copies' ) ),
			) )
			. self::example( __( 'Your feeds only write in the “News” category. Choose “only some categories” and tick “News”: the rule will not look at the rest of your blog.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_cleanup() {
		return self::tab( 'cleanup', __( 'Trash or delete', 'etruel-del-post-copies' ),
			self::items( array(
				self::li( __( 'Move to Trash (recommended):', 'etruel-del-post-copies' ), __( 'the copies go to the WordPress Trash. You can restore them from there or from History for 30 days.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Delete permanently:', 'etruel-del-post-copies' ), __( 'the copies, their comments and their custom fields are erased at once. There is no way back.', 'etruel-del-post-copies' ) ),
			) )
			. '<h4>' . esc_html__( 'Attached files', 'etruel-del-post-copies' ) . '</h4>'
			. self::p( __( 'Only with “Delete permanently” you can also delete the files (images, PDFs…) attached to the removed copies. A file that another post still uses is never deleted, and History tells you which files went and which stayed.', 'etruel-del-post-copies' ) )
			. self::p( __( '“Advanced” can also delete images found inside the text of the removed copies, only if they are in your uploads folder and nobody else uses them.', 'etruel-del-post-copies' ) )
			. self::example( __( 'A copy has photo.jpg attached and the kept post uses logo.png, which the copy also shows. With “Delete files attached only to the removed posts”, photo.jpg is deleted and logo.png stays.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_schedule() {
		return self::tab( 'schedule', __( 'Run automatically', 'etruel-del-post-copies' ),
			self::p( __( 'Switch on “Run automatically” and choose when. The preview under the options shows, in words, when the next runs will be.', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'At regular intervals:', 'etruel-del-post-copies' ), __( 'for example every 30 minutes or every 6 hours.', 'etruel-del-post-copies' ) ),
				self::li( __( 'On certain days of the week:', 'etruel-del-post-copies' ), __( 'tick the days and add up to 4 times. Example: Monday to Friday at 03:00.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Once a month:', 'etruel-del-post-copies' ), __( 'a day of the month and a time. Example: day 1 at 02:30.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Advanced:', 'etruel-del-post-copies' ), __( 'a cron expression, for people who know them. Example: “0 3 * * 1-5” means 03:00 from Monday to Friday.', 'etruel-del-post-copies' ) ),
			) )
			. self::p( __( 'Automatic runs follow the saved rule: what to compare, which copy stays and Trash or delete. They do not use the posts you untick in step 2. To keep a post forever, add it to “Never touch these posts”.', 'etruel-del-post-copies' ) )
			. self::tip( __( 'WordPress runs scheduled tasks when someone visits the site. On a site with very few visits, a run may start a little late.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_review() {
		return self::tab( 'review', __( 'Step 2: Review', 'etruel-del-post-copies' ),
			self::p( __( 'Here you see every group of copies. Nothing is removed until step 3.', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'Checkbox of a group:', 'etruel-del-post-copies' ), __( 'untick it to leave that whole group as it is.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Keep this one:', 'etruel-del-post-copies' ), __( 'makes that post the one that stays in its group.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Skip:', 'etruel-del-post-copies' ), __( 'leaves one copy alone this time.', 'etruel-del-post-copies' ) ),
				self::li( __( 'View:', 'etruel-del-post-copies' ), __( 'opens the post in a new tab, to compare.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Filter by title:', 'etruel-del-post-copies' ), __( 'type a few words or a post ID to find a group quickly.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Save and close:', 'etruel-del-post-copies' ), __( 'saves the rule and goes back to the list without cleaning up. If the rule runs on a schedule and you unticked posts, it offers to protect them so the automatic run keeps them.', 'etruel-del-post-copies' ) ),
			) )
			. self::example( __( 'In the group “Weekly menu” the rule keeps the oldest post, but you prefer the newest one because it has the new prices. Click “Keep this one” on the newest post.', 'etruel-del-post-copies' ) )
		);
	}

	/* ---------- History ---------- */

	private static function tab_history() {
		return self::tab( 'history', __( 'Reading History', 'etruel-del-post-copies' ),
			self::p( __( 'Every clean-up of every rule is listed here, the newest first. Each line is one run.', 'etruel-del-post-copies' ) )
			. self::items( array(
				self::li( __( 'When:', 'etruel-del-post-copies' ), __( 'click the date to open the list of posts of that run.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Started by:', 'etruel-del-post-copies' ), __( '“Manual” if a person clicked the button, “Scheduled” if the rule ran by itself.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Result:', 'etruel-del-post-copies' ), __( 'green “Completed”, gray “Nothing to clean up”, yellow “Stopped” or red with the number of errors.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Removed:', 'etruel-del-post-copies' ), __( 'how many posts went to the Trash or were deleted, and how many attached files were deleted.', 'etruel-del-post-copies' ) ),
				self::li( __( 'Took:', 'etruel-del-post-copies' ), __( 'how long the run lasted.', 'etruel-del-post-copies' ) ),
			) )
			. self::p( __( 'Inside a run, each post shows its title, the post it was a copy of, the files deleted or kept with it, and its state today (In Trash, Restored, Deleted…).', 'etruel-del-post-copies' ) )
			. self::tip( __( 'Use the filters at the top to see only one rule or only the runs with errors.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_restore() {
		return self::tab( 'restore', __( 'Undo a clean-up', 'etruel-del-post-copies' ),
			self::p( __( 'Posts that went to the Trash can come back. Open the run, find the post and click “Restore”. It goes back to the state it had before (published, draft…).', 'etruel-del-post-copies' ) )
			. self::items( array(
				esc_html__( '“In Trash”: it can be restored.', 'etruel-del-post-copies' ),
				esc_html__( '“Restored”: it is back on your site.', 'etruel-del-post-copies' ),
				esc_html__( '“Deleted” or “Trash emptied”: it is gone for good. Only a backup of your site can bring it back.', 'etruel-del-post-copies' ),
			) )
			. self::example( __( 'Yesterday a rule moved 40 copies to the Trash and today you notice one of them was a different event with the same name. Open yesterday’s run, find it and click “Restore”. Then add it to “Never touch these posts” in that rule.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_csv() {
		return self::tab( 'csv', __( 'CSV report', 'etruel-del-post-copies' ),
			self::p( __( '“Download CSV” saves the history as a spreadsheet file that opens in Excel, Google Sheets or LibreOffice. There is one for all the history (top of this page) and one per run (inside each run).', 'etruel-del-post-copies' ) )
			. self::p( __( 'Each line is one removed post: date, rule, who started it, post ID and title, the post that was kept, the result, its state today, and the files deleted or kept with it.', 'etruel-del-post-copies' ) )
			. self::example( __( 'Your client asks what was removed last month. Download the CSV, filter by date in your spreadsheet and send it.', 'etruel-del-post-copies' ) )
		);
	}

	/* ---------- Settings ---------- */

	private static function tab_settings_protect() {
		return self::tab( 'protect', __( 'Protected posts', 'etruel-del-post-copies' ),
			self::p( __( '“Posts no rule may touch” is a list of posts that no rule will ever remove, not even a scheduled one.', 'etruel-del-post-copies' ) )
			. self::items( array(
				esc_html__( 'Click the box and type part of a title.', 'etruel-del-post-copies' ),
				esc_html__( 'Pick the post from the list. You can add as many as you want.', 'etruel-del-post-copies' ),
				esc_html__( 'Click “Save Changes”.', 'etruel-del-post-copies' ),
			), true )
			. self::p( __( 'To take a post off the list, click the small × next to its name and save.', 'etruel-del-post-copies' ) )
			. self::p( __( 'Your front page, your posts page and your privacy policy page are always protected, so you do not need to add them.', 'etruel-del-post-copies' ) )
			. self::example( __( 'You have “Terms of service” and an old draft with the same title. Add “Terms of service” here and every rule will skip it.', 'etruel-del-post-copies' ) )
			. self::tip( __( 'To protect a post from only one rule, use “Never touch these posts” inside that rule instead.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_settings_uninstall() {
		return self::tab( 'uninstall', __( 'Removing the plugin', 'etruel-del-post-copies' ),
			self::p( __( 'Deactivating the plugin never deletes anything: your rules and their history wait for you.', 'etruel-del-post-copies' ) )
			. self::p( __( '“Delete all rules, history and settings” only matters when you delete the plugin from the Plugins screen:', 'etruel-del-post-copies' ) )
			. self::items( array(
				esc_html__( 'Unticked (default): the plugin files are deleted, your rules and history stay in the database, ready if you install it again.', 'etruel-del-post-copies' ),
				esc_html__( 'Ticked: the rules, the history and the settings of this plugin are deleted too. Your posts are not touched.', 'etruel-del-post-copies' ),
			) )
			. self::p( __( 'Saving this page with the box ticked does not delete anything by itself.', 'etruel-del-post-copies' ) )
		);
	}

	private static function tab_license() {
		return self::tab( 'license', __( 'License', 'etruel-del-post-copies' ),
			self::p( __( 'This tab is for add-ons you bought, like WP Delete Post Copies PRO. The free plugin does not need a license.', 'etruel-del-post-copies' ) )
			. self::items( array(
				esc_html__( 'Copy the license key from your purchase email or from your account on etruel.com.', 'etruel-del-post-copies' ),
				esc_html__( 'Paste it in the field of the add-on and click to activate it.', 'etruel-del-post-copies' ),
				esc_html__( 'With an active license you get updates of the add-on in the Plugins screen, like any other plugin.', 'etruel-del-post-copies' ),
			), true )
			. self::tip( __( 'Moving to a new site? Deactivate the license here first, then activate it on the new site.', 'etruel-del-post-copies' ) )
		);
	}

	/**
	 * Sidebar with links.
	 *
	 * @return string
	 */
	private static function sidebar() {
		return '<p><strong>' . esc_html__( 'More help', 'etruel-del-post-copies' ) . '</strong></p>'
			. '<p><a href="https://etruel.com/downloads/wp-delete-post-copies/" target="_blank" rel="noopener">' . esc_html__( 'Plugin page', 'etruel-del-post-copies' ) . '</a></p>'
			. '<p><a href="https://wordpress.org/support/plugin/etruel-del-post-copies/" target="_blank" rel="noopener">' . esc_html__( 'Support forum', 'etruel-del-post-copies' ) . '</a></p>'
			. '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=wpedpcampaign&page=wpedpc_history' ) ) . '">' . esc_html__( 'History of all rules', 'etruel-del-post-copies' ) . '</a></p>';
	}
}

WPEDPC_Help::init();
