<?php
define('ABSPATH',__DIR__);
function sanitize_key($s){return preg_replace('/[^a-z0-9_-]/','',strtolower($s));}
function sanitize_text_field($s){return trim(strip_tags($s));}
function wp_json_encode($s){return json_encode($s);}
class WP_Error { public function __construct(public $code,public $message,public $data){} }
require dirname(__DIR__).'/inc/class-yby-woo-email-settings-snapshot.php';
class FixtureEmail {
    public function __construct(public $id,public $values){}
    function get_form_fields(){return ['enabled'=>['type'=>'checkbox','title'=>'Enabled'],'subject'=>['title'=>'Subject'],'email_type'=>['type'=>'select','options'=>['html'=>'HTML','plain'=>'Plain']],'api_token'=>['type'=>'password','title'=>'Private field'],'special'=>['type'=>'custom']];}
    function get_option($key){if(!array_key_exists($key,$this->values))throw new RuntimeException('Unsupported value queried');return $this->values[$key];}
}
function check($value,$name){if(!$value){fwrite(STDERR,"FAIL ".$name.PHP_EOL);exit(1);}echo "PASS ".$name.PHP_EOL;}
$ids=[['provider'=>'woocommerce','source_id'=>'new_order','current_editor'=>'woocommerce','label'=>'New order'],['provider'=>'woocommerce','source_id'=>'custom_email','current_editor'=>'villatheme','label'=>'Extension email'],['provider'=>'wordpress','source_id'=>'reset','current_editor'=>'native']];
$a=new FixtureEmail('new_order',['enabled'=>'yes','subject'=>'New {order_number}','email_type'=>'html']);
$b=new FixtureEmail('custom_email',['enabled'=>'no','subject'=>'Custom','email_type'=>'plain']);
$result=YBY_Woo_Email_Settings_Snapshot::project($ids,[$a,$b]);
check(count($result)===2,'runtime native and plugin Woo identities only');
check($result[0]['fields'][1]['value']==='New {order_number}','raw native option and placeholder retained');
check($result[1]['current_editor']==='villatheme','editor ownership retained');
check(count($result[0]['unsupported_fields'])===2 && count($result[0]['fields'])===3,'unknown values never queried');
check($result[0]['settings_writable']===false && $result[0]['fields'][0]['editable']===false,'read only');
check(count($result[0]['fields'][2]['options'])===2,'native choice list');
$before=$result[0]['revision'];$a->values['subject']='Changed';$after=YBY_Woo_Email_Settings_Snapshot::project($ids,[$a,$b]);
check($before!==$after[0]['revision'],'revision changes with native option');
check(YBY_Woo_Email_Settings_Snapshot::project($ids,[$a,$a]) instanceof WP_Error,'duplicate identity fails closed');
