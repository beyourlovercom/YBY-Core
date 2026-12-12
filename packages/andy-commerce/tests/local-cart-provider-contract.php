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


// Recommendation eligibility is read-only and identical across all sources.
class WC_Product {
    private $id; private $type; private $status; private $purchasable;
    private $stock; private $virtual; private $visibility;
    public function __construct($id,$type='simple',$status='publish',$purchasable=true,$stock=true,$virtual=false,$visibility='visible'){
        $this->id=$id;$this->type=$type;$this->status=$status;$this->purchasable=$purchasable;
        $this->stock=$stock;$this->virtual=$virtual;$this->visibility=$visibility;
    }
    public function get_id(){return $this->id;}
    public function get_type(){return $this->type;}
    public function get_status(){return $this->status;}
    public function is_purchasable(){return $this->purchasable;}
    public function is_in_stock(){return $this->stock;}
    public function is_virtual(){return $this->virtual;}
    public function get_catalog_visibility(){return $this->visibility;}
}
function wc_get_product($id){return $GLOBALS['rec_products'][$id]??false;}
function wc_get_products($args){return $GLOBALS['rec_catalog'];}
function get_transient($key){return $GLOBALS['rec_monthly'];}
function wp_unslash($s){return $s;}
$GLOBALS['wpdb']=new class {
    public function prepare($sql,...$args){throw new RuntimeException('Unexpected SQL');}
    public function get_col($sql){throw new RuntimeException('Unexpected SQL');}
};
$GLOBALS['rec_products']=[
    101=>new WC_Product(101),
    102=>new WC_Product(102),
    103=>new WC_Product(103,'simple','publish',true,true,false,'hidden'),
    104=>new WC_Product(104,'simple','publish',false),
    105=>new WC_Product(105,'simple','publish',true,false),
    106=>new WC_Product(106,'simple','publish',true,true,true),
    107=>new WC_Product(107,'variable'),
    108=>new WC_Product(108,'external'),
    109=>new WC_Product(109,'simple','draft'),
    110=>new WC_Product(110),
];
check(byl_local_cart_v2_eligible_product(102)!==null,'without existing gift policy no product ID is hardcoded');
if (true) {
    function byl_bf_random_gift_product_id(){return $GLOBALS['rec_reserved_id'];}
}
$GLOBALS['rec_reserved_id']=102;
check(byl_local_cart_v2_eligible_product(102)===null,'policy-reserved gift excluded despite purchasable in catalog');
foreach ([103,104,105,106,108,109] as $id) {
    check(byl_local_cart_v2_eligible_product($id)===null,'ineligible recommendation '.$id);
}
check(byl_local_cart_v2_eligible_product(101)!==null,'ordinary product remains eligible');
check(byl_local_cart_v2_eligible_product(107)!==null,'variable product remains eligible for view options');
$ids=static fn($products)=>array_map(static fn($p)=>$p->get_id(),$products);
$_COOKIE['woocommerce_recently_viewed']='101|102|103|104|105|106|108|109|107';
$GLOBALS['rec_monthly']=[102,103,101,110];
$GLOBALS['rec_catalog']=array_values($GLOBALS['rec_products']);
check($ids(byl_local_cart_v2_recommendations())===[107,101,110],'recent and monthly candidates share eligibility and deduplicate');
unset($_COOKIE['woocommerce_recently_viewed']);
$GLOBALS['rec_monthly']=[102,103,110,107];
$GLOBALS['rec_catalog']=[wc_get_product(102),wc_get_product(103),wc_get_product(101)];
check($ids(byl_local_cart_v2_recommendations())===[110,107,101],'monthly and catalog fallback exclude reserved and hidden products');
$GLOBALS['rec_monthly']=[102,103,104,105];
$GLOBALS['rec_catalog']=[wc_get_product(102),wc_get_product(103),wc_get_product(104)];
check(byl_local_cart_v2_recommendations()===[],'insufficient eligible products never filled with restricted items');
$GLOBALS['rec_reserved_id']=110;
check(byl_local_cart_v2_eligible_product(110)===null && byl_local_cart_v2_eligible_product(102)!==null,'dynamic existing policy resolves reservation, not product-specific blacklist');


// The fast seed must preserve the same first image as the native HTTP API.
$seed = ['items'=>[['key'=>'sample','id'=>101,'name'=>'Fixture','quantity'=>1,
    'images'=>[(object)['src'=>'https://example.test/full.webp','thumbnail'=>'https://example.test/thumb.webp','id'=>5,'private'=>'excluded']],
    'prices'=>(object)['price'=>'1000'],'totals'=>(object)['line_total'=>'1000']]],
    'totals'=>(object)['currency_code'=>'USD','currency_minor_unit'=>2,'total_items'=>'1000','total_discount'=>'0','total_shipping'=>'0','total_price'=>'1000']];
$projected=byl_local_cart_v2_project($seed);
check($projected['items'][0]['images'][0]===['src'=>'https://example.test/full.webp','thumbnail'=>'https://example.test/thumb.webp'],'initial stdClass image preserved with strict field allowlist');
$seed['items'][0]['images']=[['src'=>'https://example.test/full.webp','thumbnail'=>'https://example.test/thumb.webp','id'=>5]];
check(byl_local_cart_v2_project($seed)['items'][0]['images']===$projected['items'][0]['images'],'array and in-process image shapes match');
$js=file_get_contents(__DIR__.'/../modules/local-cart-v2/assets/cart-drawer.js');
check(strpos($js,'Estimated shipping shown. Final shipping')===false && strpos($js,'Please check shipping costs, import duties')!==false,'only subtotal shipping notice remains');
