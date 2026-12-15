<?php
/**
 * Coinvoy payment box inside emails (HTML). Table layout for email clients.
 *
 * Override by copying to yourtheme/woocommerce/emails/coinvoy-payment-box.php.
 *
 * @package CoinvoyCheckout
 *
 * @var WC_Order        $order
 * @var Coinvoy_Payment $payment
 * @var array           $view
 * @var string          $box     instructions | remaining | receipt | admin.
 * @var array           $context
 * @var bool            $sent_to_admin
 * @var Coinvoy_Email   $email
 */

defined( 'ABSPATH' ) || exit;

$coinvoy_paid = $order->is_paid();

// Nothing left to pay: an instructions email for a paid order shows the receipt instead.
if ( in_array( $box, array( 'instructions', 'remaining' ), true ) && $coinvoy_paid ) {
	$box = 'receipt';
}
?>
<table class="coinvoy-box" cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
	<tr>
		<td class="coinvoy-box__inner">

		<?php if ( 'instructions' === $box || 'remaining' === $box ) : ?>

			<h2 class="coinvoy-box__title">
				<?php echo esc_html( 'remaining' === $box ? __( 'Send the rest', 'coinvoy-checkout' ) : __( 'How to pay', 'coinvoy-checkout' ) ); ?>
			</h2>

			<?php
			$coinvoy_amount = 'remaining' === $box && $view['remaining'] ? $view['remaining'] : $view['amount'];
			// Embedded as an attachment where possible: many mail apps hide remote images.
			$coinvoy_qr_png = $view['qr'] ? Coinvoy_Payment::qr_png( $view['qr'] ) : '';
			if ( $view['qr'] ) :
				?>
				<p class="coinvoy-box__qr">
					<?php if ( $coinvoy_qr_png ) : ?>
						<img src="data:image/png;base64,<?php echo esc_attr( $coinvoy_qr_png ); ?>" width="168" height="168" alt="<?php esc_attr_e( 'QR code to pay', 'coinvoy-checkout' ); ?>" data-coinvoy-embed="qr" />
					<?php else : ?>
						<img src="<?php echo esc_url( $view['qr'] ); ?>" width="168" height="168" alt="<?php esc_attr_e( 'QR code to pay', 'coinvoy-checkout' ); ?>" />
					<?php endif; ?>
				</p>
			<?php endif; ?>

			<table class="coinvoy-box__rows" cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( 'remaining' === $box ? __( 'Amount still to send', 'coinvoy-checkout' ) : __( 'Amount to send', 'coinvoy-checkout' ) ); ?></th>
					<td class="coinvoy-box__big"><?php echo esc_html( $coinvoy_amount ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Coin', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['coin_label'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Address', 'coinvoy-checkout' ); ?></th>
					<td class="coinvoy-box__mono"><?php echo esc_html( $view['address'] ); ?></td>
				</tr>
				<?php if ( $view['contract'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Token contract', 'coinvoy-checkout' ); ?></th>
						<td class="coinvoy-box__mono coinvoy-box__small"><?php echo esc_html( $view['contract'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( $view['deadline_text'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pay before', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['deadline_text'] ); ?></td>
					</tr>
				<?php endif; ?>
			</table>

			<p class="coinvoy-box__warning">
				<?php
				printf(
					/* translators: 1: ticker, 2: network */
					esc_html__( 'Send only %1$s on the %2$s network. Other coins or networks cannot be recovered. If your wallet charges a fee, make sure the full amount arrives.', 'coinvoy-checkout' ),
					'<strong>' . esc_html( $view['unit'] ) . '</strong>',
					'<strong>' . esc_html( $view['network'] ) . '</strong>'
				);
				?>
			</p>

			<p class="coinvoy-box__cta"><a class="coinvoy-button" href="<?php echo esc_url( $view['page_url'] ); ?>"><?php esc_html_e( 'Open the payment page', 'coinvoy-checkout' ); ?></a></p>
			<p class="coinvoy-box__small"><?php esc_html_e( 'The payment page has copy buttons, an "open in wallet" button, and updates by itself when your payment arrives.', 'coinvoy-checkout' ); ?></p>

		<?php elseif ( 'receipt' === $box ) : ?>

			<h2 class="coinvoy-box__title"><?php esc_html_e( 'Payment receipt', 'coinvoy-checkout' ); ?></h2>
			<table class="coinvoy-box__rows" cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Amount received', 'coinvoy-checkout' ); ?></th>
					<td class="coinvoy-box__big"><?php echo esc_html( $view['received'] ? $view['received'] : $view['fiat_total'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Paid with', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['coin_label'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Order total', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['fiat_total'] ); ?></td>
				</tr>
				<?php if ( $order->get_date_paid() ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Paid on', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( wc_format_datetime( $order->get_date_paid(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
					</tr>
				<?php endif; ?>
				<?php
				foreach ( $view['transactions'] as $coinvoy_tx ) :
					if ( $coinvoy_tx['pending'] || '' === $coinvoy_tx['txid'] ) {
						continue;
					}
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Transaction', 'coinvoy-checkout' ); ?></th>
						<td class="coinvoy-box__mono">
							<?php if ( $coinvoy_tx['url'] ) : ?>
								<a href="<?php echo esc_url( $coinvoy_tx['url'] ); ?>"><?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?></a>
							<?php else : ?>
								<?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

		<?php elseif ( 'admin' === $box ) : ?>

			<h2 class="coinvoy-box__title"><?php esc_html_e( 'Coinvoy payment', 'coinvoy-checkout' ); ?></h2>
			<table class="coinvoy-box__rows" cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'coinvoy-checkout' ); ?></th>
					<td><strong><?php echo esc_html( $view['state_label'] ); ?></strong></td>
				</tr>
				<?php if ( ! empty( $context['reason'] ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Problem', 'coinvoy-checkout' ); ?></th>
						<td class="coinvoy-box__alert"><?php echo esc_html( ucfirst( Coinvoy_Processor::reason_text( $context['reason'] ) ) ); ?></td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Coin', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['coin_label'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Requested', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['amount_total'] . ' (' . $view['fiat_total'] . ')' ); ?></td>
				</tr>
				<?php if ( $view['address'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Deposit address', 'coinvoy-checkout' ); ?></th>
						<td class="coinvoy-box__mono"><?php echo esc_html( $view['address'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( $view['payment_id'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Payment ID', 'coinvoy-checkout' ); ?></th>
						<td class="coinvoy-box__mono"><?php echo esc_html( $view['payment_id'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( $view['received'] ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Received', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['received'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( $view['remaining'] && ! $coinvoy_paid ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Still due', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['remaining'] ); ?></td>
					</tr>
				<?php endif; ?>
				<?php if ( $view['deadline_text'] && ! $coinvoy_paid ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pay before', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['deadline_text'] ); ?></td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Payout', 'coinvoy-checkout' ); ?></th>
					<td><?php echo esc_html( $view['settled'] ? __( 'Forwarded to your wallet', 'coinvoy-checkout' ) : __( 'Forwarded automatically once confirmed', 'coinvoy-checkout' ) ); ?></td>
				</tr>
				<?php foreach ( $view['transactions'] as $coinvoy_tx ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $coinvoy_tx['pending'] ? __( 'Unconfirmed', 'coinvoy-checkout' ) : __( 'Transaction', 'coinvoy-checkout' ) ); ?></th>
						<td class="coinvoy-box__mono">
							<?php echo esc_html( $coinvoy_tx['amount'] ); ?>
							<?php if ( $coinvoy_tx['txid'] ) : ?>
								&middot;
								<?php if ( $coinvoy_tx['url'] ) : ?>
									<a href="<?php echo esc_url( $coinvoy_tx['url'] ); ?>"><?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?></a>
								<?php else : ?>
									<?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p class="coinvoy-box__cta"><a class="coinvoy-button" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'View the order', 'coinvoy-checkout' ); ?></a></p>

		<?php endif; ?>

		</td>
	</tr>
</table>
