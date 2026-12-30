<?php
/** Real WordPress admin controller render/POST in disposable synthetic DB only. */
if(!defined('ABSPATH')||getenv('ANDY_P0_SYNTHETIC_DB')!=='1')throw new RuntimeException('Synthetic WordPress gate required');
$admin=get_user_by('login','test_admin');if(!$admin)throw new RuntimeException('Synthetic admin missing');
wp_set_current_user($admin->ID);
if(!current_user_can('manage_options')||!current_user_can('andy_core_settings_manage'))throw new RuntimeException('Expected real synthetic admin capabilities');
$old_mode=get_option('yby_analytics_direct_collector_mode',null);
$old_modules=get_option('yby_core_enabled_modules_v1',null);
$old_copy=get_option('yby_analytics_cookieconsent_copy_v1',null);
$old_age=get_option('yby_analytics_age_gate_v1',null);
$home_filter=static function($url){return 'https://local.beyourlover.com/';};
add_filter('home_url',$home_filter,999);
if(!defined('ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED'))define('ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED',true);
function check_andy_admin($ok,$why){if(!$ok)throw new RuntimeException($why);echo "PASS $why\n";}
function render_andy_admin($post=[]){
 $_GET=['page'=>'yby-core','tab'=>'analytics'];$_POST=$post;$_REQUEST=array_merge($_GET,$_POST);
 ob_start();try{(new YBY_Admin('yby-core',YBY_CORE_VERSION))->render_settings_page();return ob_get_contents();}finally{ob_end_clean();}
}
try{
 delete_option('yby_analytics_direct_collector_mode');delete_option('yby_analytics_cookieconsent_copy_v1');delete_option('yby_analytics_age_gate_v1');
 $ids=array_values(array_filter(YBY_Module_Registry::enabled_modules(),static function($id){return $id!=='analytics';}));YBY_Module_Registry::save($ids);
 $url=YBY_Module_Registry::settings_url('analytics');check_andy_admin(is_string($url)&&strpos($url,'tab=analytics')!==false,'module settings link routes to analytics');
 $nav=YBY_Andy_OS_Navigation::tertiary_items('yby-core');check_andy_admin(strpos(wp_json_encode($nav,JSON_UNESCAPED_UNICODE),'tab=analytics')!==false,'native system nav visible while disabled');
 $h=render_andy_admin();check_andy_admin(strpos($h,'保存分析与隐私设置')!==false&&strpos($h,'yby_analytics_direct_nonce')!==false,'actual admin form and nonce');
 check_andy_admin(strpos($h,'模块尚未启用')!==false&&preg_match('/value="live"[^>]*disabled/',$h)===1,'disabled module guide and live locked');
 $nonce=wp_create_nonce('yby_analytics_direct_save');
 $h=render_andy_admin(['yby_analytics_direct_submit'=>'1','yby_analytics_direct_nonce'=>$nonce,'yby_analytics_direct_mode'=>'consent']);
 check_andy_admin(get_option('yby_analytics_direct_collector_mode')==='consent'&&YBY_Analytics_Module::direct_collector_policy()['effective_mode']==='off','actual nonce-protected consent save, disabled module stays off');
 $toggle=wp_create_nonce('yby_analytics_module_toggle');
 check_andy_admin(strpos($h,'开启 Analytics 模块')!==false&&strpos($h,'yby_analytics_module_nonce')!==false,'same page switch visible');
 $h=render_andy_admin(['yby_analytics_module_submit'=>'1','yby_analytics_module_nonce'=>$toggle,'yby_analytics_module_enabled'=>'1']);
 check_andy_admin(YBY_Module_Registry::is_enabled('analytics')&&get_option('yby_analytics_direct_collector_mode')==='consent'&&array_values(array_diff(YBY_Module_Registry::enabled_modules(),['analytics']))===$ids&&strpos($h,'关闭 Analytics 模块')!==false,'same page enable preserves consent and other modules');
 $h=render_andy_admin(['yby_analytics_module_submit'=>'1','yby_analytics_module_nonce'=>$toggle,'yby_analytics_module_enabled'=>['1']]);
 check_andy_admin(YBY_Module_Registry::is_enabled('analytics'),'malformed switch rejected');
 $h=render_andy_admin(['yby_analytics_module_submit'=>'1','yby_analytics_module_nonce'=>$toggle,'yby_analytics_module_enabled'=>'0']);
 check_andy_admin(!YBY_Module_Registry::is_enabled('analytics')&&get_option('yby_analytics_direct_collector_mode')==='consent'&&YBY_Module_Registry::enabled_modules()===$ids&&strpos($h,'开启 Analytics 模块')!==false,'same page disable preserves consent and other modules');
 $h=render_andy_admin(['yby_analytics_direct_submit'=>'1','yby_analytics_direct_nonce'=>$nonce,'yby_analytics_direct_mode'=>'live']);
 check_andy_admin(get_option('yby_analytics_direct_collector_mode')==='consent'&&strpos($h,'原有设置保持不变')!==false,'actual forged local live rejected');
 $h=render_andy_admin(['yby_analytics_direct_submit'=>'1','yby_analytics_direct_nonce'=>$nonce,'yby_analytics_direct_mode'=>['off']]);
 check_andy_admin(get_option('yby_analytics_direct_collector_mode')==='consent','actual malformed POST rejected');
 $copy=YBY_Analytics_Module::consent_copy();check_andy_admin(count($copy)===24&&strpos($h,'CookieConsent 前端文案')!==false&&strpos($h,'yby-cookie-copy-banner_title')!==false,'all copy settings visible');
 check_andy_admin(strpos(YBY_Module_Registry::module('analytics')['label'],'CookieConsent')!==false,'single existing registry row renamed');
 $copy_nonce=wp_create_nonce('yby_analytics_copy_save');$copy['banner_title']='Hello synthetic & friend';$copy['analytics_description']='<b>Edited words</b>'; 
 $h=render_andy_admin(['yby_analytics_copy_action'=>'save','yby_analytics_copy_nonce'=>$copy_nonce,'yby_analytics_copy'=>$copy]);
 $saved=YBY_Analytics_Module::consent_copy();check_andy_admin($saved['banner_title']==='Hello synthetic & friend'&&$saved['analytics_description']==='Edited words'&&strpos($h,'Hello synthetic &amp; friend')!==false&&get_option('yby_analytics_direct_collector_mode')==='consent'&&!YBY_Module_Registry::is_enabled('analytics'),'actual copy save sanitized, escaped, no mode or module changes');
 $copy['banner_title']=['bad'];$h=render_andy_admin(['yby_analytics_copy_action'=>'save','yby_analytics_copy_nonce'=>$copy_nonce,'yby_analytics_copy'=>$copy]);
 check_andy_admin(YBY_Analytics_Module::consent_copy()===$saved,'malformed copy rejected without changes');
 $h=render_andy_admin(['yby_analytics_copy_action'=>'reset','yby_analytics_copy_nonce'=>$copy_nonce]);
 check_andy_admin(YBY_Analytics_Module::consent_copy()['banner_title']==="Hello lover, it's cookie time!"&&get_option('yby_analytics_direct_collector_mode')==='consent','actual reset defaults and preserves mode');
 $age=YBY_Analytics_Module::age_gate_settings();check_andy_admin(!$age['enabled']&&strpos($h,'保存 18+ 成人入口')!==false,'age default off and admin controls visible');
 $age_nonce=wp_create_nonce('yby_analytics_age_save');$age['enabled']='1';$age['enter']='<b>Enter</b>';
 $h=render_andy_admin(['yby_analytics_age_submit'=>'1','yby_analytics_age_nonce'=>$age_nonce,'yby_analytics_age'=>$age]);
 $saved_age=YBY_Analytics_Module::age_gate_settings();check_andy_admin($saved_age['enabled']&&$saved_age['enter']==='Enter'&&get_option('yby_analytics_direct_collector_mode')==='consent'&&!YBY_Module_Registry::is_enabled('analytics'),'age save distinct mode and module');
 $age['enabled']='yes';$h=render_andy_admin(['yby_analytics_age_submit'=>'1','yby_analytics_age_nonce'=>$age_nonce,'yby_analytics_age'=>$age]);check_andy_admin(YBY_Analytics_Module::age_gate_settings()===$saved_age,'invalid age switch rejected');
 $subscriber=wp_insert_user(['user_login'=>'andy_synthetic_consent_subscriber','user_pass'=>'synthetic-only-password-123','user_email'=>'consent-test@example.invalid','role'=>'subscriber']);if(is_wp_error($subscriber))throw new RuntimeException('synthetic subscriber creation failed');
 wp_set_current_user($subscriber);check_andy_admin(!YBY_Analytics_Module::save_direct_collector_mode('off')&&!YBY_Analytics_Module::save_consent_copy($saved)&&!YBY_Analytics_Module::reset_consent_copy()&&!YBY_Analytics_Module::save_age_gate($age)&&get_option('yby_analytics_direct_collector_mode')==='consent','actual subscriber cannot save');
 wp_set_current_user($admin->ID);
}finally{
 wp_set_current_user($admin->ID);
 if($old_mode===null)delete_option('yby_analytics_direct_collector_mode');else update_option('yby_analytics_direct_collector_mode',$old_mode,false);
 if($old_age===null)delete_option('yby_analytics_age_gate_v1');else update_option('yby_analytics_age_gate_v1',$old_age,false);
 if($old_copy===null)delete_option('yby_analytics_cookieconsent_copy_v1');else update_option('yby_analytics_cookieconsent_copy_v1',$old_copy,false);
 if($old_modules===null)delete_option('yby_core_enabled_modules_v1');else update_option('yby_core_enabled_modules_v1',$old_modules,false);
 remove_filter('home_url',$home_filter,999);$_GET=[];$_POST=[];$_REQUEST=[];
}
echo "PASS actual WordPress Analytics owner settings\n";
