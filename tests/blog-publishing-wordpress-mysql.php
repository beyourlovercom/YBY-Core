<?php
/** Disposable WordPress/MySQL + actual Rank Math plugin. No production egress. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'blog-validation.test' !== wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) {
    exit( 8 );
}
function blog_ci_check( $ok, $label ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'BLOG_CI_FAIL: ' . $label . PHP_EOL );
        exit( 1 );
    }
    echo 'BLOG_CI_PASS: ' . $label . PHP_EOL;
}
blog_ci_check( defined( 'RANK_MATH_VERSION' ) && '1.0.275' === RANK_MATH_VERSION, 'Actual Rank Math 1.0.275 active' );
blog_ci_check( YBY_Connector::save( array( 'enabled' => true, 'connection_key' => 'blog-validation.test', 'key_id' => 'blog-ci' ) ), 'Synthetic HMAC configuration' );
global $secret;
$secret = YBY_Connector::generate_secret();
blog_ci_check( is_string( $secret ) && strlen( $secret ) >= 32, 'Synthetic encrypted key' );
$_SERVER['HTTPS'] = 'on';
function blog_ci_request( $action, $body, $idem = '', $invalid = false ) {
    global $secret;
    $path = '/wp-json/andy-core/v1/erp/blog/' . $action;
    $_SERVER['REQUEST_URI'] = $path;
    $request = new WP_REST_Request( 'POST', '/andy-core/v1/erp/blog/' . $action );
    $json = wp_json_encode( array_merge( array( 'target_site' => 'blog-validation.test' ), $body ) );
    $request->set_body( $json );
    $request->set_header( 'Content-Type', 'application/json' );
    $ts = (string) time();
    $nonce = wp_generate_uuid4();
    foreach ( array(
        'X-YBY-Key-Id' => 'blog-ci', 'X-YBY-Connection-Key' => 'blog-validation.test',
        'X-YBY-Timestamp' => $ts, 'X-YBY-Nonce' => $nonce, 'X-YBY-Idempotency-Key' => $idem,
        'X-YBY-Signature-Version' => 'v1',
        'X-YBY-Signature' => $invalid ? 'invalid' : YBY_Connector::sign( 'POST', $path, $ts, $nonce, 'blog-validation.test', $idem, $json, $secret ),
    ) as $key => $value ) { $request->set_header( $key, $value ); }
    return rest_do_request( $request )->get_data();
}
$identity = array( 'title' => 'Synthetic integration article', 'slug' => 'synthetic-integration-article' );
$disabled = blog_ci_request( 'preview', $identity );
blog_ci_check( 'BLOG_DISABLED' === ( $disabled['code'] ?? '' ), 'Default off: ' . ( $disabled['code'] ?? 'unexpected success' ) );
define( 'YBY_ERP_BLOG_ENABLED', true );
$invalid = blog_ci_request( 'preview', $identity, '', true );
blog_ci_check( 'AUTH_INVALID' === ( $invalid['code'] ?? '' ), 'Invalid HMAC rejected: ' . ( $invalid['code'] ?? 'unexpected success' ) );
$author = get_user_by( 'login', 'admin' );
// The signed ERP request must not depend on a privileged browser session.
wp_set_current_user( 0 );
$category = wp_insert_term( 'Synthetic category', 'category' );
$tag = wp_insert_term( 'Synthetic tag', 'post_tag' );
blog_ci_check( ! is_wp_error( $category ) && ! is_wp_error( $tag ), 'Taxonomy fixtures' );
$before = wp_count_posts( 'post' );
$preview = blog_ci_request( 'preview', $identity );
blog_ci_check( true === ( $preview['ok'] ?? false ) && false === $preview['data']['write_performed'] && array() === $preview['data']['matches'] && true === $preview['data']['seo_ready'], 'Read-only preview with actual Rank Math' );
blog_ci_check( (array) $before === (array) wp_count_posts( 'post' ), 'Preview performs no post writes' );
$img = imagecreatetruecolor( 48, 48 );
imagefill( $img, 0, 0, imagecolorallocate( $img, 85, 100, 120 ) );
ob_start();
imagepng( $img );
$png = base64_encode( ob_get_clean() );
imagedestroy( $img );
$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
$slot = YBY_Blog_Publish_Policy::next_slot( $now );
if ( $slot->getTimestamp() < time() + 180 ) {
    $slot = YBY_Blog_Publish_Policy::next_slot( $slot );
}
$payload = array_merge( $identity, array(
    'job_key' => wp_generate_uuid4(), 'action' => 'new', 'review_hash' => $preview['data']['review_hash'],
    'overwrite_post_id' => 0, 'scheduled_at' => $slot->format( 'Y-m-d\TH:i:s\Z' ),
    'html' => '<p>Original synthetic text.</p><img src="BLOG_MEDIA_image-1_END" alt="Synthetic inline image">',
    'seo' => array( 'seo_title' => 'Synthetic SEO title', 'meta_description' => 'Synthetic SEO description', 'focus_keyword' => 'synthetic keyword' ),
    'category' => 'Synthetic category', 'tags' => array( 'Synthetic tag' ), 'author_id' => (int) $author->ID,
    'media' => array( 'cover' => $png, 'image-1' => $png ),
) );
$result = blog_ci_request( 'publish', $payload, 'blog-ci-new' );
blog_ci_check( true === ( $result['ok'] ?? false ), 'Signed new publication: ' . ( $result['code'] ?? 'success' ) );
$id = $result['data']['post_id'];
$post = get_post( $id );
blog_ci_check( 'future' === $post->post_status && gmdate( 'Y-m-d H:i:s', $slot->getTimestamp() ) === $post->post_date_gmt && $slot->getTimestamp() === (int) wp_next_scheduled( 'publish_future_post', array( $id ) ), 'Native WordPress future status and exact cron event' );
blog_ci_check( 'Synthetic SEO title' === get_post_meta( $id, 'rank_math_title', true ) && 'Synthetic SEO description' === get_post_meta( $id, 'rank_math_description', true ) && 'synthetic keyword' === get_post_meta( $id, 'rank_math_focus_keyword', true ), 'Rank Math real database metadata read-back' );
blog_ci_check( get_post_thumbnail_id( $id ) > 0 && false === strpos( $post->post_content, 'BLOG_MEDIA_' ), 'Cover and inline image persisted' );
$img_tags = new WP_HTML_Tag_Processor( $post->post_content );
blog_ci_check( $img_tags->next_tag( 'IMG' ), 'Inline image in expected article position' );
$inline_src = $img_tags->get_attribute( 'src' );
$inline_alt = $img_tags->get_attribute( 'alt' );
$inline_attachment = attachment_url_to_postid( $inline_src );
blog_ci_check( $inline_attachment > 0 && $inline_alt !== '' &&
    $inline_alt === get_post_meta( $inline_attachment, '_wp_attachment_image_alt', true ) &&
    $inline_alt === get_post_field( 'post_title', $inline_attachment ) &&
    0 === strpos( basename( get_attached_file( $inline_attachment ) ), sanitize_title( $inline_alt ) ),
    'ALT-derived filename and actual WordPress media ALT/title read-back' );
blog_ci_check( $payload['title'] === get_post_meta( get_post_thumbnail_id( $id ), '_wp_attachment_image_alt', true ),
    'Cover image ALT read-back' );

$replay = blog_ci_request( 'publish', $payload, 'blog-ci-new' );
blog_ci_check( true === ( $replay['ok'] ?? false ) && $id === $replay['data']['post_id'], 'Same idempotency key returns same post' );
$dup = blog_ci_request( 'preview', $identity );
blog_ci_check( 1 === count( $dup['data']['matches'] ?? array() ) && $id === $dup['data']['matches'][0]['post_id'] && $dup['data']['matches'][0]['slug_match'] && $dup['data']['matches'][0]['title_match'], 'Existing URL and title detected' );
$blocked_payload = array_merge( $payload, array( 'job_key' => wp_generate_uuid4(), 'review_hash' => $dup['data']['review_hash'] ) );
$blocked = blog_ci_request( 'publish', $blocked_payload, 'blog-ci-duplicate' );
blog_ci_check( 'BLOG_SLUG_CONFLICT' === ( $blocked['code'] ?? '' ), 'New post cannot reuse existing slug' );
$overwrite = array_merge( $payload, array(
    'job_key' => wp_generate_uuid4(), 'action' => 'overwrite', 'overwrite_post_id' => $id,
    'review_hash' => $dup['data']['review_hash'], 'html' => '<p>Reviewed replacement.</p>',
    'seo' => array( 'seo_title' => 'Updated SEO title' ), 'media' => array( 'cover' => $png ),
) );
$updated = blog_ci_request( 'publish', $overwrite, 'blog-ci-overwrite' );
blog_ci_check( true === ( $updated['ok'] ?? false ) && $id === $updated['data']['post_id'] && 'Reviewed replacement.' === wp_strip_all_tags( get_post( $id )->post_content ), 'Overwrite selected scheduled post without creating another' );
blog_ci_check( 'Updated SEO title' === get_post_meta( $id, 'rank_math_title', true ) && 'Synthetic SEO description' === get_post_meta( $id, 'rank_math_description', true ), 'Overwrite preserves omitted SEO fields' );
$stale = blog_ci_request( 'publish', $overwrite, 'blog-ci-stale' );
blog_ci_check( 'BLOG_REVIEW_STALE' === ( $stale['code'] ?? '' ), 'Stale review rejected' );
$status = blog_ci_request( 'status', array( 'post_id' => 0, 'job_key' => $overwrite['job_key'] ) );
blog_ci_check( true === ( $status['ok'] ?? false ) && $id === $status['data']['post_id'] && 'future' === $status['data']['status'], 'Recover status by immutable job key' );
$before_abandon = get_post( $id )->post_content;
$abandon = YBY_Blog_Publish_Policy::decide( $identity['title'], $identity['slug'], array(), 'abandon', '' );
blog_ci_check( 'abandon' === $abandon['action'] && $before_abandon === get_post( $id )->post_content, 'Abandon policy leaves WordPress untouched' );
echo "BLOG_RANKMATH_WORDPRESS_MYSQL_PASS\n";
