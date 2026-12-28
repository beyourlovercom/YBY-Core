<?php
define( 'ABSPATH', __DIR__ );
class WP_Error {
    public function __construct( public $code, public $message, public $data ) {}
}
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_permalink( $id ) { return 'https://example.test/blog/post-' . $id; }
function get_posts( $args ) {
    return array_values( array_filter( $GLOBALS['blog_posts'], function ( $post ) use ( $args ) {
        return in_array( $post->post_status, $args['post_status'], true ) && ( isset( $args['name'] ) ? $post->post_name === $args['name'] : strcasecmp( $post->post_title, $args['title'] ) === 0 );
    } ) );
}
require __DIR__ . '/../inc/class-yby-blog-publish-policy.php';
function check( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
$GLOBALS['blog_posts'] = array(
    (object) array( 'ID' => 8, 'post_name' => 'same', 'post_title' => 'A Title', 'post_status' => 'publish', 'post_content' => 'old', 'post_modified_gmt' => '2026-12-10 01:00:00' ),
    (object) array( 'ID' => 9, 'post_name' => 'other', 'post_title' => 'A Title', 'post_status' => 'draft', 'post_content' => 'old', 'post_modified_gmt' => '2026-12-10 01:00:00' ),
);
$rows = YBY_Blog_Publish_Policy::candidates( 'A Title', 'same' );
check( count( $rows ) === 2, 'Deduplicate union of title and slug matches' );
check( $rows[0]['title_match'] && $rows[0]['slug_match'] && $rows[0]['url'] === 'https://example.test/blog/post-8', 'Show both signals and link' );
$hash = YBY_Blog_Publish_Policy::review( 'A Title', 'same', $rows );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same', $rows, 'new', $hash )->code === 'BLOG_SLUG_CONFLICT', 'New may not reuse slug' );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same', $rows, 'overwrite', $hash, 8 )['post_id'] === 8, 'Explicit overwrite' );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same', $rows, 'overwrite', $hash, 99 )->code === 'BLOG_TARGET_INVALID', 'Unknown target rejected' );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same', $rows, 'abandon', '' )['action'] === 'abandon', 'Abandon never needs provider write' );
$GLOBALS['blog_posts'][0]->post_content = 'new body';
$changed = YBY_Blog_Publish_Policy::candidates( 'A Title', 'same' );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same', $changed, 'overwrite', $hash, 8 )->code === 'BLOG_REVIEW_STALE', 'Stale review rejected' );
$unique = YBY_Blog_Publish_Policy::candidates( 'A Title', 'same-2' );
check( YBY_Blog_Publish_Policy::decide( 'A Title', 'same-2', $unique, 'new', YBY_Blog_Publish_Policy::review( 'A Title', 'same-2', $unique ) )['action'] === 'new', 'Reviewed title duplicate with new slug allowed' );
check( YBY_Blog_Publish_Policy::next_slot( new DateTimeImmutable( '2026-12-11T01:59:00Z' ) )->format( DATE_ATOM ) === '2026-12-11T02:00:00+00:00', 'Winter PST' );
check( YBY_Blog_Publish_Policy::next_slot( new DateTimeImmutable( '2026-07-11T01:00:00Z' ) )->format( DATE_ATOM ) === '2026-07-12T01:00:00+00:00', 'Summer PDT; exact slot moves forward' );
check( YBY_Blog_Publish_Policy::next_slot( new DateTimeImmutable( '2026-03-08T02:01:00Z' ) )->format( DATE_ATOM ) === '2026-03-09T01:00:00+00:00', 'DST transition' );
echo "Blog publish policy harness passed.\n";
