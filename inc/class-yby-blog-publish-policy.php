<?php
/** Deterministic blog duplicate-review and scheduling policy. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class YBY_Blog_Publish_Policy {
    const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

    public static function candidates( $title, $slug ) {
        $base = array( 'post_type' => 'post', 'post_status' => self::STATUSES, 'numberposts' => 101, 'suppress_filters' => true );
        $posts = array_merge( get_posts( array_merge( $base, array( 'name' => $slug ) ) ), get_posts( array_merge( $base, array( 'title' => $title ) ) ) );
        $rows = array();
        foreach ( $posts as $post ) {
            $id = (int) $post->ID;
            $slug_match = $slug === $post->post_name;
            $title_match = 0 === strcasecmp( trim( $title ), trim( $post->post_title ) );
            if ( ! $slug_match && ! $title_match ) { continue; }
            $rows[ $id ] = array(
                'post_id' => $id,
                'title' => $post->post_title,
                'slug' => $post->post_name,
                'url' => get_permalink( $id ),
                'status' => $post->post_status,
                'slug_match' => $slug_match,
                'title_match' => $title_match,
                'revision' => self::revision( $post ),
            );
        }
        ksort( $rows, SORT_NUMERIC );
        return array_values( $rows );
    }

    private static function revision( $post ) {
        $state = array( $post->post_title, $post->post_name, $post->post_content, $post->post_status, $post->post_modified_gmt, $post->post_date_gmt ?? '', $post->post_author ?? 0 );
        if ( function_exists( 'get_post_meta' ) ) {
            foreach ( array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_robots', '_thumbnail_id', '_yby_blog_job_key' ) as $key ) {
                $state[] = get_post_meta( $post->ID, $key, true );
            }
        }
        if ( function_exists( 'wp_get_post_terms' ) ) {
            foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
                $ids = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
                if ( ! is_array( $ids ) ) { throw new RuntimeException( 'Cannot verify article taxonomy.' ); }
                sort( $ids, SORT_NUMERIC );
                $state[] = $ids;
            }
        }
        return hash( 'sha256', serialize( $state ) );
    }

    public static function review( $title, $slug, $rows ) {
        return hash( 'sha256', wp_json_encode( array( $title, $slug, $rows ) ) );
    }

    /** The caller must recompute candidates immediately before writing. */
    public static function decide( $title, $slug, $rows, $decision, $review, $target_id = 0 ) {
        if ( ! in_array( $decision, array( 'new', 'overwrite', 'abandon' ), true ) ) {
            return new WP_Error( 'BLOG_DECISION_REQUIRED', 'Choose new, overwrite or abandon.', array( 'status' => 409 ) );
        }
        if ( 'abandon' === $decision ) { return array( 'action' => 'abandon' ); }
        if ( ! is_string( $review ) || ! hash_equals( self::review( $title, $slug, $rows ), $review ) ) {
            return new WP_Error( 'BLOG_REVIEW_STALE', 'Duplicate results changed. Review again.', array( 'status' => 409 ) );
        }
        if ( count( $rows ) > 100 ) { return new WP_Error( 'BLOG_TOO_MANY_MATCHES', 'Too many candidates. Review manually.', array( 'status' => 409 ) ); }
        if ( 'overwrite' === $decision ) {
            foreach ( $rows as $row ) {
                if ( $target_id > 0 && $target_id === $row['post_id'] ) { return array( 'action' => 'overwrite', 'post_id' => $target_id, 'slug' => $row['slug'] ); }
            }
            return new WP_Error( 'BLOG_TARGET_INVALID', 'Choose an existing reviewed post.', array( 'status' => 409 ) );
        }
        foreach ( $rows as $row ) {
            if ( $row['slug_match'] ) { return new WP_Error( 'BLOG_SLUG_CONFLICT', 'Choose a different slug for a new article.', array( 'status' => 409 ) ); }
        }
        return array( 'action' => 'new', 'slug' => $slug );
    }

    public static function next_slot( DateTimeImmutable $now ) {
        $local = $now->setTimezone( new DateTimeZone( 'America/Los_Angeles' ) );
        $slot = $local->setTime( 18, 0, 0 );
        if ( $slot <= $local ) { $slot = $slot->modify( '+1 day' ); }
        return $slot->setTimezone( new DateTimeZone( 'UTC' ) );
    }
}
