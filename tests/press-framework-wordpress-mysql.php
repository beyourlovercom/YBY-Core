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
	press_wp_assert( in_array( YBY_Press_Admin::SLUG, array_column( $submenu['edit.php?post_type=page'] ?? array(), 2 ), true ), 'real native Pages submenu URL' );
	update_option( YBY_Press_Admin::OPTION, (int) $fixture['root'], false );
	$scope = YBY_Press_Admin::scoped_pages();
	press_wp_assert( array_diff( array_keys( $scope ), array( (int) $fixture['root'], (int) $fixture['child'] ) ) === array() && count( $scope ) === 2, 'only root and child in real WordPress scope' );
	$_GET = array( 'post_type' => 'page', 'yby_press' => '1' );
	YBY_Press_Admin::load_view();
	global $wp_query, $wp_the_query;
	$wp_the_query = new WP_Query();
	$wp_query = $wp_the_query;
	$wp_query->query( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) );
	press_wp_assert( count( $wp_query->posts ) === 2 && array_diff( wp_list_pluck( $wp_query->posts, 'ID' ), array( (int) $fixture['root'], (int) $fixture['child'] ) ) === array(), 'real main native Pages query scoped' );
	$columns = apply_filters( 'manage_page_posts_columns', array( 'title' => 'Title' ) );
	press_wp_assert( isset( $columns['title'], $columns['yby_press_url'], $columns['yby_press_views'], $columns['yby_press_status'] ), 'native column filter' );
	$actions = apply_filters( 'page_row_actions', array( 'edit' => 'Edit', 'inline hide-if-no-js' => 'Quick Edit', 'trash' => 'Trash' ), $scope[(int)$fixture['child']] );
	press_wp_assert( isset( $actions['inline hide-if-no-js'], $actions['trash'], $actions['yby_press_child'] ), 'native actions unchanged, child shortcut added' );
	press_wp_assert( '—' === YBY_Press_Admin::page_views( $fixture['child'] ), 'no invented views' );
	press_wp_assert( $fixture['hash'] === press_wp_snapshot(), 'native view never changes page rows' );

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
