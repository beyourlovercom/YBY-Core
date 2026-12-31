<?php
/** Isolated actual WordPress migration proof; all rows synthetic. */
if(!defined('ABSPATH')||getenv('ANDY_P0_SYNTHETIC_DB')!=='1')throw new RuntimeException('Synthetic gate required');
require_once YBY_CORE_PLUGIN_DIR.'inc/class-yby-docs-native-data.php';
function native_data_ok($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
global $wpdb;
$r=new YBY_Docs_Runtime();$r->register_content_model();
$enabled=YBY_Module_Registry::enabled_modules();YBY_Module_Registry::save(array_values(array_unique(array_merge($enabled,['docs_os']))));
native_data_ok(YBY_Module_Registry::is_enabled('docs_os'),'Docs module on');
$post=static function($t){return wp_insert_post(['post_type'=>'docs','post_status'=>'publish','post_title'=>$t]);};
$a=$post('Synthetic native relation A');$b=$post('Synthetic native relation B');$c=$post('Synthetic native relation C');$m=$post('Synthetic existing native');$e=$post('Synthetic empty conflict');
update_post_meta($a,'_betterdocs_related_articles',[json_encode(['selectedDocs'=>[['value'=>$c],['value'=>$b],['value'=>$c]]])]);
update_post_meta($m,'_betterdocs_related_articles',[$b]);update_post_meta($m,'yby_docs_related_ids',[$c]);
update_post_meta($e,'_betterdocs_related_articles',[$b]);update_post_meta($e,'yby_docs_related_ids',[]);
$t1=wp_insert_term('Synthetic native order A','doc_category');$t2=wp_insert_term('Synthetic native order B','doc_category');
$t1=(int)$t1['term_id'];$t2=(int)$t2['term_id'];
update_term_meta($t1,'doc_category_order',0);update_term_meta($t2,'doc_category_order',7);update_term_meta($t2,'yby_docs_category_order_v1',19);
$legacy=$wpdb->prefix.'betterdocs_analytics';$native=$wpdb->prefix.'yby_docs_analytics_daily';
native_data_ok($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($legacy)))!==$legacy,'disposable legacy fixture table absent');
$wpdb->query("CREATE TABLE {$legacy} (id bigint NOT NULL PRIMARY KEY,post_id bigint NOT NULL,impressions bigint NOT NULL,unique_visit bigint NOT NULL,happy bigint NOT NULL,sad bigint NOT NULL,normal bigint NOT NULL,created_at date NOT NULL,KEY post_created(post_id,created_at))");
$date=gmdate('Y-m-d');$other=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Not Docs']);
foreach([[1,$a,12,11,1,2,3,$date],[2,$b,22,20,4,5,6,$date],[3,$other,99,98,9,9,9,$date],[4,$a,2,2,0,0,0,$date]] as $row){$wpdb->query($wpdb->prepare("INSERT INTO {$legacy} VALUES (%d,%d,%d,%d,%d,%d,%d,%s)",...$row));}
$before=YBY_Docs_Native_Data::inventory();
native_data_ok($before['related']['copyable']>=1&&$before['related']['conflicts']>=1&&$before['analytics']['legacy']['row_count']===3&&$before['analytics']['non_docs_rows']===1,'read-only dry run identifies exact sources and conflict');
native_data_ok(!metadata_exists('post',$a,'yby_docs_related_ids')&&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($native)))!==$native,'dry run makes no native writes/table');
native_data_ok(YBY_Docs_Native_Data::related_ids($a)===[$c,$b]&&(string)YBY_Docs_Native_Data::category_order($t1)==='0','original relation order and zero order');
$blocked=static function($v){$v[]='betterdocs-pro/betterdocs-pro.php';return $v;};add_filter('option_active_plugins',$blocked);
native_data_ok(is_wp_error(YBY_Docs_Native_Data::migrate()),'active legacy blocks migration');remove_filter('option_active_plugins',$blocked);
// Reproduce the earlier candidate with the incorrect composite UNIQUE index.
$wpdb->query("CREATE TABLE {$native} LIKE {$legacy}");
$wpdb->query("ALTER TABLE {$native} DROP INDEX post_created, ADD UNIQUE KEY post_created(post_id,created_at)");
$wpdb->query("INSERT INTO {$native} SELECT * FROM {$legacy} WHERE id=1");
$after=YBY_Docs_Native_Data::migrate();
native_data_ok(!is_wp_error($after)&&empty($after['state']['related_verified'])&&!empty($after['state']['order_verified'])&&!empty($after['state']['analytics_verified']),'conflict blocks related switch, other domains independently verified');
native_data_ok(get_post_meta($a,'yby_docs_related_ids',true)===[$c,$b]&&get_post_meta($m,'yby_docs_related_ids',true)===[$c]&&get_post_meta($e,'yby_docs_related_ids',true)===[],'native missing copied ordered unique, existing manual and empty never overwritten');
native_data_ok((string)get_term_meta($t1,'yby_docs_category_order_v1',true)==='0'&&(string)get_term_meta($t2,'yby_docs_category_order_v1',true)==='19','native order preserves zero and manual override');
native_data_ok($after['analytics']['equivalent']&&$after['analytics']['legacy']['visits']===33&&$after['analytics']['native']['impressions']===36&&$after['analytics']['native']['row_count']===3&&$after['analytics']['native']['happy']===5&&$after['analytics']['native']['sad']===7&&$after['analytics']['native']['normal']===9,'all eight historical fields including duplicate post/date legacy IDs exact');
$again=YBY_Docs_Native_Data::migrate();
native_data_ok($again['analytics']['native']===$after['analytics']['native']&&$again['related']['native_existing']===$after['related']['native_existing'],'idempotent no duplicates');
delete_post_meta($e,'yby_docs_related_ids');$resolved=YBY_Docs_Native_Data::migrate();
native_data_ok(!empty($resolved['state']['related_verified'])&&YBY_Docs_Native_Data::related_ids($e)===[$b],'explicit fixture conflict resolution enables native relation');
$wpdb->query("UPDATE {$native} SET unique_visit=unique_visit+1 WHERE id=1");$conflict=YBY_Docs_Native_Data::migrate();
native_data_ok(empty($conflict['state']['analytics_verified'])&&(int)$wpdb->get_var("SELECT unique_visit FROM {$native} WHERE id=1")===12&&YBY_Docs_Native_Data::history(7)['source']==='legacy_history','history conflict fail closed, no native overwrite');
$wpdb->query("UPDATE {$native} SET unique_visit=11 WHERE id=1");$final=YBY_Docs_Native_Data::migrate();
native_data_ok(!empty($final['state']['analytics_verified'])&&YBY_Docs_Native_Data::history(7)['source']==='native_history','verified native history reads');
$legacy_meta=get_post_meta($a,'_betterdocs_related_articles',true);delete_post_meta($a,'_betterdocs_related_articles');delete_term_meta($t1,'doc_category_order');$hold=$legacy.'_fixture_hold';$wpdb->query("RENAME TABLE {$legacy} TO {$hold}");
native_data_ok(YBY_Docs_Native_Data::related_ids($a)===[$c,$b]&&(string)YBY_Docs_Native_Data::category_order($t1)==='0'&&YBY_Docs_Native_Data::history(7)['source']==='native_history','native reads independent of legacy in disposable fixture');
$wpdb->query("RENAME TABLE {$hold} TO {$legacy}");update_post_meta($a,'_betterdocs_related_articles',$legacy_meta);update_term_meta($t1,'doc_category_order',0);
YBY_Docs_Native_Data::reset_read_state();
native_data_ok(YBY_Docs_Native_Data::history(7)['source']==='legacy_history'&&(int)$wpdb->get_var("SELECT COUNT(*) FROM {$legacy}")===4&&(int)$wpdb->get_var("SELECT COUNT(*) FROM {$native}")===3,'rollback falls back without deleting either data source');
YBY_Module_Registry::save($enabled);
echo "PASS native Docs dependency migration actual WordPress\n";