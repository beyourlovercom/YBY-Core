<?php
/** Disposable native WooCommerce/HPOS paid readback verification. Never run on a live or cloned customer database. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || wp_get_environment_type() !== 'local' || wp_parse_url( home_url(), PHP_URL_HOST ) !== 'andy-u6-fixture.test' || DB_NAME !== 'andy_u6_fixture' || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL || ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || getenv( 'ANDY_U6_SYNTHETIC_ONLY' ) !== '1' ) {
	throw new RuntimeException( 'Fresh disposable U6 fixture required.' );
}
if ( ! function_exists( 'wc_create_order' ) || 'yes' !== get_option( 'woocommerce_custom_orders_table_enabled' ) ) {
	throw new RuntimeException( 'Native WooCommerce HPOS fixture required.' );
}
add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
function u6_paid_assert( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( 'FAIL ' . $label ); }
	echo 'PASS ' . $label . PHP_EOL;
}
$events = 0;
add_action( 'woocommerce_order_payment_status_changed', static function() use ( &$events ) { $events++; }, 10, 0 );
$confirmed = wc_create_order();
$confirmed->set_status( 'delivered' );
$confirmed->set_total( 9.99 );
$confirmed->set_date_paid( time() - 3600 );
$confirmed->set_transaction_id( 'SYNTHETIC-NOT-A-PAYMENT' );
$confirmed->update_meta_data( '_andy_u6_fixture', 'synthetic-only' );
$confirmed->save();
$confirmed = wc_get_order( $confirmed->get_id() );
$before = array( $confirmed->get_date_paid( 'edit' )->getTimestamp(), $confirmed->get_transaction_id(), wp_json_encode( wc_get_order_notes( array( 'order_id' => $confirmed->get_id() ) ) ) );
u6_paid_assert( $confirmed->is_paid() && ! $confirmed->needs_payment(), 'native paid object-level readback' );
u6_paid_assert( $before === array( $confirmed->get_date_paid( 'edit' )->getTimestamp(), $confirmed->get_transaction_id(), wp_json_encode( wc_get_order_notes( array( 'order_id' => $confirmed->get_id() ) ) ) ), 'original evidence and notes unchanged' );
u6_paid_assert( ! in_array( 'delivered', wc_get_is_paid_statuses(), true ), 'global payment transition list unchanged' );
$pending = wc_create_order();
$pending->set_total( 9.99 );
$pending->set_status( 'pending' );
$pending->save();
u6_paid_assert( ! $pending->is_paid() && $pending->needs_payment(), 'pending nonzero order behavior unchanged' );
$pending->set_status( 'delivered' );
$pending->set_date_paid( null );
$pending->update_meta_data( '_andy_u6_fixture', 'synthetic-only' );
$pending->save();
$unpaid = wc_get_order( $pending->get_id() );
u6_paid_assert( 'delivered' === $unpaid->get_status( 'edit' ) && ! $unpaid->get_date_paid( 'edit' ) && ! $unpaid->is_paid(), 'delivered without date not treated as paid' );
u6_paid_assert( 0 === $events, 'no automatic payment-status events' );
u6_paid_assert( in_array( 'processing', wc_get_is_paid_statuses(), true ) && in_array( 'completed', wc_get_is_paid_statuses(), true ), 'native paid statuses unchanged' );
echo "U6_NATIVE_PAID_READBACK_PASS\n";
