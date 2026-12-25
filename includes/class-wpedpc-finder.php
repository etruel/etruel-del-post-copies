<?php
/**
 * Duplicate finder: detects groups of duplicate posts with SQL.
 *
 * Replaces the old "read N posts ordered by title and group them in PHP"
 * approach (B2, P2): the database returns only the posts whose title and/or
 * content is repeated, so duplicates are found whatever the size of the site.
 * The posts-per-run limit is applied to the copies found, not to the posts read.
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPEDPC_Finder class.
 */
class WPEDPC_Finder {

	/**
	 * Which copy is kept in each group. MIN/MAX are the legacy values (lowest or
	 * highest post ID) still stored in the "minmax" meta and read by the Pro add-on.
	 *
	 * @return array value => label
	 */
	public static function keep_rules() {
		return array(
			'oldest'   => __( 'The oldest post', 'etruel-del-post-copies' ),
			'newest'   => __( 'The newest post', 'etruel-del-post-copies' ),
			'modified' => __( 'The most recently edited post', 'etruel-del-post-copies' ),
			'comments' => __( 'The post with most comments', 'etruel-del-post-copies' ),
			'featured' => __( 'The post with a featured image', 'etruel-del-post-copies' ),
		);
	}

	/**
	 * Keep rule of a campaign, falling back to the legacy minmax meta.
	 *
	 * @param object $campaign WPEDPC_Campaign.
	 * @return string
	 */
	public static function campaign_keep_rule( $campaign ) {
		$rule = isset( $campaign->keeprule ) && is_string( $campaign->keeprule ) ? $campaign->keeprule : '';
		if ( isset( self::keep_rules()[ $rule ] ) ) {
			return $rule;
		}
		return ( isset( $campaign->minmax ) && 'MAX' === $campaign->minmax ) ? 'MAX' : 'MIN';
	}

	/**
	 * What a rule can remove. The free plugin only knows "duplicates"; add-ons
	 * register more (the Pro adds "Old posts") with the wpedpc_rule_types filter
	 * and then answer the wpedpc_find_posts_{type} filter with the post IDs.
	 *
	 * @return array type => { label, description }
	 */
	public static function rule_types() {
		$types = array(
			'duplicates' => array(
				'label'       => __( 'Duplicate posts', 'etruel-del-post-copies' ),
				'description' => __( 'Posts with the same title or content. One post of each group is kept.', 'etruel-del-post-copies' ),
			),
		);
		/**
		 * Rule types offered in the editor.
		 *
		 * @param array $types type => array( 'label' => string, 'description' => string ).
		 */
		$filtered = apply_filters( 'wpedpc_rule_types', $types );
		$out      = array( 'duplicates' => $types['duplicates'] );
		foreach ( (array) $filtered as $key => $type ) {
			$key = sanitize_key( $key );
			if ( $key && is_array( $type ) && ! empty( $type['label'] ) ) {
				$out[ $key ] = array(
					'label'       => (string) $type['label'],
					'description' => isset( $type['description'] ) ? (string) $type['description'] : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Type of a rule. A type saved by an add-on that is not active any more is
	 * "unavailable": the rule removes nothing until the add-on is back (it must
	 * not start removing duplicates by surprise). Rules without a type are
	 * duplicates rules.
	 *
	 * @param object $campaign WPEDPC_Campaign.
	 * @return string A key of rule_types(), or 'unavailable'.
	 */
	public static function rule_type( $campaign ) {
		$type = ( isset( $campaign->rule_type ) && is_string( $campaign->rule_type ) ) ? $campaign->rule_type : '';
		/**
		 * Lets an add-on give a type to rules saved before rule types existed.
		 *
		 * @param string $type     Saved type ('' if none).
		 * @param object $campaign Campaign.
		 */
		$type = apply_filters( 'wpedpc_campaign_rule_type', $type, $campaign );
		if ( '' === $type && ! empty( $campaign->ID ) && self::is_legacy_by_date( (int) $campaign->ID ) ) {
			// Saved with PRO 3.x as a date rule. Without the PRO it must not
			// become a duplicates rule: it stays "by_date" (unavailable below).
			$type = 'by_date';
		}
		$types = self::rule_types();
		if ( is_string( $type ) && isset( $types[ $type ] ) ) {
			return $type;
		}
		return ( ! is_string( $type ) || '' === $type ) ? 'duplicates' : 'unavailable';
	}

	/**
	 * Whether a rule without a type was saved by PRO 3.x as a date rule (one
	 * of its two date options on). Checked here too, so it works when the PRO
	 * is missing or too old to load.
	 *
	 * @param int $rule_id Rule ID.
	 * @return bool
	 */
	public static function is_legacy_by_date( $rule_id ) {
		return (bool) ( get_post_meta( $rule_id, 'bypostdate', true ) || get_post_meta( $rule_id, 'beforeperiod', true ) );
	}

	/**
	 * Pages no rule may ever remove: the front page, the posts page and the
	 * privacy policy page (and the WooCommerce shop, cart, checkout and
	 * account pages when they exist).
	 *
	 * @return int[]
	 */
	public static function core_protected_ids() {
		$ids = array();
		foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ) as $option ) {
			$id = (int) get_option( $option );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		/**
		 * Post IDs that no rule may remove, whatever the settings.
		 *
		 * @param int[] $ids Post IDs.
		 */
		return array_values( array_filter( array_map( 'absint', (array) apply_filters( 'wpedpc_always_protected_ids', array_values( $ids ) ) ) ) );
	}

	/**
	 * The posts a rule would remove, as the legacy rows (one object per post:
	 * ID, ok_id, ...). Duplicates come from find() and the wpedpc_after_query
	 * filter; other types from the wpedpc_find_posts_{type} filter. Whatever the
	 * source, protected posts are dropped, each post appears once and the limit
	 * is respected (an add-on can not skip "Never touch these posts").
	 *
	 * @param object $campaign WPEDPC_Campaign.
	 * @param array  $args {
	 *     @type int $limit Maximum number of posts (0 = no limit).
	 * }
	 * @return array { rows: object[], found: array (find() result), type: string }
	 */
	public static function rows( $campaign, $args = array() ) {
		$args  = wp_parse_args( $args, array( 'limit' => 0 ) );
		$type  = self::rule_type( $campaign );
		$found = array( 'groups' => array(), 'posts' => array(), 'copies' => 0 );

		if ( 'unavailable' === $type ) {
			return array( 'rows' => array(), 'found' => $found, 'type' => $type );
		}
		if ( 'duplicates' === $type ) {
			$found = self::find( $campaign, $args );
			if ( ! empty( $found['error'] ) ) {
				return array( 'rows' => array(), 'found' => $found, 'type' => $type, 'error' => $found['error'] );
			}
			// PRO 3.1 adds this filter even when it is too old to load its code.
			if ( ! function_exists( 'edpcoldestposts_makequery' ) ) {
				remove_filter( 'wpedpc_after_query', 'edpcoldestposts_makequery', 11 );
			}
			$rows = apply_filters( 'wpedpc_after_query', self::to_rows( $found ), $campaign );
		} else {
			$args['excluded'] = self::excluded_ids( $campaign );
			/**
			 * Posts removed by a rule of an add-on type, oldest first.
			 *
			 * @param int[]  $ids      Post IDs.
			 * @param object $campaign Campaign.
			 * @param array  $args     limit (0 = none), excluded (IDs that must not be returned).
			 */
			$ids  = apply_filters( 'wpedpc_find_posts_' . $type, array(), $campaign, $args );
			$rows = array();
			foreach ( (array) $ids as $id ) {
				$rows[] = (object) array( 'ID' => is_object( $id ) && isset( $id->ID ) ? $id->ID : $id, 'ok_id' => '', 'ok_date' => '' );
			}
		}

		return array( 'rows' => self::safe_rows( $rows, $campaign, (int) $args['limit'] ), 'found' => $found, 'type' => $type );
	}

	/**
	 * Drops protected posts, kept posts and repeated posts from a list of rows,
	 * and applies the limit.
	 *
	 * @param array  $rows     Rows (objects with ID and maybe ok_id).
	 * @param object $campaign Campaign.
	 * @param int    $limit    0 = no limit.
	 * @return object[]
	 */
	public static function safe_rows( $rows, $campaign, $limit = 0 ) {
		$excluded = array_flip( self::excluded_ids( $campaign ) );
		$seen     = array();
		$out      = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_object( $row ) || empty( $row->ID ) ) {
				continue;
			}
			$id = absint( $row->ID );
			$ok = ! empty( $row->ok_id ) ? absint( $row->ok_id ) : 0;
			if ( ! $id || isset( $excluded[ $id ] ) || isset( $seen[ $id ] ) || $id === $ok || $id === (int) $campaign->ID ) {
				continue;
			}
			$row->ID     = $id;
			$seen[ $id ] = true;
			$out[]       = $row;
			if ( $limit > 0 && count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * All the post IDs a campaign must never touch: its own exclusions plus the
	 * global ones from Settings.
	 *
	 * @param object $campaign WPEDPC_Campaign.
	 * @return int[]
	 */
	public static function excluded_ids( $campaign ) {
		$ids     = array();
		$sources = array( implode( ',', self::core_protected_ids() ) );
		if ( ! empty( $campaign->excluded_ids ) && is_scalar( $campaign->excluded_ids ) ) {
			$sources[] = (string) $campaign->excluded_ids;
		}
		if ( ! empty( $campaign->excluded_posts ) && is_array( $campaign->excluded_posts ) ) {
			$sources[] = implode( ',', $campaign->excluded_posts );
		}
		$options = function_exists( 'wpedpc_get_settings' ) ? wpedpc_get_settings() : array();
		if ( ! empty( $options['excluded_ids'] ) && is_scalar( $options['excluded_ids'] ) ) {
			$sources[] = (string) $options['excluded_ids'];
		}
		foreach ( $sources as $source ) {
			foreach ( preg_split( '/[\s,]+/', $source ) as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$ids[ $id ] = $id;
				}
			}
		}
		return array_values( $ids );
	}

	/**
	 * Finds the duplicate groups of a campaign.
	 *
	 * @param object $campaign WPEDPC_Campaign.
	 * @param array  $args {
	 *     @type int $limit Maximum number of copies (0 = no limit).
	 * }
	 * @return array {
	 *     @type array[] $groups Each: ok_id (int), ids (int[], kept one included, oldest first).
	 *     @type array   $posts  Post data by ID: ID, post_title, post_date, post_modified,
	 *                           comment_count, post_status, post_type, featured.
	 *     @type int     $copies Number of copies (posts that would be removed).
	 * }
	 */
	public static function find( $campaign, $args = array() ) {
		global $wpdb;
		$args  = wp_parse_args( $args, array( 'limit' => 0 ) );
		$empty = array( 'groups' => array(), 'posts' => array(), 'copies' => 0 );

		/**
		 * Lets an add-on replace the detection. Return an array shaped like the
		 * result of this method to skip the built-in queries.
		 *
		 * @param null|array $pre      Null to run the default detection.
		 * @param object     $campaign Campaign.
		 * @param array      $args     Arguments.
		 */
		$pre = apply_filters( 'wpedpc_pre_find_duplicates', null, $campaign, $args );
		if ( is_array( $pre ) ) {
			return $pre;
		}

		$types    = array_keys( array_filter( (array) $campaign->cpostypes ) );
		$statuses = array_keys( array_filter( (array) $campaign->cposstatuses ) );
		$types    = array_values( array_intersect( $types, get_post_types() ) );
		$statuses = array_values( array_intersect( $statuses, get_post_stati() ) );
		$types    = array_diff( $types, array( 'attachment', 'wpedpcampaign' ) );
		if ( empty( $types ) || empty( $statuses ) ) {
			return $empty;
		}

		$by_title   = ! empty( $campaign->titledel );
		$by_content = ! empty( $campaign->contentdel );
		if ( ! $by_title && ! $by_content ) {
			$by_title = true;
		}
		$normalize = ! empty( $campaign->normalize );

		// Base filters (all values go through prepare()).
		$where  = 'p.post_type IN (' . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$where .= ' AND p.post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
		$params = array_merge( array_values( $types ), $statuses );

		$excluded = self::excluded_ids( $campaign );
		if ( $excluded ) {
			$where .= ' AND p.ID NOT IN (' . implode( ',', array_fill( 0, count( $excluded ), '%d' ) ) . ')';
			$params = array_merge( $params, $excluded );
		}

		if ( empty( $campaign->allcat ) ) {
			$cats = array_values( array_filter( array_map( 'intval', (array) $campaign->categories ) ) );
			if ( empty( $cats ) ) {
				return $empty; // "Only these categories" with none chosen.
			}
			$where .= " AND EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE tr.object_id = p.ID AND tt.taxonomy = 'category'
				AND tt.term_id IN (" . implode( ',', array_fill( 0, count( $cats ), '%d' ) ) . ') )';
			$params = array_merge( $params, $cats );
		}

		// Comparison key: a 16-byte hash per post, so the server never sorts nor
		// stores whole titles or contents. Empty ones never count as duplicates (B6).
		$keys = array();
		if ( $by_title ) {
			// Lower case, and any run of spaces, tabs or line breaks as one space.
			$spaces = "REPLACE(REPLACE(REPLACE(p.post_title, CHAR(9 USING utf8), ' '), CHAR(10 USING utf8), ' '), CHAR(13 USING utf8), ' ')";
			$single = "REPLACE(REPLACE(REPLACE({$spaces}, ' ', CONCAT(CHAR(1 USING utf8), CHAR(2 USING utf8))), CONCAT(CHAR(2 USING utf8), CHAR(1 USING utf8)), ''), CONCAT(CHAR(1 USING utf8), CHAR(2 USING utf8)), ' ')";
			$keys[] = $normalize ? "MD5(LOWER(TRIM({$single})))" : 'MD5(p.post_title)';
			$where .= " AND TRIM(p.post_title) <> ''";
		}
		if ( $by_content ) {
			$keys[] = $normalize ? 'MD5(TRIM(p.post_content))' : 'MD5(p.post_content)';
			$where .= " AND TRIM(p.post_content) <> ''";
		}
		$key = count( $keys ) > 1 ? 'UNHEX(MD5(CONCAT(' . implode( ', ', $keys ) . ')))' : 'UNHEX(' . $keys[0] . ')';

		// The posts table is read once, and only the groups that fit in the limit
		// come back (every group has one copy at least). Oldest group first.
		$limit = (int) $args['limit'];
		$sql   = 'SELECT ' . self::time_hint() . " GROUP_CONCAT(p.ID ORDER BY p.post_date ASC, p.ID ASC SEPARATOR ',') AS ids, COUNT(*) AS n
			FROM {$wpdb->posts} p
			WHERE {$where}
			GROUP BY {$key} HAVING COUNT(*) > 1
			ORDER BY MIN(p.post_date) ASC, MIN(p.ID) ASC";
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d';
			$params[] = $limit;
		}
		$concat_max = (int) $wpdb->get_var( 'SELECT @@SESSION.group_concat_max_len' );
		$wpdb->query( 'SET SESSION group_concat_max_len = 1000000' );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		$found = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		$error = $wpdb->last_error;
		if ( $concat_max ) {
			$wpdb->query( $wpdb->prepare( 'SET SESSION group_concat_max_len = %d', $concat_max ) );
		}
		if ( $error ) {
			return array( 'error' => $error ) + $empty;
		}

		$groups = array();
		foreach ( (array) $found as $row ) {
			$ids = explode( ',', $row->ids );
			if ( count( $ids ) < (int) $row->n ) {
				array_pop( $ids ); // The list was cut: its last ID may be incomplete.
			}
			$groups[] = array_map( 'intval', $ids );
		}
		if ( ! $groups ) {
			return $empty;
		}

		// Data of those posts, by primary key and without the content.
		$posts = array();
		foreach ( array_chunk( array_merge( ...$groups ), 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_date, post_modified, comment_count, post_status, post_type FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
			foreach ( (array) $rows as $row ) {
				$posts[ (int) $row->ID ] = array(
					'ID'            => (int) $row->ID,
					'post_title'    => $row->post_title,
					'post_date'     => $row->post_date,
					'post_modified' => $row->post_modified,
					'comment_count' => (int) $row->comment_count,
					'post_status'   => $row->post_status,
					'post_type'     => $row->post_type,
					'featured'      => false,
				);
			}
		}
		foreach ( $groups as $i => $ids ) {
			$groups[ $i ] = array_values( array_filter( $ids, function ( $id ) use ( $posts ) {
				return isset( $posts[ $id ] );
			} ) );
		}

		// Featured images, in one query per 500 posts.
		foreach ( array_chunk( array_keys( $posts ), 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$thumbs = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value <> '' AND post_id IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')', $chunk ) );
			foreach ( $thumbs as $thumb_post ) {
				$posts[ (int) $thumb_post ]['featured'] = true;
			}
		}

		$rule   = self::campaign_keep_rule( $campaign );
		$result = array();
		$copies = 0;
		foreach ( $groups as $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}
			$ok_id = self::pick_kept( $ids, $posts, $rule );
			$room  = $limit ? $limit - $copies : PHP_INT_MAX;
			if ( $room <= 0 ) {
				break;
			}
			$group_copies = count( $ids ) - 1;
			if ( $group_copies > $room ) {
				// Partial group: the kept post plus as many copies as still fit.
				$rest = array_values( array_diff( $ids, array( $ok_id ) ) );
				$ids  = array_merge( array( $ok_id ), array_slice( $rest, 0, $room ) );
				usort( $ids, function ( $a, $b ) use ( $posts ) {
					return strcmp( $posts[ $a ]['post_date'], $posts[ $b ]['post_date'] ) ?: $a - $b;
				} );
				$group_copies = $room;
			}
			$result[] = array( 'ok_id' => $ok_id, 'ids' => $ids );
			$copies  += $group_copies;
		}

		return array( 'groups' => $result, 'posts' => $posts, 'copies' => $copies );
	}

	/**
	 * Top time for the search query. MySQL reads the hint and MariaDB takes it as
	 * a comment, so a search that is too long ends instead of holding the server.
	 *
	 * @return string
	 */
	private static function time_hint() {
		/**
		 * Seconds the search for duplicates may take in the database (0 = no limit).
		 *
		 * @param int $seconds Seconds.
		 */
		$seconds = absint( apply_filters( 'wpedpc_search_timeout', 120 ) );
		return $seconds ? '/*+ MAX_EXECUTION_TIME(' . ( $seconds * 1000 ) . ') */' : '';
	}

	/**
	 * Picks the post that is kept in a group.
	 *
	 * @param int[]  $ids   Group members, oldest first.
	 * @param array  $posts Post data by ID.
	 * @param string $rule  Keep rule.
	 * @return int
	 */
	public static function pick_kept( $ids, $posts, $rule ) {
		switch ( $rule ) {
			case 'MAX':
				return max( $ids );
			case 'MIN':
				return min( $ids );
			case 'newest':
				return end( $ids );
			case 'modified':
				$best = $ids[0];
				foreach ( $ids as $id ) {
					if ( $posts[ $id ]['post_modified'] > $posts[ $best ]['post_modified'] ) {
						$best = $id;
					}
				}
				return $best;
			case 'comments':
				$best = $ids[0];
				foreach ( $ids as $id ) {
					if ( $posts[ $id ]['comment_count'] > $posts[ $best ]['comment_count'] ) {
						$best = $id;
					}
				}
				return $best;
			case 'featured':
				foreach ( $ids as $id ) {
					if ( $posts[ $id ]['featured'] ) {
						return $id;
					}
				}
				return $ids[0];
			default: // oldest.
				return $ids[0];
		}
	}

	/**
	 * Turns groups into the legacy $dupes rows (one object per copy) that the
	 * wpedpc_after_query filter has always received. The Pro add-on replaces
	 * this list with its own rows (without ok_id).
	 *
	 * @param array $found Result of find().
	 * @return object[] Indexed by post ID.
	 */
	public static function to_rows( $found ) {
		$rows = array();
		foreach ( $found['groups'] as $group ) {
			$ok = $found['posts'][ $group['ok_id'] ];
			foreach ( $group['ids'] as $id ) {
				if ( $id === $group['ok_id'] ) {
					continue;
				}
				$post        = $found['posts'][ $id ];
				$rows[ $id ] = (object) array(
					'ID'           => $id,
					'post_title'   => $post['post_title'],
					'post_content' => '', // Loaded only where needed (get_post_field()).
					'post_date'    => $post['post_date'],
					'ok_id'        => $group['ok_id'],
					'ok_date'      => $ok['post_date'],
				);
			}
		}
		return $rows;
	}

	/**
	 * Runs the detection and the wpedpc_after_query filter, and returns the
	 * copies grouped for the review screen. Rows coming back from an add-on
	 * without a kept post (ok_id empty) end up in one "flat" group.
	 *
	 * @param object $campaign Campaign.
	 * @param array  $args     See find().
	 * @return array { groups: array[], flat: int[], posts: array, copies: int, type: string }
	 */
	public static function review( $campaign, $args = array() ) {
		$result = self::rows( $campaign, $args );
		if ( ! empty( $result['error'] ) ) {
			return array( 'groups' => array(), 'flat' => array(), 'posts' => array(), 'copies' => 0, 'type' => $result['type'], 'error' => $result['error'] );
		}
		$found  = $result['found'];
		$rows   = $result['rows'];

		$missing = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $found['posts'][ $row->ID ] ) ) {
				$missing[] = $row->ID;
			}
		}
		if ( $missing ) {
			_prime_post_caches( $missing, false, false );
		}

		$by_ok = array();
		$flat  = array();
		foreach ( (array) $rows as $row ) {
			$id = isset( $row->ID ) ? absint( $row->ID ) : 0;
			if ( ! $id ) {
				continue;
			}
			$ok = ! empty( $row->ok_id ) ? absint( $row->ok_id ) : 0;
			if ( $ok && $ok !== $id ) {
				$by_ok[ $ok ][] = $id;
			} else {
				$flat[] = $id;
			}
			if ( ! isset( $found['posts'][ $id ] ) ) {
				$found['posts'][ $id ] = self::post_data( $id );
			}
			if ( $ok && ! isset( $found['posts'][ $ok ] ) ) {
				$found['posts'][ $ok ] = self::post_data( $ok );
			}
		}

		$groups = array();
		$copies = count( $flat );
		foreach ( $by_ok as $ok => $copy_ids ) {
			$ids = array_merge( array( $ok ), $copy_ids );
			usort( $ids, function ( $a, $b ) use ( $found ) {
				return strcmp( $found['posts'][ $a ]['post_date'], $found['posts'][ $b ]['post_date'] ) ?: $a - $b;
			} );
			$groups[] = array( 'ok_id' => $ok, 'ids' => $ids );
			$copies  += count( $copy_ids );
		}
		return array( 'groups' => $groups, 'flat' => $flat, 'posts' => $found['posts'], 'copies' => $copies, 'type' => $result['type'] );
	}

	/**
	 * Post data in the same shape find() uses.
	 *
	 * @param int $id Post ID.
	 * @return array
	 */
	public static function post_data( $id ) {
		$post = get_post( $id );
		return array(
			'ID'            => (int) $id,
			'post_title'    => $post ? $post->post_title : '',
			'post_date'     => $post ? $post->post_date : '',
			'post_modified' => $post ? $post->post_modified : '',
			'comment_count' => $post ? (int) $post->comment_count : 0,
			'post_status'   => $post ? $post->post_status : '',
			'post_type'     => $post ? $post->post_type : '',
			'featured'      => $post ? has_post_thumbnail( $post ) : false,
		);
	}
}
