<?php
define('ABSPATH',__DIR__);
define('YBY_CORE_PLUGIN_URL','https://fixture.invalid/core/');
define('YBY_CORE_VERSION','test');
$host='https://www.beyourlover.com';$mode='off';$kind='home';$source='existing_runtime';$state='unknown';$assets=[];$logged=false;$orderKey='';
function wp_parse_url($s,$k){return parse_url($s,$k);} function home_url($s){return $GLOBALS['host'].$s;}
function get_option($k,$d){return $k==='yby_analytics_direct_collector_mode'?$GLOBALS['mode']:($k==='yby_analytics_age_gate_v1'?($GLOBALS['age']??$d):$d);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function apply_filters($k,$v){if($k==='andy_analytics_consent_source')return $GLOBALS['source'];if($k==='andy_analytics_consent_state'){$v['analytics_storage']=$GLOBALS['state'];}return $v;}
function wp_enqueue_style(...$v){$GLOBALS['assets'][]=['css',$v];}
function wp_enqueue_script(...$v){$GLOBALS['assets'][]=['js',$v];}
function wp_localize_script(...$v){$GLOBALS['assets'][]=['cfg',$v];}
function is_admin(){return false;}function is_user_logged_in(){return $GLOBALS['logged'];}function is_404(){return false;}function is_search(){return false;}function is_feed(){return false;}function is_preview(){return false;}function is_account_page(){return $GLOBALS['kind']==='account';}
function is_order_received_page(){return $GLOBALS['kind']==='order-confirmation';}function is_cart(){return $GLOBALS['kind']==='cart';}function is_checkout(){return $GLOBALS['kind']==='checkout'||$GLOBALS['kind']==='order-pay';}function is_wc_endpoint_url(){return $GLOBALS['kind']==='order-pay';}
function is_front_page(){return $GLOBALS['kind']==='home';}function is_product(){return $GLOBALS['kind']==='product';}function is_shop(){return $GLOBALS['kind']==='catalog';}function is_product_category(){return false;}function is_product_tag(){return false;}function is_home(){return false;}function is_singular($s){return $GLOBALS['kind']==='blog';}function is_category(){return false;}function is_tag(){return false;}
function absint($v){return abs((int)$v);}function get_query_var($v){return 23;}function wc_get_order($v){return new class {function get_order_key(){return 'synthetic-key';}};}function wp_unslash($v){return $v;}function sanitize_text_field($v){return $v;} function sanitize_textarea_field($v){return $v;} function wp_json_encode($v){return json_encode($v);}
require __DIR__.'/../inc/class-yby-analytics-consent-adapter.php';require __DIR__.'/../inc/class-yby-analytics-module.php';
$n=0;function ok($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$GLOBALS['n']++;}
function enqueue(){ $GLOBALS['assets']=[];YBY_Analytics_Module::enqueue_direct_collector();return $GLOBALS['assets'];}
ok(!enqueue(),'default off');
$mode='live';ok(!enqueue(),'live requires explicit arming');
$mode='consent';$a=enqueue();ok(count($a)===5&&$a[4][1][2]['endpoint']===''&&$a[4][1][2]['pageKind']==='home','consent only deps');
ok($a[3][1][2]===['andy-cookieconsent'],'native vendor dependency');ok(count($a[4][1][2]['copy'])===24&&$a[4][1][2]['copy']['banner_title']==="Hello lover, it's cookie time!"&&strpos($a[3][1][3],'0.4.0-')===0,'copy defaults and cache version');
$source='external_cmp';ok(!enqueue(),'external unknown no duplicate consent');
$source='existing_runtime';$state='denied';ok(!enqueue(),'existing denied');
$state='granted';ok(!enqueue(),'cached existing granted not authorization');
$state='unknown';$host='https://pairdoll.com';ok(!enqueue(),'other site off');
$host='https://www.beyourlover.com';$logged=true;ok(!enqueue(),'logged in excluded');$logged=false;
$kind='account';ok(!enqueue(),'account excluded');$kind='order-pay';ok(!enqueue(),'payment endpoint excluded');
$kind='order-confirmation';$_GET=['key'=>'bad'];ok(!enqueue(),'invalid order key excluded');$_GET=['key'=>'synthetic-key'];$a=enqueue();ok($a[4][1][2]['pageKind']==='order-confirmation'&&strpos(json_encode($a),'synthetic-key')===false,'verified general stage only');
$kind='cart';ok(enqueue()[4][1][2]['pageKind']==='cart','cart page category');
define('ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED',true);$mode='live';$kind='product';$a=enqueue();ok($a[4][1][2]['endpoint']==='https://collect-analytics.beyourlover.com/v1/byl/events','live exact independent endpoint');
$host='https://local.beyourlover.com';$mode='consent';ok(!enqueue(),'local requires explicit UAT');define('ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED',true);$a=enqueue();ok($a[4][1][2]['localUat']==='1'&&$a[4][1][2]['endpoint']==='','local authorized consent only');$mode='live';ok(!enqueue(),'local live always denied');
ok(YBY_Analytics_Consent_Adapter::runtime_config()['writes_google_consent']===false,'GTM consent unchanged');
$mode='off';$age=['enabled'=>true,'title'=>'18+','body'=>'Guest only','enter'=>'Adult enter'];$kind='home';$a=enqueue();ok(count($a)===5&&$a[4][1][2]['mode']==='off'&&$a[4][1][2]['ageGate']==='1'&&$a[4][1][2]['endpoint']==='','age independent of analytics off');
$host='https://pairdoll.com';ok(!enqueue(),'age not enabled on other site');
$host='https://local.beyourlover.com';$logged=true;ok(!enqueue(),'logged-in admin excluded from age gate');$logged=false;
$mode='consent';$source='external_cmp';$a=enqueue();ok($a[4][1][2]['mode']==='off'&&$a[4][1][2]['ageGate']==='1','age remains, existing CMP wins');
$age=['enabled'=>false];ok(!enqueue(),'age off and external CMP no second UI');
echo "TOTAL $n\n";
