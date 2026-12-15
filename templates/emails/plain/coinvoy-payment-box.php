<?php
/**
 * Coinvoy payment box inside emails (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/coinvoy-payment-box.php.
 *
 * @package CoinvoyCheckout
 *
 * @var WC_Order    $order
 * @var Coinvoy_Payment $payment
 * @var array       $view
 * @var string      $box
 * @var array       $context
 * @var bool        $sent_to_admin
 * @var Coinvoy_Email   $email
 */

defined( 'ABSPATH' ) || exit;

if ( in_array( $box, array( 'instructions', 'remaining' ), true ) && $order->is_paid() ) {
	$box = 'receipt';
}

$coinvoy_line = static function ( $label, $value ) {
	if ( '' !== (string) $value ) {
		echo esc_html( $label ) . ': ' . esc_html( $value ) . "\n";
	}
};

echo "----------------------------------------\n";

if ( 'instructions' === $box || 'remaining' === $box ) {
	echo esc_html( strtoupper( 'remaining' === $box ? __( 'Send the rest', 'coinvoy-checkout' ) : __( 'How to pay', 'coinvoy-checkout' ) ) ) . "\n\n";
	$coinvoy_line( 'remaining' === $box ? __( 'Amount still to send', 'coinvoy-checkout' ) : __( 'Amount to send', 'coinvoy-checkout' ), 'remaining' === $box && $view['remaining'] ? $view['remaining'] : $view['amount'] );
	$coinvoy_line( __( 'Coin', 'coinvoy-checkout' ), $view['coin_label'] );
	$coinvoy_line( __( 'Address', 'coinvoy-checkout' ), $view['address'] );
	$coinvoy_line( __( 'Token contract', 'coinvoy-checkout' ), $view['contract'] );
	$coinvoy_line( __( 'Pay before', 'coinvoy-checkout' ), $view['deadline_text'] );
	echo "\n";
	/* translators: 1: ticker, 2: network */
	echo esc_html( sprintf( __( 'Send only %1$s on the %2$s network. Other coins or networks cannot be recovered.', 'coinvoy-checkout' ), $view['unit'], $view['network'] ) ) . "\n";
	$coinvoy_line( __( 'Payment page', 'coinvoy-checkout' ), $view['page_url'] );
} elseif ( 'receipt' === $box ) {
	echo esc_html( strtoupper( __( 'Payment receipt', 'coinvoy-checkout' ) ) ) . "\n\n";
	$coinvoy_line( __( 'Amount received', 'coinvoy-checkout' ), $view['received'] ? $view['received'] : $view['fiat_total'] );
	$coinvoy_line( __( 'Paid with', 'coinvoy-checkout' ), $view['coin_label'] );
	$coinvoy_line( __( 'Order total', 'coinvoy-checkout' ), $view['fiat_total'] );
	foreach ( $view['transactions'] as $coinvoy_tx ) {
		if ( ! $coinvoy_tx['pending'] && '' !== $coinvoy_tx['txid'] ) {
			$coinvoy_line( __( 'Transaction', 'coinvoy-checkout' ), $coinvoy_tx['txid'] . ( $coinvoy_tx['url'] ? ' (' . $coinvoy_tx['url'] . ')' : '' ) );
		}
	}
} elseif ( 'admin' === $box ) {
	echo esc_html( strtoupper( __( 'Coinvoy payment', 'coinvoy-checkout' ) ) ) . "\n\n";
	$coinvoy_line( __( 'Status', 'coinvoy-checkout' ), $view['state_label'] );
	if ( ! empty( $context['reason'] ) ) {
		$coinvoy_line( __( 'Problem', 'coinvoy-checkout' ), ucfirst( Coinvoy_Processor::reason_text( $context['reason'] ) ) );
	}
	$coinvoy_line( __( 'Coin', 'coinvoy-checkout' ), $view['coin_label'] );
	$coinvoy_line( __( 'Requested', 'coinvoy-checkout' ), $view['amount_total'] . ' (' . $view['fiat_total'] . ')' );
	$coinvoy_line( __( 'Deposit address', 'coinvoy-checkout' ), $view['address'] );
	$coinvoy_line( __( 'Payment ID', 'coinvoy-checkout' ), $view['payment_id'] );
	$coinvoy_line( __( 'Received', 'coinvoy-checkout' ), $view['received'] );
	if ( ! $order->is_paid() ) {
		$coinvoy_line( __( 'Still due', 'coinvoy-checkout' ), $view['remaining'] );
		$coinvoy_line( __( 'Pay before', 'coinvoy-checkout' ), $view['deadline_text'] );
	}
	foreach ( $view['transactions'] as $coinvoy_tx ) {
		$coinvoy_line( $coinvoy_tx['pending'] ? __( 'Unconfirmed', 'coinvoy-checkout' ) : __( 'Transaction', 'coinvoy-checkout' ), trim( $coinvoy_tx['amount'] . ' ' . $coinvoy_tx['txid'] . ( $coinvoy_tx['url'] ? ' (' . $coinvoy_tx['url'] . ')' : '' ) ) );
	}
	$coinvoy_line( __( 'View the order', 'coinvoy-checkout' ), $order->get_edit_order_url() );
}

echo "----------------------------------------\n";
