<?php
/** Standalone module contract test; no WordPress runtime or network required. */
define('ABSPATH',__DIR__);
$GLOBALS['opts']=array();
$GLOBALS['actions']=array();
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function get_option($k,$d=false){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v,$a=null){$GLOBALS['opts'][$k]=$v;return true;}
function add_action($k,$f,$p=10,$a=1){$GLOBALS['actions'][$k][]=$f;}
class YBY_Helpers{static function admin_page_slug(){return 'yby-core';}}
class WP_Error {public $code;function __construct($c,$m){$this->code=$c;}}
require dirname(__DIR__).'/inc/class-yby-module-registry.php';
require dirname(__DIR__).'/inc/class-yby-website-structure-module.php';
require dirname(__DIR__).'/inc/class-yby-website-structure-wordpress-provider.php';
function ws_assert($b,$s){if(!$b)throw new RuntimeException($s);echo "PASS $s\n";}
ws_assert(YBY_Website_Structure_Module::register_module(),'registered');
ws_assert(!YBY_Module_Registry::is_enabled('website_structure'),'default off');
ws_assert(YBY_Module_Registry::dependencies_met('website_structure'),'dependencies');
YBY_Module_Registry::save(array_merge(YBY_Module_Registry::defaults(),array('website_structure')));
ws_assert(YBY_Module_Registry::is_enabled('website_structure'),'enabled');
YBY_Website_Structure_Module::boot();
foreach(array('graph','tree_graph','create','assign','link','unlink','audit_scan') as $a)ws_assert(isset($GLOBALS['actions']['wp_ajax_andy_core_website_structure_'.$a]),'ajax '.$a);
ws_assert(isset($GLOBALS['actions']['admin_post_andy_core_website_structure_render']),'render action');
$p=new YBY_Website_Structure_WordPress_Provider();
$a=$p->get_audit_payload(array(array('id'=>'wp-1','wpid'=>1,'path'=>'/test/','post_status'=>'publish','label'=>'test')));
ws_assert($a['complete']===false&&$a['rows'][0]['inbound']===null&&$a['rows'][0]['status']==='pending','unknown not orphan');
ws_assert($p->scan(array()) instanceof WP_Error&&$p->add_link(array()) instanceof WP_Error&&$p->remove_link(array()) instanceof WP_Error,'unsafe writes denied');
foreach(array('visual.html','page-tree.html') as $f){
 $s=file_get_contents(dirname(__DIR__).'/assets/website-structure/'.$f);
 ws_assert(substr_count($s,'__ANDY_CORE_DATA__')===1&&substr_count($s,'__ANDY_CORE_CONFIG__')===1,'bindings '.$f);
 ws_assert(strpos($s,'yby-hunter.local')===false&&strpos($s,'__Andy Core_')===false&&strpos($s,"30000);")===false,'no local host or polling '.$f);
}
echo "PASS website-structure-module-harness\n";
