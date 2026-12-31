<?php
/** Docs-only native dependency bridge; no data deletion or new tracking. @package YBY_Core */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Docs_Native_Data {
	const STATE_OPTION = 'yby_docs_native_dependencies_v1';
	const RELATED_META = 'yby_docs_related_ids';
	const LEGACY_RELATED_META = '_betterdocs_related_articles';
	const ORDER_META = 'yby_docs_category_order_v1';
	const LEGACY_ORDER_META = 'doc_category_order';
	const MAX_ANALYTICS_ROWS = 50000;

	protected static function identity() {
		return array( 'site' => untrailingslashit( home_url( '/' ) ), 'blog_id' => (int) get_current_blog_id() );
	}
	public static function state() {
		$state = get_option( self::STATE_OPTION, array() ); $id = self::identity();
		return is_array( $state ) && 1 === ( $state['schema_version'] ?? null ) && $id['site'] === ( $state['site'] ?? null ) && $id['blog_id'] === ( $state['blog_id'] ?? null ) ? $state : array();
	}
	public static function supported_contract() {
		$base = array( 'post_type' => 'docs', 'taxonomy' => 'doc_category', 'base_path' => 'docs', 'category_base' => 'docs-category', 'tag_base' => 'docs-tag', 'related_meta_key' => self::LEGACY_RELATED_META );
		$contract = wp_parse_args( (array) apply_filters( 'yby_docs_os_contract', $base ), $base );
		return 'docs' === $contract['post_type'] && 'doc_category' === $contract['taxonomy'] && self::LEGACY_RELATED_META === $contract['related_meta_key'];
	}
	public static function normalize_ids( $ids ) {
		return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : array();
	}
	public static function legacy_related_ids( $post_id, $key = self::LEGACY_RELATED_META ) {
		$raw = get_post_meta( $post_id, $key, true ); $ids = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $entry ) {
				if ( is_numeric( $entry ) ) { $ids[] = absint( $entry ); continue; }
				$decoded = is_string( $entry ) ? json_decode( $entry, true ) : null;
				if ( ! is_array( $decoded ) || empty( $decoded['selectedDocs'] ) ) { continue; }
				foreach ( $decoded['selectedDocs'] as $selected ) {
					$value = is_array( $selected ) ? ( $selected['value'] ?? 0 ) : 0;
					if ( is_numeric( $value ) ) { $ids[] = absint( $value ); }
				}
			}
		}
		return self::normalize_ids( $ids );
	}
	public static function related_ids( $post_id, $key = self::LEGACY_RELATED_META ) {
		$native = self::normalize_ids( get_post_meta( $post_id, self::RELATED_META, true ) );
		if ( $native ) { return $native; }
		$state = self::state();
		if ( self::LEGACY_RELATED_META === $key && self::supported_contract() && ! empty( $state['related_verified'] ) ) { return array(); }
		return self::legacy_related_ids( $post_id, $key );
	}
	public static function category_order( $term_id ) {
		$native = get_term_meta( $term_id, self::ORDER_META, true );
		if ( is_numeric( $native ) ) { return $native; }
		$state = self::state();
		if ( self::supported_contract() && ! empty( $state['order_verified'] ) ) { return ''; }
		return get_term_meta( $term_id, self::LEGACY_ORDER_META, true );
	}
	public static function set_category_order( $term_id, $order ) {
		return update_term_meta( $term_id, self::ORDER_META, (int) $order );
	}
	protected static function table( $native ) {
		global $wpdb; return $wpdb->prefix . ( $native ? 'yby_docs_analytics_daily' : 'betterdocs_analytics' );
	}
	protected static function table_exists( $table ) {
		global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}
	protected static function columns_valid( $table ) {
		global $wpdb;
		if ( ! self::table_exists( $table ) ) { return false; }
		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $table );
		return count( array_diff( array( 'id', 'post_id', 'impressions', 'unique_visit', 'happy', 'sad', 'normal', 'created_at' ), (array) $columns ) ) === 0;
	}
	protected static function sums( $table, $legacy ) {
		global $wpdb;
		if ( ! self::columns_valid( $table ) ) { return null; }
		$join = $legacy ? ' INNER JOIN ' . $wpdb->posts . " p ON p.ID=a.post_id AND p.post_type='docs'" : '';
		$row = $wpdb->get_row( 'SELECT COUNT(*) AS row_count, COALESCE(SUM(a.impressions),0) impressions, COALESCE(SUM(a.unique_visit),0) visits, COALESCE(SUM(a.happy),0) happy, COALESCE(SUM(a.sad),0) sad, COALESCE(SUM(a.normal),0) normal FROM ' . $table . ' a' . $join, ARRAY_A );
		if ( ! is_array( $row ) ) { return null; }
		return array_map( 'intval', $row );
	}
	protected static function analytics_inventory() {
		global $wpdb; $old = self::table( false ); $new = self::table( true );
		$legacy = self::sums( $old, true ); $native = self::sums( $new, false ); $mismatch = null; $invalid = null; $non_docs = null;
		if ( null !== $legacy ) {
			$invalid = $wpdb->get_var( "SELECT COUNT(*) FROM {$old} a INNER JOIN {$wpdb->posts} p ON p.ID=a.post_id AND p.post_type='docs' WHERE a.created_at='0000-00-00'" );
			$non_docs = $wpdb->get_var( "SELECT COUNT(*) FROM {$old} a LEFT JOIN {$wpdb->posts} p ON p.ID=a.post_id WHERE p.ID IS NULL OR p.post_type<>'docs'" );
		}
		if ( null !== $legacy && null !== $native ) {
			$mismatch = $wpdb->get_var( "SELECT COUNT(*) FROM {$old} a INNER JOIN {$wpdb->posts} p ON p.ID=a.post_id AND p.post_type='docs' LEFT JOIN {$new} n ON n.id=a.id WHERE n.id IS NULL OR NOT (n.post_id<=>a.post_id AND n.created_at<=>a.created_at AND n.impressions<=>a.impressions AND n.unique_visit<=>a.unique_visit AND n.happy<=>a.happy AND n.sad<=>a.sad AND n.normal<=>a.normal)" );
		}
		$invalid = null === $invalid ? null : (int) $invalid; $non_docs = null === $non_docs ? null : (int) $non_docs; $mismatch = null === $mismatch ? null : (int) $mismatch;
		$equivalent = null !== $legacy && null !== $native && 0 === $mismatch && $legacy === $native;
		return array( 'legacy' => $legacy, 'native' => $native, 'mismatch' => $mismatch, 'zero_dates' => $invalid, 'non_docs_rows' => $non_docs, 'equivalent' => $equivalent, 'max_rows' => self::MAX_ANALYTICS_ROWS );
	}
	public static function inventory() {
		$out = array( 'supported' => self::supported_contract(), 'state' => self::state(), 'related' => array( 'docs' => 0, 'legacy_nonempty' => 0, 'native_existing' => 0, 'copyable' => 0, 'conflicts' => 0 ), 'order' => array( 'categories' => 0, 'legacy_numeric' => 0, 'native_existing' => 0, 'copyable' => 0, 'conflicts' => 0, 'read_error' => false ) );
		if ( ! $out['supported'] ) { $out['analytics'] = array(); return $out; }
		$ids = get_posts( array( 'post_type' => 'docs', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) );
		$out['related']['docs'] = count( $ids );
		foreach ( $ids as $id ) {
			$legacy = self::legacy_related_ids( $id ); $exists = metadata_exists( 'post', $id, self::RELATED_META ); $native = self::normalize_ids( get_post_meta( $id, self::RELATED_META, true ) );
			if ( $legacy ) { $out['related']['legacy_nonempty']++; }
			if ( $exists ) { $out['related']['native_existing']++; }
			if ( $legacy && ! $exists ) { $out['related']['copyable']++; }
			if ( $legacy && $exists && ! $native ) { $out['related']['conflicts']++; }
		}
		$terms = get_terms( array( 'taxonomy' => 'doc_category', 'hide_empty' => false ) );
		$out['order']['read_error'] = is_wp_error( $terms );
		$terms = is_wp_error( $terms ) ? array() : $terms; $out['order']['categories'] = count( $terms );
		foreach ( $terms as $term ) {
			$id = $term->term_id; $legacy = get_term_meta( $id, self::LEGACY_ORDER_META, true ); $exists = metadata_exists( 'term', $id, self::ORDER_META ); $native = get_term_meta( $id, self::ORDER_META, true );
			if ( is_numeric( $legacy ) ) { $out['order']['legacy_numeric']++; }
			if ( $exists ) { $out['order']['native_existing']++; }
			if ( is_numeric( $legacy ) && ! $exists ) { $out['order']['copyable']++; }
			if ( is_numeric( $legacy ) && $exists && ! is_numeric( $native ) ) { $out['order']['conflicts']++; }
		}
		$out['analytics'] = self::analytics_inventory();
		return $out;
	}
	/** Read-only exact legacy inventory. This is not deletion authorization. */
	public static function cleanup_inventory() {
		global $wpdb; $state = self::state(); $current = self::analytics_inventory();
		$tables = array(
			'betterdocs_analytics' => ! empty( $state['analytics_verified'] ) && ! empty( $current['equivalent'] ) ? 'verified_native_candidate_archive_first' : 'retain_native_dependency',
			'betterdocs_user_journeys' => 'pro_uninstall_drops_archive_first',
			'betterdocs_related_suggestions' => 'pro_uninstall_drops_archive_first',
			'betterdocs_search_keyword' => 'historical_review_archive_first',
			'betterdocs_search_log' => 'historical_review_archive_first',
			'betterdocs_api_specs' => 'retain_possible_content_review',
			'betterdocs_analytics_events' => 'historical_review_archive_first',
			'betterdocs_analytics_daily' => 'historical_review_archive_first',
			'betterdocs_analytics_search' => 'historical_review_archive_first',
			'betterdocs_analytics_feedback' => 'historical_review_archive_first',
			'betterdocs_analytics_links' => 'historical_review_archive_first',
			'betterdocs_analytics_ai_daily' => 'historical_review_archive_first',
			'betterdocs_analytics_insights' => 'historical_review_archive_first',
		);
		$out = array();
		foreach ( $tables as $suffix => $classification ) {
			$table = $wpdb->prefix . $suffix; $exists = self::table_exists( $table );
			$size = $exists ? $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A ) : null;
			// Large unknown tables are not full-scanned during a page request.
			$count = $exists && is_array( $size ) && (int) ( $size['Rows'] ?? PHP_INT_MAX ) <= 500000 ? $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $table ) : null;
			$out[] = array( 'name' => $suffix, 'exists' => $exists, 'rows' => null === $count ? null : (int) $count, 'bytes' => is_array( $size ) ? (int) ( $size['Data_length'] ?? 0 ) + (int) ( $size['Index_length'] ?? 0 ) : null, 'classification' => $classification );
		}
		// Only exact cache keys from the audited legacy source, no option values or wildcards.
		$cache = array( 'betterdocs_maybe_redirect', 'betterdocs_flush_rewrite_rules', 'betterdocs_pro_activated', 'maybe_betterdocs_installed_by_pro', 'betterdocs_toc_setting', 'betterdocs_helpscout_categories', 'betterdocs_ai_visibility_checks' );
		$options = array();
		foreach ( $cache as $key ) {
			foreach ( array( '_transient_', '_transient_timeout_' ) as $prefix ) {
				$name = $prefix . $key;
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT option_name,LENGTH(option_value) AS bytes FROM ' . $wpdb->options . ' WHERE option_name=%s', $name ), ARRAY_A );
				if ( is_array( $row ) ) { $options[] = array( 'name' => $row['option_name'], 'bytes' => (int) $row['bytes'], 'classification' => 'exact_cache_candidate_review' ); }
			}
		}
		return array( 'tables' => $out, 'cache_options' => $options, 'note' => 'No deletion action. Shared docs/posts/meta/taxonomy, SEO, media, order and related native data excluded. External object cache is not inventoried.' );
	}

	protected static function create_analytics_table() {
		global $wpdb; $table = self::table( true );
		if ( self::table_exists( $table ) ) {
			if ( ! self::columns_valid( $table ) ) { return false; }
			// The earliest LOCAL candidate added a composite UNIQUE index. Older
			// BetterDocs schemas can legitimately contain duplicate post/date rows.
			// Preserve the original legacy ID as the sole unique identity.
			$columns = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $table );
			$indexes = $wpdb->get_results( 'SHOW INDEX FROM ' . $table, ARRAY_A );
			if ( ! is_array( $indexes ) || count( (array) $columns ) !== 8 ) { return false; }
			$pair = array_values( array_filter( $indexes, static function ( $row ) { return 'post_created' === $row['Key_name']; } ) );
			if ( $pair ) {
				usort( $pair, static function ( $a, $b ) { return (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index']; } );
				if ( array_column( $pair, 'Column_name' ) !== array( 'post_id', 'created_at' ) ) { return false; }
				if ( 0 === (int) $pair[0]['Non_unique'] ) {
					if ( false === $wpdb->query( "ALTER TABLE {$table} DROP INDEX post_created, ADD KEY post_created (post_id,created_at)" ) ) { return false; }
				}
			}
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$collate = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (
			id bigint NOT NULL,
			post_id bigint NOT NULL,
			impressions bigint NOT NULL DEFAULT 0,
			unique_visit bigint NOT NULL DEFAULT 0,
			happy bigint NOT NULL DEFAULT 0,
			sad bigint NOT NULL DEFAULT 0,
			normal bigint NOT NULL DEFAULT 0,
			created_at date NOT NULL,
			PRIMARY KEY  (id),
			KEY post_created (post_id,created_at),
			KEY created_at (created_at)
		) {$collate};" );
		return self::columns_valid( $table );
	}
	/** Explicit maintenance invocation only. Never called on plugin load/activation. */
	public static function migrate() {
		global $wpdb;
		if ( ! self::supported_contract() || YBY_Docs_Runtime::betterdocs_active() || ! YBY_Module_Registry::is_enabled( 'docs_os' ) ) {
			return new WP_Error( 'docs_native_migration_blocked', __( 'Enable native Docs and deactivate both BetterDocs plugins first.', 'yby-core' ) );
		}
		$before = self::inventory(); $old_state = self::state(); $related_copy_failed = 0; $order_copy_failed = 0;
		$ids = get_posts( array( 'post_type' => 'docs', 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			$legacy = self::legacy_related_ids( $id );
			if ( $legacy && ! metadata_exists( 'post', $id, self::RELATED_META ) ) {
				add_post_meta( $id, self::RELATED_META, $legacy, true );
				if ( self::normalize_ids( get_post_meta( $id, self::RELATED_META, true ) ) !== $legacy ) { $related_copy_failed++; }
			}
		}
		$terms = get_terms( array( 'taxonomy' => 'doc_category', 'hide_empty' => false ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$id = $term->term_id; $legacy = get_term_meta( $id, self::LEGACY_ORDER_META, true );
				if ( is_numeric( $legacy ) && ! metadata_exists( 'term', $id, self::ORDER_META ) ) {
					add_term_meta( $id, self::ORDER_META, $legacy, true );
					if ( (string) get_term_meta( $id, self::ORDER_META, true ) !== (string) $legacy ) { $order_copy_failed++; }
				}
			}
		}
		$a = $before['analytics'];
		if ( null !== $a['legacy'] && $a['legacy']['row_count'] <= self::MAX_ANALYTICS_ROWS && 0 === $a['zero_dates'] && self::create_analytics_table() ) {
			$old = self::table( false ); $new = self::table( true );
			$cols = 'id,post_id,impressions,unique_visit,happy,sad,normal,created_at';
			// Insert existing historical aggregate counts only; never overwrite a native row.
			$wpdb->query( "INSERT IGNORE INTO {$new} ({$cols}) SELECT a.id,a.post_id,a.impressions,a.unique_visit,a.happy,a.sad,a.normal,a.created_at FROM {$old} a INNER JOIN {$wpdb->posts} p ON p.ID=a.post_id AND p.post_type='docs'" );
		}
		$after = self::inventory();
		$analytics_verified = ! empty( $after['analytics']['equivalent'] ) || ( null === $after['analytics']['legacy'] && ! empty( $old_state['analytics_verified'] ) && null !== $after['analytics']['native'] );
		$state = array_merge( array(
			'schema_version' => 1, 'verified_at' => time(),
			'related_verified' => 0 === $after['related']['copyable'] && 0 === $after['related']['conflicts'] && 0 === $related_copy_failed,
			'related_copy_failed' => $related_copy_failed,
			'order_verified' => 0 === $after['order']['copyable'] && 0 === $after['order']['conflicts'] && empty( $after['order']['read_error'] ) && 0 === $order_copy_failed,
			'order_copy_failed' => $order_copy_failed,
			'analytics_verified' => $analytics_verified,
		), self::identity() );
		update_option( self::STATE_OPTION, $state, false );
		return self::inventory();
	}
	/** Return to fallback reads; no metadata/table deletion, no loss of native edits. */
	public static function reset_read_state() { delete_option( self::STATE_OPTION ); }
	public static function history( $days = 7 ) {
		global $wpdb; $days = max( 1, min( 90, absint( $days ) ) );
		$state = self::state(); $native = self::table( true ); $legacy = self::table( false );
		$use_native = ! empty( $state['analytics_verified'] ) && self::columns_valid( $native );
		$table = $use_native ? $native : $legacy;
		if ( ! self::columns_valid( $table ) ) { return array( 'source' => 'unavailable', 'rows' => array() ); }
		$start = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', current_time( 'timestamp', true ) ) );
		$sql = 'SELECT a.created_at, SUM(a.impressions) impressions, SUM(a.unique_visit) visits, SUM(a.happy) happy, SUM(a.sad) sad, SUM(a.normal) normal FROM ' . $table . ' a INNER JOIN ' . $wpdb->posts . ' p ON p.ID=a.post_id WHERE p.post_type=%s AND a.created_at>=%s GROUP BY a.created_at ORDER BY a.created_at ASC';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, 'docs', $start ), ARRAY_A );
		if ( ! is_array( $rows ) ) { return array( 'source' => 'unavailable', 'rows' => array() ); }
		$map = array(); foreach ( $rows as $row ) { $map[ $row['created_at'] ] = $row; }
		$out = array(); for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date = gmdate( 'Y-m-d', strtotime( '-' . $i . ' days', current_time( 'timestamp', true ) ) );
			$row = array( 'date' => $date, 'label' => gmdate( 'm/d', strtotime( $date ) ) );
			foreach ( array( 'impressions', 'visits', 'happy', 'sad', 'normal' ) as $key ) { $row[$key] = (int) ( $map[$date][$key] ?? 0 ); }
			$out[] = $row;
		}
		return array( 'source' => $use_native ? 'native_history' : 'legacy_history', 'rows' => $out );
	}
}
