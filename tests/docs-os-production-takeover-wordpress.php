<?php
/** Actual disposable WordPress only; no production credentials. */
if (!defined('ABSPATH') || getenv('ANDY_P0_SYNTHETIC_DB')!=='1') throw new RuntimeException('Synthetic gate required');
require_once YBY_CORE_PLUGIN_DIR.'inc/class-yby-docs-runtime.php';
function takeover_ok($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
$mode=getenv('ANDY_DOCS_TEST_MODE')?:'normal';
$site='https://production-docs.example.invalid';
if($mode==='local')$site='https://dev.docs.example.invalid';
add_filter('home_url',static function($url)use(&$site){return preg_replace('#^https?://[^/]+(?:/p0-wordpress)?#',$site,$url);},999);
if($mode==='server_false')define('YBY_DOCS_OS_CANONICAL_PRODUCTION_ENABLED',false);
if($mode==='server_true')define('YBY_DOCS_OS_CANONICAL_PRODUCTION_ENABLED',true);
$keys=[YBY_Docs_Runtime::CANONICAL_OPTION,YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION,YBY_Module_Registry::OPTION_KEY];
$before=[];foreach($keys as $k)$before[$k]=get_option($k,null);
$admin=get_user_by('login','test_admin');takeover_ok($admin instanceof WP_User,'actual WP administrator fixture');
wp_set_current_user($admin->ID);
if(!current_user_can('andy_core_settings_manage'))$admin->add_cap('andy_core_settings_manage');
wp_set_current_user($admin->ID);
takeover_ok(YBY_Docs_Runtime::can_manage_production_takeover(),'actual administrator capabilities');
$enabled=YBY_Module_Registry::enabled_modules();YBY_Module_Registry::save(array_values(array_unique(array_merge($enabled,['docs_os']))));
takeover_ok(YBY_Module_Registry::is_enabled('docs_os'),'native module enabled');
update_option(YBY_Docs_Runtime::CANONICAL_OPTION,1,false);delete_option(YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION);
$r=new YBY_Docs_Runtime();$_SERVER['REQUEST_METHOD']='POST';$nonce=wp_create_nonce('yby_docs_settings_save');
if($mode==='local'){
 takeover_ok($r->canonical_enabled()&&YBY_Docs_Runtime::production_gate_status()['reason']==='nonproduction','original LOCAL/dev canonical behavior');
 takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce)),'LOCAL cannot create production grant');
}elseif($mode==='server_false'||$mode==='server_true'){
 $grant=['schema_version'=>1,'enabled'=>true,'actor_id'=>$admin->ID,'granted_at'=>time(),'site'=>$site,'blog_id'=>(int)get_current_blog_id()];
 update_option(YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION,$grant,false);
 takeover_ok($r->canonical_enabled()===($mode==='server_true'),'explicit server policy precedence over admin grant');
 if($mode==='server_false')takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce)),'explicit server denial cannot be bypassed');
 else {
  $legacy=static function($v){$v[]='betterdocs/betterdocs.php';return $v;};add_filter('option_active_plugins',$legacy);
  takeover_ok(!$r->canonical_enabled(),'server grant cannot override active legacy plugin');
  remove_filter('option_active_plugins',$legacy);
 }
}else{
 takeover_ok(!$r->canonical_enabled()&&YBY_Docs_Runtime::production_gate_status()['reason']==='authorization_missing','existing canonical checkbox never auto-grants production');
 takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',false,$nonce)),'explicit confirmation required');
 takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,'forged')),'invalid nonce rejected');
 $_SERVER['REQUEST_METHOD']='GET';takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce)),'GET cannot grant');$_SERVER['REQUEST_METHOD']='POST';
 $sub=wp_insert_user(['user_login'=>'docs_takeover_subscriber','user_pass'=>'synthetic-test-only','role'=>'subscriber']);
 if(is_wp_error($sub))throw new RuntimeException('subscriber fixture failed');
 wp_set_current_user($sub);$sn=wp_create_nonce('yby_docs_settings_save');takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$sn)),'subscriber cannot grant even with own nonce');
 wp_set_current_user($admin->ID);$nonce=wp_create_nonce('yby_docs_settings_save');
 foreach(['betterdocs/betterdocs.php','betterdocs-pro/betterdocs-pro.php'] as $plugin){
  $legacy=static function($v)use($plugin){$v[]=$plugin;return $v;};add_filter('option_active_plugins',$legacy);
  takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce))&&!$r->canonical_enabled(),'active legacy blocks '.$plugin);
  remove_filter('option_active_plugins',$legacy);
 }
 update_option(YBY_Docs_Runtime::CANONICAL_OPTION,0,false);takeover_ok(is_wp_error(YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce)),'canonical must be independently saved');
 update_option(YBY_Docs_Runtime::CANONICAL_OPTION,1,false);
 takeover_ok(true===YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce)&&$r->canonical_enabled(),'authorized production takeover works on generic domain');
 $site='https://other-docs.example.invalid';takeover_ok(!$r->canonical_enabled(),'grant copied to other site does not work');$site='https://production-docs.example.invalid';
 takeover_ok(true===YBY_Docs_Runtime::production_takeover_transition('revoke',false,$nonce)&&!$r->canonical_enabled()&&!get_option(YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION,false),'explicit rollback disables takeover');
 update_option(YBY_Docs_Runtime::CANONICAL_OPTION,1,false);takeover_ok(true===YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce),'new explicit grant');
 do_action('activated_plugin','betterdocs-pro/betterdocs-pro.php',false);takeover_ok(!$r->canonical_enabled()&&!get_option(YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION,false),'actual hook revokes on legacy activation');
 update_option(YBY_Docs_Runtime::CANONICAL_OPTION,1,false);takeover_ok(true===YBY_Docs_Runtime::production_takeover_transition('grant',true,$nonce),'grant before module disable');
 YBY_Module_Registry::save(array_values(array_filter(YBY_Module_Registry::enabled_modules(),static function($id){return $id!=='docs_os';})));
 takeover_ok(!$r->canonical_enabled()&&!get_option(YBY_Docs_Runtime::PRODUCTION_GRANT_OPTION,false),'actual module hook revokes grant on disable');
}
foreach($before as $k=>$v){if(null===$v)delete_option($k);else update_option($k,$v,false);}
echo "PASS production takeover mode {$mode}\n";