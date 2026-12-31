<?php
/** Real disposable WordPress runtime only. */
if (!defined('ABSPATH') || getenv('ANDY_P0_SYNTHETIC_DB')!=='1') throw new RuntimeException('Synthetic gate required');
require_once YBY_CORE_PLUGIN_DIR.'inc/class-yby-docs-runtime.php';
function docs_ok($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
add_filter('home_url',static function($url){return preg_replace('#^https?://[^/]+#','https://local.beyourlover.com',$url);},999);
$r=new YBY_Docs_Runtime(); $r->register_content_model();
docs_ok(post_type_exists('docs')&&taxonomy_exists('doc_category')&&taxonomy_exists('doc_tag'),'native model exists');
docs_ok(get_post_type_object('docs')->cap->edit_posts==='edit_docs'&&get_taxonomy('doc_category')->cap->manage_terms==='manage_doc_terms','legacy capability model');
global $wp_rewrite; $wp_rewrite->set_permalink_structure('/%postname%/');
$parent=wp_insert_term('Synthetic Shipping','doc_category',['slug'=>'shipping']);
$leaf=wp_insert_term('Synthetic Payment','doc_category',['slug'=>'payment','parent'=>$parent['term_id']]);
$t=wp_insert_term('Synthetic Affiliate Link','doc_tag',['slug'=>'affiliate-link']);
if(is_wp_error($parent)||is_wp_error($leaf)||is_wp_error($t))throw new RuntimeException('synthetic term creation');
$categorized=wp_insert_post(['post_type'=>'docs','post_status'=>'publish','post_title'=>'Synthetic payment','post_name'=>'payment-methods']);
$flat=wp_insert_post(['import_id'=>34774,'post_type'=>'docs','post_status'=>'publish','post_title'=>'Synthetic delete','post_name'=>'how-to-delete-my-account']);
$uncat=wp_insert_post(['import_id'=>14582,'post_type'=>'docs','post_status'=>'publish','post_title'=>'Synthetic affiliate','post_name'=>'affiliate-guide']);
$draft=wp_insert_post(['post_type'=>'docs','post_status'=>'draft','post_title'=>'Synthetic draft','post_name'=>'shipping-info']);
docs_ok($categorized>0&&$flat===34774&&$uncat===14582&&$draft>0,'synthetic exact legacy IDs');
wp_set_object_terms($categorized,[(int)$leaf['term_id']],'doc_category');
wp_set_object_terms($categorized,[(int)$t['term_id']],'doc_tag');
flush_rewrite_rules(false);
$actual=get_permalink($categorized);echo 'synthetic generated article URL: '.$actual."\n";docs_ok($actual==='https://local.beyourlover.com/docs/payment/payment-methods/','article uses leaf category');
docs_ok(get_permalink($flat)==='https://local.beyourlover.com/docs/how-to-delete-my-account/','verified flat exception');
docs_ok(get_permalink($uncat)==='https://local.beyourlover.com/docs/uncategorized/affiliate-guide/','uncategorized canonical');
docs_ok(get_term_link((int)$leaf['term_id'],'doc_category')==='https://local.beyourlover.com/docs-category/shipping/payment/','nested category archive');
docs_ok(get_term_link((int)$t['term_id'],'doc_tag')==='https://local.beyourlover.com/docs-tag/affiliate-link/','tag archive');
$rules=get_option('rewrite_rules');docs_ok(isset($rules['^docs/([^/]+)/([^/]+)/?$'])&&strpos($rules['^docs/([^/]+)/([^/]+)/?$'],'post_type=docs')!==false,'precise native article rule');
docs_ok(taxonomy_exists('glossaries')&&!isset($rules['^wiki/([^/]+)/?,'draft status unchanged');
echo "PASS native Docs route contract in actual WordPress\n";
]),'glossary model with no broad rewrite');
$g=new WP_Term((object)['term_id'=>865,'slug'=>'affiliate','taxonomy'=>'glossaries']);docs_ok($r->native_glossary_link('https://fixture.invalid/?glossaries=affiliate',$g,'glossaries')==='https://local.beyourlover.com/wiki/affiliate/','exact glossary link only');
docs_ok(get_post_status($draft)==='draft','draft status unchanged');
echo "PASS native Docs route contract in actual WordPress\n";
