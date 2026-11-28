<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
	exit;

/**
 * Tells whether a URL fragment (an uploads-relative path) appears in the content
 * of any other live post.
 *
 * @param string $needle          Uploads-relative path, e.g. 2026/11/photo (no extension).
 * @param int    $exclude_post_id The copy being deleted.
 * @return bool
 */
function wpedpc_upload_path_in_use( $needle, $exclude_post_id ) {
	global $wpdb;
	if ( '' === $needle ) {
		return true; // Unknown: be safe and keep the file.
	}
	$found = $wpdb->get_var( $wpdb->prepare(
		"SELECT ID FROM {$wpdb->posts}
		WHERE post_content LIKE %s AND ID <> %d
		AND post_type NOT IN ( 'revision', 'attachment' )
		AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
		LIMIT 1",
		'%' . $wpdb->esc_like( $needle ) . '%',
		$exclude_post_id
	) );
	return ! empty( $found );
}

/**
 * Tells whether an attachment is still used by another post: as its featured
 * image or referenced in its content (any size of the image).
 *
 * @param int $attachment_id   Attachment ID.
 * @param int $exclude_post_id The copy being deleted.
 * @return bool
 */
function wpedpc_attachment_in_use( $attachment_id, $exclude_post_id ) {
	global $wpdb;
	$thumb_of = $wpdb->get_var( $wpdb->prepare(
		"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s AND post_id <> %d LIMIT 1",
		(string) $attachment_id,
		$exclude_post_id
	) );
	if ( $thumb_of ) {
		return true;
	}
	$file = get_post_meta( $attachment_id, '_wp_attached_file', true ); // e.g. 2026/11/photo.jpg
	if ( empty( $file ) ) {
		return false;
	}
	// Without extension, so sized variants (photo-300x200.jpg) also match.
	$base = preg_replace( '/\.[^.\/]+$/', '', $file );
	return wpedpc_upload_path_in_use( $base, $exclude_post_id );
}

/**
 * Deletes (or trashes) one post copy and, only when deleting permanently, its
 * media: attached files and images in content. Files are only removed when
 * they are inside the uploads folder and no other post uses them.
 *
 * @param int             $post_id  The copy to delete.
 * @param WPEDPC_Campaign $campaign Campaign settings (movetotrash, deletemedia, delimgcontent).
 * @param int|string      $ok_id    The post that is kept. May be empty (Pro rows have no ok_id).
 * @return array { deleted: bool, skipped: bool, messages: string[] (HTML-escaped) }
 */
function wpedpc_delete_post_copy( $post_id, $campaign, $ok_id = '' ) {
	$post_id = absint( $post_id );
	$ok_id   = absint( $ok_id );
	// files: names of the files deleted with the post and of the ones kept because another post uses them.
	$result  = array( 'deleted' => false, 'skipped' => false, 'messages' => array(), 'files' => array( 'deleted' => array(), 'kept' => array() ) );
	$post    = get_post( $post_id );

	// Last check before deleting: protected posts are never touched, even if a
	// list built before they were protected still has them.
	$protected = in_array( $post_id, WPEDPC_Finder::excluded_ids( $campaign ), true );
	if ( ! $post || $protected || 'wpedpcampaign' === $post->post_type || 'attachment' === $post->post_type || ( $ok_id && $post_id === $ok_id ) ) {
		$result['skipped']    = true;
		/* translators: %d: post ID. */
		$result['messages'][] = sprintf( esc_html__( '-- Post %d skipped: not found or protected.', 'etruel-del-post-copies' ), $post_id );
		return $result;
	}

	// The post must still be of a type and a status the rule works on: the list
	// may be some minutes old, or come from an add-on filter.
	$types    = array_keys( array_filter( (array) $campaign->cpostypes ) );
	$statuses = array_keys( array_filter( (array) $campaign->cposstatuses ) );
	$in_rule  = ( ! $types || in_array( $post->post_type, $types, true ) ) && ( ! $statuses || in_array( $post->post_status, $statuses, true ) );

	// The copy is only removed while the post kept in its place still exists.
	$kept_ok = ! $ok_id || ( get_post_status( $ok_id ) && 'trash' !== get_post_status( $ok_id ) );

	/**
	 * Last word before a post is removed. Return false to skip it (for example,
	 * an add-on checks again that the post still matches its rule).
	 *
	 * @param bool    $remove   True to remove.
	 * @param WP_Post $post     Post about to be removed.
	 * @param object  $campaign Rule.
	 * @param int     $ok_id    Post kept instead (0 when none).
	 */
	if ( ! $in_rule || ! $kept_ok || ! apply_filters( 'wpedpc_can_remove_post', true, $post, $campaign, $ok_id ) ) {
		$result['skipped']    = true;
		/* translators: %d: post ID. */
		$result['messages'][] = sprintf( esc_html__( '-- Post %d skipped: it does not match the rule any more.', 'etruel-del-post-copies' ), $post_id );
		return $result;
	}

	$force = empty( $campaign->movetotrash );
	if ( ! $force && 'trash' === $post->post_status ) {
		// Already in the Trash: a second wp_delete_post() would delete it permanently.
		$result['skipped']    = true;
		/* translators: %d: post ID. */
		$result['messages'][] = sprintf( esc_html__( '-- Post %d is already in the Trash.', 'etruel-del-post-copies' ), $post_id );
		return $result;
	}

	if ( $force ) {
		if ( ! empty( $campaign->deletemedia ) ) {
			$attachments = get_children( array( 'post_parent' => $post_id, 'post_type' => 'attachment', 'fields' => 'ids' ) );
			foreach ( (array) $attachments as $attachment_id ) {
				$attachment_id = is_object( $attachment_id ) ? $attachment_id->ID : (int) $attachment_id;
				$file_name     = wpedpc_attachment_name( $attachment_id );
				if ( wpedpc_attachment_in_use( $attachment_id, $post_id ) ) {
					$result['files']['kept'][] = $file_name;
					/* translators: %d: attachment ID. */
					$result['messages'][] = sprintf( esc_html__( '-- Attachment %d kept: another post uses it.', 'etruel-del-post-copies' ), $attachment_id );
					continue;
				}
				if ( wp_delete_attachment( $attachment_id, true ) ) {
					$result['files']['deleted'][] = $file_name;
					/* translators: %d: attachment ID. */
					$result['messages'][] = sprintf( esc_html__( '-- Attachment %d deleted.', 'etruel-del-post-copies' ), $attachment_id );
				}
			}
		}
		if ( ! empty( $campaign->delimgcontent ) ) {
			$result['messages'] = array_merge( $result['messages'], wpedpc_delete_content_images( $post, $result['files'] ) );
		}
	} elseif ( ! empty( $campaign->deletemedia ) || ! empty( $campaign->delimgcontent ) ) {
		$result['messages'][] = esc_html__( '-- Media kept: the post goes to the Trash, so its files are not touched.', 'etruel-del-post-copies' );
	}

	// wp_delete_post() removes the post meta itself when deleting permanently; in
	// Trash mode the meta must stay (WordPress stores _wp_trash_meta_* there).
	$result['deleted'] = (bool) wp_delete_post( $post_id, $force );
	return $result;
}

/**
 * File name of an attachment, for the history ("photo.jpg"), or "#ID" if it has no file.
 *
 * @param int $attachment_id Attachment.
 * @return string
 */
function wpedpc_attachment_name( $attachment_id ) {
	$file = get_attached_file( $attachment_id );
	return $file ? wp_basename( $file ) : '#' . (int) $attachment_id;
}

/**
 * Deletes the images found in the content of a post copy, only if they live in
 * the uploads folder and no other post references them.
 *
 * @param WP_Post    $post  The copy.
 * @param array|null $files Optional. Gets the names of the deleted ('deleted') and kept ('kept') files.
 * @return string[] HTML-escaped messages.
 */
function wpedpc_delete_content_images( $post, &$files = null ) {
	if ( ! is_array( $files ) ) {
		$files = array( 'deleted' => array(), 'kept' => array() );
	}
	$messages = array();
	$images   = array_values( array_unique( (array) apply_filters( 'wpedpc_parseImages', array(), $post->post_content ) ) );
	if ( empty( $images ) ) {
		return $messages;
	}
	$uploads  = wp_get_upload_dir();
	$base_dir = realpath( $uploads['basedir'] );
	$base_url = preg_replace( '#^https?:#i', '', untrailingslashit( $uploads['baseurl'] ) ) . '/';
	$perma    = get_permalink( $post->ID );

	foreach ( $images as $src ) {
		$src = html_entity_decode( trim( $src ) );
		$url = $perma ? apply_filters( 'wpedpc_getRelativeUrl', $perma, $src ) : $src;
		$url = strtok( $url, '?#' );
		$url_noscheme = preg_replace( '#^https?:#i', '', $url );
		if ( ! $base_dir || 0 !== strpos( $url_noscheme, $base_url ) ) {
			/* translators: %s: image URL. */
			$messages[] = sprintf( esc_html__( '-- Image %s kept: it is not in the uploads folder.', 'etruel-del-post-copies' ), esc_html( $src ) );
			continue;
		}
		$relative = rawurldecode( substr( $url_noscheme, strlen( $base_url ) ) );
		$real     = realpath( $base_dir . DIRECTORY_SEPARATOR . $relative );
		// Hard barrier: the resolved file must be inside uploads (no ../ escapes).
		if ( ! $real || ! is_file( $real ) || 0 !== strpos( $real, $base_dir . DIRECTORY_SEPARATOR ) ) {
			/* translators: %s: image URL. */
			$messages[] = sprintf( esc_html__( '-- Image %s kept: file not found in the uploads folder.', 'etruel-del-post-copies' ), esc_html( $src ) );
			continue;
		}

		// Prefer the attachment (deletes all sizes and its database row).
		$attachment_id = attachment_url_to_postid( $uploads['baseurl'] . '/' . $relative );
		if ( ! $attachment_id ) {
			$attachment_id = attachment_url_to_postid( $uploads['baseurl'] . '/' . preg_replace( '/-\d+x\d+(\.[^.\/]+)$/', '$1', $relative ) );
		}
		if ( $attachment_id ) {
			$file_name = wpedpc_attachment_name( $attachment_id );
			if ( wpedpc_attachment_in_use( $attachment_id, $post->ID ) ) {
				$files['kept'][] = $file_name;
				/* translators: %s: image URL. */
				$messages[] = sprintf( esc_html__( '-- Image %s kept: another post uses it.', 'etruel-del-post-copies' ), esc_html( $src ) );
				continue;
			}
			if ( wp_delete_attachment( $attachment_id, true ) ) {
				$files['deleted'][] = $file_name;
				/* translators: 1: image URL, 2: attachment ID. */
				$messages[] = sprintf( esc_html__( '-- Image %1$s deleted (attachment %2$d).', 'etruel-del-post-copies' ), esc_html( $src ), $attachment_id );
			}
			continue;
		}

		// A file in uploads without attachment: delete it only if nobody else uses it.
		if ( wpedpc_upload_path_in_use( $relative, $post->ID ) ) {
			$files['kept'][] = wp_basename( $relative );
			$messages[] = sprintf( esc_html__( '-- Image %s kept: another post uses it.', 'etruel-del-post-copies' ), esc_html( $src ) );
			continue;
		}
		wp_delete_file( $real );
		$files['deleted'][] = wp_basename( $relative );
		/* translators: %s: file path inside the uploads folder. */
		$messages[] = sprintf( esc_html__( '-- Image file %s deleted.', 'etruel-del-post-copies' ), esc_html( $relative ) );
	}
	return $messages;
}

if (!class_exists('wpedpc_run_campaign')) :

	class wpedpc_run_campaign {

		function __construct() {

			add_filter('wpedpc_run_campaign', array($this, 'options_quickdo'), 10, 3);
			add_filter('wpedpc_parseImages', array($this, 'wpedpc_parseImages'), 10, 2);
			add_filter('wpedpc_getRelativeUrl', array($this, 'wpedpc_getRelativeUrl'), 10, 2);
			add_filter('wpedpc_getReadUrl', array($this, 'wpedpc_getReadUrl'), 10, 1);
			add_filter('wpedpc_get_domain', array($this, 'wpedpc_get_domain'), 10, 1);
		}

		function options_quickdo($post_id, $quickdo = 'WPdpc_auto', $response = array()) {
			if (!is_array($response)) {
				$response = array();
			}
			$error = false;
			if ($quickdo == 'WPdpc_logerase') {
				if (delete_post_meta($post_id, 'logs')) {
					$response['message'] = __('Logs of campaign deleted', 'etruel-del-post-copies');
				} else {
					$response['message'] = __('Something goes wrong.  The log was not deleted.', 'etruel-del-post-copies');
					$error = true;
				}
			} elseif ($quickdo == 'WPdpc_now') {
				$response = $this->run('now', $post_id, $response);
			} elseif ($quickdo == 'WPdpc_show') {
				$response = $this->run('show', $post_id, $response);
			} elseif ($quickdo == 'WPdpc_counter') {
				$response = $this->run('counter', $post_id, $response);
			} elseif ($quickdo == 'WPdpc_auto') {
				$response = $this->run('auto', $post_id, $response);
			}
			// The filter keeps returning an array: errors go in 'message' with success = false.
			if ( is_wp_error( $response ) ) {
				return array( 'success' => false, 'message' => $response->get_error_message(), 'results' => '' );
			}
			if ( ! is_array( $response ) ) {
				$response = array(); // run() returns false when an inactive campaign is skipped by cron.
			}
			if (!$error) {
				$response['success'] = true;
			}
			return $response;
		}

		function run($mode = 'auto', $post_id = 0, $response = array()) {
			$post_id = absint( $post_id );
			if ( ! $post_id || 'wpedpcampaign' !== get_post_type( $post_id ) ) {
				return new WP_Error( 'wpedpc_invalid_campaign', __( 'The supplied ID is not a campaign.', 'etruel-del-post-copies' ) );
			}
			$wpedpc_campaign = new WPEDPC_Campaign($post_id);

			if (!$wpedpc_campaign->active && $mode == 'auto') {
				return false;
			}

			// Modes that delete take a per-campaign lock. It is a transient, so it
			// expires on its own if the request dies, and it is always released.
			$lock = '';
			if ( in_array( $mode, array( 'now', 'auto' ), true ) ) {
				$lock = 'wpedpc_lock_' . (int) $wpedpc_campaign->ID;
				if ( get_transient( $lock ) ) {
					return new WP_Error( 'wpedpc_locked', __( 'This campaign is already running.', 'etruel-del-post-copies' ) );
				}
				set_transient( $lock, time(), 10 * MINUTE_IN_SECONDS );
			}
			try {
				return $this->run_campaign( $mode, $wpedpc_campaign, $response );
			} finally {
				if ( $lock ) {
					delete_transient( $lock );
				}
			}
		}

		/**
		 * Detects (and in 'now'/'auto' modes deletes) the copies of a campaign.
		 * Called by run() once the lock is taken.
		 */
		private function run_campaign( $mode, $wpedpc_campaign, $response ) {
			$deletemedia   = $wpedpc_campaign->deletemedia;
			$delimgcontent = $wpedpc_campaign->delimgcontent;
			$time_start    = microtime( true );
			$results = $message = '';
			if ( 'now' === $mode ) {
				$message .= esc_html__( 'Deleting:', 'etruel-del-post-copies' ) . ' ';
			}

			// Detection by SQL (B2, P2, F5, F6). The limit counts copies, and only
			// applies to runs that delete; the preview shows everything.
			$limit = in_array( $mode, array( 'now', 'auto' ), true ) ? (int) $wpedpc_campaign->wpedpc_limit : 0;
			// Rows of any rule type, without protected or repeated posts.
			$found = WPEDPC_Finder::rows( $wpedpc_campaign, array( 'limit' => $limit ) );
			$dupes = $found['rows'];
			if ( 'unavailable' === $found['type'] ) {
				// The add-on of this rule type is not active: nothing runs and nothing is logged.
				if ( 'auto' === $mode ) {
					// Next try at the next scheduled time, not at every cron tick.
					update_post_meta( $wpedpc_campaign->ID, 'schedule', edel_post_copies::wpedpc_cron_next( $wpedpc_campaign->period ) );
					return array( 'success' => true );
				}
				return $response;
			}

			if ($mode == 'show') {
				$dispcount = 0;
				// Every value printed here is escaped: this HTML is inserted with .html() (S6).
				$del_icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 512"><path d="M207.6 256l107.72-107.72c6.23-6.23 6.23-16.34 0-22.58l-25.03-25.03c-6.23-6.23-16.34-6.23-22.58 0L160 208.4 52.28 100.68c-6.23-6.23-16.34-6.23-22.58 0L4.68 125.7c-6.23 6.23-6.23 16.34 0 22.58L112.4 256 4.68 363.72c-6.23 6.23-6.23 16.34 0 22.58l25.03 25.03c6.23 6.23 16.34 6.23 22.58 0L160 303.6l107.72 107.72c6.23 6.23 16.34 6.23 22.58 0l25.03-25.03c6.23-6.23 6.23-16.34 0-22.58L207.6 256z"/></svg>';
				$date_format = get_option('date_format') . ' H:i:s';
				$uploads = wp_get_upload_dir();
				$uploads_url = preg_replace( '#^https?:#i', '', untrailingslashit( $uploads['baseurl'] ) ) . '/';
				$results .= '<div class="wrap">
			<h2>' . esc_html__('Showing posts to delete', 'etruel-del-post-copies') . '</h2>';
				$results .= '<table class="widefat"><thead>
			  <tr>
				<th></th>
				<th scope="col">' . esc_html__('Post ID', 'etruel-del-post-copies') . '</th>
				<th scope="col">' . esc_html__('Title', 'etruel-del-post-copies') . '</th>
				<th scope="col">' . esc_html__('Category', 'etruel-del-post-copies') . '</th>
				<th scope="col">' . esc_html__('Post Date', 'etruel-del-post-copies') . '</th>
				<th></th>
				<th scope="col">' . esc_html__('Correct Post ID', 'etruel-del-post-copies') . '</th>
				<th scope="col">' . esc_html__('Correct Post Date', 'etruel-del-post-copies') . '</th>
			  </tr>
			</thead>
			<tbody id="delbox">';

				if (!empty($dupes)){
					foreach ($dupes as $dupe) {
						$postid = absint( $dupe->ID );
						if ( ! $postid ) {
							continue;
						}
						$title = $dupe->post_title;
						$wpcontent = ! empty( $dupe->post_content ) ? $dupe->post_content : get_post_field( 'post_content', $postid );

						$cat_id = ($wpedpc_campaign->allcat || empty($dupe->term_id)) ? '' : $dupe->term_id;
						if ($cat_id != '') {
							$cat_name = esc_html( get_cat_name($cat_id) );
						} else {
							$cat_name = wp_kses_post( get_the_category_list(', ', '', $postid) );
						}

						$postdate = esc_html( date($date_format, strtotime($dupe->post_date)) );
						$perma = get_permalink($postid);
						// Pro rows (delete by date) have no kept post: ok_id is empty.
						$okpostid = ! empty( $dupe->ok_id ) ? absint( $dupe->ok_id ) : 0;
						$okpostdate = ( $okpostid && ! empty( $dupe->ok_date ) ) ? esc_html( date($date_format, strtotime($dupe->ok_date)) ) : '';
						$okperma = $okpostid ? get_permalink($okpostid) : '';

						$cmedias = "";
						if ($deletemedia) {  //images attached
							$media = get_children(array('post_parent' => $postid, 'post_type' => 'attachment'));
							if (!empty($media)) {
								foreach ($media as $file) {
									$cmedias .= '<b>' . esc_html__( 'Attached Media', 'etruel-del-post-copies' ) . '</b> ID: ' . (int) $file->ID . ', ' . esc_html( $file->guid ) . '<br>';
								}
							}
						}
						if ($delimgcontent) {  //images in content
							$images = array_values(array_unique((array) apply_filters('wpedpc_parseImages', array(), $wpcontent)));
							foreach ($images as $imagen_src) {
								$imagen_src_real = $perma ? apply_filters('wpedpc_getRelativeUrl', $perma, $imagen_src) : $imagen_src;
								$in_uploads = ( 0 === strpos( preg_replace( '#^https?:#i', '', $imagen_src_real ), $uploads_url ) );
								$cmedias .= '<b>' . esc_html__( 'Img in content', 'etruel-del-post-copies' ) . '</b>: ' . esc_html( $imagen_src_real ) . ' ';
								$cmedias .= $in_uploads ? esc_html__( '(in uploads: may be deleted if no other post uses it)', 'etruel-del-post-copies' ) : esc_html__( '(outside uploads: never deleted)', 'etruel-del-post-copies' );
								$cmedias .= '<br>';
							}
						}

						$custom_field_keys = get_post_custom_keys($postid);
						$claves = "";
						if (is_array($custom_field_keys)) {
							foreach ($custom_field_keys as $meta_key) {
								$meta_key = trim($meta_key);
								if ('' === $meta_key || '_' == $meta_key[0])
									continue;
								$claves .= '<b>' . esc_html__( 'Meta key', 'etruel-del-post-copies' ) . '</b>: ' . esc_html( $meta_key ) . '<br>';
							}
						}
						$ok_del_cell = $okpostid ? $this->wpedpc_get_delete_post_link($del_icon, '<div class="postdel" rel="' . $okpostid . '">', '</div>', $okpostid, true) : '';
						$ok_id_cell = $okpostid ? '<a href="' . esc_url( $okperma ) . '" target="_blank" rel="noopener">' . $okpostid . '</a>' : '';
						$results .= '<tr class="' . $postid . ' ' . $okpostid . '">
						<td class="' . $postid . '_loading_td">' . $this->wpedpc_get_delete_post_link($del_icon, '<div class="postdel" rel="' . $postid . '">', '</div>', $postid, true) . '</td>
						<td><a href="' . esc_url( $perma ) . '" target="_blank" rel="noopener" title="' . esc_attr__('Open post in new tab.', 'etruel-del-post-copies') . '">' . $postid . '</a></td>
						<td><a title="' . esc_attr__('View Details.', 'etruel-del-post-copies') . '" class="clickdetail">' . esc_html( $title ) . '</a><br><span class="rowdetail" style="display: none;">' . $claves . $cmedias . '</span></td>
						<td>' . $cat_name . '</td>
						<td>' . $postdate . '</td>
						<td class="' . $okpostid . '_loading_td">' . $ok_del_cell . '</td>
						<td>' . $ok_id_cell . '</td>
						<td>' . $okpostdate . '</td>
					</tr>';
						$dispcount++;
					}
				}
					
				$results .= '</tbody><tfoot><tr>
			<td>' . esc_html__('Total', 'etruel-del-post-copies') . ': ' . (int) $dispcount . '</td></tr>
			</tfoot>
			</table>
			</div>';
			} elseif ($mode == 'counter') {

				$args = array(
					'post_status' => array('publish', 'published'),
					'posts_per_page' => -1,
					'fields' => 'all',
				);
				
				$posts = get_posts($args);
				$title_counts = array();
				
				
				foreach ($posts as $post) {
					if (!isset($title_counts[$post->post_title])) {
						$title_counts[$post->post_title] = 0;
					}
					$title_counts[$post->post_title]++;
				}
				
				
				$dispcount = 0;
				foreach ($title_counts as $count) {
					if ($count > 1) {
						$dispcount += $count;
					}
				}
			} else {  //*************************************  mode = DELETE   *********************
				
				$dispcount = 0;
				$statuserr = 0;
				$items     = array();
				foreach ( (array) $dupes as $dupe ) {
					$postid = isset( $dupe->ID ) ? absint( $dupe->ID ) : 0;
					if ( ! $postid ) {
						continue;
					}
					// One safe path for files and post (S3, B7, B8, B12). ok_id may be empty (Pro rows).
					$removal = WPEDPC_Cleaner::remove( $postid, $wpedpc_campaign, isset( $dupe->ok_id ) ? $dupe->ok_id : 0 );
					$items[] = $removal['item'];
					$mensaje = implode( '<br>', $removal['messages'] );
					$mensaje = ( '' !== $mensaje ) ? $mensaje . '<br>' : '';
					if ( 'error' === $removal['item']['result'] ) {
						/* translators: 1: post ID, 2: post URL. */
						$mensaje = sprintf( esc_html__( '!! Problem deleting post %1$s - %2$s !!', 'etruel-del-post-copies' ), (int) $postid, esc_url( get_permalink( $postid ) ) ) . '<br>' . $mensaje;
						$statuserr++;
					} elseif ( $removal['deleted'] ) {
						/* translators: 1: post title, 2: post ID. */
						$mensaje = sprintf( esc_html__( '"%1$s" (ID #%2$s) deleted.', 'etruel-del-post-copies' ), esc_html( $removal['item']['title'] ), (int) $postid ) . '<br>' . $mensaje;
						$dispcount++;
					}
					if ( 'now' === $mode ) {
						$message .= $mensaje;
					}
				}

				// History of the run, with the list of posts (F4). Only logs and schedule
				// are saved: __save() rewrote every field (B4, B1-bis).
				WPEDPC_Cleaner::record_run( $wpedpc_campaign->ID, array(
					'started' => time(),
					'took'    => microtime( true ) - $time_start,
					'mode'    => ( 'auto' === $mode ) ? '0' : '1',
					'status'  => $statuserr,
					'removed' => $dispcount,
					'action'  => empty( $wpedpc_campaign->movetotrash ) ? 'delete' : 'trash',
					'items'   => $items,
				) );
				$wpedpc_campaign->schedule = edel_post_copies::wpedpc_cron_next( $wpedpc_campaign->period );
				update_post_meta( $wpedpc_campaign->ID, 'schedule', $wpedpc_campaign->schedule );
			}
			if ($mode == 'now') {
				$message .= 'Total: ' . $dispcount . ' ' . __('deleted posts copies!', 'etruel-del-post-copies');
			}
			if ($mode == 'show') {
				$message .= '<p>Total: <strong>' . $dispcount . '</strong> ' . __('Posts copies!', 'etruel-del-post-copies') . '<br/>' . __('Go to Campaign Results to see the list.', 'etruel-del-post-copies') . '</p>';
			}
			if ($mode == 'counter') {
				$message .= '<div class="updated fade"><p>Total: <strong>' . $dispcount . '</strong> ' . __('posts copies!', 'etruel-del-post-copies') . '</p></div>';
			}

			$response['message'] = $message;
			$response['results'] = $results;
			return ($mode == 'auto' ? array('success' => true) : $response );
		}

		function wpedpc_parseImages($images, $text) {
			preg_match_all('/<img(.+?)src=\"(.+?)\"(.*?)>/', $text, $images);  //for tag img
			preg_match_all('/<link rel=\"(.+?)\" type=\"image\/jpg\" href=\"(.+?)\"(.+?)\/>/', $text, $images2); // for rel=enclosure
			array_push($images, $images2);  // sum all items to array 
			return $images[2];
		}

		function wpedpc_getRelativeUrl($baseUrl, $relative) {
			$schemes = array('http', 'https', 'ftp');
			foreach ($schemes as $scheme) {
				if (strpos($relative, "{$scheme}://") === 0) //if not relative
					return $relative;
			}

			$urlInfo = parse_url($baseUrl);

			$basepath = $urlInfo['path'];
			$basepathComponent = explode('/', $basepath);
			$resultPath = $basepathComponent;
			$relativeComponent = explode('/', $relative);
			$last = array_pop($relativeComponent);
			foreach ($relativeComponent as $com) {
				if ($com === '') {
					$resultPath = array('');
				} else if ($com == '.') {
					$cur = array_pop($resultPath);
					if ($cur === '') {
						array_push($resultPath, $cur);
					} else {
						array_push($resultPath, '');
					}
				} else if ($com == '..') {
					if (count($resultPath) > 1)
						array_pop($resultPath);
					array_pop($resultPath);
					array_push($resultPath, '');
				} else {
					if (count($resultPath) > 1)
						array_pop($resultPath);
					array_push($resultPath, $com);
					array_push($resultPath, '');
				}
			}
			array_pop($resultPath);
			array_push($resultPath, $last);
			$resultPathReal = implode('/', $resultPath);
			return $urlInfo['scheme'] . '://' . $urlInfo['host'] . $resultPathReal;
		}

		function wpedpc_getReadUrl($url) {
			$headers = get_headers($url);
			foreach ($headers as $header) {
				$parts = explode(':', $header, 2);
				if (strtolower($parts[0]) == 'location')
					return trim($parts[1]);
			}
			return $url;
		}

		function wpedpc_get_domain($url) {
			$pieces = parse_url($url);
			$domain = isset($pieces['host']) ? $pieces['host'] : '';
			if (preg_match('/(?P<domain>[a-z0-9][a-z0-9\-]{1,63}\.[a-z\.]{2,6})$/i', $domain, $regs)) {
				return $regs['domain'];
			}
			return false;
		}

		function wp_delete_post_link($link = 'Delete', $before = '', $after = '') {
			echo wpedpc_get_delete_post_link($link, $before, $after);
		}

		function wpedpc_get_delete_post_link($link = 'Delete', $before = '', $after = '', $postid = 0, $ajaxcall = false) {
			$nogo = '';
			if ($postid == 0) {
				global $post;
				if ($post->post_type == 'page') {
					if (!current_user_can('edit_page', $post->ID)) {
						return '';
					}
				} else {
					if (!current_user_can('edit_post', $post->ID)) {
						return '';
					}
				}
				$link = '<a href="' . wp_nonce_url(admin_url('post.php?action=delete&post=' . $post->ID), 'delete-post_' . $post->ID) . '">' . $link . '</a>';
			} else {
				if (!current_user_can('edit_post', $postid)) {
					return '';
				}
				$link = '<a href="' . wp_nonce_url(admin_url('post.php?action=delete&post=' . (int) $postid), 'delete-post_' . (int) $postid) . '">' . $link . '</a>';
			}
			return $before . $link . $after;
		}

	}

	endif;

$run_campaign = new wpedpc_run_campaign();
