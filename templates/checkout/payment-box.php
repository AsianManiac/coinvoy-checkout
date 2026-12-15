<?php
/**
 * Payment instructions on the order-received and view-order pages.
 *
 * Override by copying to yourtheme/woocommerce/checkout/payment-box.php.
 * Every value comes from Coinvoy_Payment::view() (filter: coinvoy_payment_view).
 *
 * @package CoinvoyCheckout
 *
 * @var WC_Order        $order
 * @var Coinvoy_Payment $payment
 * @var array           $view
 * @var string          $context thankyou | view-order
 * @var string          $message
 */

defined( 'ABSPATH' ) || exit;

$coinvoy_paid     = $order->is_paid() || Coinvoy_Payment::PAID === $view['state'];
$coinvoy_closed   = ! $coinvoy_paid && $order->has_status( array( 'cancelled', 'refunded', 'failed' ) );
$coinvoy_show_pay = ! $coinvoy_paid && ! $coinvoy_closed && $view['open'] && $view['address'];
$coinvoy_state    = $coinvoy_paid ? 'paid' : ( $coinvoy_closed ? 'closed' : $view['state'] );
$coinvoy_email    = $order->get_billing_email();
$coinvoy_partial  = Coinvoy_Payment::UNDERPAID === $view['state'] && $view['remaining'];
?>
<section class="coinvoy-pay coinvoy-pay--crypto is-<?php echo esc_attr( $coinvoy_state ); ?>"
	data-coinvoy-pay
	data-state="<?php echo esc_attr( $coinvoy_state ); ?>"
	data-fingerprint="<?php echo esc_attr( Coinvoy_Payment::fingerprint( $view ) ); ?>"
	data-deadline="<?php echo esc_attr( $coinvoy_show_pay ? (int) $view['deadline'] : 0 ); ?>"
	aria-labelledby="coinvoy-pay-title">

	<header class="coinvoy-pay__head">
		<?php if ( $view['coin_logo'] ) : ?>
			<img class="coinvoy-pay__logo" src="<?php echo esc_url( $view['coin_logo'] ); ?>" alt="" width="36" height="36" />
		<?php endif; ?>
		<div class="coinvoy-pay__heading">
			<h2 id="coinvoy-pay-title" class="coinvoy-pay__title">
				<?php $coinvoy_paid ? esc_html_e( 'Payment received', 'coinvoy-checkout' ) : esc_html_e( 'Complete your payment', 'coinvoy-checkout' ); ?>
			</h2>
			<span class="coinvoy-pay__sub"><?php echo esc_html( $view['coin_label'] ); ?> · <?php echo esc_html( $view['fiat_total'] ); ?></span>
		</div>
		<span class="coinvoy-pill coinvoy-pill--<?php echo esc_attr( $coinvoy_state ); ?>" data-coinvoy-pill>
			<span class="coinvoy-pill__dot" aria-hidden="true"></span>
			<span data-coinvoy-pill-text><?php echo esc_html( $coinvoy_closed ? wc_get_order_status_name( $order->get_status() ) : $view['state_label'] ); ?></span>
		</span>
	</header>

	<?php if ( $view['progress'] > 0 && ! $coinvoy_paid ) : ?>
		<div class="coinvoy-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $view['progress'] ); ?>" aria-label="<?php esc_attr_e( 'Received so far', 'coinvoy-checkout' ); ?>">
			<span style="width:<?php echo esc_attr( $view['progress'] ); ?>%"></span>
		</div>
		<p class="coinvoy-progress__text">
			<?php
			/* translators: 1: amount received, 2: amount requested */
			echo esc_html( sprintf( __( '%1$s of %2$s received', 'coinvoy-checkout' ), $view['received'], $view['amount_total'] ) );
			?>
		</p>
	<?php endif; ?>

	<?php if ( $coinvoy_show_pay ) : ?>
		<div class="coinvoy-pay__body">
			<?php if ( $view['qr'] ) : ?>
				<figure class="coinvoy-pay__qr">
					<div class="coinvoy-qr-tabs" role="tablist">
						<button type="button" role="tab" class="coinvoy-qr-tab" aria-selected="true" data-coinvoy-qr-tab="<?php echo esc_url( $view['qr'] ); ?>"><?php esc_html_e( 'With amount', 'coinvoy-checkout' ); ?></button>
						<button type="button" role="tab" class="coinvoy-qr-tab" aria-selected="false" data-coinvoy-qr-tab="<?php echo esc_url( $view['qr_address'] ); ?>"><?php esc_html_e( 'Address only', 'coinvoy-checkout' ); ?></button>
					</div>
					<img src="<?php echo esc_url( $view['qr'] ); ?>" width="200" height="200" data-coinvoy-qr alt="<?php echo esc_attr( sprintf( /* translators: %s: coin */ __( 'QR code to pay with %s', 'coinvoy-checkout' ), $view['coin_label'] ) ); ?>" />
					<figcaption><?php esc_html_e( 'Scan with your wallet app. If it fills in a different amount, use "Address only" and type the amount.', 'coinvoy-checkout' ); ?></figcaption>
				</figure>
			<?php endif; ?>

			<div class="coinvoy-pay__fields">
				<div class="coinvoy-field">
					<span class="coinvoy-field__label">
						<?php echo esc_html( $coinvoy_partial ? __( 'Amount still to send', 'coinvoy-checkout' ) : __( 'Amount to send', 'coinvoy-checkout' ) ); ?>
					</span>
					<div class="coinvoy-copy">
						<code class="coinvoy-copy__value coinvoy-amount" data-coinvoy-copy-value><?php echo esc_html( $view['amount_plain'] ); ?></code>
						<span class="coinvoy-unit"><?php echo esc_html( $view['unit'] ); ?></span>
						<button type="button" class="coinvoy-copy__btn" data-coinvoy-copy aria-label="<?php esc_attr_e( 'Copy amount', 'coinvoy-checkout' ); ?>"><?php esc_html_e( 'Copy', 'coinvoy-checkout' ); ?></button>
					</div>
					<span class="coinvoy-field__hint">
						<?php
						echo esc_html(
							$coinvoy_partial
								/* translators: 1: received so far, 2: order total */
								? sprintf( __( 'Received so far %1$s · order total %2$s', 'coinvoy-checkout' ), $view['received'], $view['fiat_total'] )
								/* translators: %s: order total such as $49.90 */
								: sprintf( __( 'Order total %s. Send the exact amount in one transaction.', 'coinvoy-checkout' ), $view['fiat_total'] )
						);
						?>
					</span>
				</div>

				<div class="coinvoy-field">
					<span class="coinvoy-field__label">
						<?php
						/* translators: %s: network such as Polygon */
						echo esc_html( sprintf( __( 'Payment address (%s)', 'coinvoy-checkout' ), $view['network'] ) );
						?>
					</span>
					<div class="coinvoy-copy">
						<code class="coinvoy-copy__value coinvoy-address" data-coinvoy-copy-value><?php echo esc_html( $view['address'] ); ?></code>
						<button type="button" class="coinvoy-copy__btn" data-coinvoy-copy aria-label="<?php esc_attr_e( 'Copy address', 'coinvoy-checkout' ); ?>"><?php esc_html_e( 'Copy', 'coinvoy-checkout' ); ?></button>
					</div>
					<span class="coinvoy-field__hint">
						<?php
						if ( ! empty( $view['bitcoin'] ) ) {
							esc_html_e( 'An address of the shop’s own Bitcoin wallet, used for this order only. Send Bitcoin (BTC) on the Bitcoin network only.', 'coinvoy-checkout' );
						} else {
							esc_html_e( 'A one-time address for this order. The payment is forwarded to the shop automatically.', 'coinvoy-checkout' );
						}
						?>
					</span>
				</div>

				<?php if ( $view['contract'] ) : ?>
					<details class="coinvoy-field coinvoy-field--minor">
						<summary class="coinvoy-field__label"><?php echo esc_html( sprintf( /* translators: %s: ticker */ __( '%s token contract', 'coinvoy-checkout' ), $view['unit'] ) ); ?></summary>
						<div class="coinvoy-copy">
							<code class="coinvoy-copy__value" data-coinvoy-copy-value><?php echo esc_html( $view['contract'] ); ?></code>
							<button type="button" class="coinvoy-copy__btn" data-coinvoy-copy><?php esc_html_e( 'Copy', 'coinvoy-checkout' ); ?></button>
						</div>
					</details>
				<?php endif; ?>

				<?php if ( $view['wallet_uri'] ) : ?>
					<a class="button alt coinvoy-pay__button coinvoy-pay__wallet" href="<?php echo esc_attr( $view['wallet_uri'] ); ?>"><?php esc_html_e( 'Open in wallet app', 'coinvoy-checkout' ); ?></a>
				<?php endif; ?>

				<p class="coinvoy-warning" role="note">
					<?php
					printf(
						/* translators: 1: ticker such as USDT, 2: network such as Polygon */
						esc_html__( 'Send only %1$s on the %2$s network. Other coins or networks cannot be recovered.', 'coinvoy-checkout' ),
						'<strong>' . esc_html( $view['unit'] ) . '</strong>',
						'<strong>' . esc_html( $view['network'] ) . '</strong>'
					);
					?>
				</p>
			</div>
		</div>
	<?php endif; ?>

	<div class="coinvoy-pay__status" data-coinvoy-status role="status" aria-live="polite">
		<?php if ( $coinvoy_paid ) : ?>
			<svg class="coinvoy-check" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="currentColor" d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z"/></svg>
		<?php elseif ( $coinvoy_show_pay ) : ?>
			<span class="coinvoy-spinner" aria-hidden="true"></span>
		<?php endif; ?>
		<span data-coinvoy-message><?php echo esc_html( $message ); ?></span>
	</div>

	<?php if ( $view['transactions'] ) : ?>
		<ul class="coinvoy-txs">
			<?php foreach ( $view['transactions'] as $coinvoy_tx ) : ?>
				<li class="coinvoy-tx">
					<span><?php echo esc_html( $coinvoy_tx['amount'] ); ?><?php echo $coinvoy_tx['pending'] ? ' · ' . esc_html__( 'confirming', 'coinvoy-checkout' ) : ''; ?></span>
					<?php if ( $coinvoy_tx['url'] ) : ?>
						<a href="<?php echo esc_url( $coinvoy_tx['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?></a>
					<?php else : ?>
						<code><?php echo esc_html( Coinvoy_Payment::short( $coinvoy_tx['txid'] ) ); ?></code>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $coinvoy_show_pay ) : ?>
		<footer class="coinvoy-pay__foot">
			<span class="coinvoy-countdown" data-coinvoy-countdown hidden></span>
			<?php if ( 'yes' === Coinvoy_Settings::get( 'status_checks' ) ) : ?>
				<button type="button" class="coinvoy-link-button" data-coinvoy-check><?php esc_html_e( 'I have paid — check now', 'coinvoy-checkout' ); ?></button>
			<?php endif; ?>
			<?php if ( $view['pay_again_url'] && Coinvoy_Payment::AWAITING === $view['state'] ) : ?>
				<a class="coinvoy-link-button" href="<?php echo esc_url( $view['pay_again_url'] ); ?>"><?php esc_html_e( 'Pay with a different coin', 'coinvoy-checkout' ); ?></a>
			<?php endif; ?>
		</footer>
		<?php if ( $coinvoy_email && 'thankyou' === $context ) : ?>
			<p class="coinvoy-pay__note">
				<?php
				/* translators: %s: customer email address */
				echo esc_html( sprintf( __( 'We have also emailed these payment details to %s.', 'coinvoy-checkout' ), $coinvoy_email ) );
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</section>
