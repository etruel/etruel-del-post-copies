<?php
/**
 * Review and clean-up endpoints (F1, F2, F3, F4).
 *
 * Flow: wpedpc_scan returns the duplicate groups and a token. The clean-up
 * (wpedpc_clean_start + wpedpc_clean_batch) only accepts post IDs that were in
 * that scan, so nothing is ever removed that the user did not see first.
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPEDPC_Review_Actions class.
 */
class WPEDPC_Review_Actions {

	/** Copies removed per request. */
	const BATCH = 10;

	/** Lifetime of a scan, in seconds. */
	const TTL = HOUR_IN_SECONDS;

	/** Groups sent to the browser (the token always holds all of them). */
	const MAX_COPIES = 1000;

	/** Seconds a batch may take before it answers with what it has done. */
	const BATCH_TIME = 10;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_wpedpc_scan', array( __CLASS__, 'scan' ) );
		add_action( 'wp_ajax_wpedpc_clean_start', array( __CLASS__, 'clean_start' ) );
		add_action( 'wp_ajax_wpedpc_clean_batch', array( __CLASS__, 'clean_batch' ) );
		add_action( 'wp_ajax_wpedpc_clean_stop', array( __CLASS__, 'clean_stop' ) );
		add_action( 'wp_ajax_wpedpc_restore', array( __CLASS__, 'restore' ) );
		add_action( 'wp_ajax_wpedpc_history', array( __CLASS__, 'history' ) );
		add_action( 'admin_post_wpedpc_export_csv', array( __CLASS__, 'export_csv' ) );
	}

	/**
	 * Nonce + capability. Ends with a JSON error (403) on failure.
	 */
	private static function verify() {
		if ( ! check_ajax_referer( 'wpedpc_review', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page and try again.', 'etruel-del-post-copies' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'etruel-del-post-copies' ) ), 403 );
		}
	}

	/**
	 * Rule from the request. Ends with a JSON error (400) when it is not a rule.
	 *
	 * @return WPEDPC_Campaign
	 */
	private static function campaign() {
		$id = isset( $_REQUEST['campaign_ID'] ) ? absint( $_REQUEST['campaign_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verify() ran.
		if ( ! $id || 'wpedpcampaign' !== get_post_type( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'This rule does not exist.', 'etruel-del-post-copies' ) ), 400 );
		}
		return new WPEDPC_Campaign( $id );
	}

	/**
	 * Token from the request (letters and numbers only).
	 *
	 * @return string
	 */
	private static function token() {
		$token = isset( $_REQUEST['token'] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', wp_unslash( $_REQUEST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		return substr( $token, 0, 32 );
	}

	/**
	 * Scan stored under a token, only for the user who made it.
	 *
	 * @param string $token Token.
	 * @return array
	 */
	private static function get_scan( $token ) {
		$scan = $token ? get_transient( 'wpedpc_scan_' . $token ) : false;
		if ( ! is_array( $scan ) || (int) $scan['user'] !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => __( 'These results are too old. Scan again to clean up.', 'etruel-del-post-copies' ) ), 409 );
		}
		return $scan;
	}

	/**
	 * Number of attachments of each post.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array post ID => count
	 */
	private static function attachment_counts( $ids ) {
		global $wpdb;
		$counts = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_parent, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') GROUP BY post_parent', $chunk ) );
			foreach ( $rows as $row ) {
				$counts[ (int) $row->post_parent ] = (int) $row->n;
			}
		}
		return $counts;
	}

	/**
	 * Post data sent to the review screen.
	 *
	 * @param array $data  Finder post data.
	 * @param array $files Attachment counts.
	 * @return array
	 */
	private static function post_payload( $data, $files ) {
		static $authors = array();
		static $types   = array();
		static $stati   = array();
		$post = get_post( $data['ID'] );
		$aid  = $post ? (int) $post->post_author : 0;
		if ( ! isset( $authors[ $aid ] ) ) {
			$authors[ $aid ] = $aid ? get_the_author_meta( 'display_name', $aid ) : '';
		}
		if ( ! isset( $types[ $data['post_type'] ] ) ) {
			$obj                          = get_post_type_object( $data['post_type'] );
			$types[ $data['post_type'] ] = $obj ? $obj->labels->singular_name : $data['post_type'];
		}
		if ( ! isset( $stati[ $data['post_status'] ] ) ) {
			$obj                            = get_post_status_object( $data['post_status'] );
			$stati[ $data['post_status'] ] = $obj ? $obj->label : $data['post_status'];
		}
		$time  = $data['post_date'] ? strtotime( $data['post_date'] ) : 0;
		$title = html_entity_decode( wp_strip_all_tags( $data['post_title'] ), ENT_QUOTES, 'UTF-8' );
		return array(
			'id'       => (int) $data['ID'],
			'title'    => '' !== trim( $title ) ? $title : __( '(no title)' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress' own text.
			'date'     => $time ? wp_date( get_option( 'date_format' ) . ', H:i', $time, new DateTimeZone( 'UTC' ) ) : '',
			'time'     => $time,
			'modified' => $data['post_modified'] ? strtotime( $data['post_modified'] ) : 0,
			'comments' => (int) $data['comment_count'],
			'featured' => ! empty( $data['featured'] ),
			'status'   => $stati[ $data['post_status'] ],
			'type'     => $types[ $data['post_type'] ],
			'author'   => $authors[ $aid ],
			'files'    => isset( $files[ $data['ID'] ] ) ? $files[ $data['ID'] ] : 0,
			'view'     => get_permalink( $data['ID'] ),
			'edit'     => get_edit_post_link( $data['ID'], 'raw' ),
		);
	}

	/**
	 * AJAX: scans a saved rule. Returns the groups and a token.
	 */
	public static function scan() {
		self::verify();
		$campaign = self::campaign();
		$start    = microtime( true );
		$review   = WPEDPC_Finder::review( $campaign, array( 'limit' => self::MAX_COPIES ) );
		if ( ! empty( $review['error'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The database could not finish the search. Try again with fewer post types or categories, or comparing only the title.', 'etruel-del-post-copies' ) ), 500 );
		}

		$all_ids = array_keys( $review['posts'] );
		_prime_post_caches( $all_ids, false, false );
		$files = $all_ids ? self::attachment_counts( $all_ids ) : array();

		$groups      = array();
		$token_plan  = array();
		$total_files = 0;
		foreach ( $review['groups'] as $group ) {
			$token_plan[] = array_map( 'intval', $group['ids'] );
			$posts = array();
			foreach ( $group['ids'] as $id ) {
				$posts[] = self::post_payload( $review['posts'][ $id ], $files );
				if ( $id !== $group['ok_id'] && isset( $files[ $id ] ) ) {
					$total_files += $files[ $id ];
				}
			}
			$groups[] = array( 'keep' => (int) $group['ok_id'], 'posts' => $posts );
		}
		// Posts without a kept copy (rules of other types).
		$flat_ids = $review['flat'];
		$flat     = array();
		foreach ( $flat_ids as $id ) {
			$flat[] = self::post_payload( $review['posts'][ $id ], $files );
			if ( isset( $files[ $id ] ) ) {
				$total_files += $files[ $id ];
			}
		}
		$copies = (int) $review['copies'];

		$token = wp_generate_password( 20, false, false );
		set_transient( 'wpedpc_scan_' . $token, array(
			'campaign' => (int) $campaign->ID,
			'user'     => get_current_user_id(),
			'groups'   => $token_plan,
			'flat'     => array_map( 'intval', $flat_ids ),
			'created'  => time(),
		), self::TTL );

		$types   = array_keys( array_filter( (array) $campaign->cpostypes ) );
		$statuss = array_keys( array_filter( (array) $campaign->cposstatuses ) );
		$scanned = 0;
		foreach ( $types as $type ) {
			$counts = wp_count_posts( $type );
			foreach ( $statuss as $status ) {
				$scanned += isset( $counts->$status ) ? (int) $counts->$status : 0;
			}
		}

		wp_send_json_success( array(
			'token'     => $token,
			'groups'    => $groups,
			'flat'      => $flat,
			'truncated' => $copies >= self::MAX_COPIES,
			'type'      => $review['type'],
			/**
			 * One line that explains what a rule of an add-on type selected
			 * (for example, "Published before September 10, 2026").
			 *
			 * @param string $note     Text.
			 * @param string $type     Rule type.
			 * @param object $campaign Campaign.
			 */
			'typeNote'  => 'unavailable' === $review['type']
				? __( 'This rule was made with an add-on that is not active. It removes nothing until the add-on is active again.', 'etruel-del-post-copies' )
				: (string) apply_filters( 'wpedpc_rule_type_note', '', $review['type'], $campaign ),
			'totals'    => array(
				'groups'  => count( $review['groups'] ),
				'copies'  => $copies,
				'files'   => $total_files,
				'scanned' => $scanned,
			),
			'keep'      => WPEDPC_Finder::campaign_keep_rule( $campaign ),
			'took'      => round( microtime( true ) - $start, 2 ),
		) );
	}

	/**
	 * AJAX: validates the selection against the scan and starts a clean-up.
	 *
	 * Request: token, plan (JSON: [ { keep: id, remove: [ids] }, ... ]),
	 * flat (JSON: [ids]), movetotrash, deletemedia, delimgcontent.
	 */
	public static function clean_start() {
		self::verify();
		$token = self::token();
		$scan  = self::get_scan( $token );
		$campaign_id = (int) $scan['campaign'];

		$plan = isset( $_POST['plan'] ) ? json_decode( wp_unslash( $_POST['plan'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- decoded and validated below.
		$flat = isset( $_POST['flat'] ) ? json_decode( wp_unslash( $_POST['flat'] ), true ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		// Every group of the scan, indexed by member.
		$group_of = array();
		foreach ( $scan['groups'] as $index => $ids ) {
			foreach ( $ids as $id ) {
				$group_of[ $id ] = $index;
			}
		}

		$queue = array();
		$seen  = array();
		foreach ( (array) $plan as $entry ) {
			$keep = isset( $entry['keep'] ) ? absint( $entry['keep'] ) : 0;
			if ( ! isset( $group_of[ $keep ] ) ) {
				continue;
			}
			foreach ( (array) ( isset( $entry['remove'] ) ? $entry['remove'] : array() ) as $id ) {
				$id = absint( $id );
				// Only members of the same group, never the kept post, never twice.
				if ( $id && $id !== $keep && isset( $group_of[ $id ] ) && $group_of[ $id ] === $group_of[ $keep ] && ! isset( $seen[ $id ] ) ) {
					$queue[]     = array( $id, $keep );
					$seen[ $id ] = true;
				}
			}
		}
		$flat_allowed = array_flip( $scan['flat'] );
		foreach ( (array) $flat as $id ) {
			$id = absint( $id );
			if ( isset( $flat_allowed[ $id ] ) && ! isset( $seen[ $id ] ) ) {
				$queue[]     = array( $id, 0 );
				$seen[ $id ] = true;
			}
		}
		if ( empty( $queue ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one copy to clean up.', 'etruel-del-post-copies' ) ), 400 );
		}

		// What happens to the copies is part of the rule: save it, so scheduled
		// runs do the same as this one.
		$trash = ! empty( $_POST['movetotrash'] );
		update_post_meta( $campaign_id, 'movetotrash', $trash ? 1 : '' );
		update_post_meta( $campaign_id, 'deletemedia', ( ! $trash && ! empty( $_POST['deletemedia'] ) ) ? 1 : '' );
		update_post_meta( $campaign_id, 'delimgcontent', ( ! $trash && ! empty( $_POST['delimgcontent'] ) ) ? 1 : '' );
		foreach ( array( 'movetotrash', 'deletemedia', 'delimgcontent' ) as $key ) {
			if ( '' === get_post_meta( $campaign_id, $key, true ) ) {
				delete_post_meta( $campaign_id, $key );
			}
		}

		$rules = WPEDPC_Finder::keep_rules();
		$keep  = isset( $_POST['keeprule'] ) ? sanitize_key( wp_unslash( $_POST['keeprule'] ) ) : '';
		if ( isset( $rules[ $keep ] ) ) {
			update_post_meta( $campaign_id, 'keeprule', $keep );
			update_post_meta( $campaign_id, 'minmax', 'newest' === $keep ? 'MAX' : 'MIN' );
		}

		$run = WPEDPC_Cleaner::record_run( $campaign_id, array(
			'started' => time(),
			'mode'    => '1',
			'action'  => $trash ? 'trash' : 'delete',
			'removed' => 0,
		) );
		set_transient( 'wpedpc_job_' . $token, array(
			'campaign' => $campaign_id,
			'user'     => get_current_user_id(),
			'queue'    => $queue,
			'pos'      => 0,
			'run'      => $run,
			'removed'  => 0,
			'errors'   => 0,
			'started'  => microtime( true ),
		), self::TTL );

		wp_send_json_success( array( 'total' => count( $queue ) ) );
	}

	/**
	 * AJAX: removes the next batch of a clean-up.
	 */
	public static function clean_batch() {
		self::verify();
		$token = self::token();
		$job   = get_transient( 'wpedpc_job_' . $token );
		if ( ! is_array( $job ) || (int) $job['user'] !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => __( 'This clean-up was stopped or has expired.', 'etruel-del-post-copies' ) ), 409 );
		}
		$lock = 'wpedpc_lock_' . (int) $job['campaign'];
		if ( get_transient( $lock ) ) {
			wp_send_json_error( array( 'message' => __( 'This rule is running right now. Wait a moment and try again.', 'etruel-del-post-copies' ), 'retry' => true ), 423 );
		}
		set_transient( $lock, time(), 5 * MINUTE_IN_SECONDS );
		$campaign = new WPEDPC_Campaign( (int) $job['campaign'] );
		$items    = array();
		$until    = microtime( true ) + self::BATCH_TIME;
		try {
			if ( WPEDPC_Media_Usage::needed( $campaign ) ) {
				// Which files are used elsewhere is read once, in as many requests as it needs.
				$stored = get_transient( 'wpedpc_media_' . $token );
				$media  = is_array( $stored ) ? new WPEDPC_Media_Usage( $stored ) : WPEDPC_Media_Usage::prepare( wp_list_pluck( array_slice( $job['queue'], $job['pos'] ), 0 ), $campaign );
				$ready  = $media->scan( $until );
				if ( $ready ) {
					$media->refresh();
				}
				if ( $media->failed ) {
					delete_transient( $lock ); // The answer ends the request: "finally" would not run.
					wp_send_json_error( array( 'message' => __( 'The database could not check which files are used by other posts. Try again in a moment.', 'etruel-del-post-copies' ) ), 500 );
				}
				set_transient( 'wpedpc_media_' . $token, $media->export(), self::TTL );
				if ( ! $ready ) {
					delete_transient( $lock );
					set_transient( 'wpedpc_job_' . $token, $job, self::TTL );
					wp_send_json_success( array(
						'done'     => $job['pos'],
						'total'    => count( $job['queue'] ),
						'removed'  => $job['removed'],
						'errors'   => $job['errors'],
						'items'    => array(),
						'finished' => false,
						'checking' => true,
						'run'      => $job['run'],
					) );
				}
				WPEDPC_Media_Usage::$current = $media;
			}
			$end = min( count( $job['queue'] ), $job['pos'] + self::BATCH );
			for ( $i = $job['pos']; $i < $end; $i++ ) {
				if ( $items && microtime( true ) > $until ) {
					$end = $i;
					break;
				}
				list( $id, $kept ) = $job['queue'][ $i ];
				$removal           = WPEDPC_Cleaner::remove( $id, $campaign, $kept );
				$items[]           = $removal['item'];
				if ( 'error' === $removal['item']['result'] ) {
					$job['errors']++;
				} elseif ( $removal['deleted'] ) {
					$job['removed']++;
				}
			}
			$job['pos'] = $end;
		} finally {
			delete_transient( $lock );
		}

		$finished = $job['pos'] >= count( $job['queue'] );
		WPEDPC_Cleaner::update_run( $job['campaign'], $job['run'], array(
			'removed' => $job['removed'],
			'status'  => $job['errors'],
			'took'    => microtime( true ) - $job['started'],
			'items'   => $items,
		) );
		if ( $finished ) {
			delete_transient( 'wpedpc_job_' . $token );
			delete_transient( 'wpedpc_scan_' . $token );
			delete_transient( 'wpedpc_media_' . $token );
		} else {
			set_transient( 'wpedpc_job_' . $token, $job, self::TTL );
		}

		wp_send_json_success( array(
			'done'     => $job['pos'],
			'total'    => count( $job['queue'] ),
			'removed'  => $job['removed'],
			'errors'   => $job['errors'],
			'items'    => $items,
			'finished' => $finished,
			'run'      => $job['run'],
		) );
	}

	/**
	 * AJAX: stops a clean-up. What was already removed stays removed.
	 */
	public static function clean_stop() {
		self::verify();
		$token = self::token();
		$job   = get_transient( 'wpedpc_job_' . $token );
		if ( is_array( $job ) && (int) $job['user'] === get_current_user_id() ) {
			WPEDPC_Cleaner::update_run( $job['campaign'], $job['run'], array( 'stopped' => true ) );
			delete_transient( 'wpedpc_job_' . $token );
			delete_transient( 'wpedpc_media_' . $token );
		}
		wp_send_json_success( array( 'stopped' => true ) );
	}

	/**
	 * AJAX: restores one post from the Trash.
	 */
	public static function restore() {
		self::verify();
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$result  = WPEDPC_Cleaner::restore( $post_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array(
			/* translators: %s: post title. */
			'message' => sprintf( __( '“%s” restored.', 'etruel-del-post-copies' ), WPEDPC_Cleaner::plain_title( $post_id ) ),
			'status'  => get_post_status( $post_id ),
		) );
	}

	/**
	 * Posts of a run, ready for the History views.
	 *
	 * @param array $run Run, from WPEDPC_Cleaner::all_runs().
	 * @return array[]
	 */
	private static function items_payload( $run ) {
		$items = WPEDPC_Cleaner::items( $run['campaign_id'], $run );
		_prime_post_caches( array_map( 'absint', wp_list_pluck( $items, 'id' ) ), false, false );
		$out = array();
		foreach ( $items as $item ) {
			$out[] = array(
				'id'            => (int) $item['id'],
				'title'         => (string) $item['title'],
				'kept'          => (int) $item['kept'],
				'state'         => WPEDPC_Cleaner::item_state( $item ),
				'files_deleted' => isset( $item['files_deleted'] ) ? (int) $item['files_deleted'] : 0,
				'files_kept'    => isset( $item['files_kept'] ) ? (int) $item['files_kept'] : 0,
				'names_deleted' => isset( $item['names_deleted'] ) ? array_map( 'strval', (array) $item['names_deleted'] ) : array(),
				'names_kept'    => isset( $item['names_kept'] ) ? array_map( 'strval', (array) $item['names_kept'] ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Totals of a run, ready for the History views.
	 *
	 * @param array $run Run, from WPEDPC_Cleaner::all_runs().
	 * @return array
	 */
	private static function run_payload( $run ) {
		$errors = isset( $run['status'] ) ? (int) $run['status'] : 0;
		return array(
			'campaign_id' => $run['campaign_id'],
			'campaign'    => $run['campaign'],
			'index'       => $run['index'],
			'when'        => wp_date( get_option( 'date_format' ) . ', H:i', (int) $run['started'] ),
			'started'     => (int) $run['started'],
			'trigger'     => ( isset( $run['mode'] ) && '0' === (string) $run['mode'] ) ? __( 'Scheduled', 'etruel-del-post-copies' ) : __( 'Manual', 'etruel-del-post-copies' ),
			'result'      => $errors ? 'error' : ( ! empty( $run['stopped'] ) ? 'stopped' : ( empty( $run['removed'] ) ? 'empty' : 'ok' ) ),
			'errors'      => $errors,
			'removed'     => isset( $run['removed'] ) ? (int) $run['removed'] : 0,
			'action'      => isset( $run['action'] ) ? $run['action'] : '',
			'took'        => isset( $run['took'] ) ? round( (float) $run['took'], 1 ) : 0,
			'files'       => isset( $run['files'] ) ? (int) $run['files'] : 0,
			'listed'      => isset( $run['listed'] ) ? (int) $run['listed'] : 0,
			'has_items'   => isset( $run['listed'] ),
		);
	}

	/**
	 * AJAX: history of one rule (campaign_ID) or of all of them (0). With "run",
	 * the posts of that run.
	 */
	public static function history() {
		self::verify();
		$campaign_id = isset( $_REQUEST['campaign_ID'] ) ? absint( $_REQUEST['campaign_ID'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$run_index   = isset( $_REQUEST['run'] ) ? absint( $_REQUEST['run'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ( $campaign_id || $run_index ) && 'wpedpcampaign' !== get_post_type( $campaign_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This rule does not exist.', 'etruel-del-post-copies' ) ), 400 );
		}
		$runs = WPEDPC_Cleaner::all_runs( $campaign_id );
		if ( $run_index ) {
			foreach ( $runs as $run ) {
				if ( $run['index'] === $run_index ) {
					wp_send_json_success( array( 'items' => self::items_payload( $run ) ) );
				}
			}
			wp_send_json_success( array( 'items' => array() ) );
		}
		wp_send_json_success( array( 'runs' => array_map( array( __CLASS__, 'run_payload' ), $runs ) ) );
	}

	/**
	 * URL that downloads the CSV report.
	 *
	 * @param int      $campaign_id 0 for every rule.
	 * @param int|null $run         Run index, or null for every run.
	 * @return string
	 */
	public static function csv_url( $campaign_id = 0, $run = null ) {
		$args = array( 'action' => 'wpedpc_export_csv', 'campaign' => (int) $campaign_id );
		if ( null !== $run ) {
			$args['run'] = (int) $run;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'wpedpc_export_csv' );
	}

	/**
	 * admin-post: downloads the history as CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'etruel-del-post-copies' ), 403 );
		}
		check_admin_referer( 'wpedpc_export_csv' );
		$campaign_id = isset( $_GET['campaign'] ) ? absint( $_GET['campaign'] ) : 0;
		$run_index   = isset( $_GET['run'] ) ? absint( $_GET['run'] ) : null;

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=duplicate-posts-report-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- UTF-8 BOM: Excel shows accents right.
		fputcsv( $out, array( 'date', 'rule', 'trigger', 'post_id', 'title', 'kept_post_id', 'result', 'current_state', 'files_deleted', 'files_kept_in_use', 'deleted_file_names', 'kept_file_names' ) );
		foreach ( WPEDPC_Cleaner::all_runs( $campaign_id ) as $run ) {
			if ( null !== $run_index && $run['index'] !== $run_index ) {
				continue;
			}
			$items = self::items_payload( $run );
			$run   = self::run_payload( $run );
			foreach ( $items as $item ) {
				$row = array(
					$run['when'], $run['campaign'], $run['trigger'], $item['id'], $item['title'], $item['kept'],
					'trash' === $item['state'] || 'restored' === $item['state'] || 'emptied' === $item['state'] ? 'trash' : $item['state'],
					$item['state'],
					$item['files_deleted'],
					$item['files_kept'],
					implode( '; ', $item['names_deleted'] ),
					implode( '; ', $item['names_kept'] ),
				);
				// Neutralize spreadsheet formulas in titles (CSV injection).
				$row = array_map( function ( $cell ) {
					$cell = (string) $cell;
					return preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
				}, $row );
				fputcsv( $out, $row );
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}

WPEDPC_Review_Actions::init();
