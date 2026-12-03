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
function get_current_blog_id() { return $GLOBALS['site']; }
function get_current_user_id() { return 1; }
function checked( $a, $b, $echo ) { return $a === $b ? ' checked="checked"' : ''; }
function esc_attr( $s ) { return esc_html( $s ); }
function apply_filters( $name, $value, ...$args ) { return $GLOBALS['press_test_views'] ?? $value; }
function number_format_i18n( $value ) { return number_format( $value ); }
function wp_unslash( $v ) { return $v; }
function wp_slash( $v ) { return $v; }
function sanitize_text_field( $v ) { return strip_tags( $v ); }
function sanitize_title( $v ) { return strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $v ) ); }
class WP_Error { public function __construct( $code, $message ) {} }
function wp_update_post( $changes, $error ) { $GLOBALS['quick_changes'] = $changes; return $changes['ID']; }
function get_post_type_object( $type ) { return (object) array( 'cap' => (object) array( 'edit_posts' => 'edit_pages', 'create_posts' => 'edit_pages', 'publish_posts' => 'publish_pages' ) ); }
function add_query_arg( $args, $url, $third = null ) { if ( is_string($args) ) { return $third . '&' . http_build_query(array($args=>$url)); } return $url . '&' . http_build_query($args); }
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
function check_admin_referer( $a, $field = '' ) { if ( empty( $GLOBALS['valid_nonce'] ) ) { wp_die( 'nonce' ); } }
require dirname( __DIR__ ) . '/inc/class-yby-module-registry.php';
require dirname( __DIR__ ) . '/admin/class-yby-press-admin.php';
function ok( $v, $s ) { if ( ! $v ) { fwrite( STDERR, "FAIL: $s\n" ); exit( 1 ); } echo "PASS: $s\n"; }
class Press_Query {
	public $vars = array( 'post_type' => 'page' );
	public $main = true;
	public $posts = array();
	public function is_main_query() { return $this->main; }
	public function get( $k ) { return $this->vars[$k] ?? null; }
	public function set( $k, $v ) { $this->vars[$k] = $v; }
}
foreach ( $GLOBALS['pages'] as $p ) { $p->menu_order = 0; }
$original = serialize( $GLOBALS['pages'] );
ok( ! YBY_Module_Registry::is_enabled( 'press' ), 'fresh install defaults OFF' );
YBY_Press_Admin::add_admin_menu();
ok( ! $GLOBALS['menus'] && ! $GLOBALS['writes'], 'disabled menu absent and no writes' );
YBY_Module_Registry::save( array( 'email_os' ) );
ok( ! YBY_Module_Registry::is_enabled( 'press' ), 'existing modules unchanged' );
YBY_Module_Registry::save( array( 'email_os', 'press' ) );
YBY_Press_Admin::add_admin_menu();
ok( count( $GLOBALS['menus'] ) === 1 && $GLOBALS['menus'][0] === array( 'Press', 'Press', 'edit_pages', 'edit.php?post_type=page&yby_press=1' ), 'native menu URL without custom renderer' );
$q = new Press_Query();
YBY_Press_Admin::filter_query( $q );
ok( $q->get('post__in') === array(0), 'unbound root gives empty native list' );
update_option( YBY_Press_Admin::OPTION, 1 );
ok( array_keys( YBY_Press_Admin::scoped_pages() ) === array(2,5), 'descendants only; root, restricted and unrelated excluded' );
$q = new Press_Query();
YBY_Press_Admin::filter_query( $q );
ok( $q->get('post__in') === array(2,5), 'main native query constrained' );
$q = new Press_Query();
$q->set('post__in',array(2,3));
YBY_Press_Admin::filter_query( $q );
ok( $q->get('post__in') === array(2), 'intersect existing constraint' );
$wp_query = new Press_Query();
$wp_query->set('orderby','menu_order title');
$wp_query->posts=array((object)array('ID'=>2,'post_parent'=>1),(object)array('ID'=>6,'post_parent'=>1),(object)array('ID'=>5,'post_parent'=>2));
$before = $wp_query->posts;
YBY_Press_Admin::normalize_tree_root();
ok($wp_query->posts[0]->post_parent===0 && $wp_query->posts[1]->post_parent===0 && $wp_query->posts[2]->post_parent===2 && $before[0]->post_parent===1 && $before[1]->post_parent===1,'direct children top level in view only; deeper nesting preserved');
$q = new Press_Query();
$q->main = false;
YBY_Press_Admin::filter_query( $q );
ok( null === $q->get('post__in'), 'secondary query unchanged' );
$q = new Press_Query();
$q->set('post_type','post');
YBY_Press_Admin::filter_query( $q );
ok( null === $q->get('post__in'), 'non-page query unchanged' );
$counts=YBY_Press_Admin::count_posts((object)array('publish'=>99,'draft'=>99,'private'=>99,'trash'=>99),'page');
ok( $counts->publish===0 && $counts->draft===2 && $counts->private===0 && $counts->trash===0, 'scope status counts' );
$columns=YBY_Press_Admin::columns(array('title'=>'Title','date'=>'Date'));
ok( $columns === array('title'=>'Title','date'=>'Date','yby_press_url'=>'URL','yby_press_views'=>'Views','yby_press_status'=>'Status'), 'extend native columns without replacing them' );
ok( '—' === YBY_Press_Admin::page_views(2), 'unknown views stay unknown' );
$GLOBALS['press_test_views']=0;
ok( '0' === YBY_Press_Admin::page_views(2), 'known zero views displayed' );
unset($GLOBALS['press_test_views']);
$rows=YBY_Press_Admin::row_actions(array('edit'=>'native edit','inline hide-if-no-js'=>'native quick edit','trash'=>'native trash'),$GLOBALS['pages'][1]);
ok( isset($rows['inline hide-if-no-js'],$rows['trash'],$rows['yby_press_child']), 'native row actions preserved with child shortcut' );
$views=YBY_Press_Admin::views(array('all'=>'<a href="edit.php?post_type=page">All</a>','mine'=>'<a href="edit.php?post_type=page&amp;author=1">Mine</a>'));
ok( !isset($views['mine']) && strpos($views['all'],'yby_press=1')!==false, 'native status navigation remains scoped' );
$_GET=array('post_type'=>'page','yby_press'=>'1');
ok( YBY_Press_Admin::requested(), 'explicit native view recognized' );
$_GET=array('post_type'=>'page');
ok( !YBY_Press_Admin::requested(), 'All Pages not selected' );
$GLOBALS['test_filters']=array();
$_GET=array('post_type'=>'page','yby_press_parent'=>'2','yby_press_nonce'=>wp_create_nonce('yby_press_child_2'));
YBY_Press_Admin::prepare_child_editor();
$f=$GLOBALS['test_filters']['wp_insert_post_data']??null;
ok(is_callable($f),'child editor default available');
$data=array('post_type'=>'page','post_status'=>'auto-draft','post_parent'=>0);
ok($f($data,array(),array(),false)['post_parent']===2 && $f($data,array('ID'=>99),array(),true)===$data,'only new auto-draft parent default');
foreach(array(3,4) as $blocked){
	$GLOBALS['test_filters']=array();
	$_GET=array('post_type'=>'page','yby_press_parent'=>(string)$blocked,'yby_press_nonce'=>wp_create_nonce('yby_press_child_'.$blocked));
	YBY_Press_Admin::prepare_child_editor();
	ok(empty($GLOBALS['test_filters']),'blocked parent '.$blocked);
}
YBY_Module_Registry::save(array('email_os'));
ok(!YBY_Module_Registry::is_enabled('press') && get_option(YBY_Press_Admin::OPTION)===1,'disable preserves local association');
$GLOBALS['site']='b';
ok(!YBY_Module_Registry::is_enabled('press') && YBY_Press_Admin::scoped_pages()===array(),'other site isolated');
ok(serialize($GLOBALS['pages'])===$original,'no page content or hierarchy changed');
