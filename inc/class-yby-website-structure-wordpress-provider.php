<?php
/**
 * Generic native WordPress provider for Website Structure.
 *
 * Site adapters may replace this provider through the
 * andy_core_website_structure_provider filter when they own custom taxonomies,
 * product models, URL contracts or verified link-writing behavior.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Website_Structure_WordPress_Provider {
	const PARENT_META = '_andy_core_website_structure_parent_v1';

	/** Provider identity used by the shared UI. */
	public function get_id() { return 'wordpress'; }

	/**
	 * Return native public content as a stable, hierarchical node list.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_nodes() {
		$type_objects = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
		$types = array();
		foreach ( $type_objects as $slug => $object ) {
			if ( in_array( $slug, array( 'attachment', 'revision', 'nav_menu_item' ), true ) ) { continue; }
			if ( ! empty( $object->public ) && ! empty( $object->show_ui ) ) { $types[ $slug ] = $object; }
		}
		$posts = get_posts( array(
			'post_type' => array_keys( $types ),
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'orderby' => 'menu_order title',
			'order' => 'ASC',
			'suppress_filters' => false,
		) );

		$nodes = array(
			'home' => array(
				'id' => 'home', 'parent' => null, 'label' => get_bloginfo( 'name' ),
				'kind' => 'home', 'status' => 'live', 'path' => '/',
			),
		);
		foreach ( $types as $slug => $object ) {
			$nodes[ 'type-' . $slug ] = array(
				'id' => 'type-' . $slug, 'parent' => 'home',
				'label' => $object->labels->name, 'kind' => 'section',
				'status' => 'group', 'post_type' => $slug,
			);
		}

		$post_map = array();
		$posts = array_values( array_filter( $posts, static function ( $post ) { return 'publish' === $post->post_status || current_user_can( 'edit_post', $post->ID ); } ) );
		foreach ( $posts as $post ) { $post_map[ (int) $post->ID ] = $post; }
		foreach ( $posts as $post ) {
			$id = (int) $post->ID;
			$node_id = 'wp-' . $id;
			$parent = (string) get_post_meta( $id, self::PARENT_META, true );
			if ( '' === $parent || ! isset( $nodes[ $parent ] ) && ! ( preg_match( '/^wp-(\d+)$/D', $parent, $m ) && isset( $post_map[ (int) $m[1] ] ) ) ) {
				$native_parent = (int) $post->post_parent;
				$parent = $native_parent && isset( $post_map[ $native_parent ] )
					? 'wp-' . $native_parent
					: 'type-' . $post->post_type;
			}
			if ( ! isset( $nodes[ $parent ] ) && ! ( preg_match( '/^wp-(\d+)$/D', $parent, $m ) && isset( $post_map[ (int) $m[1] ] ) ) || $node_id === $parent ) { $parent = 'type-' . $post->post_type; }

			$status = 'publish' === $post->post_status ? 'live' : $post->post_status;
			$path = 'publish' === $post->post_status ? wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) : null;
			$kind = 'page' === $post->post_type ? 'page' : ( 'post' === $post->post_type ? 'post' : 'resource' );
			$edit = current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id, 'raw' ) : null;
			$node = array(
				'id' => $node_id, 'parent' => $parent,
				'label' => html_entity_decode( $post->post_title ? $post->post_title : '(未命名)', ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'kind' => $kind, 'status' => $status,
				'wpid' => $id, 'edit' => $edit, 'path' => $path,
				'post_type' => $post->post_type, 'post_status' => $post->post_status,
				'slug' => $post->post_name,
			);
			if ( 'draft' === $post->post_status && $edit ) {
				$node['preview'] = wp_make_link_relative( get_preview_post_link( $post ) );
			}
			$nodes[ $node_id ] = $node;
		}
		foreach ( $nodes as $key => &$node ) {
			if ( 'home' === $key ) { continue; }
			$seen = array( $key => true ); $cursor = $node['parent'];
			while ( $cursor && isset( $nodes[ $cursor ] ) ) { if ( isset( $seen[ $cursor ] ) ) { $node['parent'] = 'home'; break; } $seen[ $cursor ] = true; $cursor = $nodes[ $cursor ]['parent']; }
		} unset( $node );
		return array_values( $nodes );
	}

	/**
	 * Report unverified public objects without performing a scan.
	 * Actual orphan detection requires a site-specific verified scanner.
	 *
	 * @param array<int,array<string,mixed>> $nodes Current nodes.
	 * @return array<string,mixed>
	 */
	public function get_audit_payload( $nodes ) {
		$rows = array();
		foreach ( $nodes as $node ) {
			if ( empty( $node['wpid'] ) || empty( $node['path'] ) || 'publish' !== ( $node['post_status'] ?? '' ) ) { continue; }
			$rows[] = array( 'id'=>$node['id'], 'label'=>$node['label'], 'path'=>$node['path'], 'wpid'=>$node['wpid'], 'edit'=>$node['edit']??null, 'status'=>'pending', 'flags'=>array('pending'), 'assigned'=>true, 'http'=>'not_scanned', 'inbound'=>null, 'content'=>null, 'links'=>array(), 'incoming_sources'=>array(), 'reachable'=>null );
		}
		return array( 'rows'=>$rows, 'published'=>count($rows), 'scan_time'=>null, 'complete'=>false, 'sources'=>array(), 'scanPaths'=>array(), 'scanStats'=>array('canonical'=>0,'retired'=>0,'aliases'=>0,'failed'=>0,'unscanned'=>count($rows),'zero'=>null,'unreachable'=>null), 'note'=>'通用模式尚未配置全站渲染扫描适配器。未核实页面不判定为孤岛。' );
	}

	/**
	 * Create a native WordPress draft under the selected structural parent.
	 *
	 * @param array<string,mixed> $data Requested node/action/type/title/slug.
	 * @return array<string,mixed>|WP_Error
	 */
	public function create( $data ) {
		$nodes = array_column( $this->get_nodes(), null, 'id' );
		$node_id = sanitize_text_field( $data['node'] ?? '' );
		$action = sanitize_key( $data['action'] ?? '' );
		$selected = $nodes[ $node_id ] ?? null;
		if ( ! $selected || ! in_array( $action, array( 'child', 'sibling' ), true ) ) {
			return new WP_Error( 'invalid_node', '所选页面或新增方式无效。' );
		}
		$parent_id = 'child' === $action ? $node_id : ( $selected['parent'] ?? '' );
		if ( ! isset( $nodes[ $parent_id ] ) || $parent_id !== (string) ( $data['parent'] ?? '' ) ) {
			return new WP_Error( 'invalid_parent', '父级关系无效，请刷新后重试。' );
		}
		$kind = sanitize_key( $data['kind'] ?? 'page' );
		if ( ! in_array( $kind, array( 'page', 'post' ), true ) ) {
			return new WP_Error( 'unsupported_type', '当前网站通用模式仅支持普通页面和文章；自定义内容类型需由网站适配器提供。' );
		}
		if ( ! empty( $selected['wpid'] ) && ! current_user_can( 'edit_post', $selected['wpid'] ) ) { return new WP_Error( 'permission', '没有编辑所选页面的权限。' ); }
		if ( ! empty( $nodes[ $parent_id ]['wpid'] ) && ! current_user_can( 'edit_post', $nodes[ $parent_id ]['wpid'] ) ) { return new WP_Error( 'permission', '没有编辑父级页面的权限。' ); }
		$title = sanitize_text_field( $data['title'] ?? '' );
		$slug = sanitize_title( $data['slug'] ?? '' );
		if ( '' === $title || '' === $slug || strlen( $slug ) > 180 ) {
			return new WP_Error( 'invalid_fields', '标题或固定链接别名无效。' );
		}
		$type = $kind;
		if ( str_starts_with( $parent_id, 'type-' ) ) {
			$candidate = substr( $parent_id, 5 );
			if ( post_type_exists( $candidate ) ) { $type = $candidate; }
		} elseif ( ! empty( $nodes[ $parent_id ]['post_type'] ) && post_type_exists( $nodes[ $parent_id ]['post_type'] ) ) {
			$parent_type = get_post_type_object( $nodes[ $parent_id ]['post_type'] );
			if ( $parent_type && ! empty( $parent_type->hierarchical ) ) { $type = $nodes[ $parent_id ]['post_type']; }
		}
		$object = get_post_type_object( $type );
		if ( ! in_array( $type, array( 'page', 'post' ), true ) || ! $object || ! current_user_can( $object->cap->create_posts ) ) {
			return new WP_Error( 'permission', '你没有创建此类型内容的权限。' );
		}
		$parent_post = ! empty( $nodes[ $parent_id ]['wpid'] ) ? get_post( (int) $nodes[ $parent_id ]['wpid'] ) : null;
		$post_parent = $object->hierarchical && $parent_post && $parent_post->post_type === $type ? (int) $parent_post->ID : 0;
		$duplicates = get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish','draft','pending','private','future','trash' ), 'name' => $slug, 'numberposts' => 1, 'fields' => 'ids' ) );
		if ( $duplicates ) { return new WP_Error( 'collision', '固定链接别名已存在。' ); }
		$id = wp_insert_post( array(
			'post_type' => $type, 'post_status' => 'draft',
			'post_title' => $title, 'post_name' => $slug,
			'post_parent' => $post_parent, 'post_author' => get_current_user_id(),
		), true );
		if ( is_wp_error( $id ) ) { return $id; }
		update_post_meta( $id, self::PARENT_META, $parent_id );
		return array( 'id' => 'wp-' . $id, 'wpid' => (int) $id, 'path' => null, 'edit' => get_edit_post_link( $id, 'raw' ) );
	}

	/**
	 * Update only the structural parent; preserve the existing public URL.
	 *
	 * @param array<string,mixed> $data Node ID and parent ID.
	 * @return bool|WP_Error
	 */
	public function assign( $data ) {
		$id = absint( $data['id'] ?? 0 );
		$parent_id = sanitize_text_field( $data['parent'] ?? '' );
		$nodes = array_column( $this->get_nodes(), null, 'id' );
		$node = $nodes[ 'wp-' . $id ] ?? null;
		if ( ! $id || ! $node || ! current_user_can( 'edit_post', $id ) || ! isset( $nodes[ $parent_id ] ) ) {
			return new WP_Error( 'permission', '页面或父级不存在，或你没有编辑权限。' );
		}
		$cursor = $parent_id;
		$seen = array();
		while ( isset( $nodes[ $cursor ] ) && ! isset( $seen[ $cursor ] ) ) {
			if ( $cursor === 'wp-' . $id ) { return new WP_Error( 'cycle', '不能将页面归入自身或其下级。' ); }
			$seen[ $cursor ] = true;
			$cursor = (string) ( $nodes[ $cursor ]['parent'] ?? '' );
		}
		update_post_meta( $id, self::PARENT_META, $parent_id );
		return true;
	}

	/** Generic sites must explicitly implement safe rendered-link writes. */
	public function add_link( $data ) {
		unset( $data );
		return new WP_Error( 'adapter_required', '当前网站尚未配置安全的内链写入适配器；为避免改写页面正文，已拒绝此操作。' );
	}

	/** Generic sites must explicitly implement safe rendered-link removal. */
	public function remove_link( $data ) {
		unset( $data );
		return new WP_Error( 'adapter_required', '当前网站尚未配置安全的内链撤销适配器；未修改页面内容。' );
	}

	/** Fail closed until a verified site scanner is available. */
	public function scan( $data ) {
		unset( $data );
		return new WP_Error( 'adapter_required', '请配置站点扫描适配器；未执行全站扫描。' );
	}

	private static function normalize_path( $path ) {
		$path = rawurldecode( (string) $path );
		$path = '/' . trim( $path, '/' );
		return '/' === $path ? '/' : $path;
	}
}
