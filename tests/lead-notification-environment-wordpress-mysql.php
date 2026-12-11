<?php
/** Disposable WordPress/MySQL inquiry isolation test. No real mail. */
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) ) { exit( 81 ); }
if ( wp_get_environment_type() !== 'local' || ! YBY_Lead_Notification_Outbox::mail_isolation_active() ) {
    throw new RuntimeException( 'ISOLATION_TEST_REQUIRES_LOCAL' );
}
function yby_isolation_assert( $ok, $label ) {
    if ( ! $ok ) { throw new RuntimeException( 'ISOLATION_FAIL:' . $label ); }
    echo 'PASS ' . $label . PHP_EOL;
}
global $wpdb;
$leads = YBY_Database::leads_table_name();
$notifications = YBY_Lead_Notification_Outbox::table_name();
$activities = YBY_Database::activities_table_name();
$before = YBY_Lead_Notification_Outbox::actionable_count();
$probe = 'isolation-uat-' . wp_generate_uuid4();
$data = array_fill_keys( array('brand','website','source_url','name','company','country','email','whatsapp','buyer_type','product_interest','quantity','project_details','utm_source','utm_medium','utm_campaign','utm_term','gclid','fbclid'), '' );
$data['name'] = $probe;
$data['brand'] = 'ci';
$data['email'] = $probe . '@example.invalid';
$data['website'] = 'https://example.invalid';
$data['source_url'] = 'https://example.invalid/uat';
$sent = 0;
$veto = static function( $value, $atts ) use ( &$sent ) { ++$sent; return false; };
add_filter( 'pre_wp_mail', $veto, PHP_INT_MIN, 2 );
$id = 0;
try {
    $stored = YBY_Lead_Service::create( $data );
    yby_isolation_assert( ! empty( $stored['success'] ), 'lead_saved' );
    $id = (int) $stored['lead_id'];
    $result = YBY_Lead_Notification_Outbox::enqueue_and_attempt( $data, $stored );
    yby_isolation_assert( $result['status'] === 'environment_blocked', 'intentional_non_send' );
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$notifications} WHERE lead_id=%d", $id ), ARRAY_A );
    yby_isolation_assert( $row['status'] === 'environment_blocked' && (int) $row['attempts'] === 0 && $row['next_retry_at'] === null, 'durable_receipt_zero_attempts' );
    yby_isolation_assert( $row['last_error_code'] === 'environment_send_disabled', 'reason_code' );
    yby_isolation_assert( $sent === 0 && ! wp_next_scheduled( 'yby_lead_notification_retry', array( $id ) ), 'no_provider_no_retry' );
    yby_isolation_assert( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$activities} WHERE lead_id=%d AND new_value=%s", $id, 'environment_blocked' ) ) === 1, 'durable_audit' );
    $admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
    wp_set_current_user( $admins[0]->ID );
    yby_isolation_assert( current_user_can( 'andy_core_settings_manage' ), 'admin_capability' );
    YBY_Lead_Notification_Outbox::retry( $id );
    yby_isolation_assert( $sent === 0 && ! YBY_Lead_Notification_Outbox::request_manual_retry( $id ), 'retry_blocked' );
    yby_isolation_assert( YBY_Lead_Notification_Outbox::actionable_count() === $before, 'no_false_warning' );
    $_GET['mail_status'] = 'environment_blocked';
    ob_start();
    YBY_Lead_Notification_Admin::render();
    $html = ob_get_clean();
    yby_isolation_assert( strpos( $html, '测试环境已拦截' ) !== false && strpos( $html, $stored['case_id'] ) !== false, 'admin_filter_and_label' );
    yby_isolation_assert( strpos( $html, 'yby_mail_retry_nonce' ) === false, 'no_retry_button' );
    echo 'LEAD_NOTIFICATION_ENV_ISOLATION_MYSQL_PASS' . PHP_EOL;
} finally {
    remove_filter( 'pre_wp_mail', $veto, PHP_INT_MIN );
    if ( $id && $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$leads} WHERE id=%d", $id ) ) === $probe ) {
        wp_clear_scheduled_hook( 'yby_lead_notification_retry', array( $id ) );
        $wpdb->delete( $activities, array( 'lead_id' => $id ) );
        $wpdb->delete( $notifications, array( 'lead_id' => $id ) );
        $wpdb->delete( $leads, array( 'id' => $id, 'name' => $probe ) );
        yby_isolation_assert( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$leads} WHERE id=%d", $id ) ) &&
            ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$notifications} WHERE lead_id=%d", $id ) ) &&
            ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$activities} WHERE lead_id=%d", $id ) ), 'synthetic_records_removed' );
    }
}
