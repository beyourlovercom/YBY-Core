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
				'sort_column' => 'post_title',
			) ),
			static function ( $page ) { return current_user_can( 'edit_post', $page->ID ); }
		) );
	}

	/** Render the site-defined page association and native edit links. */
	public static function render() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'yby-core' ) );
			return;
		}
		$pages = self::editable_pages();
		$by_id = array();
		foreach ( $pages as $page ) { $by_id[ (int) $page->ID ] = $page; }
		$root = (int) get_option( self::OPTION, 0 );
		$can_configure = current_user_can( 'manage_options' );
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
		echo '<div class="wrap"><h1>Press</h1>';
		if ( $can_configure ) {
			echo '<form method="post">';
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
		if ( isset( $by_id[ $root ] ) ) {
			// Traverse native hierarchy, without changing it or imposing any URL.
			$children = get_page_children( $root, $pages );
			echo '<ul>';
			foreach ( array_merge( array( $by_id[ $root ] ), $children ) as $page ) {
				printf( '<li><a href="%s">%s (#%d)</a></li>', esc_url( get_edit_post_link( $page->ID, 'raw' ) ), esc_html( $page->post_title ), $page->ID );
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'No existing parent page is selected or accessible.', 'yby-core' ) . '</p>';
		}
		printf( '<p><a href="%s">%s</a></p></div>', esc_url( admin_url( 'edit.php?post_type=page' ) ), esc_html__( 'All Pages', 'yby-core' ) );
	}
}
