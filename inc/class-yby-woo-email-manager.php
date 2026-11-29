<?php
/** Bounded Woo settings operations; native triggers remain untouched. */
if ( ! defined( 'ABSPATH' ) ) exit;

final class YBY_Woo_Email_Manager {
    private const NATIVE = array('new_order','cancelled_order','customer_cancelled_order','failed_order','customer_failed_order','customer_on_hold_order','customer_processing_order','customer_completed_order','customer_refunded_order','customer_invoice','customer_note','customer_reset_password','customer_new_account','customer_verify_email','admin_payment_gateway_enabled','customer_pos_completed_order','customer_pos_refunded_order','customer_partially_refunded_order','customer_fulfillment_created','customer_fulfillment_updated','customer_fulfillment_deleted','customer_review_request','customer_order_withdrawal_requested','order_withdrawal_requested');
    private const GLOBAL_KEYS = array('woocommerce_email_from_name','woocommerce_email_from_address','woocommerce_email_reply_to_enabled','woocommerce_email_reply_to_name','woocommerce_email_reply_to_address','woocommerce_email_header_image','woocommerce_email_header_image_width','woocommerce_email_header_alignment','woocommerce_email_font_family','woocommerce_email_footer_text','woocommerce_email_base_color','woocommerce_email_background_color','woocommerce_email_body_background_color','woocommerce_email_text_color','woocommerce_email_footer_text_color');
    public static function writable() {
        return defined('YBY_ERP_WOO_EMAIL_MANAGEMENT_ENABLED') && true === YBY_ERP_WOO_EMAIL_MANAGEMENT_ENABLED;
    }
    private static function error($code='VALIDATION_FAILED',$status=400) {
        return new WP_Error($code,'Woo email operation rejected or requires review.',array('status'=>$status,'retryable'=>false));
    }
    public static function native($identity) {
        return in_array($identity['source_id']??'',self::NATIVE,true) && 'woocommerce'===($identity['current_editor']??'') && self::native_class($identity['source_class']??'');
    }
    private static function native_class($class) {
        if (!is_string($class) || !class_exists($class,false)) return false;
        // A matching ID or class name alone cannot authorize a third-party implementation.
        if (!defined('WC_ABSPATH')) return false;
        $verification='Automattic\\WooCommerce\\Internal\\CustomerEmailVerification\\Emails\\CustomerVerifyEmail';
        if ($class===$verification) {
            $expected=realpath(WC_ABSPATH.'src/Internal/CustomerEmailVerification/Emails/CustomerVerifyEmail.php');
            return $expected && $expected===realpath((new ReflectionClass($class))->getFileName());
        }
        if(0!==strpos($class,'WC_Email_')) return false;
        $root=realpath(WC_ABSPATH.'includes/emails');
        $file=realpath((new ReflectionClass($class))->getFileName());
        return $root && $file && 0===strpos($file,$root.DIRECTORY_SEPARATOR);
    }
    private static function find($id) {
        $items=YBY_Woo_Email_Settings_Snapshot::read();
        if(is_wp_error($items))return $items;
        foreach($items as $item)if($id===$item['source_id'])return $item;
        return self::error('VALIDATION_FAILED',404);
    }
    private static function global_schema() {
        if(!class_exists('WC_Settings_Emails')) {
            if(!defined('WC_ABSPATH'))return array();
            if(!class_exists('WC_Admin_Settings'))require_once WC_ABSPATH.'includes/admin/class-wc-admin-settings.php';
            if(!class_exists('WC_Settings_Page'))require_once WC_ABSPATH.'includes/admin/settings/class-wc-settings-page.php';
            require_once WC_ABSPATH.'includes/admin/settings/class-wc-settings-emails.php';
        }
        $settings=new WC_Settings_Emails();
        return $settings->get_settings('');
    }
    public static function appearance() {
        $fields=array();
        foreach(self::global_schema() as $field) {
            $key=$field['id']??'';
            if(!in_array($key,self::GLOBAL_KEYS,true))continue;
            $value=get_option($key,$field['default']??'');
            if(!is_scalar($value))continue;
            $choices=array();
            foreach((array)($field['options']??array()) as $k=>$v)if(is_scalar($v))$choices[]=array('value'=>(string)$k,'label'=>sanitize_text_field((string)$v));
            $type=$field['type']??'text';
            if('email_font_family'===$type && class_exists('Automattic\WooCommerce\Internal\Email\EmailFont')) {
                $font_class='Automattic\WooCommerce\Internal\Email\EmailFont';
                foreach((array)$font_class::$font as $name=>$family)$choices[]=array('value'=>(string)$name,'label'=>(string)$name);
                if($choices)$type='select';
            }
            $fields[]=array('key'=>$key,'label'=>sanitize_text_field($field['title']??$key),'value'=>(string)$value,'type'=>$type,'options'=>$choices,'editable'=>self::writable() && !in_array($type,array('email_font_family'),true) && 'disabled'!==($field['row_class']??''));
        }
        if(!$fields)return self::error('PROVIDER_UNAVAILABLE',503);
        return array('fields'=>$fields,'revision'=>hash('sha256',wp_json_encode($fields)),'writable'=>self::writable());
    }
    public static function value($field,$value) {
        if(!is_string($value)||strlen($value)>12000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value))return self::error();
        $type=$field['type'];$key=$field['key'];
        if('checkbox'===$type)return in_array($value,array('yes','no'),true)?$value:self::error();
        if('select'===$type)return in_array($value,array_column($field['options'],'value'),true)?$value:self::error();
        if('color'===$type)return preg_match('/^#[a-fA-F0-9]{6}$/D',$value)?$value:self::error();
        if('number'===$type)return ctype_digit($value)&&(int)$value>=1&&(int)$value<=600?$value:self::error();
        if('email_image_url'===$type) {
            if(''===$value)return $value;
            $host=wp_parse_url($value,PHP_URL_HOST);
            return 'https'===wp_parse_url($value,PHP_URL_SCHEME)&&$host===wp_parse_url(home_url(),PHP_URL_HOST)&&!wp_parse_url($value,PHP_URL_USER)&&!wp_parse_url($value,PHP_URL_PASS)?esc_url_raw($value):self::error();
        }
        if('recipient'===$key||'email'===$type) {
            if(''===$value&&'woocommerce_email_reply_to_address'===$key)return '';
            $emails=array_map('trim',explode(',',$value));
            if('recipient'!==$key&&count($emails)!==1)return self::error();
            foreach($emails as $email)if(!is_email($email))return self::error();
            return implode(', ',$emails);
        }
        if('textarea'===$type)return wp_kses_post($value);
        if('text'!==$type||preg_match('/[\r\n<>]/',$value))return self::error();
        return sanitize_text_field($value);
    }
    public static function run($input,$idem) {
        if(!is_array($input)||!is_string($input['operation']??null))return self::error();
        $op=$input['operation'];
        if('appearance'===$op)return count($input)===1?self::appearance():self::error();
        if(!self::writable())return self::error('PROVIDER_UNAVAILABLE',503);
        if(in_array($op,array('update','update_appearance','test'),true)&&''===$idem)return self::error();
        if('update_appearance'===$op) {
            if(count($input)!==4||!is_string($input['field']??null)||!is_string($input['revision']??null)||!isset($input['value']))return self::error();
            $row=self::appearance();if(is_wp_error($row))return $row;
            if(!hash_equals($row['revision'],$input['revision']))return self::error('CONFLICT',409);
            foreach($row['fields'] as $field)if($field['key']===$input['field']&&$field['editable']) {
                $value=self::value($field,$input['value']);if(is_wp_error($value))return $value;
                // Single allowlisted Woo option; do not submit unrelated settings.
                update_option($field['key'],$value);
                $fresh=self::appearance();if(is_wp_error($fresh))return $fresh;
                foreach($fresh['fields'] as $f)if($f['key']===$field['key']&&$f['value']===$value)return $fresh;
                return self::error('READBACK_MISMATCH',503);
            }
            return self::error();
        }
        $id=$input['email_id']??null;if(!is_string($id)||!preg_match('/^[a-z0-9_-]+$/D',$id))return self::error();
        $row=self::find($id);if(is_wp_error($row))return $row;
        if(!self::native($row))return self::error('PROVIDER_UNAVAILABLE',503);
        if('update'===$op) {
            if(count($input)!==5||!is_string($input['field']??null)||!is_string($input['revision']??null)||!isset($input['value']))return self::error();
            if(!hash_equals($row['revision'],$input['revision']))return self::error('CONFLICT',409);
            foreach($row['fields'] as $field)if($field['key']===$input['field']&&$field['editable']) {
                $value=self::value($field,$input['value']);if(is_wp_error($value))return $value;
                foreach(WC()->mailer()->get_emails() as $email)if($id===$email->id&&get_class($email)===$row['source_class']) {
                    if(!method_exists($email,'get_option_key')||$email->get_option_key()!=='woocommerce_'.$id.'_settings')return self::error();
                    $key=$email->get_option_key();$current=get_option($key,array());if(!is_array($current))return self::error();
                    if(!method_exists($email,'get_field_value')||!method_exists($email,'get_field_key'))return self::error();
                    $schema=$email->get_form_fields();
                    $native=$email->get_field_value($field['key'],$schema[$field['key']],array($email->get_field_key($field['key'])=>('checkbox'===$field['type']?('yes'===$value?'1':null):wp_slash($value))));
                    if(!is_scalar($native)||(string)$native!==$value)return self::error();
                    $current[$field['key']]=$value;
                    update_option($key,$current);
                    $email->init_settings();
                    $fresh=self::find($id);if(is_wp_error($fresh))return $fresh;
                    foreach($fresh['fields'] as $f)if($f['key']===$field['key']&&$f['value']===$value)return $fresh;
                    return self::error('READBACK_MISMATCH',503);
                }
            }
            return self::error();
        }
        if(!in_array($op,array('preview','test'),true)||count($input)!==('test'===$op?3:2))return self::error();
        $recipient=$input['recipient']??'';
        if('test'===$op && (!is_string($recipient)||!is_email($recipient)||!defined('YBY_ERP_WOO_EMAIL_TEST_RECIPIENT')||0!==strcasecmp($recipient,YBY_ERP_WOO_EMAIL_TEST_RECIPIENT)||''===$idem))return self::error();
        $class='Automattic\\WooCommerce\\Internal\\Admin\\EmailPreview\\EmailPreview';
        if(!function_exists('wc_get_container')||!class_exists($class))return self::error('PROVIDER_UNAVAILABLE',503);
        // Native dummy-data renderer. Never trigger an order email or create an order.
        $level=ob_get_level();ob_start();
        try {
            $block=static function(){return false;};
            add_filter('pre_wp_mail',$block,PHP_INT_MAX);
            try { $preview=wc_get_container()->get($class); $preview->set_email_type($row['source_class']); $html=$preview->render();$subject=$preview->get_subject(); }
            finally { remove_filter('pre_wp_mail',$block,PHP_INT_MAX); }
            if(!is_string($html)||''===trim($html)||strlen($html)>1000000||!is_string($subject)||preg_match('/[\r\n]/',$subject))return self::error('PROVIDER_UNAVAILABLE',503);
            if('preview'===$op)return array('html'=>$html,'subject'=>$subject,'sample'=>true);
            // Claim once before send; uncertain sends are not retried. One test per UTC minute.
            $claim='yby_woo_test_'.hash('sha256',$idem);
            if(!add_option($claim,'attempted','',false))return self::error('CONFLICT',409);
            $rate='yby_woo_test_rate_'.gmdate('YmdHi');
            if(!add_option($rate,'1','',false))return self::error('CONFLICT',409);
            $guard=static function($atts)use($recipient){
                $to=(array)($atts['to']??array());$headers=implode("\n",(array)($atts['headers']??array()));
                return count($to)===1&&0===strcasecmp(trim((string)$to[0]),$recipient)&&empty($atts['attachments'])&&!preg_match('/(?:^|\n)\s*(cc|bcc)\s*:/i',$headers);
            };
            $gate=static function($prior,$atts)use($guard){return $guard($atts)?$prior:false;};
            $accepted=false;
            $observe=static function($mail)use($guard,&$accepted,$subject,$html){if($guard($mail)&&($mail['subject']??null)===wp_specialchars_decode('[TEST] '.$subject)&&!empty($mail['message']))$accepted=true;};
            $late=static function($mailer)use($recipient){
                $to=$mailer->getToAddresses();
                if(count($to)!==1||0!==strcasecmp($to[0][0],$recipient)||$mailer->getCcAddresses()||$mailer->getBccAddresses()||$mailer->getAttachments())throw new RuntimeException('Test mail recipient mismatch');
            };
            add_filter('pre_wp_mail',$gate,PHP_INT_MAX,2);
            add_action('wp_mail_succeeded',$observe,PHP_INT_MAX);
            add_action('phpmailer_init',$late,PHP_INT_MAX);
            // Use Woo's native send method for its sender, reply-to and format behavior,
            // not the notification trigger. Force the guarded WP mail transport in this scope.
            $mail_callback=static function(){return 'wp_mail';};
            $test_context=static function($context){$context['is_test']=true;return $context;};
            add_filter('woocommerce_mail_callback',$mail_callback,PHP_INT_MAX);
            add_filter('woocommerce_email_log_context',$test_context,PHP_INT_MAX);
            $email=null;
            try {
                $email=clone $preview->get_email();
                $email->recipient=$recipient;
                $ok=$email->send($recipient,'[TEST] '.$subject,$html,$email->get_headers(),array());
            } finally {
                if($email){
                    remove_filter('wp_mail_from',array($email,'get_from_address'));
                    remove_filter('wp_mail_from_name',array($email,'get_from_name'));
                    remove_filter('wp_mail_content_type',array($email,'get_content_type'));
                }
                remove_filter('woocommerce_mail_callback',$mail_callback,PHP_INT_MAX);
                remove_filter('woocommerce_email_log_context',$test_context,PHP_INT_MAX);
                remove_filter('pre_wp_mail',$gate,PHP_INT_MAX);
                remove_action('wp_mail_succeeded',$observe,PHP_INT_MAX);
                remove_action('phpmailer_init',$late,PHP_INT_MAX);
            }
            return array('status'=>$ok&&$accepted?'mail_accepted':'needs_review','sample'=>true);
        } catch(Throwable $e){return self::error('PROVIDER_UNAVAILABLE',503);}
        finally{while(ob_get_level()>$level)ob_end_clean();}
    }
}
