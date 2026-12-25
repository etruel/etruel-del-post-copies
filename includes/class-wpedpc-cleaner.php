<?php
/**
 * Cleaner: removes copies one by one and keeps the history of every run.
 *
 * History lives in the campaign "logs" meta, with the totals of every run:
 *   started, took, mode ('0' auto / '1' manual), status (errors), removed,
 *   + key (number of the run), action ('trash'|'delete'), stopped (bool),
 *   listed (posts in its list), files (files deleted).
 * The list of posts of a run is kept apart, in options that load only when it is
 * opened (wpedpc_items_<rule>_<run>_<part>). Every item: id, title, kept (post ID
 * kept), result ('trash'|'deleted'|'error'|'skipped').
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

	/** Posts in each stored part of a list. */
	const PART = 100;

	/** File names kept per post in the history (the counts are always complete). */
	const MAX_NAMES = 20;

	/**
	 * Title as plain text, for the screens drawn with JavaScript and the CSV:
	 * get_the_title() returns quotes and ampersands as HTML entities.
	 *
	 * @param int $post_id Post or rule.
	 * @return string
	 */
	public static function plain_title( $post_id ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' );
		return '' !== trim( $title ) ? $title : __( '(no title)' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress' own text.
	}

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
		$title   = self::plain_title( $post_id );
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
		$item = array( 'id' => $post_id, 'title' => $title, 'kept' => $kept_id, 'result' => $state );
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
	 * Runs of a rule, oldest first, each one with its number.
	 *
	 * @param int $campaign_id Rule ID.
	 * @return array[]
	 */
	public static function runs( $campaign_id ) {
		$logs = get_post_meta( $campaign_id, 'logs', true );
		$runs = array();
		$last = 0;
		foreach ( is_array( $logs ) ? $logs : array() as $log ) {
			if ( ! is_array( $log ) ) {
				continue;
			}
			$last       = isset( $log['key'] ) ? (int) $log['key'] : $last + 1; // Runs of 6.x have no number.
			$log['key'] = $last;
			$runs[]     = $log;
		}
		return $runs;
	}

	/**
	 * Adds a run to the history of a rule.
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param array $run         Run data (see class doc).
	 * @return int Number of the run.
	 */
	public static function record_run( $campaign_id, $run ) {
		$runs  = self::runs( $campaign_id );
		$last  = end( $runs );
		$key   = $last ? $last['key'] + 1 : 1;
		$items = isset( $run['items'] ) ? (array) $run['items'] : array();
		unset( $run['items'] );
		$runs[] = array_merge( array(
			'started' => time(),
			'took'    => 0,
			'mode'    => '1',
			'status'  => 0,
			'removed' => 0,
			'action'  => 'trash',
			'stopped' => false,
			'listed'  => 0,
			'files'   => 0,
		), $run, array( 'key' => $key ) );
		$listed = count( $runs ) - self::MAX_RUNS_WITH_ITEMS;
		foreach ( $runs as $i => $old ) {
			if ( $i < $listed && isset( $old['listed'] ) ) {
				self::delete_items( $campaign_id, $old );
				unset( $runs[ $i ]['listed'] );
			}
		}
		update_post_meta( $campaign_id, 'logs', array_slice( $runs, -self::MAX_RUNS ) );
		if ( $items ) {
			self::update_run( $campaign_id, $key, array( 'items' => $items ) );
		}
		return $key;
	}

	/**
	 * Updates a run that is still in progress (batched clean-ups).
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param int   $key         Number returned by record_run().
	 * @param array $changes     Keys to set; 'items' are appended.
	 */
	public static function update_run( $campaign_id, $key, $changes ) {
		$runs  = self::runs( $campaign_id );
		$items = isset( $changes['items'] ) ? array_values( (array) $changes['items'] ) : array();
		unset( $changes['items'] );
		foreach ( $runs as $i => $run ) {
			if ( $run['key'] !== (int) $key ) {
				continue;
			}
			$run    = array_merge( $run, $changes );
			$listed = isset( $run['listed'] ) ? (int) $run['listed'] : 0;
			foreach ( $items as $item ) {
				$run['files'] = ( isset( $run['files'] ) ? (int) $run['files'] : 0 ) + ( isset( $item['files_deleted'] ) ? (int) $item['files_deleted'] : 0 );
			}
			$items = array_slice( $items, 0, max( 0, self::MAX_ITEMS - $listed ) );
			while ( $items ) {
				$option = self::items_option( $campaign_id, $key, (int) floor( $listed / self::PART ) );
				$stored = $listed % self::PART ? (array) get_option( $option, array() ) : array();
				$add    = array_splice( $items, 0, self::PART - $listed % self::PART );
				update_option( $option, array_merge( $stored, $add ), false );
				$listed += count( $add );
			}
			$run['listed'] = $listed;
			$runs[ $i ]    = $run;
			update_post_meta( $campaign_id, 'logs', $runs );
			return;
		}
	}

	/**
	 * Option that holds one part of the list of a run.
	 *
	 * @param int $campaign_id Rule ID.
	 * @param int $key         Number of the run.
	 * @param int $part        Part, from 0.
	 * @return string
	 */
	private static function items_option( $campaign_id, $key, $part ) {
		return 'wpedpc_items_' . (int) $campaign_id . '_' . (int) $key . '_' . (int) $part;
	}

	/**
	 * List of posts of a run.
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param array $run         Run, from runs() or all_runs().
	 * @return array[]
	 */
	public static function items( $campaign_id, $run ) {
		$items = array();
		$parts = isset( $run['listed'] ) ? (int) ceil( $run['listed'] / self::PART ) : 0;
		for ( $part = 0; $part < $parts; $part++ ) {
			$items = array_merge( $items, (array) get_option( self::items_option( $campaign_id, $run['key'], $part ), array() ) );
		}
		return $items;
	}

	/**
	 * Deletes the list of posts of a run.
	 *
	 * @param int   $campaign_id Rule ID.
	 * @param array $run         Run.
	 */
	private static function delete_items( $campaign_id, $run ) {
		$parts = isset( $run['listed'] ) ? (int) ceil( $run['listed'] / self::PART ) : 0;
		for ( $part = 0; $part < $parts; $part++ ) {
			delete_option( self::items_option( $campaign_id, $run['key'], $part ) );
		}
	}

	/**
	 * Deletes the history of a rule.
	 *
	 * @param int $campaign_id Rule ID.
	 * @return bool
	 */
	public static function clear( $campaign_id ) {
		foreach ( self::runs( $campaign_id ) as $run ) {
			self::delete_items( $campaign_id, $run );
		}
		return delete_post_meta( $campaign_id, 'logs' );
	}

	/**
	 * The history goes away with its rule.
	 *
	 * @param int $post_id Post about to be deleted for good.
	 */
	public static function on_delete( $post_id ) {
		if ( 'wpedpcampaign' === get_post_type( $post_id ) ) {
			self::clear( $post_id );
		}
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
			foreach ( self::runs( $id ) as $log ) {
				if ( empty( $log['started'] ) ) {
					continue;
				}
				$log['campaign_id'] = (int) $id;
				$log['campaign']    = self::plain_title( $id );
				$log['index']       = $log['key'];
				$runs[]             = $log;
			}
		}
		usort( $runs, function ( $a, $b ) {
			return (int) $b['started'] - (int) $a['started'] ? (int) $b['started'] - (int) $a['started'] : $b['index'] - $a['index'];
		} );
		return $runs;
	}
}
