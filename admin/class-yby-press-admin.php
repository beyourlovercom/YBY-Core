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

	/** Site-scoped per-user column preferences; no content settings are changed. */
	public static function columns() {
		$stored = get_user_option( 'yby_press_columns' );
		return is_array( $stored ) ? array_values( array_intersect( array( 'url', 'views', 'status' ), $stored ) ) : array( 'url', 'views', 'status' );
	}

	/** Read only explicitly supplied site statistics; unknown is not zero. */
	public static function page_views( $id ) {
		$value = apply_filters( 'andy_core_press_page_views', null, (int) $id );
		return is_numeric( $value ) && (float) $value >= 0 && floor( (float) $value ) === (float) $value ? number_format_i18n( (float) $value ) : '—';
	}

	/** Allowed status choices; scheduled/private pages keep their current status. */
	public static function statuses( $page ) {
		$current = $page->post_status;
		if ( ! in_array( $current, array( 'draft', 'pending', 'publish' ), true ) ) { return array( $current ); }
		$type = get_post_type_object( 'page' );
		return $type && current_user_can( $type->cap->publish_posts ) ? array( 'draft', 'pending', 'publish' ) : array( $current );
	}

	/** Save an explicit in-page edit using native WP page APIs and permissions. */
	public static function quick_save( $by_id, $root ) {
		$raw = $_POST['yby_press_edit_id'] ?? null;
		if ( ! is_string( $raw ) || ! ctype_digit( $raw ) ) { return new WP_Error( 'invalid_page', 'Invalid page.' ); }
		$id = (int) $raw;
		check_admin_referer( 'yby_press_quick_' . $id, 'yby_press_quick_nonce' );
		if ( ! self::in_tree( $id, $root, $by_id ) || ! current_user_can( 'edit_post', $id ) ) { return new WP_Error( 'forbidden', 'Page is not editable in this tree.' ); }
		$page = $by_id[ $id ];
		foreach ( array( 'title', 'slug', 'status', 'order', 'parent' ) as $field ) {
			if ( ! isset( $_POST[ 'yby_press_' . $field ] ) || ! is_string( $_POST[ 'yby_press_' . $field ] ) ) { return new WP_Error( 'invalid_field', 'Invalid page field.' ); }
		}
		$title = sanitize_text_field( wp_unslash( $_POST['yby_press_title'] ) );
		$slug_raw = wp_unslash( $_POST['yby_press_slug'] );
		$slug = $slug_raw === $page->post_name ? $page->post_name : sanitize_title( $slug_raw );
		$status = $_POST['yby_press_status'];
		$order = $_POST['yby_press_order'];
		$parent_raw = $_POST['yby_press_parent'];
		if ( ! in_array( $status, self::statuses( $page ), true ) || ! preg_match( '/^-?[0-9]{1,9}$/D', $order ) || ! ctype_digit( $parent_raw ) ) { return new WP_Error( 'invalid_values', 'Invalid status, order or parent.' ); }
		$parent = (int) $parent_raw;
		if ( $id === $root ) {
			if ( $parent !== (int) $page->post_parent ) { return new WP_Error( 'root_parent', 'The root parent cannot be changed here.' ); }
		} elseif ( ! self::in_tree( $parent, $root, $by_id ) || self::in_tree( $parent, $id, $by_id ) ) {
			return new WP_Error( 'invalid_parent', 'Choose an editable parent inside this tree, not a descendant.' );
		}
		$changes = array( 'ID' => $id );
		foreach ( array( 'post_title' => $title, 'post_name' => $slug, 'post_status' => $status, 'menu_order' => (int) $order, 'post_parent' => $parent ) as $key => $value ) {
			if ( (string) $page->$key !== (string) $value ) { $changes[$key] = $value; }
		}
		return count( $changes ) > 1 ? wp_update_post( wp_slash( $changes ), true ) : $id;
	}

	/** Inline quick edit stays on the same management screen. */
	private static function quick_form( $page, $root, $by_id ) {
		$id = (int) $page->ID;
		echo '<details style="margin-top:5px"><summary style="cursor:pointer;color:#2271b1">Quick Edit</summary><form method="post" style="padding:8px 0">';
		wp_nonce_field( 'yby_press_quick_' . $id, 'yby_press_quick_nonce' );
		printf( '<input type="hidden" name="yby_press_edit_id" value="%d">', $id );
		printf( '<p><label>Title <input class="regular-text" name="yby_press_title" value="%s"></label></p>', esc_attr( $page->post_title ) );
		printf( '<p><label>Slug <input class="regular-text" name="yby_press_slug" value="%s"></label></p>', esc_attr( $page->post_name ) );
		echo '<p><label>Status <select name="yby_press_status">';
		foreach ( self::statuses( $page ) as $status ) {
			$obj = get_post_status_object( $status );
			printf( '<option value="%s"%s>%s</option>', esc_attr( $status ), selected( $page->post_status, $status, false ), esc_html( $obj ? $obj->label : $status ) );
		}
		echo '</select></label></p>';
		if ( $id === $root ) {
			printf( '<input type="hidden" name="yby_press_parent" value="%d">', $page->post_parent );
		} else {
			echo '<p><label>Parent <select name="yby_press_parent">';
			foreach ( $by_id as $pid => $candidate ) {
				if ( ! self::in_tree( $pid, $root, $by_id ) || self::in_tree( $pid, $id, $by_id ) ) { continue; }
				printf( '<option value="%d"%s>%s (#%d)</option>', $pid, selected( (int) $page->post_parent, $pid, false ), esc_html( $candidate->post_title ), $pid );
			}
			echo '</select></label></p>';
		}
		printf( '<p><label>Order <input type="number" name="yby_press_order" value="%d" style="width:90px"></label></p>', $page->menu_order );
		echo '<p class="description">Changing slug or parent may change the public URL.</p>';
		submit_button( __( 'Update', 'yby-core' ), 'primary', 'yby_press_quick_save', false );
		echo ' <button type="button" class="button" onclick="this.closest(&quot;details&quot;).open=false">Cancel</button></form></details>';
	}

	/** Render hierarchical table rows with independent optional columns. */
	private static function render_node( $id, $by_id, $children, &$seen, $can_create, $root, $columns, $depth = 0 ) {
		if ( isset( $seen[ $id ] ) || ! isset( $by_id[ $id ] ) ) { return; }
		$seen[ $id ] = true;
		$page = $by_id[ $id ];
		$uri = $id === $root ? get_page_uri( $page ) : $page->post_name;
		$path = $uri ? ( $id === $root ? '/' : '' ) . trim( $uri, '/' ) . '/' : __( '(slug not set)', 'yby-core' );
		$title = $page->post_title ?: __( '(no title)', 'yby-core' );
		$status = get_post_status_object( $page->post_status );
		printf( '<tr><td><div style="padding-left:%dpx;%s">', min( $depth, 20 ) * 18, $depth ? 'border-left:1px solid #c3c4c7' : '' );
		printf( '<strong>%s%s</strong> <span class="description">— %s</span>', $depth ? '↳ ' : '', esc_html( $path ), esc_html( $title ) );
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
		self::quick_form( $page, $root, $by_id );
		echo '</div></td>';
		foreach ( $columns as $column ) {
			if ( 'url' === $column ) {
				$permalink = $public ? get_permalink( $id ) : '';
				printf( '<td style="overflow-wrap:anywhere">%s</td>', $permalink ? '<a href="' . esc_url( $permalink ) . '">' . esc_html( $permalink ) . '</a>' : '—' );
			} elseif ( 'views' === $column ) {
				printf( '<td title="Existing site statistics only">%s</td>', esc_html( self::page_views( $id ) ) );
			} elseif ( 'status' === $column ) {
				printf( '<td>%s</td>', esc_html( $status ? $status->label : $page->post_status ) );
			}
		}
		echo '</tr>';
		foreach ( $children[ $id ] ?? array() as $child ) { self::render_node( $child, $by_id, $children, $seen, $can_create, $root, $columns, $depth + 1 ); }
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
		$notice = null;
		if ( isset( $_POST['yby_press_columns_save'] ) ) {
			check_admin_referer( 'yby_press_columns_save', 'yby_press_columns_nonce' );
			$raw = $_POST['yby_press_columns'] ?? array();
			$raw = is_array( $raw ) ? array_filter( $raw, 'is_string' ) : array();
			update_user_option( get_current_user_id(), 'yby_press_columns', array_values( array_intersect( array( 'url', 'views', 'status' ), $raw ) ) );
		}
		if ( isset( $_POST['yby_press_quick_save'] ) ) {
			$notice = self::quick_save( $by_id, $root );
			$by_id = $children = array();
			foreach ( self::editable_pages() as $page ) {
				$by_id[ (int) $page->ID ] = $page;
				$children[ (int) $page->post_parent ][] = (int) $page->ID;
			}
		}
		$columns = self::columns();
		echo '<div class="wrap"><h1 class="wp-heading-inline">Press</h1>';
		if ( $can_create && isset( $by_id[ $root ] ) ) {
			printf( ' <a class="page-title-action" href="%s">%s</a>', esc_url( self::new_page_url( $root ) ), esc_html__( 'Add Child Page', 'yby-core' ) );
		} elseif ( $can_create && $can_configure ) {
			printf( ' <a class="page-title-action" href="%s">%s</a>', esc_url( self::new_page_url() ), esc_html__( 'Create Root Page', 'yby-core' ) );
		}
		printf( ' <a class="page-title-action" href="%s">%s</a><hr class="wp-header-end">', esc_url( admin_url( 'edit.php?post_type=page' ) ), esc_html__( 'All Pages', 'yby-core' ) );
		if ( null !== $notice ) {
			printf( '<div class="notice %s"><p>%s</p></div>', is_wp_error( $notice ) ? 'notice-error' : 'notice-success', esc_html( is_wp_error( $notice ) ? $notice->get_error_message() : __( 'Page updated.', 'yby-core' ) ) );
		}
		if ( isset( $by_id[ $root ] ) ) {
			echo '<details style="text-align:right;margin:8px 0"><summary style="cursor:pointer">Columns</summary><form method="post">';
			wp_nonce_field( 'yby_press_columns_save', 'yby_press_columns_nonce' );
			$labels = array( 'url' => 'URL', 'views' => 'Views', 'status' => 'Status' );
			foreach ( $labels as $key => $label ) {
				printf( '<label style="margin-right:12px"><input type="checkbox" name="yby_press_columns[]" value="%s"%s> %s</label>', esc_attr( $key ), checked( in_array( $key, $columns, true ), true, false ), esc_html( $label ) );
			}
			submit_button( __( 'Apply', 'yby-core' ), 'secondary', 'yby_press_columns_save', false );
			echo '</form></details>';
			$seen = array();
			echo '<div class="card" style="max-width:none"><h2>' . esc_html( home_url( '/' ) ) . '</h2><div style="overflow-x:auto"><table class="widefat striped" style="table-layout:fixed"><thead><tr><th style="width:45%">Page structure</th>';
			foreach ( $columns as $column ) { printf( '<th>%s</th>', esc_html( $labels[$column] ) ); }
			echo '</tr></thead><tbody>';
			self::render_node( $root, $by_id, $children, $seen, $can_create, $root, $columns );
			echo '</tbody></table></div></div>';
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
