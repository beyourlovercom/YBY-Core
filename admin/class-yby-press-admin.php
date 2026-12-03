<?php
/**
 * Minimal, site-local Press page navigation. No content or frontend ownership.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Press_Admin {
	const OPTION = 'yby_core_press_root_page_id';
	const SLUG = 'yby-press';

	/** Register the optional native Pages submenu. */
	public static function add_admin_menu() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) ) { return; }
		add_pages_page( 'Press', 'Press', 'edit_pages', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/** Return only existing, non-deleted pages the current user may edit. */
	public static function editable_pages() {
		return array_values( array_filter(
			get_pages( array(
				'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'hierarchical' => false,
				'sort_column' => 'menu_order,post_title',
			) ),
			static function ( $page ) { return current_user_can( 'edit_post', $page->ID ); }
		) );
	}

	/** Whether the current user may create native Pages. */
	public static function can_create() {
		$type = get_post_type_object( 'page' );
		return $type && current_user_can( $type->cap->edit_posts ) && current_user_can( $type->cap->create_posts );
	}

	/** Native page editor URL; a child request is explicitly nonce-scoped. */
	public static function new_page_url( $parent = 0 ) {
		$url = admin_url( 'post-new.php?post_type=page' );
		if ( ! $parent ) { return $url; }
		return add_query_arg( array(
			'yby_press_parent' => (int) $parent,
			'yby_press_nonce' => wp_create_nonce( 'yby_press_child_' . (int) $parent ),
		), $url );
	}

	/** Check the entire native ancestor chain, with cycle and permission guards. */
	public static function in_tree( $parent, $root, $pages ) {
		$seen = array();
		while ( $parent && isset( $pages[ $parent ] ) && ! isset( $seen[ $parent ] ) ) {
			if ( $parent === $root ) { return true; }
			$seen[ $parent ] = true;
			$parent = (int) $pages[ $parent ]->post_parent;
		}
		return false;
	}

	/** Only the native new-page screen may default the parent of its new auto-draft. */
	public static function prepare_child_editor() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! self::can_create() || 'page' !== ( $_GET['post_type'] ?? '' ) ) { return; }
		$raw = $_GET['yby_press_parent'] ?? null;
		$nonce = $_GET['yby_press_nonce'] ?? null;
		if ( ! is_string( $raw ) || ! ctype_digit( $raw ) || ! is_string( $nonce ) ) { return; }
		$parent = (int) $raw;
		if ( ! $parent || ! wp_verify_nonce( $nonce, 'yby_press_child_' . $parent ) ) { return; }
		$pages = array();
		foreach ( self::editable_pages() as $page ) { $pages[ (int) $page->ID ] = $page; }
		$root = (int) get_option( self::OPTION, 0 );
		if ( ! self::in_tree( $parent, $root, $pages ) ) { return; }
		add_filter( 'wp_insert_post_data', static function ( $data, $postarr, $unsanitized, $update ) use ( $parent ) {
			if ( ! $update && empty( $postarr['ID'] ) && 'page' === ( $data['post_type'] ?? '' ) && 'auto-draft' === ( $data['post_status'] ?? '' ) ) {
				$data['post_parent'] = $parent;
			}
			return $data;
		}, 10, 4 );
	}

	/** Render nested native Pages, without changing their hierarchy or URLs. */
	private static function render_node( $id, $by_id, $children, &$seen, $can_create, $is_root = false ) {
		if ( isset( $seen[ $id ] ) || ! isset( $by_id[ $id ] ) ) { return; }
		$seen[ $id ] = true;
		$page = $by_id[ $id ];
		$uri = $is_root ? get_page_uri( $page ) : $page->post_name;
		$path = $uri ? ( $is_root ? '/' : '' ) . trim( $uri, '/' ) . '/' : __( '(slug not set)', 'yby-core' );
		$title = $page->post_title ?: __( '(no title)', 'yby-core' );
		$status = get_post_status_object( $page->post_status );
		echo '<li style="margin:12px 0">';
		printf( '<strong>%s</strong> <span class="description">— %s · %s</span>', esc_html( $path ), esc_html( $title ), esc_html( $status ? $status->label : $page->post_status ) );
		echo '<div style="margin-top:5px">';
		printf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( $id, 'raw' ) ), esc_html__( 'Edit', 'yby-core' ) );
		if ( $can_create ) {
			printf( ' | <a href="%s">%s</a>', esc_url( self::new_page_url( $id ) ), esc_html__( 'Add Child', 'yby-core' ) );
		}
		$public = 'publish' === $page->post_status;
		$link = $public ? get_permalink( $id ) : get_preview_post_link( $id );
		if ( $link ) {
			printf( ' | <a href="%s">%s</a>', esc_url( $link ), esc_html( $public ? __( 'View', 'yby-core' ) : __( 'Preview', 'yby-core' ) ) );
		}
		echo '</div>';
		if ( ! empty( $children[ $id ] ) ) {
			echo '<ul style="margin:8px 0 0 12px;padding-left:20px;border-left:1px solid #c3c4c7">';
			foreach ( $children[ $id ] as $child ) { self::render_node( $child, $by_id, $children, $seen, $can_create ); }
			echo '</ul>';
		}
		echo '</li>';
	}

	/** Render the site-defined page association and native page tree. */
	public static function render() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'yby-core' ) );
			return;
		}
		$pages = self::editable_pages();
		$by_id = $children = array();
		foreach ( $pages as $page ) {
			$by_id[ (int) $page->ID ] = $page;
			$children[ (int) $page->post_parent ][] = (int) $page->ID;
		}
		$root = (int) get_option( self::OPTION, 0 );
		$can_configure = current_user_can( 'manage_options' );
		$can_create = self::can_create();
		if ( isset( $_POST['yby_press_save'] ) ) {
			if ( ! $can_configure ) { wp_die( esc_html__( 'You are not allowed to change this setting.', 'yby-core' ) ); return; }
			check_admin_referer( 'yby_press_root_save' );
			$raw = $_POST['yby_press_root'] ?? null;
			if ( ! is_string( $raw ) || ! ctype_digit( $raw ) || ( '0' !== $raw && ! isset( $by_id[ (int) $raw ] ) ) ) {
				wp_die( esc_html__( 'Select an existing editable page.', 'yby-core' ) );
				return;
			}
			$root = (int) $raw;
			update_option( self::OPTION, $root, false );
		}
		echo '<div class="wrap"><h1 class="wp-heading-inline">Press</h1>';
		if ( $can_create && isset( $by_id[ $root ] ) ) {
			printf( ' <a class="page-title-action" href="%s">%s</a>', esc_url( self::new_page_url( $root ) ), esc_html__( 'Add Child Page', 'yby-core' ) );
		} elseif ( $can_create && $can_configure ) {
			printf( ' <a class="page-title-action" href="%s">%s</a>', esc_url( self::new_page_url() ), esc_html__( 'Create Root Page', 'yby-core' ) );
		}
		printf( ' <a class="page-title-action" href="%s">%s</a><hr class="wp-header-end">', esc_url( admin_url( 'edit.php?post_type=page' ) ), esc_html__( 'All Pages', 'yby-core' ) );
		if ( isset( $by_id[ $root ] ) ) {
			$seen = array();
			echo '<div class="card" style="max-width:none"><h2>' . esc_html( home_url( '/' ) ) . '</h2><ul>';
			self::render_node( $root, $by_id, $children, $seen, $can_create, true );
			echo '</ul></div>';
		} else {
			echo '<p>' . esc_html__( 'No existing parent page is selected or accessible.', 'yby-core' ) . '</p>';
			if ( $can_configure && $can_create ) {
				echo '<p>' . esc_html__( 'Create a page in the native editor, save it, then return here and select it as the root.', 'yby-core' ) . '</p>';
			}
		}
		if ( $can_configure ) {
			echo '<form method="post" style="margin-top:16px">';
			wp_nonce_field( 'yby_press_root_save' );
			echo '<label for="yby-press-root">' . esc_html__( 'Existing parent page', 'yby-core' ) . '</label> ';
			echo '<select id="yby-press-root" name="yby_press_root"><option value="0">' . esc_html__( 'Not selected', 'yby-core' ) . '</option>';
			foreach ( $pages as $page ) {
				printf( '<option value="%d"%s>%s (#%d)</option>', $page->ID, selected( $root, $page->ID, false ), esc_html( $page->post_title ), $page->ID );
			}
			echo '</select> ';
			submit_button( __( 'Save', 'yby-core' ), 'secondary', 'yby_press_save', false );
			echo '</form>';
		}
		echo '</div>';
	}
}
