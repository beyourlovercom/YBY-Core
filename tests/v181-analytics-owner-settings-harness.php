<?php
/** Scoped unit harness for direct collector owner controls. */
define('ABSPATH',__DIR__);
$host='https://www.beyourlover.com';$opt=[];$admin=true;$enabled=false;$source='existing_runtime';$state='unknown';
function home_url($s='/'){return $GLOBALS['host'].$s;}function wp_parse_url($s,$k){return parse_url($s,$k);}
function get_option($k,$d=false){return array_key_exists($k,$GLOBALS['opt'])?$GLOBALS['opt'][$k]:$d;}
function update_option($k,$v,$a=false){$GLOBALS['opt'][$k]=$v;return true;}
function current_user_can($c){return $GLOBALS['admin']&&$c==='manage_options';}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function apply_filters($k,$v){if($k==='andy_analytics_consent_source')return $GLOBALS['source'];if($k==='andy_analytics_consent_state')$v['analytics_storage']=$GLOBALS['state'];return $v;}
class YBY_Module_Registry{static function is_enabled($id){return $GLOBALS['enabled'];}}
require __DIR__.'/../inc/class-yby-analytics-consent-adapter.php';
require __DIR__.'/../inc/class-yby-analytics-module.php';
$n=0;function ok($v,$name){if(!$v)throw new RuntimeException($name);echo "PASS $name\n";$GLOBALS['n']++;}
function policy(){return YBY_Analytics_Module::direct_collector_policy();}
function save($v){return YBY_Analytics_Module::save_direct_collector_mode($v);}
ok(policy()['stored_mode']==='off'&&policy()['effective_mode']==='off','default off');
ok(policy()['allowed_modes']===['off','consent'],'production live locked');
ok(save('consent')&&policy()['stored_mode']==='consent'&&policy()['effective_mode']==='off','saved but module disabled');
ok(!save('live')&&policy()['stored_mode']==='consent','unarmed live denied');
ok(!save('Consent')&&!save(['off'])&&!save('https://foreign.invalid'),'strict enum');
$admin=false;ok(!save('off')&&policy()['stored_mode']==='consent','unauthorized denied');$admin=true;
$enabled=true;ok(policy()['effective_mode']==='consent','module enabled consent only');
$source='external_cmp';ok(policy()['effective_mode']==='off','existing CMP precedence');$source='existing_runtime';
$state='denied';ok(policy()['effective_mode']==='off','existing deny precedence');$state='unknown';
$host='https://local.beyourlover.com';ok(policy()['allowed_modes']===['off']&&!save('consent'),'local gate absent');
define('ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED',true);ok(policy()['allowed_modes']===['off','consent']&&save('consent'),'local UI only');
define('ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED',true);ok(!save('live')&&policy()['effective_mode']==='consent','local live always denied');
$host='https://pairdoll.com';ok(policy()['allowed_modes']===['off']&&policy()['effective_mode']==='off'&&!save('consent'),'foreign site denied');
$host='https://www.beyourlover.com';$enabled=false;ok(!save('live'),'live cannot arm module disabled');
$enabled=true;ok(save('live')&&policy()['effective_mode']==='live','only exact trusted live gate');
$source='external_cmp';ok(!save('live')&&policy()['effective_mode']==='off','external CMP locks live');
ok(save('off')&&policy()['stored_mode']==='off','off always available');
ok(policy()['endpoint']==='https://collect-analytics.beyourlover.com/v1/byl/events','fixed receiver');
echo "TOTAL $n\n";
