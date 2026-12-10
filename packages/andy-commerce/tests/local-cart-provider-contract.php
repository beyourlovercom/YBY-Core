<?php
// Source contract only. This is not a WordPress or live Local UAT.
define('ABSPATH', __DIR__);
$GLOBALS['host']='local.beyourlover.com'; $GLOBALS['env']='staging'; $GLOBALS['theme']='shoptimizer-child-theme';
$GLOBALS['mode']=true; $GLOBALS['option']='no'; $GLOBALS['www_option']='no'; $GLOBALS['hooks']=[];
function home_url($path='/'){return 'https://'.$GLOBALS['host'].$path;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function wp_get_environment_type(){return $GLOBALS['env'];}
function get_stylesheet(){return $GLOBALS['theme'];}
function get_option($key,$default=false){return $key==='andy_commerce_local_cart_v2_enabled'?$GLOBALS['option']:($key==='andy_commerce_cart_v2_www_enabled'?$GLOBALS['www_option']:$default);}
function is_admin(){return false;}
function add_action($name,$callback,$priority=10,$args=1){$GLOBALS['hooks'][]=$name;}
function add_filter($name,$callback,$priority=10,$args=1){$GLOBALS['hooks'][]=$name;}
class Andy_Commerce_Observation_Mode{public static function is_observing():bool{return $GLOBALS['mode'];}}
require __DIR__.'/../includes/class-andy-commerce-local-cart-provider.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL ".$label.PHP_EOL);exit(1);}echo "PASS ".$label.PHP_EOL;}
$c='Andy_Commerce_Local_Cart_Provider';
check($c::is_local(),'exact Local host/env/theme');
check($c::ready(),'all four module files exist');
check(!$c::selected(),'default off');
$GLOBALS['option']='yes'; check(!$c::selected(),'missing theme handoff marker fails closed');
define('BYL_CART_V2_COMMERCE_HANDOFF_V1',true);
check($c::selected(),'explicit Local OBSERVE opt-in with paired marker');
foreach(['www.beyourlover.com','dev.beyourlover.com','example.test'] as $host){$GLOBALS['host']=$host;check(!$c::selected(),'denied '.$host);$c::register();}
check(count($GLOBALS['hooks'])===0,'no provider hooks on non-Local sites');
$GLOBALS['host']='local.beyourlover.com';$GLOBALS['env']='production';check(!$c::selected(),'wrong environment denied');
$GLOBALS['env']='staging';$GLOBALS['theme']='other';check(!$c::selected(),'wrong theme denied');
$GLOBALS['theme']='shoptimizer-child-theme';$GLOBALS['mode']=false;check(!$c::selected(),'full runtime cannot enable isolated provider');
$GLOBALS['mode']=true;$GLOBALS['option']='malformed';check(!$c::selected(),'malformed option fails closed');
check(!$c::valid_transition('yes','no','no',false),'enable denied without ready loader');
check($c::valid_transition('yes','no','no',true),'valid enable');
check($c::valid_transition('no','yes','yes',false),'rollback permitted even if not ready');
check(!$c::valid_transition('yes','yes','no',true),'stale form rejected');
check(!$c::valid_transition('bogus','no','no',true),'malformed target rejected');
$GLOBALS['host']='www.beyourlover.com';$GLOBALS['env']='production';$GLOBALS['option']='yes';
check(!$c::selected(),'WWW default off even with Local on');
$GLOBALS['www_option']='yes';$GLOBALS['option']='no';
check($c::selected(),'WWW independent explicit opt-in');
$GLOBALS['mode']=false;check(!$c::selected(),'WWW never changes existing Commerce mode');
$GLOBALS['mode']=true;$GLOBALS['www_option']='no';check(!$c::selected(),'WWW rollback default off');
$GLOBALS['host']='local.beyourlover.com';$GLOBALS['env']='staging';$GLOBALS['www_option']='yes';
check(!$c::selected(),'Local does not inherit WWW option');
$GLOBALS['www_option']='no';
$GLOBALS['option']='yes';$c::register();check(in_array('after_setup_theme',$GLOBALS['hooks'],true),'register after theme loading');
if (in_array('--legacy', $argv, true)) {
    // Model an unchanged child-theme loader defining the existing provider first.
    function byl_cart_v2_activation_option(string $host,string $env):?string{return 'legacy';}
    $n=count($GLOBALS['hooks']);$c::load();
    check(!$c::loaded(),'legacy provider detected; Commerce does not load a second module');
    check(count($GLOBALS['hooks'])===$n,'legacy conflict registers no Cart hooks');
    exit(0);
}
$c::load();check($c::loaded(),'provider loads once');
check(byl_cart_v2_activation_option('local.beyourlover.com','staging')===$c::OPTION,'plugin owns Local activation');
check(byl_cart_v2_activation_option('www.beyourlover.com','production')===$c::WWW_OPTION,'separate WWW activation option');
$n=count($GLOBALS['hooks']);$c::load();check(count($GLOBALS['hooks'])===$n,'no duplicate hooks');
$GLOBALS['option']='no';check(!$c::selected(),'rollback selects legacy on next request');
