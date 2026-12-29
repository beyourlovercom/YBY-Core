<?php
/** Real WordPress localization regression; isolated disposable WP only. */
if (!defined('ABSPATH') || getenv('ANDY_P0_SYNTHETIC_DB')!=='1') { throw new RuntimeException('Synthetic WordPress gate required'); }
wp_register_script('andy-direct-type-fixture','https://example.invalid/fixture.js',array(),'1',true);
if(!wp_localize_script('andy-direct-type-fixture','AndyTypeFixture',array('localUat'=>'1','phpTrue'=>true,'phpFalse'=>false,'literalZero'=>'0','mode'=>'consent','endpoint'=>'','unknown'=>'yes')))throw new RuntimeException('wp_localize_script failed');
$script=wp_scripts()->get_data('andy-direct-type-fixture','data');
if(!is_string($script)||!preg_match('/var AndyTypeFixture = (\{.*\});/s',$script,$m))throw new RuntimeException('serialized object missing');
$j=json_decode($m[1],true);
if(!is_array($j)||$j['localUat']!=='1'||$j['phpTrue']!=='1'||$j['phpFalse']!==''||$j['literalZero']!=='0'||$j['mode']!=='consent'||$j['endpoint']!==''||$j['unknown']!=='yes')throw new RuntimeException('WordPress scalar localization contract changed');
echo "PASS actual WordPress wp_localize_script scalar contract\n";
