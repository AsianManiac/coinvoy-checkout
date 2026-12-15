<?php
/**
 * Uninstall: removes settings only when the shop asked for it. Orders and their
 * payment records are always kept (they are part of your accounting).
 *
 * @package CoinvoyCheckout
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$coinvoy_settings = get_option( 'coinvoy_settings', array() );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'coinvoy-checkout' );
}

if ( ! is_array( $coinvoy_settings ) || empty( $coinvoy_settings['delete_on_uninstall'] ) || 'yes' !== $coinvoy_settings['delete_on_uninstall'] ) {
	return;
}

$coinvoy_options = array(
	'coinvoy_settings',
	'coinvoy_version',
	'coinvoy_last_callback',
	'woocommerce_coinvoy_settings',
	'woocommerce_coinvoy_customer_payment_instructions_settings',
	'woocommerce_coinvoy_customer_payment_reminder_settings',
	'woocommerce_coinvoy_customer_payment_detected_settings',
	'woocommerce_coinvoy_customer_payment_received_settings',
	'woocommerce_coinvoy_customer_payment_incomplete_settings',
	'woocommerce_coinvoy_customer_order_expired_settings',
	'woocommerce_coinvoy_admin_new_order_settings',
	'woocommerce_coinvoy_admin_payment_received_settings',
	'woocommerce_coinvoy_admin_payment_attention_settings',
);

foreach ( $coinvoy_options as $coinvoy_option ) {
	delete_option( $coinvoy_option );
}

// Cached coin lists, rates and signing keys.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_coinvoy\_%' OR option_name LIKE '\_transient\_timeout\_coinvoy\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
