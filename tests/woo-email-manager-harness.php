<?php
define('ABSPATH',__DIR__);
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function sanitize_text_field($s){return trim(strip_tags($s));}
function wp_json_encode($s){return json_encode($s);}
function wp_kses_post($s){return strip_tags($s,'<p><br><strong>');}
function wp_slash($s){return addslashes($s);}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}
function is_wp_error($o){return $o instanceof WP_Error;}
class WP_Error{function __construct(public $code,public $message,public $data){}}
function get_option($k,$d=null){return $GLOBALS['opts'][$k]??$d;}
function update_option($k,$v){$GLOBALS['opts'][$k]=$v;$GLOBALS['writes']++;}
class WC_Email_New_Order {
 public $id='new_order'; public $settings=[];
 function get_option_key(){return 'woocommerce_new_order_settings';}
 function init_settings(){$this->settings=get_option($this->get_option_key(),[]);}
 function get_form_fields(){return ['enabled'=>['type'=>'checkbox'],'subject'=>['type'=>'text'],'recipient'=>['type'=>'text'],'unknown'=>['type'=>'password']];}
 function get_option($k){return $this->settings[$k]??'';}
 function get_field_key($k){return 'field_'.$k;}
 function get_field_value($k,$schema,$post){return $k==='enabled'?(isset($post[$this->get_field_key($k)])?'yes':'no'):stripslashes($post[$this->get_field_key($k)]);}
}
class WC_Settings_Emails {function get_settings($s){return [['id'=>'woocommerce_email_base_color','type'=>'color','default'=>'#ffffff'],['id'=>'woocommerce_email_from_address','type'=>'email','default'=>'sender@example.test'],['id'=>'not_mail','type'=>'text','default'=>'never']];}}
class YBY_Email_Template_Registry {function discover(){return [['source_id'=>'new_order','source_class'=>'WC_Email_New_Order','provider'=>'woocommerce','current_editor'=>'woocommerce']];}}
class WooFixture {function mailer(){return $this;}function get_emails(){return [$GLOBALS['email']];}}
function WC(){return new WooFixture;}
require dirname(__DIR__).'/inc/class-yby-woo-email-settings-snapshot.php';
require dirname(__DIR__).'/inc/class-yby-woo-email-manager.php';
function check($v,$name){if(!$v){fwrite(STDERR,"FAIL ".$name.PHP_EOL);exit(1);}echo "PASS ".$name.PHP_EOL;}
$GLOBALS['opts']=['woocommerce_new_order_settings'=>['enabled'=>'yes','subject'=>'Original','recipient'=>'admin@example.test','unknown'=>'do not touch']];$GLOBALS['writes']=0;$GLOBALS['email']=new WC_Email_New_Order;$GLOBALS['email']->init_settings();
check(is_wp_error(YBY_Woo_Email_Manager::run(['operation'=>'update'],'id')),'default off');
define('YBY_ERP_WOO_EMAIL_MANAGEMENT_ENABLED',true);
$row=YBY_Woo_Email_Settings_Snapshot::read()[0];
check($row['settings_writable'],'known native mail writable');
$input=['operation'=>'update','email_id'=>'new_order','field'=>'subject','revision'=>$row['revision'],'value'=>'New {order_number}'];
$fresh=YBY_Woo_Email_Manager::run($input,'id');
check(!is_wp_error($fresh)&&get_option('woocommerce_new_order_settings')['subject']==='New {order_number}','native option update and readback');
check(get_option('woocommerce_new_order_settings')['unknown']==='do not touch','unknown option preserved');
check(is_wp_error(YBY_Woo_Email_Manager::run($input,'id'))&&$GLOBALS['writes']===1,'stale revision blocked');
$input['revision']=$fresh['revision'];$input['field']='enabled';$input['value']='no';
$fresh=YBY_Woo_Email_Manager::run($input,'id');check(!is_wp_error($fresh)&&get_option('woocommerce_new_order_settings')['enabled']==='no','native checkbox disable');
$input['revision']=$fresh['revision'];$input['field']='unknown';$input['value']='changed';check(is_wp_error(YBY_Woo_Email_Manager::run($input,'id')),'unknown field blocked');
$global=YBY_Woo_Email_Manager::run(['operation'=>'appearance'],'id');
check(count($global['fields'])===2,'global schema allowlist');
$update=['operation'=>'update_appearance','field'=>'woocommerce_email_base_color','revision'=>$global['revision'],'value'=>'#aabbcc'];
check(!is_wp_error(YBY_Woo_Email_Manager::run($update,'id'))&&get_option('woocommerce_email_base_color')==='#aabbcc','appearance write and readback');
check(is_wp_error(YBY_Woo_Email_Manager::run($update,'id')),'appearance stale revision blocked');
check(is_wp_error(YBY_Woo_Email_Manager::run(['operation'=>'test','email_id'=>'new_order','recipient'=>'any@example.test'],'id')),'unconfigured test recipient blocked');
check(is_wp_error(YBY_Woo_Email_Manager::run(['operation'=>'preview','email_id'=>'new_order'],'id')),'unavailable native preview fails closed');
