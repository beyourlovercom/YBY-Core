<?php
/**
 * Read-only production/Local inventory for the delivered-status incident.
 * Run via an authorized WP-CLI session: wp eval-file scripts/woo-delivered-status-preflight.php
 * No order writes, hooks, migrations, secrets, or customer data.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'ABSPATH' ) ) {
    exit( 1 );
}

global $wpdb;

$legacy = 'wc-completed-delivered';
$truncated = substr( $legacy, 0, 20 );
$canonical = 'wc-delivered';
$report = array(
    'hpos_authoritative' => get_option( 'woocommerce_custom_orders_table_enabled' ),
    'compatibility_sync' => get_option( 'woocommerce_custom_orders_table_data_sync_enabled' ),
    'registered_statuses' => function_exists( 'wc_get_order_statuses' ) ? array_keys( wc_get_order_statuses() ) : array(),
    'legacy_candidates' => array( $legacy, $truncated ),
    'canonical' => $canonical,
    'tables' => array(),
);

foreach ( array(
    array( $wpdb->prefix . 'wc_orders', 'id', 'status', 'type' ),
    array( $wpdb->posts, 'ID', 'post_status', 'post_type' ),
    array( $wpdb->prefix . 'wc_order_stats', 'order_id', 'status', null ),
) as $spec ) {
    list( $table, $id, $status, $type ) = $spec;
    // All identifiers are fixed schema names with the trusted WP table prefix.
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    if ( $wpdb->last_error ) {
        WP_CLI::error( 'Could not inspect order table existence.' );
    }
    if ( $exists !== $table ) {
        $report['tables'][ $table ] = array( 'exists' => false );
        continue;
    }
    $column = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like( $status ) ), ARRAY_A );
    if ( $wpdb->last_error || ! $column ) {
        WP_CLI::error( 'Could not inspect order status schema.' );
    }
    $where = $type ? " AND `{$type}` = 'shop_order'" : '';
    $rows = $wpdb->get_results(
        $wpdb->prepare( "SELECT `{$id}` AS order_id, `{$status}` AS status FROM `{$table}` WHERE `{$status}` IN (%s, %s, %s){$where} ORDER BY `{$id}`", $legacy, $truncated, $canonical ),
        ARRAY_A
    );
    if ( $wpdb->last_error ) {
        WP_CLI::error( 'Could not read delivered-status candidates.' );
    }
    $report['tables'][ $table ] = array( 'exists' => true, 'status_column_type' => $column['Type'], 'rows' => $rows );
}
WP_CLI::log( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
