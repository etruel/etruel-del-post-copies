<?php

// Exit if accessed directly
if (!defined('ABSPATH'))
    exit;

/**
 * WPEDPC_Select2 Class
 * 
 * Post search used by the protected-posts fields (select2, AJAX).
 * 
 */
class WPEDPC_Select2 {

    public function __construct() {
        // Assets are enqueued by the plugin screens that use the search (P1, E12).
        
        /******* Ajax */
        // Admin only: no nopriv handler (it leaked titles of drafts and private posts).
        add_action( 'wp_ajax_request_excluded_posts', array ( $this , 'request_excluded_posts' ) );
    }
    public function request_excluded_posts(){
	// Only administrators with a valid nonce can search posts (any status).
	check_ajax_referer( 'wpedpc_request_excluded_posts', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'etruel-del-post-copies' ) ), 403 );
	}
	$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	if ( '' === $search ) {
		wp_send_json( array() );
	}
	$return = array();
	$search_results = new WP_Query( array(
		's' => $search,
		'post_status' => 'any',
		'post_type' => 'any' ,
		'orderby' => 'title',
		'order' => 'ASC',
		'posts_per_page' => 20,
		'no_found_rows' => true,
	) );
	foreach ( $search_results->posts as $found ) {
		// shorten the title a little
		$title = ( mb_strlen( $found->post_title ) > 30 ) ? mb_substr( $found->post_title, 0, 29 ) . '...' : $found->post_title;
		$return[] = array( $found->ID, $title ); // array( Post ID, Post Title )
	}
	wp_send_json( $return );
    }

}

return new WPEDPC_Select2();
