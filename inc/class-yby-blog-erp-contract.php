<?php
/** Opt-in ERP blog publishing over the existing signed Connector. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-yby-blog-publish-policy.php';

final class YBY_Blog_ERP_Contract {
    const VERSION = 'erp-blog-v1';
    const MAX_IMAGE = 3145728;
    const MAX_IMAGES = 12;
    const MAX_TOTAL = 12582912;

    public static function enabled() {
        return defined( 'YBY_ERP_BLOG_ENABLED' ) && true === YBY_ERP_BLOG_ENABLED;
    }

    private static function error( $code, $message, $status = 400 ) {
        return new WP_Error( $code, $message, array( 'status' => $status, 'retryable' => false ) );
    }

    private static function identity( $body ) {
        if ( ! self::enabled() ) { return self::error( 'BLOG_DISABLED', 'ERP blog publishing is disabled.', 503 ); }
        $host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
        if ( ! is_array( $body ) || ( $body['target_site'] ?? '' ) !== $host ||
            ! is_string( $body['title'] ?? null ) || ! is_string( $body['slug'] ?? null ) ) {
            return self::error( 'BLOG_INVALID', 'Invalid blog target or article identity.' );
        }
        $title = trim( wp_strip_all_tags( $body['title'] ) );
        $slug = sanitize_title( $body['slug'] );
        if ( '' === $title || strlen( $title ) > 200 || '' === $slug || strlen( $slug ) > 180 || $slug !== $body['slug'] ) {
            return self::error( 'BLOG_INVALID', 'Invalid title or slug.' );
        }
        return array( 'title' => $title, 'slug' => $slug );
    }

    public static function preview( $body ) {
        $identity = self::identity( $body );
        if ( is_wp_error( $identity ) ) { return $identity; }
        $rows = YBY_Blog_Publish_Policy::candidates( $identity['title'], $identity['slug'] );
        if ( count( $rows ) > 100 ) { return self::error( 'BLOG_TOO_MANY_MATCHES', 'Too many candidates. Review manually.', 409 ); }
        return array( 'resource_contract_version' => self::VERSION, 'write_performed' => false,
            'matches' => $rows, 'review_hash' => YBY_Blog_Publish_Policy::review( $identity['title'], $identity['slug'], $rows ),
            'seo_ready' => defined( 'RANK_MATH_VERSION' ) );
    }

    public static function validate( $body ) {
        $identity = self::identity( $body );
        if ( is_wp_error( $identity ) ) { return $identity; }
        if ( ! defined( 'RANK_MATH_VERSION' ) ) { return self::error( 'BLOG_SEO_UNAVAILABLE', 'Rank Math is not active.', 503 ); }
        $keys = array( 'target_site', 'title', 'slug', 'job_key', 'action', 'review_hash', 'overwrite_post_id', 'scheduled_at', 'html', 'seo', 'category', 'tags', 'author_id', 'media' );
        if ( array_diff( $keys, array_keys( $body ) ) || array_diff( array_keys( $body ), $keys ) ||
            ! is_string( $body['job_key'] ) || ! preg_match( '/^[a-f0-9-]{36}$/D', $body['job_key'] ) ||
            ! in_array( $body['action'], array( 'new', 'overwrite' ), true ) ||
            ! is_string( $body['review_hash'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $body['review_hash'] ) ||
            ! is_int( $body['overwrite_post_id'] ) || $body['overwrite_post_id'] < 0 ||
            ( 'new' === $body['action'] && 0 !== $body['overwrite_post_id'] ) ||
            ! is_string( $body['html'] ) || strlen( $body['html'] ) > 524288 || '' === trim( $body['html'] ) ||
            ! is_string( $body['category'] ) || '' === trim( $body['category'] ) || strlen( $body['category'] ) > 200 ||
            ! is_array( $body['tags'] ) || count( $body['tags'] ) > 50 ||
            ! is_int( $body['author_id'] ) || $body['author_id'] < 1 ) {
            return self::error( 'BLOG_INVALID', 'Invalid publication payload.' );
        }
        if ( ! user_can( $body['author_id'], 'edit_posts' ) ) { return self::error( 'BLOG_AUTHOR_INVALID', 'Configured author cannot edit posts.' ); }
        $date = is_string( $body['scheduled_at'] ) ? DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $body['scheduled_at'], new DateTimeZone( 'UTC' ) ) : false;
        if ( ! $date || $date->format( 'Y-m-d\TH:i:s\Z' ) !== $body['scheduled_at'] ||
             '18:00:00' !== $date->setTimezone( new DateTimeZone( 'America/Los_Angeles' ) )->format( 'H:i:s' ) ) {
            return self::error( 'BLOG_SCHEDULE_INVALID', 'Scheduled time must be 18:00 America/Los_Angeles.' );
        }
        $seo = $body['seo'];
        $allowed = array( 'seo_title' => 200, 'meta_description' => 1000, 'focus_keyword' => 500 );
        if ( ! is_array( $seo ) || ! isset( $seo['seo_title'] ) || array_diff( array_keys( $seo ), array_keys( $allowed ) ) ) {
            return self::error( 'BLOG_SEO_INVALID', 'Explicit SEO title is required.' );
        }
        foreach ( $seo as $key => $value ) {
            if ( ! is_string( $value ) || strlen( $value ) > $allowed[$key] || '' === trim( wp_strip_all_tags( $value ) ) ) {
                return self::error( 'BLOG_SEO_INVALID', 'Invalid explicit SEO field.' );
            }
            $seo[$key] = trim( wp_strip_all_tags( $value ) );
        }
        foreach ( $body['tags'] as $tag ) {
            if ( ! is_string( $tag ) || strlen( $tag ) > 200 || '' === trim( $tag ) ) { return self::error( 'BLOG_INVALID', 'Invalid article tag.' ); }
        }
        if ( ! is_array( $body['media'] ) || ! isset( $body['media']['cover'] ) || count( $body['media'] ) > self::MAX_IMAGES ) {
            return self::error( 'BLOG_MEDIA_INVALID', 'Cover and bounded image set required.' );
        }
        $total = 0;
        foreach ( $body['media'] as $key => $value ) {
            if ( ! preg_match( '/^(cover|image-[1-9][0-9]?)$/D', (string) $key ) ||
                ! is_string( $value ) || strlen( $value ) > ( self::MAX_IMAGE * 4 / 3 + 4 ) ) {
                return self::error( 'BLOG_MEDIA_INVALID', 'Invalid image input.' );
            }
            $bytes = base64_decode( $value, true );
            $info = is_string( $bytes ) ? @getimagesizefromstring( $bytes ) : false;
            if ( ! $info || strlen( $bytes ) > self::MAX_IMAGE || $info[0] > 6000 || $info[1] > 6000 ||
                ! in_array( $info['mime'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
                return self::error( 'BLOG_MEDIA_INVALID', 'Only bounded JPEG, PNG or WebP images are allowed.' );
            }
            $total += strlen( $bytes );
            if ( 'cover' !== $key && 1 !== substr_count( $body['html'], 'BLOG_MEDIA_' . $key . '_END' ) ) {
                return self::error( 'BLOG_MEDIA_INVALID', 'Inline image placeholder mismatch.' );
            }
        }
        if ( $total > self::MAX_TOTAL ) { return self::error( 'BLOG_MEDIA_INVALID', 'Image set too large.' ); }
        $body['title'] = $identity['title'];
        $body['seo'] = $seo;
        return $body;
    }

    /** Each inline image must correspond to exactly one authorized local media placeholder. */
    private static function media_descriptions( $input ) {
        if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
            return self::error( 'BLOG_MEDIA_INVALID', 'WordPress image parser is unavailable.', 503 );
        }
        $title = sanitize_text_field( $input['title'] );
        $alts = array( 'cover' => $title );
        $tags = new WP_HTML_Tag_Processor( $input['html'] );
        while ( $tags->next_tag( 'IMG' ) ) {
            $src = $tags->get_attribute( 'src' );
            if ( ! is_string( $src ) || ! preg_match( '/^BLOG_MEDIA_(image-[1-9][0-9]?)_END$/D', $src, $m ) ||
                ! isset( $input['media'][$m[1]] ) || isset( $alts[$m[1]] ) ) {
                return self::error( 'BLOG_MEDIA_INVALID', 'Every inline image must match a unique uploaded image.', 409 );
            }
            $alt = $tags->get_attribute( 'alt' );
            $alt = is_string( $alt ) ? trim( sanitize_text_field( $alt ) ) : '';
            if ( '' === $alt ) { $alt = 'Illustration for ' . $title; }
            $alts[$m[1]] = function_exists( 'mb_substr' ) ? mb_substr( $alt, 0, 180 ) : substr( $alt, 0, 180 );
            if ( $tags->get_attribute( 'alt' ) !== $alts[$m[1]] ) { $tags->set_attribute( 'alt', $alts[$m[1]] ); }
        }
        if ( array_diff_key( $input['media'], $alts ) ) {
            return self::error( 'BLOG_MEDIA_INVALID', 'Unmatched image input.', 409 );
        }
        return array( 'html' => $tags->get_updated_html(), 'alts' => $alts );
    }

    private static function upload( $key, $encoded, $slug, $alt ) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $bytes = base64_decode( $encoded, true );
        $info = getimagesizefromstring( $bytes );
        $extensions = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
        $base = sanitize_title( $alt );
        // Keep filenames short and portable; WordPress resolves collisions itself.
        $base = trim( preg_replace( '/[^a-z0-9-]+/', '-', substr( $base, 0, 120 ) ), '-' );
        if ( '' === $base ) { $base = $slug . '-' . $key; }
        $uploaded = wp_upload_bits( $base . '.' . $extensions[$info['mime']], null, $bytes );
        if ( ! empty( $uploaded['error'] ) ) { return self::error( 'BLOG_MEDIA_WRITE_FAILED', 'Image upload failed.', 502 ); }
        $id = wp_insert_attachment( array( 'post_mime_type' => $info['mime'], 'post_title' => $alt, 'post_status' => 'inherit' ), $uploaded['file'], 0, true );
        if ( is_wp_error( $id ) || ! $id ) {
            wp_delete_file( $uploaded['file'] );
            return self::error( 'BLOG_MEDIA_WRITE_FAILED', 'Image attachment failed.', 502 );
        }
        $meta = wp_generate_attachment_metadata( $id, $uploaded['file'] );
        if ( is_array( $meta ) ) { wp_update_attachment_metadata( $id, $meta ); }
        update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
        if ( $alt !== get_post_meta( $id, '_wp_attachment_image_alt', true ) || $alt !== get_post_field( 'post_title', $id ) ) {
            wp_delete_attachment( $id, true );
            return self::error( 'BLOG_MEDIA_WRITE_FAILED', 'Image SEO metadata read-back failed.', 502 );
        }
        $url = wp_get_attachment_url( $id );
        if ( ! is_string( $url ) || ! preg_match( '#^https://#i', $url ) ) {
            wp_delete_attachment( $id, true );
            return self::error( 'BLOG_MEDIA_WRITE_FAILED', 'Image URL read-back failed.', 502 );
        }
        return array( 'id' => (int) $id, 'url' => $url );
    }

    /** Existing Connector idempotency wraps this operation. Lock serializes ERP jobs at this site. */
    public static function publish( $input ) {
        global $wpdb;
        $lock = 'yby_blog_' . substr( hash( 'sha256', home_url( '/' ) ), 0, 40 );
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
            return self::error( 'BLOG_BUSY', 'Another blog publication is running.', 409 );
        }
        try { return self::apply( $input ); }
        finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
    }

    private static function apply( $input ) {
        $rows = YBY_Blog_Publish_Policy::candidates( $input['title'], $input['slug'] );
        $decision = YBY_Blog_Publish_Policy::decide( $input['title'], $input['slug'], $rows, $input['action'], $input['review_hash'], $input['overwrite_post_id'] );
        if ( is_wp_error( $decision ) ) { return $decision; }
        $old = 'overwrite' === $input['action'] ? get_post( $decision['post_id'] ) : null;
        if ( 'overwrite' === $input['action'] && ( ! $old || 'post' !== $old->post_type || ! in_array( $old->post_status, array( 'publish', 'future', 'draft', 'pending' ), true ) ) ) {
            return self::error( 'BLOG_TARGET_INVALID', 'Private or unsupported post requires manual handling.', 409 );
        }
        $published = $old && 'publish' === $old->post_status;
        $old_url = $published ? get_permalink( $old->ID ) : null;
        $slot = strtotime( $input['scheduled_at'] );
        if ( $published ? ( $slot > time() || $slot < time() - 300 ) : ( $slot < time() + 60 ) ) {
            return self::error( 'BLOG_SCHEDULE_CHANGED', 'Publication window changed; review and reschedule.', 409 );
        }
        $category = get_term_by( 'name', $input['category'], 'category' );
        if ( ! $category ) { return self::error( 'BLOG_CATEGORY_UNKNOWN', 'Article category does not exist.', 409 ); }
        $tags = array();
        foreach ( $input['tags'] as $name ) {
            $term = get_term_by( 'name', trim( $name ), 'post_tag' );
            if ( ! $term ) { return self::error( 'BLOG_TAG_UNKNOWN', 'An article tag does not exist. Correct taxonomy first.', 409 ); }
            $tags[] = (int) $term->term_id;
        }
        $descriptions = self::media_descriptions( $input );
        if ( is_wp_error( $descriptions ) ) { return $descriptions; }
        $media_ids = array();
        $html = $descriptions['html'];
        $cover = 0;
        $created = 0;
        $committed = false;
        try {
            foreach ( $input['media'] as $key => $bytes ) {
                $image = self::upload( $key, $bytes, $decision['slug'], $descriptions['alts'][$key] );
                if ( is_wp_error( $image ) ) { return $image; }
                $media_ids[] = $image['id'];
                if ( 'cover' === $key ) { $cover = $image['id']; }
                else { $html = str_replace( 'BLOG_MEDIA_' . $key . '_END', esc_url( $image['url'] ), $html ); }
            }
            if ( false !== strpos( $html, 'BLOG_MEDIA_' ) ) { return self::error( 'BLOG_MEDIA_INVALID', 'Unresolved inline image.', 409 ); }
            $html = wp_kses_post( $html );
            if ( '' === trim( wp_strip_all_tags( $html ) ) ) { return self::error( 'BLOG_INVALID', 'Article body is empty.' ); }
            // Recheck the reviewed snapshot after image work; do not overwrite changed content.
            $current = YBY_Blog_Publish_Policy::candidates( $input['title'], $input['slug'] );
            if ( ! hash_equals( $input['review_hash'], YBY_Blog_Publish_Policy::review( $input['title'], $input['slug'], $current ) ) ) {
                return self::error( 'BLOG_REVIEW_STALE', 'Article changed during preparation.', 409 );
            }
            $postarr = array( 'post_type' => 'post', 'post_title' => $input['title'], 'post_name' => $decision['slug'], 'post_content' => $html );
            if ( $old ) {
                $id = (int) $old->ID;
                if ( function_exists( 'wp_save_post_revision' ) ) { wp_save_post_revision( $id ); }
            } else {
                $postarr['post_status'] = 'draft';
                $postarr['post_author'] = $input['author_id'];
                $id = wp_insert_post( wp_slash( $postarr ), true );
                if ( is_wp_error( $id ) || ! $id ) { return self::error( 'BLOG_POST_WRITE_FAILED', 'Draft creation failed.', 502 ); }
                $created = (int) $id;
            }
            // Preserve a rollback snapshot for an existing post before any mutation.
            $meta_map = array( 'seo_title' => 'rank_math_title', 'meta_description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword' );
            $old_meta = array();
            $meta_keys = array_merge( array_values( $meta_map ), array( '_thumbnail_id', '_yby_blog_job_key' ) );
            foreach ( $meta_keys as $k ) { $old_meta[$k] = array( metadata_exists( 'post', $id, $k ), get_post_meta( $id, $k, true ) ); }
            $old_categories = wp_get_post_categories( $id );
            $old_tags = wp_get_post_tags( $id, array( 'fields' => 'ids' ) );
            if ( is_wp_error( $old_categories ) || is_wp_error( $old_tags ) ) { return self::error( 'BLOG_TAXONOMY_READ_FAILED', 'Could not read existing taxonomy.', 502 ); }
            $restore = function () use ( $old, $id, $old_meta, $old_categories, $old_tags ) {
                if ( ! $old ) { return; }
                wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $old->post_title, 'post_name' => $old->post_name, 'post_content' => $old->post_content, 'post_status' => $old->post_status, 'post_date' => $old->post_date, 'post_date_gmt' => $old->post_date_gmt ) ), true );
                wp_set_post_categories( $id, $old_categories );
                wp_set_post_tags( $id, $old_tags );
                foreach ( $old_meta as $k => $v ) {
                    if ( $v[0] ) { update_post_meta( $id, $k, wp_slash( $v[1] ) ); } else { delete_post_meta( $id, $k ); }
                }
            };
            $postarr['ID'] = $id;
            // wp_update_post otherwise clears explicit dates on undated drafts,
            // causing a requested future post to become immediately public.
            $postarr['edit_date'] = true;
            if ( $published ) {
                $postarr['post_status'] = 'publish';
                $postarr['post_date'] = $old->post_date;
                $postarr['post_date_gmt'] = $old->post_date_gmt;
            } else {
                $postarr['post_status'] = 'future';
                $postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $slot );
                $postarr['post_date'] = get_date_from_gmt( $postarr['post_date_gmt'] );
            }
            try {
                foreach ( $input['seo'] as $key => $value ) {
                    update_post_meta( $id, $meta_map[$key], wp_slash( $value ) );
                    if ( $value !== (string) get_post_meta( $id, $meta_map[$key], true ) ) { throw new RuntimeException( 'SEO read-back mismatch' ); }
                }
                set_post_thumbnail( $id, $cover );
                if ( is_wp_error( wp_set_post_categories( $id, array( (int) $category->term_id ) ) ) ||
                    is_wp_error( wp_set_post_tags( $id, array_values( array_unique( $tags ) ) ) ) ) { throw new RuntimeException( 'Taxonomy write failed' ); }
                if ( $published ? ( $slot > time() || $slot < time() - 300 ) : ( $slot < time() + 60 ) ) { throw new RuntimeException( 'Schedule window changed' ); }
                if ( is_wp_error( wp_update_post( wp_slash( $postarr ), true ) ) ) { throw new RuntimeException( 'Post write failed' ); }
                $post = get_post( $id );
                $actual_categories = array_map( 'intval', wp_get_post_categories( $id ) );
                $actual_tags = wp_get_post_tags( $id, array( 'fields' => 'ids' ) );
                $expected_tags = array_values( array_unique( $tags ) );
                if ( is_wp_error( $actual_tags ) ) { throw new RuntimeException( 'Taxonomy read-back failed' ); }
                $actual_tags = array_map( 'intval', $actual_tags ); sort( $actual_tags ); sort( $expected_tags );
                if ( ! $post || $post->post_status !== $postarr['post_status'] || $post->post_name !== $postarr['post_name'] ||
                    $post->post_title !== $postarr['post_title'] || $post->post_content !== $html ||
                    $post->post_date_gmt !== $postarr['post_date_gmt'] || (int) get_post_thumbnail_id( $id ) !== $cover ||
                    $actual_categories !== array( (int) $category->term_id ) || $actual_tags !== $expected_tags ) { throw new RuntimeException( 'Provider read-back mismatch' ); }
                foreach ( $input['seo'] as $key => $value ) {
                    if ( $value !== (string) get_post_meta( $id, $meta_map[$key], true ) ) { throw new RuntimeException( 'SEO final read-back mismatch' ); }
                }
                if ( $published && $old_url !== get_permalink( $id ) ) { throw new RuntimeException( 'Existing public URL changed' ); }
                if ( ! $published && (int) wp_next_scheduled( 'publish_future_post', array( (int) $id ) ) !== $slot ) { throw new RuntimeException( 'Native WordPress schedule not verified' ); }
                // The completion marker must be last. A timeout before this point
                // can never make an unchanged live post look like a completed job.
                update_post_meta( $id, '_yby_blog_job_key', $input['job_key'] );
                if ( $input['job_key'] !== get_post_meta( $id, '_yby_blog_job_key', true ) ) { throw new RuntimeException( 'Publication completion marker mismatch' ); }
                $committed = true;
                return array( 'resource_contract_version' => self::VERSION, 'post_id' => (int) $id, 'status' => $post->post_status, 'url' => get_permalink( $id ), 'date' => $post->post_date_gmt, 'created' => (bool) $created );
            } catch ( Throwable $e ) {
                if ( $old ) {
                    // Do not delete media after uncertain rollback: an existing post may reference it.
                    $committed = true;
                    $restore();
                }
                return self::error( 'BLOG_WRITE_REVIEW', 'Publication failed verification. Review the actual post before retrying.', 502 );
            }
        } finally {
            if ( ! $committed ) {
                if ( $created ) { wp_delete_post( $created, true ); }
                foreach ( $media_ids as $id ) { wp_delete_attachment( $id, true ); }
            }
        }
    }

    public static function status( $body ) {
        if ( ! self::enabled() ) { return self::error( 'BLOG_DISABLED', 'ERP blog publishing is disabled.', 503 ); }
        $host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
        if ( ! is_array( $body ) || ( $body['target_site'] ?? '' ) !== $host ||
            ! is_int( $body['post_id'] ?? null ) || $body['post_id'] < 0 ||
            ! is_string( $body['job_key'] ?? null ) || ! preg_match( '/^[a-f0-9-]{36}$/D', $body['job_key'] ) ) { return self::error( 'BLOG_INVALID', 'Invalid status query.' ); }
        $id = $body['post_id'];
        if ( 0 === $id ) {
            $matches = get_posts( array( 'post_type' => 'post', 'post_status' => YBY_Blog_Publish_Policy::STATUSES, 'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_yby_blog_job_key', 'meta_value' => $body['job_key'], 'suppress_filters' => true ) );
            if ( 1 !== count( $matches ) ) { return self::error( 'BLOG_STATUS_UNVERIFIED', 'Publication identity could not be verified.', 409 ); }
            $id = (int) $matches[0];
        }
        $post = get_post( $id );
        if ( ! $post || 'post' !== $post->post_type || $body['job_key'] !== get_post_meta( $post->ID, '_yby_blog_job_key', true ) ) {
            return self::error( 'BLOG_STATUS_UNVERIFIED', 'Publication identity could not be verified.', 409 );
        }
        return array( 'resource_contract_version' => self::VERSION, 'post_id' => (int) $post->ID, 'status' => $post->post_status, 'url' => get_permalink( $post->ID ), 'date' => $post->post_date_gmt );
    }
}
