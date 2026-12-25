<?php
/**
 * Which posts use the files that a clean-up would delete.
 *
 * @package WPEDPC
 * @since   7.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the site once for all the files of a clean-up, instead of once per file.
 *
 * The reading can stop and go on in another request: export() gives the state.
 * Whatever it cannot answer counts as used, so the file stays.
 */
class WPEDPC_Media_Usage {

	/** Bytes of text read per query, more or less. */
	const CHUNK_BYTES = 4194304;

	/** Post types that do not count as users of a file. */
	const NOT_USERS = "'revision','attachment','wpedpcampaign'";

	/**
	 * Clean-up in progress.
	 *
	 * @var WPEDPC_Media_Usage|null
	 */
	public static $current = null;

	/**
	 * Everything known so far (plain arrays: it is stored between requests).
	 *
	 * @var array
	 */
	private $s;

	/**
	 * Pattern of the folders searched.
	 *
	 * @var string|null
	 */
	private $pattern = null;

	/**
	 * Lengths of the paths searched, by folder.
	 *
	 * @var array
	 */
	private $lengths = array();

	/**
	 * Whether a query failed: then nothing is decided with half of the answer.
	 *
	 * @var bool
	 */
	public $failed = false;

	/**
	 * Restores a state given by export().
	 *
	 * @param array $state State.
	 */
	public function __construct( $state ) {
		$this->s = $state;
	}

	/**
	 * State to go on later.
	 *
	 * @return array
	 */
	public function export() {
		return $this->s;
	}

	/**
	 * Whether a rule deletes files.
	 *
	 * @param object $campaign Rule.
	 * @return bool
	 */
	public static function needed( $campaign ) {
		return empty( $campaign->movetotrash ) && ( ! empty( $campaign->deletemedia ) || ! empty( $campaign->delimgcontent ) );
	}

	/**
	 * Lists the files of the posts to delete. Nothing is searched yet.
	 *
	 * @param int[]  $post_ids Posts to delete.
	 * @param object $campaign Rule.
	 * @return WPEDPC_Media_Usage
	 */
	public static function prepare( $post_ids, $campaign ) {
		global $wpdb;
		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) );
		$self     = new self( array(
			'queue'    => array_fill_keys( $post_ids, 1 ),
			'files'    => array(), // Attachment ID => path searched.
			'found'    => array(), // Path in the content => attachment ID (0: file without attachment).
			'paths'    => array(), // Paths searched.
			'used'     => array(), // Used by a post that stays.
			'users'    => array(), // Posts of the queue that use it.
			'touched'  => array(), // Edited since the clean-up started.
			'fields'   => array(), // Meta key => whether it is a custom field.
			'start'    => time(),
			'since'    => time(),
			'cost'     => 0, // Seconds the last refresh() took.
			'post'     => 0,
			'meta'     => 0,
			'max_post' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
			'max_meta' => (int) $wpdb->get_var( "SELECT MAX(meta_id) FROM {$wpdb->postmeta}" ),
			'rows'     => 200,
			'step'     => 'posts',
		) );

		$attachments = array();
		foreach ( array_chunk( $post_ids, 200 ) as $chunk ) {
			if ( ! empty( $campaign->deletemedia ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- absint() above.
				$attachments = array_merge( $attachments, $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent IN (" . implode( ',', $chunk ) . ')' ) );
			}
			if ( ! empty( $campaign->delimgcontent ) ) {
				_prime_post_caches( $chunk, false, false );
				$candidates = array();
				foreach ( $chunk as $id ) {
					$post = get_post( $id );
					foreach ( $post ? wpedpc_content_images( $post ) : array() as $image ) {
						if ( '' !== $image['path'] ) {
							$plain                        = preg_replace( '/-\d+x\d+(\.[^.\/]+)$/', '$1', $image['path'] );
							$candidates[ $image['path'] ] = array_unique( array( $image['path'], $plain, preg_replace( '/(\.[^.\/]+)$/', '-scaled$1', $plain ) ) );
						}
					}
				}
				$attachments = array_merge( $attachments, $self->resolve( $candidates ) );
			}
		}
		foreach ( array_chunk( array_unique( array_map( 'intval', $attachments ) ), 500 ) as $chunk ) {
			$self->s['files'] += array_fill_keys( $chunk, '' );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
			foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND post_id IN (" . implode( ',', $chunk ) . ')' ) as $row ) {
				$path = self::base_path( $row->meta_value );
				$self->s['files'][ (int) $row->post_id ] = $path;
				if ( '' !== $path ) {
					$self->s['paths'][ $path ] = 1;
				}
			}
		}
		if ( ! $self->s['files'] && ! $self->s['paths'] ) {
			$self->s['step'] = 'done'; // No files: nothing to search.
		}
		return $self;
	}

	/**
	 * Finds the attachment of each image of the content; the rest are searched by their path.
	 *
	 * @param array $candidates Path => possible paths of its attachment.
	 * @return int[] Attachment IDs.
	 */
	private function resolve( $candidates ) {
		global $wpdb;
		$ids   = array();
		$known = array();
		foreach ( array_chunk( $candidates ? array_values( array_unique( array_merge( ...array_values( $candidates ) ) ) ) : array(), 500 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (" . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', $chunk ) );
			foreach ( $rows as $row ) {
				$known[ $row->meta_value ] = (int) $row->post_id;
			}
		}
		foreach ( $candidates as $path => $options ) {
			$path                      = (string) $path;
			$this->s['found'][ $path ] = 0;
			foreach ( $options as $option ) {
				if ( isset( $known[ $option ] ) ) {
					$this->s['found'][ $path ] = $known[ $option ];
					$ids[]                     = $known[ $option ];
					break;
				}
			}
			if ( ! $this->s['found'][ $path ] ) {
				$this->s['paths'][ self::anchor( $path ) ] = 1;
			}
		}
		return $ids;
	}

	/**
	 * Path of an attachment without extension, so every size of the image matches.
	 *
	 * @param string $file Value of _wp_attached_file.
	 * @return string
	 */
	private static function base_path( $file ) {
		$base = preg_replace( '/\.[^.\/]+$/', '', (string) $file );
		// WordPress adds these to big, turned or edited images; their other sizes do not have them.
		$base = preg_replace( '/-(?:scaled|rotated|e\d{13})$/', '', $base );
		return '' === $base ? '' : self::anchor( $base );
	}

	/**
	 * Path as it is searched. Without folder it needs the slash before the name.
	 *
	 * @param string $path Path inside uploads.
	 * @return string
	 */
	private static function anchor( $path ) {
		$path = strtolower( $path );
		return false === strpos( $path, '/' ) ? '/' . $path : $path;
	}

	/**
	 * Reads the site until it finishes or the time is over.
	 *
	 * @param float $until microtime( true ) to stop at; 0 for no limit.
	 * @return bool True when everything was read.
	 */
	public function scan( $until = 0 ) {
		global $wpdb;
		while ( 'done' !== $this->s['step'] ) {
			if ( 'posts' === $this->s['step'] ) {
				$rows = $wpdb->get_results( $wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT ID, post_content FROM {$wpdb->posts} WHERE ID > %d AND ID <= %d AND post_content <> '' AND post_type NOT IN (" . self::NOT_USERS . ") AND post_status NOT IN ('auto-draft','inherit') ORDER BY ID LIMIT %d",
					$this->s['post'],
					$this->s['max_post'],
					$this->s['rows']
				) );
				$this->check();
				$this->read_posts( $rows );
				$last = $rows ? (int) end( $rows )->ID : 0;
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_id <= %d ORDER BY meta_id LIMIT %d",
					$this->s['meta'],
					$this->s['max_meta'],
					$this->s['rows']
				) );
				$this->check();
				$this->read_meta( $rows );
				$last = $rows ? (int) end( $rows )->meta_id : 0;
			}
			if ( $this->check() ) {
				return false;
			}
			if ( $last ) {
				$this->s[ 'posts' === $this->s['step'] ? 'post' : 'meta' ] = $last;
			}
			if ( count( $rows ) < $this->s['rows'] ) {
				$this->s['step'] = 'posts' === $this->s['step'] ? 'meta' : 'done';
				$this->s['rows'] = 'meta' === $this->s['step'] ? 2000 : 200;
			} else {
				$this->resize( $rows );
			}
			if ( $until && microtime( true ) > $until ) {
				break;
			}
		}
		return 'done' === $this->s['step'];
	}

	/**
	 * Notes whether the last query failed.
	 *
	 * @return bool True when any query failed so far.
	 */
	private function check() {
		global $wpdb;
		$this->failed = $this->failed || '' !== (string) $wpdb->last_error;
		return $this->failed;
	}

	/**
	 * More or fewer rows per query, by the size of the last ones.
	 *
	 * @param object[] $rows Rows.
	 */
	private function resize( $rows ) {
		$bytes = 0;
		foreach ( $rows as $row ) {
			$bytes += strlen( isset( $row->post_content ) ? $row->post_content : $row->meta_value );
		}
		if ( $bytes > self::CHUNK_BYTES ) {
			$this->s['rows'] = max( 20, (int) ( $this->s['rows'] / 2 ) );
		} elseif ( $bytes < self::CHUNK_BYTES / 2 ) {
			$this->s['rows'] = min( 20000, $this->s['rows'] * 2 );
		}
	}

	/**
	 * Reads again what was added or edited since the last time. Call it before each batch.
	 *
	 * @return bool False when the database failed.
	 */
	public function refresh() {
		global $wpdb;
		if ( ! $this->s['files'] && ! $this->s['paths'] ) {
			return true;
		}
		$now  = time();
		$from = microtime( true );
		if ( $now - $this->s['since'] < min( MINUTE_IN_SECONDS, 20 * $this->s['cost'] ) ) {
			return true; // On very big sites, not before every batch.
		}
		$since = gmdate( 'Y-m-d H:i:s', $this->s['since'] - MINUTE_IN_SECONDS );
		$found = $wpdb->get_results( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE ( post_modified_gmt >= %s OR ID > %d ) AND post_type NOT IN (" . self::NOT_USERS . ") AND post_status NOT IN ('auto-draft','inherit')",
			$since,
			$this->s['max_post']
		) );
		$this->check();
		$ids   = array();
		$start = gmdate( 'Y-m-d H:i:s', $this->s['start'] );
		foreach ( $found as $row ) {
			$ids[] = (int) $row->ID;
			if ( $row->post_modified_gmt >= $start ) {
				$this->s['touched'][ (int) $row->ID ] = 1;
			}
		}
		foreach ( array_chunk( $ids, 50 ) as $chunk ) {
			$in                  = implode( ',', $chunk );
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- integers.
			$rows = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID IN ($in)" );
			$this->check();
			$this->read_posts( $rows );
			$rows = $wpdb->get_results( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($in)" );
			$this->check();
			$this->read_meta( $rows );
			// phpcs:enable
		}
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d ORDER BY meta_id LIMIT 500", $this->s['max_meta'] ) );
			$this->check();
			$this->read_meta( $rows );
			if ( $rows ) {
				$this->s['max_meta'] = (int) end( $rows )->meta_id;
			}
		} while ( count( $rows ) === 500 );
		if ( $this->failed ) {
			return false;
		}
		if ( $ids ) {
			$this->s['max_post'] = max( $this->s['max_post'], max( $ids ) );
		}
		$this->s['since'] = $now;
		$this->s['cost']  = microtime( true ) - $from;
		return true;
	}

	/**
	 * Whether a post was edited after the clean-up started.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	public function touched( $post_id ) {
		return isset( $this->s['touched'][ (int) $post_id ] );
	}

	/**
	 * Notes the files used in the content of some posts.
	 *
	 * @param object[] $rows Rows with ID and post_content.
	 */
	private function read_posts( $rows ) {
		foreach ( $rows as $row ) {
			$keys = $this->paths_in( $row->post_content );
			if ( $this->s['files'] && false !== strpos( $row->post_content, '[gallery' ) && preg_match_all( '/\[gallery[^\]]*\b(?:ids|include)=["\']?([\d,\s]+)/', $row->post_content, $m ) ) {
				foreach ( $m[1] as $list ) {
					$keys = array_merge( $keys, $this->ids_in( wp_parse_id_list( $list ) ) );
				}
			}
			if ( $keys ) {
				$this->note( (int) $row->ID, $keys );
			}
		}
	}

	/**
	 * Notes the files used in custom fields: featured images, galleries, fields and page builders.
	 *
	 * @param object[] $rows Meta rows.
	 */
	private function read_meta( $rows ) {
		global $wpdb;
		$hits = array();
		foreach ( $rows as $row ) {
			$value = (string) $row->meta_value;
			$key   = (string) $row->meta_key;
			if ( '' === $value || '_wp_attached_file' === $key || '_wp_attachment_metadata' === $key ) {
				continue;
			}
			$keys = strlen( $value ) > 4 ? $this->paths_in( $value ) : array();
			if ( '_thumbnail_id' === $key || '_product_image_gallery' === $key ) {
				$keys = array_merge( $keys, $this->ids_in( wp_parse_id_list( $value ) ) );
			} elseif ( '' !== $key && '_' !== $key[0] ) {
				// Fields that store the ID, alone or in a list.
				$ids = array();
				if ( ctype_digit( $value ) ) {
					$ids = $this->ids_in( array( (int) $value ) );
				} elseif ( false !== strpos( $value, '"' ) && preg_match_all( '/"(\d+)"/', $value, $m ) ) {
					$ids = $this->ids_in( $m[1] );
				}
				if ( $ids && $this->is_field( $key ) ) {
					$keys = array_merge( $keys, $ids );
				}
			}
			if ( $keys ) {
				$id          = (int) $row->post_id;
				$hits[ $id ] = isset( $hits[ $id ] ) ? array_merge( $hits[ $id ], $keys ) : $keys;
			}
		}
		foreach ( array_chunk( array_keys( $hits ), 1000 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integers.
			$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', $chunk ) . ') AND post_type NOT IN (' . self::NOT_USERS . ')' );
			$this->check();
			foreach ( $ids as $id ) {
				$this->note( (int) $id, $hits[ $id ] );
			}
		}
	}

	/**
	 * Custom field plugins keep a "_name" twin of each field with its field key.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private function is_field( $key ) {
		global $wpdb;
		if ( ! isset( $this->s['fields'][ $key ] ) ) {
			$this->s['fields'][ $key ] = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 1", '_' . $key, $wpdb->esc_like( 'field_' ) . '%' ) );
			$this->check();
		}
		return $this->s['fields'][ $key ];
	}

	/**
	 * Notes that a post uses some files.
	 *
	 * @param int      $post_id Post.
	 * @param string[] $keys    Files.
	 */
	private function note( $post_id, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $this->s['queue'][ $post_id ] ) ) {
				$this->s['users'][ $key ][ $post_id ] = 1;
			} else {
				$this->s['used'][ $key ] = 1;
			}
		}
	}

	/**
	 * Searched attachments among some IDs.
	 *
	 * @param array $ids IDs.
	 * @return string[]
	 */
	private function ids_in( $ids ) {
		$keys = array();
		foreach ( $ids as $id ) {
			if ( isset( $this->s['files'][ (int) $id ] ) ) {
				$keys[] = 'id:' . (int) $id;
			}
		}
		return $keys;
	}

	/**
	 * Searched paths that appear in a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function paths_in( $text ) {
		if ( ! $this->s['paths'] || false === strpos( $text, '/' ) ) {
			return array();
		}
		if ( null === $this->pattern ) {
			foreach ( $this->s['paths'] as $path => $one ) {
				$folder = substr( $path, 0, strrpos( $path, '/' ) + 1 );
				$this->lengths[ $folder ][ strlen( $path ) ] = 1;
			}
			$folders = array_map( 'strval', array_keys( $this->lengths ) );
			$by_date = $folders === preg_grep( '#^\d{4}/\d\d/$#', $folders );
			$this->pattern = $by_date ? '#\d{4}/\d\d/#' : '#' . implode( '|', array_map( function ( $folder ) {
				return preg_quote( $folder, '#' );
			}, $folders ) ) . '#';
		}
		// Page builders save JSON, with escaped slashes.
		$text = strtolower( str_replace( '\\/', '/', $text ) );
		$keys = $this->match( $text );
		if ( false !== strpos( $text, '%' ) ) {
			$keys = array_merge( $keys, $this->match( strtolower( rawurldecode( $text ) ) ) );
		}
		return array_unique( $keys );
	}

	/**
	 * See paths_in().
	 *
	 * @param string $text Text ready to search.
	 * @return string[]
	 */
	private function match( $text ) {
		$keys = array();
		if ( false === preg_match_all( $this->pattern, $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array_map( array( __CLASS__, 'path_key' ), array_keys( $this->s['paths'] ) ); // Not searched: all count as used.
		}
		$seen = array();
		foreach ( $m[0] as $found ) {
			if ( ! isset( $this->lengths[ $found[0] ] ) ) {
				continue;
			}
			foreach ( $this->lengths[ $found[0] ] as $length => $one ) {
				$path = substr( $text, $found[1], $length );
				if ( ! isset( $seen[ $path ] ) && isset( $this->s['paths'][ $path ] ) ) {
					$seen[ $path ] = 1;
					$keys[]        = self::path_key( $path );
				}
			}
		}
		return $keys;
	}

	/**
	 * Key of a path in the lists of users.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function path_key( $path ) {
		return 'path:' . $path;
	}

	/**
	 * Whether another post uses something. Posts of the queue already deleted do not count.
	 *
	 * @param string $key     File.
	 * @param int    $post_id Post about to be deleted.
	 * @return bool
	 */
	private function has_users( $key, $post_id ) {
		if ( isset( $this->s['used'][ $key ] ) ) {
			return true;
		}
		foreach ( isset( $this->s['users'][ $key ] ) ? $this->s['users'][ $key ] : array() as $user => $one ) {
			if ( (int) $user !== (int) $post_id && get_post( $user ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an attachment is used by another post, a category, the site icon or the logo.
	 *
	 * @param int $attachment_id Attachment.
	 * @param int $post_id       Post about to be deleted.
	 * @return bool
	 */
	public function attachment_in_use( $attachment_id, $post_id ) {
		global $wpdb;
		$attachment_id = (int) $attachment_id;
		if ( $this->failed || 'done' !== $this->s['step'] || ! isset( $this->s['files'][ $attachment_id ] ) ) {
			return true;
		}
		if ( in_array( $attachment_id, array( (int) get_option( 'site_icon' ), (int) get_theme_mod( 'custom_logo' ) ), true ) ) {
			return true;
		}
		$path = $this->s['files'][ $attachment_id ];
		return $this->has_users( 'id:' . $attachment_id, $post_id )
			|| ( '' !== $path && $this->has_users( self::path_key( $path ), $post_id ) )
			|| $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %s LIMIT 1", (string) $attachment_id ) );
	}

	/**
	 * Attachment of an image of the content.
	 *
	 * @param string $path Path inside uploads.
	 * @return int|null 0: a file without attachment. Null: not known.
	 */
	public function attachment_of( $path ) {
		return isset( $this->s['found'][ $path ] ) ? $this->s['found'][ $path ] : null;
	}

	/**
	 * Whether another post uses a file that has no attachment.
	 *
	 * @param string $path    Path inside uploads.
	 * @param int    $post_id Post about to be deleted.
	 * @return bool
	 */
	public function path_in_use( $path, $post_id ) {
		$path = self::anchor( $path );
		return $this->failed || 'done' !== $this->s['step'] || ! isset( $this->s['paths'][ $path ] ) || $this->has_users( self::path_key( $path ), $post_id );
	}

	/**
	 * What to ask before deleting a post: the clean-up in progress, or a search for this post alone.
	 *
	 * @param int    $post_id  Post.
	 * @param object $campaign Rule.
	 * @return WPEDPC_Media_Usage
	 */
	public static function for_post( $post_id, $campaign ) {
		if ( self::$current && isset( self::$current->s['queue'][ (int) $post_id ] ) ) {
			return self::$current;
		}
		$one = self::prepare( array( $post_id ), $campaign );
		$one->scan();
		return $one;
	}
}
