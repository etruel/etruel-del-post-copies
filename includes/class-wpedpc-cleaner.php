<?php
/**
 * Cleaner: removes copies one by one and keeps the history of every run.
 *
 * History lives in the campaign "logs" meta (same array as before, with new
 * optional keys) so the old Logs view and the Pro add-on keep working:
 *   started, took, mode ('0' auto / '1' manual), status (errors), removed,
 *   + action ('trash'|'delete'), stopped (bool), items (array of copies).
 * Every item: id, title, kept (post ID kept), result ('trash'|'deleted'|'error'|'skipped').
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPEDPC_Cleaner class.
 */
class WPEDPC_Cleaner {

	/** Runs kept in the history of a rule. */
	const MAX_RUNS = 100;

	/** Runs that keep the per-post list (older runs keep only the totals). */
	const MAX_RUNS_WITH_ITEMS = 30;

	/** Posts listed per run. */
	const MAX_ITEMS = 1000;

	/** File names kept per post in the history (the counts are always complete). */
	const MAX_NAMES = 20;

	/**
	 * Removes one copy and returns the history item.
	 *
	 * @param int    $post_id  Copy.
	 * @param object $campaign Campaign (movetotrash, deletemedia, delimgcontent).
	 * @param int    $kept_id  Post kept instead (0 when unknown, e.g. Pro rows).
	 * @return array { item: array, deleted: bool, messages: string[] }
	 */
	public static function remove( $post_id, $campaign, $kept_id = 0 ) {
		$post_id = absint( $post_id );
		$kept_id = absint( $kept_id );
		$title   = get_the_title( $post_id );
		$trash   = ! empty( $campaign->movetotrash );

		if ( $trash ) {
			// Stored before trashing: WordPress keeps the meta of trashed posts, so
			// the history can offer "Restore" and say which post was kept.
			update_post_meta( $post_id, '_wpedpc_removed_by', (int) $campaign->ID );
			update_post_meta( $post_id, '_wpedpc_kept_id', $kept_id );
		}
		$result = wpedpc_delete_post_copy( $post_id, $campaign, $kept_id );
		if ( $trash && ! $result['deleted'] ) {
			delete_post_meta( $post_id, '_wpedpc_removed_by' );
			delete_post_meta( $post_id, '_wpedpc_kept_id' );
		}

		if ( $result['skipped'] ) {
			$state = 'skipped';
		} elseif ( ! $result['deleted'] ) {
			$state = 'error';
		} else {
			$state = $trash ? 'trash' : 'deleted';
		}
		$item = array( 'id' => $post_id, 'title' => wp_strip_all_tags( $title ), 'kept' => $kept_id, 'result' => $state );
		// Files deleted with the post, and files kept because another post uses them.
		foreach ( array( 'deleted', 'kept' ) as $what ) {
			$names = isset( $result['files'][ $what ] ) ? array_values( array_unique( (array) $result['files'][ $what ] ) ) : array();
			if ( $names ) {
				$item[ 'files_' . $what ] = count( $names );
				$item[ 'names_' . $what ] = array_slice( array_map( 'sanitize_text_field', $names ), 0, self::MAX_NAMES );
			}
		}
		return array(
			'item'     => $item,
			'deleted'  => (bool) $result['deleted'],
			'messages' => $result['messages'],
		);
	}

	/**
	 * Adds a run to the history of a rule.
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param array $run         Run data (see class doc).
	 * @return int Index of the run in the logs array.
	 */
	public static function record_run( $campaign_id, $run ) {
		$logs = get_post_meta( $campaign_id, 'logs', true );
		$logs = is_array( $logs ) ? array_values( $logs ) : array();
		$run  = wp_parse_args( $run, array(
			'started' => time(),
			'took'    => 0,
			'mode'    => '1',
			'status'  => 0,
			'removed' => 0,
			'action'  => 'trash',
			'stopped' => false,
			'items'   => array(),
		) );
		$run['items'] = array_slice( (array) $run['items'], 0, self::MAX_ITEMS );
		$logs[]       = $run;
		$logs         = array_slice( $logs, -self::MAX_RUNS );
		$count        = count( $logs );
		foreach ( $logs as $i => $log ) {
			if ( $i < $count - self::MAX_RUNS_WITH_ITEMS ) {
				unset( $logs[ $i ]['items'] );
			}
		}
		update_post_meta( $campaign_id, 'logs', $logs );
		return $count - 1;
	}

	/**
	 * Updates a run that is still in progress (batched clean-ups).
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param int   $index       Run index returned by record_run().
	 * @param array $changes     Keys to set; 'items' are appended.
	 */
	public static function update_run( $campaign_id, $index, $changes ) {
		$logs = get_post_meta( $campaign_id, 'logs', true );
		if ( ! is_array( $logs ) || ! isset( $logs[ $index ] ) ) {
			return;
		}
		foreach ( $changes as $key => $value ) {
			if ( 'items' === $key ) {
				$items                   = isset( $logs[ $index ]['items'] ) ? (array) $logs[ $index ]['items'] : array();
				$logs[ $index ]['items'] = array_slice( array_merge( $items, (array) $value ), 0, self::MAX_ITEMS );
			} else {
				$logs[ $index ][ $key ] = $value;
			}
		}
		update_post_meta( $campaign_id, 'logs', $logs );
	}

	/**
	 * Restores a copy from the Trash, only if this plugin put it there.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function restore( $post_id ) {
		$post = get_post( absint( $post_id ) );
		if ( ! $post || 'trash' !== $post->post_status ) {
			return new WP_Error( 'wpedpc_not_in_trash', __( 'This post is not in the Trash any more.', 'etruel-del-post-copies' ) );
		}
		if ( ! get_post_meta( $post->ID, '_wpedpc_removed_by', true ) ) {
			return new WP_Error( 'wpedpc_not_ours', __( 'This post was not moved to the Trash by Duplicate Posts.', 'etruel-del-post-copies' ) );
		}
		if ( ! current_user_can( 'delete_post', $post->ID ) ) {
			return new WP_Error( 'wpedpc_forbidden', __( 'You are not allowed to restore this post.', 'etruel-del-post-copies' ) );
		}
		// WordPress restores to Draft by default: go back to the status it had (e.g. Published).
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		$ok = wp_untrash_post( $post->ID );
		remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		if ( ! $ok ) {
			return new WP_Error( 'wpedpc_restore_failed', __( 'The post could not be restored.', 'etruel-del-post-copies' ) );
		}
		delete_post_meta( $post->ID, '_wpedpc_removed_by' );
		delete_post_meta( $post->ID, '_wpedpc_kept_id' );
		return true;
	}

	/**
	 * Current state of a history item, for the History view.
	 *
	 * @param array $item History item.
	 * @return string 'trash' (restorable), 'restored', 'emptied', 'deleted', 'error', 'skipped'.
	 */
	public static function item_state( $item ) {
		$result = isset( $item['result'] ) ? $item['result'] : '';
		if ( 'trash' !== $result ) {
			return $result;
		}
		$status = get_post_status( (int) $item['id'] );
		if ( false === $status ) {
			return 'emptied';
		}
		return 'trash' === $status ? 'trash' : 'restored';
	}

	/**
	 * Every run of every rule, newest first (global History page).
	 *
	 * @param int $campaign_id Optional: only this rule.
	 * @return array[] Runs with campaign_id, campaign (title) and index added.
	 */
	public static function all_runs( $campaign_id = 0 ) {
		$ids  = $campaign_id ? array( (int) $campaign_id ) : get_posts( array(
			'post_type'   => 'wpedpcampaign',
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'numberposts' => -1,
			'fields'      => 'ids',
		) );
		$runs = array();
		foreach ( $ids as $id ) {
			$logs = get_post_meta( $id, 'logs', true );
			if ( ! is_array( $logs ) ) {
				continue;
			}
			foreach ( $logs as $index => $log ) {
				if ( ! is_array( $log ) || empty( $log['started'] ) ) {
					continue;
				}
				$log['campaign_id'] = (int) $id;
				$log['campaign']    = get_the_title( $id );
				$log['index']       = (int) $index;
				$runs[]             = $log;
			}
		}
		usort( $runs, function ( $a, $b ) {
			return (int) $b['started'] - (int) $a['started'];
		} );
		return $runs;
	}
}
