<?php
/**
 * Press framework real WordPress/MySQL upgrade and toggle regression.
 * Only the existing disposable P0 CI site may execute this fixture.
 */
// Check the exact disposable database and runner-owned installation, not a
// filtered siteurl (WP-CLI or the old runtime may normalize that value).
$runner = getenv( 'RUNNER_TEMP' );
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) || '1' !== getenv( 'ANDY_P0_SYNTHETIC_DB' ) || ! defined( 'DB_NAME' ) || 'yby_p0' !== DB_NAME || ! $runner || realpath( ABSPATH ) !== realpath( $runner . '/p0-wordpress' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	fwrite( STDERR, 'Disposable P0 CI only: exact database, runner path and loopback host required' . PHP_EOL );
	exit( 1 );
}
function press_wp_assert( $ok, $label ) {
	if ( ! $ok ) { WP_CLI::error( 'PRESS_WP_FAIL ' . $label ); }
	WP_CLI::log( 'PASS: ' . $label );
}
function press_wp_snapshot() {
	global $wpdb;
	return hash( 'sha256', serialize( $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type = 'page' ORDER BY ID", ARRAY_A ) ) );
}
function press_wp_admin() {
	if ( ! defined( 'WP_ADMIN' ) ) { define( 'WP_ADMIN', true ); }
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$users = get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) );
	press_wp_assert( ! empty( $users ), 'administrator exists' );
	wp_set_current_user( (int) $users[0] );
	press_wp_assert( current_user_can( 'manage_options' ) && current_user_can( 'edit_pages' ), 'real administrator capabilities' );
}
$phase = getenv( 'YBY_PRESS_PHASE' );
$key = 'yby_press_ci_fixture_v1';
if ( 'seed' === $phase ) {
	press_wp_admin();
	$root = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Synthetic Site Hub', 'post_name' => 'custom-site-hub', 'post_content' => 'Original local root content' ), true );
	press_wp_assert( ! is_wp_error( $root ) && $root > 0, 'old release fixture root' );
	$child = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_parent' => $root, 'post_title' => 'Synthetic Local Child', 'post_name' => 'custom-child', 'post_content' => 'Original local child content' ), true );
	press_wp_assert( ! is_wp_error( $child ) && $child > 0, 'old release fixture child' );
	update_option( $key, array( 'root' => $root, 'child' => $child, 'hash' => press_wp_snapshot() ), false );
	WP_CLI::success( 'PRESS_WP_SEED_PASS' );
	return;
}
$fixture = get_option( $key );
press_wp_assert( is_array( $fixture ) && $fixture['hash'] === press_wp_snapshot(), 'all pre-existing page rows unchanged' );
press_wp_admin();
press_wp_assert( class_exists( 'YBY_Press_Admin' ), 'module admin class available' );
if ( 'upgrade' === $phase ) {
	press_wp_assert( ! YBY_Module_Registry::is_enabled( 'press' ), 'upgrade defaults OFF' );
	press_wp_assert( false === get_option( YBY_Press_Admin::OPTION, false ), 'no association seeded' );
	press_wp_assert( false === has_action( 'admin_menu', array( 'YBY_Press_Admin', 'add_admin_menu' ) ), 'disabled admin hook absent' );
	$fixture['modules'] = YBY_Module_Registry::enabled_modules();
	update_option( $key, $fixture, false );
	YBY_Module_Registry::save( array_merge( $fixture['modules'], array( 'press' ) ) );
	WP_CLI::success( 'PRESS_WP_UPGRADE_PASS' );
	return;
}
if ( 'enabled' === $phase ) {
	press_wp_assert( YBY_Module_Registry::is_enabled( 'press' ), 'enabled on next real request' );
	press_wp_assert( false !== has_action( 'admin_menu', array( 'YBY_Press_Admin', 'add_admin_menu' ) ), 'enabled admin hook registered' );
	global $menu, $submenu, $admin_page_hooks, $_registered_pages, $_parent_pages, $_wp_submenu_nopriv;
	$menu = $submenu = $admin_page_hooks = $_registered_pages = $_parent_pages = $_wp_submenu_nopriv = array();
	YBY_Press_Admin::add_admin_menu();
	press_wp_assert( in_array( 'yby-press', array_column( $submenu['edit.php?post_type=page'] ?? array(), 2 ), true ), 'real native Pages submenu' );
	$_POST = array( 'yby_press_save' => '1', 'yby_press_root' => (string) $fixture['root'] );
	$_REQUEST['_wpnonce'] = wp_create_nonce( 'yby_press_root_save' );
	ob_start();
	YBY_Press_Admin::render();
	$html = ob_get_clean();
	press_wp_assert( (int) get_option( YBY_Press_Admin::OPTION ) === (int) $fixture['root'], 'real nonce-protected association' );
	$_POST = array();
	ob_start();
	YBY_Press_Admin::render();
	$html = ob_get_clean();
	press_wp_assert( false !== strpos( $html, 'Synthetic Site Hub' ) && false !== strpos( $html, 'Synthetic Local Child' ), 'existing root and draft child editable' );
	press_wp_assert( false !== strpos( $html, 'custom-site-hub/' ) && false !== strpos( $html, 'custom-child/' ) && false !== strpos( $html, 'Add Child Page' ), 'native slug tree and child creation entry' );
	press_wp_assert( false !== has_action( 'load-post-new.php', array( 'YBY_Press_Admin', 'prepare_child_editor' ) ), 'native new-page hook registered' );
	press_wp_assert( $fixture['hash'] === press_wp_snapshot(), 'enable and association do not change page rows' );
	press_wp_assert( false !== strpos( $html, '>URL</th>' ) && false !== strpos( $html, '>Views</th>' ) && false !== strpos( $html, '>Status</th>' ) && false !== strpos( $html, 'Quick Edit' ), 'optional columns and quick edit on real WordPress' );
	press_wp_assert( '—' === YBY_Press_Admin::page_views( $fixture['child'] ), 'no invented view count' );
	$test_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Temporary quick edit', 'post_parent' => $fixture['root'], 'post_content' => 'Preserve this content' ), true );
	press_wp_assert( ! is_wp_error( $test_id ) && $test_id > 0, 'disposable quick edit fixture' );
	$map = array();
	foreach ( YBY_Press_Admin::editable_pages() as $page ) { $map[ (int) $page->ID ] = $page; }
	$_POST = array( 'yby_press_edit_id' => (string) $test_id, 'yby_press_title' => 'Updated temporary draft', 'yby_press_slug' => 'updated-temporary-draft', 'yby_press_status' => 'draft', 'yby_press_order' => '7', 'yby_press_parent' => (string) $fixture['root'] );
	$_REQUEST['yby_press_quick_nonce'] = wp_create_nonce( 'yby_press_quick_' . $test_id );
	$result = YBY_Press_Admin::quick_save( $map, (int) $fixture['root'] );
	$updated = get_post( $test_id );
	press_wp_assert( ! is_wp_error( $result ) && 'Updated temporary draft' === $updated->post_title && 'updated-temporary-draft' === $updated->post_name && 7 === (int) $updated->menu_order && 'Preserve this content' === $updated->post_content, 'quick edit native save preserves body' );
	$_POST['yby_press_parent'] = (string) $test_id;
	press_wp_assert( is_wp_error( YBY_Press_Admin::quick_save( $map, (int) $fixture['root'] ) ), 'quick edit rejects hierarchy cycle' );
	$_POST = array();
	wp_delete_post( $test_id, true );
	press_wp_assert( $fixture['hash'] === press_wp_snapshot(), 'quick edit leaves original pages untouched' );

	YBY_Module_Registry::save( $fixture['modules'] );
	WP_CLI::success( 'PRESS_WP_ENABLED_PASS' );
	return;
}
if ( 'disabled' === $phase ) {
	press_wp_assert( ! YBY_Module_Registry::is_enabled( 'press' ), 'disabled on next real request' );
	press_wp_assert( false === has_action( 'admin_menu', array( 'YBY_Press_Admin', 'add_admin_menu' ) ), 'disabled admin hook absent again' );
	press_wp_assert( (int) get_option( YBY_Press_Admin::OPTION ) === (int) $fixture['root'], 'disable preserves local association' );
	press_wp_assert( $fixture['hash'] === press_wp_snapshot(), 'disable preserves page rows' );
	WP_CLI::success( 'PRESS_WP_DISABLED_PASS' );
	return;
}
WP_CLI::error( 'Unknown Press CI phase' );
