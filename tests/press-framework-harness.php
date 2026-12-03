<?php
// Contract harness: mocked WP APIs; no live site/content writes.
define( 'ABSPATH', __DIR__ );
$GLOBALS['site'] = 'a';
$GLOBALS['options'] = array( 'a' => array(), 'b' => array() );
$GLOBALS['menus'] = array();
$GLOBALS['writes'] = array();
$GLOBALS['caps'] = array( 'edit_pages' => true, 'manage_options' => true );
$GLOBALS['pages'] = array(
	(object) array( 'ID' => 1, 'post_parent' => 0, 'post_title' => 'Local root' ),
	(object) array( 'ID' => 2, 'post_parent' => 1, 'post_title' => 'Local child' ),
	(object) array( 'ID' => 3, 'post_parent' => 0, 'post_title' => 'Unrelated' ),
	(object) array( 'ID' => 4, 'post_parent' => 1, 'post_title' => 'Restricted' ),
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
ok( strpos( render_press(), 'No existing parent' ) !== false && count( $GLOBALS['writes'] ) === $write_count, 'empty association is read-only' );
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
