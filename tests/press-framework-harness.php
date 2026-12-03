<?php
// Contract harness: mocked WP APIs; no live site/content writes.
define( 'ABSPATH', __DIR__ );
$GLOBALS['site'] = 'a';
$GLOBALS['options'] = array( 'a' => array(), 'b' => array() );
$GLOBALS['menus'] = array();
$GLOBALS['writes'] = array();
$GLOBALS['caps'] = array( 'edit_pages' => true, 'manage_options' => true );
$GLOBALS['pages'] = array(
	(object) array( 'ID' => 1, 'post_parent' => 0, 'post_title' => 'Local root', 'post_name' => 'local-root', 'post_status' => 'publish' ),
	(object) array( 'ID' => 2, 'post_parent' => 1, 'post_title' => 'Local child', 'post_name' => 'local-child', 'post_status' => 'draft' ),
	(object) array( 'ID' => 3, 'post_parent' => 0, 'post_title' => 'Unrelated', 'post_name' => 'unrelated', 'post_status' => 'publish' ),
	(object) array( 'ID' => 4, 'post_parent' => 1, 'post_title' => 'Restricted', 'post_name' => 'restricted', 'post_status' => 'private' ),
	(object) array( 'ID' => 5, 'post_parent' => 2, 'post_title' => 'Local grandchild', 'post_name' => 'local-grandchild', 'post_status' => 'draft' ),
);
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $v ) ); }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $GLOBALS['site'] ][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['writes'][] = $k; $GLOBALS['options'][ $GLOBALS['site'] ][ $k ] = $v; return true; }
function current_user_can( $cap, $id = null ) { return 'edit_post' === $cap ? 4 !== $id : ! empty( $GLOBALS['caps'][ $cap ] ); }
function add_pages_page( ...$args ) { $GLOBALS['menus'][] = $args; }
function get_pages( $args ) { return $GLOBALS['pages']; }
function get_page_children( $id, $pages ) { return array_values( array_filter( $pages, static function ( $p ) use ( $id ) { return $p->post_parent === $id; } ) ); }
function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html__( $s, $domain ) { return esc_html( $s ); }
function __( $s, $domain ) { return $s; }
function esc_url( $s ) { return esc_html( $s ); }
function admin_url( $s ) { return '/wp-admin/' . $s; }
function get_post_type_object( $type ) { return (object) array( 'cap' => (object) array( 'edit_posts' => 'edit_pages', 'create_posts' => 'edit_pages' ) ); }
function add_query_arg( $args, $url ) { return $url . '&' . http_build_query( $args ); }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function wp_verify_nonce( $nonce, $action ) { return $nonce === wp_create_nonce( $action ); }
function add_filter( $name, $callback, $priority, $args ) { $GLOBALS['test_filters'][ $name ] = $callback; }
function get_page_uri( $page ) { return $page->post_name; }
function get_post_status_object( $status ) { return (object) array( 'label' => $status ); }
function get_permalink( $id ) { return '/?page_id=' . $id; }
function get_preview_post_link( $id ) { return '/?page_id=' . $id . '&preview=true'; }
function home_url( $path ) { return 'https://example.test' . $path; }
function get_edit_post_link( $id, $context ) { return 'post.php?post=' . $id . '&action=edit'; }
function selected( $a, $b, $echo ) { return $a === $b ? ' selected="selected"' : ''; }
function wp_nonce_field( $a ) { echo '<nonce>'; }
function submit_button( ...$args ) { echo '<button>Save</button>'; }
function wp_die( $s ) { throw new RuntimeException( $s ); }
function check_admin_referer( $a ) { if ( empty( $GLOBALS['valid_nonce'] ) ) { wp_die( 'nonce' ); } }
require dirname( __DIR__ ) . '/inc/class-yby-module-registry.php';
require dirname( __DIR__ ) . '/admin/class-yby-press-admin.php';
function ok( $v, $s ) { if ( ! $v ) { fwrite( STDERR, "FAIL: $s\n" ); exit( 1 ); } echo "PASS: $s\n"; }
function render_press() { ob_start(); try { YBY_Press_Admin::render(); return ob_get_contents(); } finally { ob_end_clean(); } }
function rejects() { try { render_press(); return false; } catch ( RuntimeException $e ) { return true; } }
$original = serialize( $GLOBALS['pages'] );
ok( ! YBY_Module_Registry::is_enabled( 'press' ), 'fresh install defaults OFF' );
YBY_Press_Admin::add_admin_menu();
ok( ! $GLOBALS['menus'] && rejects() && ! $GLOBALS['writes'], 'disabled entry and direct access; no writes' );
YBY_Module_Registry::save( array( 'email_os' ) );
ok( ! YBY_Module_Registry::is_enabled( 'press' ), 'existing explicit module list unchanged on upgrade' );
YBY_Module_Registry::save( array( 'email_os', 'press' ) );
YBY_Press_Admin::add_admin_menu();
ok( count( $GLOBALS['menus'] ) === 1 && array_slice( $GLOBALS['menus'][0], 0, 4 ) === array( 'Press', 'Press', 'edit_pages', 'yby-press' ), 'native Pages submenu' );
$write_count = count( $GLOBALS['writes'] );
ok( strpos( render_press(), 'Create Root Page' ) !== false && strpos( render_press(), 'No existing parent' ) !== false && count( $GLOBALS['writes'] ) === $write_count, 'empty association is read-only' );
$_POST = array( 'yby_press_save' => '1', 'yby_press_root' => '1' );
ok( rejects() && count( $GLOBALS['writes'] ) === $write_count, 'invalid nonce rejected' );
$GLOBALS['valid_nonce'] = true;
$GLOBALS['caps']['manage_options'] = false;
ok( rejects() && count( $GLOBALS['writes'] ) === $write_count, 'editor cannot change association' );
$GLOBALS['caps']['manage_options'] = true;
$_POST['yby_press_root'] = '999';
ok( rejects() && count( $GLOBALS['writes'] ) === $write_count, 'invalid root rejected' );
$_POST['yby_press_root'] = '1';
render_press();
ok( get_option( YBY_Press_Admin::OPTION ) === 1 && end( $GLOBALS['writes'] ) === YBY_Press_Admin::OPTION, 'only local root ID saved' );
$_POST = array();
$GLOBALS['caps']['manage_options'] = false;
$html = render_press();
ok( strpos( $html, 'Local root' ) !== false && strpos( $html, 'Local child' ) !== false && strpos( $html, 'Unrelated' ) === false && strpos( $html, 'Restricted' ) === false, 'native hierarchy and per-page permissions' );
ok( strpos( $html, 'local-root/' ) !== false && strpos( $html, 'local-child/' ) !== false && strpos( $html, 'local-grandchild/' ) !== false && substr_count( $html, 'border-left:1px' ) === 2, 'nested three-level native slug tree' );
ok( strpos( $html, 'Add Child Page' ) !== false && strpos( $html, 'yby_press_parent=2' ) !== false && strpos( $html, 'Preview' ) !== false, 'native child editor and preview links' );
$GLOBALS['test_filters'] = array();
$_GET = array( 'post_type' => 'page', 'yby_press_parent' => '2', 'yby_press_nonce' => wp_create_nonce( 'yby_press_child_2' ) );
YBY_Press_Admin::prepare_child_editor();
$filter = $GLOBALS['test_filters']['wp_insert_post_data'] ?? null;
ok( is_callable( $filter ), 'valid child editor registers scoped default' );
$data = array( 'post_type' => 'page', 'post_status' => 'auto-draft', 'post_parent' => 0 );
ok( $filter( $data, array(), array(), false )['post_parent'] === 2 && $filter( $data, array( 'ID' => 99 ), array(), true ) === $data && $filter( array( 'post_type' => 'post', 'post_status' => 'auto-draft' ), array(), array(), false )['post_type'] === 'post', 'only new page auto-draft can receive parent' );
foreach ( array( 3, 4 ) as $blocked ) {
    $GLOBALS['test_filters'] = array();
    $_GET = array( 'post_type' => 'page', 'yby_press_parent' => (string) $blocked, 'yby_press_nonce' => wp_create_nonce( 'yby_press_child_' . $blocked ) );
    YBY_Press_Admin::prepare_child_editor();
    ok( empty( $GLOBALS['test_filters'] ), 'reject outside tree or restricted parent ' . $blocked );
}
$GLOBALS['test_filters'] = array();
$_GET = array( 'post_type' => 'page', 'yby_press_parent' => '2', 'yby_press_nonce' => 'invalid' );
YBY_Press_Admin::prepare_child_editor();
ok( empty( $GLOBALS['test_filters'] ), 'reject invalid child nonce' );
$_GET = array();
$GLOBALS['caps']['edit_pages'] = false;
ok( rejects(), 'non-editor denied direct access' );
$GLOBALS['caps']['edit_pages'] = true;
YBY_Module_Registry::save( array( 'email_os' ) );
ok( rejects() && get_option( YBY_Press_Admin::OPTION ) === 1, 'disable preserves association' );
YBY_Module_Registry::save( array( 'email_os', 'press' ) );
ok( strpos( render_press(), 'Local child' ) !== false, 're-enable restores association' );
$GLOBALS['site'] = 'b';
ok( ! YBY_Module_Registry::is_enabled( 'press' ) && get_option( YBY_Press_Admin::OPTION, 0 ) === 0, 'other site unaffected' );
ok( serialize( $GLOBALS['pages'] ) === $original, 'page content and hierarchy unchanged' );
