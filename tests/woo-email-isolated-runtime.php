<?php
// Run only on a freshly installed disposable fixture, via wp eval-file.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local' || home_url() !== 'https://fixture.example.test/wp' || !defined('WC_VERSION') || WC_VERSION !== '11.2.1' || get_bloginfo('version') !== '7.1.3') { fwrite(STDERR, 'Disposable fixture required.' . PHP_EOL); exit(1); }
if (count(wc_get_orders(['limit'=>1,'return'=>'ids'])) !== 0) { fwrite(STDERR, 'Fresh fixture required.' . PHP_EOL); exit(1); }
if (getenv('YBY_WOO_EMAIL_ISOLATED_CAPTURE') !== 'yes' || !str_contains((string)ini_get('sendmail_path'),'mail-capture.sh')) { fwrite(STDERR, 'Local capture transport required.' . PHP_EOL); exit(1); }
define('YBY_ERP_WOO_EMAIL_MANAGEMENT_ENABLED',true);
define('YBY_ERP_WOO_EMAIL_TEST_RECIPIENT','fixture@example.test');
$repo=getenv('YBY_WOO_EMAIL_SOURCE');
if (!is_string($repo) || !is_file($repo.'/inc/class-yby-woo-email-manager.php')) { exit(1); }
require $repo.'/inc/class-yby-email-template-registry.php';
require $repo.'/inc/class-yby-woo-email-settings-snapshot.php';
require $repo.'/inc/class-yby-woo-email-manager.php';
function verify($ok,$name){if(!$ok){fwrite(STDERR,"FAIL ".$name.PHP_EOL);exit(1);}echo "PASS ".$name.PHP_EOL;}
function fixture_checked($value,$name){if(is_wp_error($value)){fwrite(STDERR,$name.': '.$value->get_error_code().PHP_EOL);exit(1);}return $value;}
$rows=fixture_checked(YBY_Woo_Email_Settings_Snapshot::read(),'registry');
echo 'NATIVE_REGISTRY_COUNT='.count($rows).PHP_EOL;
$row=array_values(array_filter($rows,fn($r)=>$r['source_id']==='new_order'))[0];
verify($row['settings_writable'],'Woo 11.2.1 native New order supported');
$before=get_option('woocommerce_new_order_settings',[]);
$change=['operation'=>'update','email_id'=>'new_order','field'=>'subject','revision'=>$row['revision'],'value'=>'Fixture {order_number}'];
$r=fixture_checked(YBY_Woo_Email_Manager::run($change,'fixture-update-1'),'native update');
verify(get_option('woocommerce_new_order_settings')['subject']==='Fixture {order_number}','native subject stored in actual WP database');
verify(is_wp_error(YBY_Woo_Email_Manager::run($change,'fixture-update-2')),'stale revision rejected');
$a=fixture_checked(YBY_Woo_Email_Manager::run(['operation'=>'appearance'],'appearance'),'appearance schema');
echo 'APPEARANCE_FIELDS='.implode(',',array_column($a['fields'],'key')).PHP_EOL;
$color=array_values(array_filter($a['fields'],fn($f)=>$f['key']==='woocommerce_email_base_color'))[0];
verify($color['editable'],'color editable');
$a=fixture_checked(YBY_Woo_Email_Manager::run(['operation'=>'update_appearance','field'=>'woocommerce_email_base_color','revision'=>$a['revision'],'value'=>'#112233'],'color-update'),'appearance update');
verify(get_option('woocommerce_email_base_color')==='#112233','actual Woo appearance option stored');
$ordersBefore=count(wc_get_orders(['limit'=>-1,'return'=>'ids']));
$preview=fixture_checked(YBY_Woo_Email_Manager::run(['operation'=>'preview','email_id'=>'new_order'],'fixture-preview'),'native preview');
verify(!empty($preview['sample'])&&strlen($preview['html'])>500,'actual Woo native dummy preview rendered');
verify(str_contains($preview['subject'],'Fixture'),'native subject uses saved setting');
verify(count(wc_get_orders(['limit'=>-1,'return'=>'ids']))===$ordersBefore,'preview creates no orders');
verify(is_wp_error(YBY_Woo_Email_Manager::run(['operation'=>'test','email_id'=>'new_order','recipient'=>'other@example.test'],'fixture-bad-recipient')),'different test recipient rejected');
$test=fixture_checked(YBY_Woo_Email_Manager::run(['operation'=>'test','email_id'=>'new_order','recipient'=>'fixture@example.test'],'fixture-test-1'),'test mail');
verify($test['status']==='mail_accepted','real WP wp_mail success through local sink');
verify(is_wp_error(YBY_Woo_Email_Manager::run(['operation'=>'test','email_id'=>'new_order','recipient'=>'fixture@example.test'],'fixture-test-1')),'duplicate test blocked');
verify(count(wc_get_orders(['limit'=>-1,'return'=>'ids']))===$ordersBefore,'test mail creates no orders');
echo "REAL_WOO_ISOLATED_PASS\n";
