<?php
/** Read-only new-site inquiry acceptance. Run against the exact target WordPress database. */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
global $wpdb;
$tables = array(
    YBY_Database::leads_table_name(),
    YBY_Database::management_table_name(),
    YBY_Database::activities_table_name(),
    $wpdb->prefix . 'yby_lead_notifications',
);
foreach ( $tables as $table ) {
    if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
        throw new RuntimeException( 'New-site inquiry table missing: ' . $table );
    }
    $count = $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $table );
    if ( null === $count || '0' !== (string) $count ) {
        throw new RuntimeException( 'NEW_SITE_INQUIRY_NOT_EMPTY: ' . $table . ' count=' . ( null === $count ? 'unknown' : (int) $count ) );
    }
}
echo "NEW_SITE_INQUIRY_EMPTY_PASS\n";
