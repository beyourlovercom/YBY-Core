<?php
class WC_Email_New_Order {
 public $id='new_order'; public $settings=[];
 function get_option_key(){return 'woocommerce_new_order_settings';}
 function init_settings(){$this->settings=get_option($this->get_option_key(),[]);}
 function get_form_fields(){return ['enabled'=>['type'=>'checkbox'],'subject'=>['type'=>'text'],'recipient'=>['type'=>'text'],'unknown'=>['type'=>'password']];}
 function get_option($k){return $this->settings[$k]??'';}
 function get_field_key($k){return 'field_'.$k;}
 function get_field_value($k,$schema,$post){return $k==='enabled'?(isset($post[$this->get_field_key($k)])?'yes':'no'):stripslashes($post[$this->get_field_key($k)]);}
}
