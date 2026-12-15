<?php
/**
 * The "Coinvoy payment" box on the order screen.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order screen panel and its AJAX status check.
 */
final class Coinvoy_Order_Admin {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 30, 2 );
		add_action( 'wp_ajax_coinvoy_check_order', array( __CLASS__, 'ajax_check' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Add the box on classic and HPOS order screens.
	 *
	 * @param string           $screen_id Screen.
	 * @param WP_Post|WC_Order $object    Post or order.
	 */
	public static function add_box( $screen_id, $object = null ) {
		$order = $object instanceof WC_Order ? $object : ( $object instanceof WP_Post ? wc_get_order( $object->ID ) : null );
		if ( ! $order || ! Coinvoy_Payment::from( $order ) ) {
			return;
		}
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'coinvoy-payment', __( 'Coinvoy payment', 'coinvoy-checkout' ), array( __CLASS__, 'render' ), $screen, 'normal', 'high' );
	}

	/**
	 * Styles and script on order screens.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'shop_order', function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : '' );
		if ( $screen && in_array( $screen->id, $ids, true ) ) {
			wp_enqueue_style( 'coinvoy-admin' );
			wp_enqueue_script( 'coinvoy-admin' );
		}
	}

	/**
	 * Box content.
	 *
	 * @param WP_Post|WC_Order $object Post or order.
	 */
	public static function render( $object ) {
		$order   = $object instanceof WC_Order ? $object : wc_get_order( $object->ID );
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $payment ) {
			return;
		}
		$view  = $payment->view();
		$quote = $payment->quote();
		?>
		<div class="coinvoy-order" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>">
			<div class="coinvoy-order__head">
				<span class="coinvoy-badge coinvoy-badge--<?php echo esc_attr( self::badge( $view['state'] ) ); ?>"><?php echo esc_html( $view['state_label'] ); ?></span>
				<?php if ( $view['reason'] && Coinvoy_Payment::PAID !== $view['state'] ) : ?>
					<span class="coinvoy-order__reason"><?php echo esc_html( ucfirst( Coinvoy_Processor::reason_text( $view['reason'] ) ) ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( ! $quote ) : ?>
				<p><?php esc_html_e( 'No payment address was issued for this order yet.', 'coinvoy-checkout' ); ?></p>
			<?php else : ?>
				<?php
				$summary  = $payment->summary();
				$fees     = ! empty( $summary['fees'] ) ? $summary['fees'] : ( isset( $quote['fees'] ) ? $quote['fees'] : array() );
				$settles  = ! empty( $summary['settlements'] ) ? $summary['settlements'] : array();
				$fee_bps  = isset( $fees['platform_bps'] ) ? (int) $fees['platform_bps'] : ( isset( $quote['fee_bps'] ) ? (int) $quote['fee_bps'] : 0 );
				?>
				<table class="coinvoy-order__table">
					<tr>
						<th><?php esc_html_e( 'Coin', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['coin_label'] ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Requested', 'coinvoy-checkout' ); ?></th>
						<td><?php echo esc_html( $view['amount_total'] . ' (' . $view['fiat_total'] . ')' ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Deposit address', 'coinvoy-checkout' ); ?></th>
						<td><code class="coinvoy-break"><?php echo esc_html( $view['address'] ); ?></code>
							<br /><span class="coinvoy-muted"><?php esc_html_e( 'One-time address; checked on this site to pay only your wallets below.', 'coinvoy-checkout' ); ?></span></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Pays out to', 'coinvoy-checkout' ); ?></th>
						<td>
							<?php foreach ( (array) $quote['payees'] as $payee ) : ?>
								<code class="coinvoy-break"><?php echo esc_html( $payee['address'] ); ?></code>
								<?php echo count( $quote['payees'] ) > 1 ? esc_html( ' · ' . rtrim( rtrim( number_format( (float) $payee['share'], 2, '.', '' ), '0' ), '.' ) . '%' ) : ''; ?><br />
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Fees', 'coinvoy-checkout' ); ?></th>
						<td>
							<?php
							$parts = array();
							/* translators: %s: percentage */
							$parts[] = sprintf( __( 'service %s%%', 'coinvoy-checkout' ), rtrim( rtrim( number_format( $fee_bps / 100, 2, '.', '' ), '0' ), '.' ) );
							if ( ! empty( $fees['network_fee'] ) && (float) $fees['network_fee'] > 0 ) {
								/* translators: %s: amount */
								$parts[] = sprintf( __( 'network %s', 'coinvoy-checkout' ), Coinvoy_Coins::format( $fees['network_fee'], $view['coin'] ) );
							}
							$parts[] = ( isset( $fees['paid_by'] ) && 'customer' === $fees['paid_by'] ) ? __( 'paid by the customer', 'coinvoy-checkout' ) : __( 'deducted from the payout', 'coinvoy-checkout' );
							echo esc_html( implode( ' · ', $parts ) );
							?>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Payment ID', 'coinvoy-checkout' ); ?></th>
						<td><code><?php echo esc_html( $view['payment_id'] ); ?></code></td>
					</tr>
					<?php if ( $view['received'] ) : ?>
						<tr>
							<th><?php esc_html_e( 'Received', 'coinvoy-checkout' ); ?></th>
							<td><strong><?php echo esc_html( $view['received'] ); ?></strong><?php echo $view['remaining'] && ! $order->is_paid() ? ' · ' . esc_html__( 'still due', 'coinvoy-checkout' ) . ' ' . esc_html( $view['remaining'] ) : ''; ?></td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $settles as $settle ) : ?>
						<tr>
							<th><?php esc_html_e( 'Paid out', 'coinvoy-checkout' ); ?></th>
							<td>
								<strong><?php echo esc_html( Coinvoy_Coins::format( $settle['merchant_amount'], $view['coin'] ) ); ?></strong>
								<span class="coinvoy-muted">
									<?php
									/* translators: 1: gross, 2: service fee, 3: network fee */
									echo esc_html( sprintf( __( 'of %1$s (service %2$s, network %3$s)', 'coinvoy-checkout' ), Coinvoy_Coins::format( $settle['gross'], $view['coin'], false ), Coinvoy_Coins::format( $settle['platform_fee'], $view['coin'], false ), Coinvoy_Coins::format( $settle['network_fee'], $view['coin'], false ) ) );
									?>
								</span>
								<?php if ( ! empty( $settle['url'] ) ) : ?>
									· <a href="<?php echo esc_url( $settle['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Coinvoy_Payment::short( $settle['txid'] ) ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( $view['deadline_text'] && ! $order->is_paid() ) : ?>
						<tr>
							<th><?php esc_html_e( 'Pay before', 'coinvoy-checkout' ); ?></th>
							<td><?php echo esc_html( $view['deadline_text'] ); ?></td>
						</tr>
					<?php endif; ?>
				</table>

				<?php if ( $view['transactions'] ) : ?>
					<h4><?php esc_html_e( 'Transactions', 'coinvoy-checkout' ); ?></h4>
					<table class="widefat striped coinvoy-order__txs">
						<thead><tr><th><?php esc_html_e( 'Amount', 'coinvoy-checkout' ); ?></th><th><?php esc_html_e( 'Transaction', 'coinvoy-checkout' ); ?></th><th><?php esc_html_e( 'When', 'coinvoy-checkout' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $view['transactions'] as $tx ) : ?>
							<tr>
								<td><?php echo esc_html( $tx['amount'] ); ?><?php echo $tx['pending'] ? ' <span class="coinvoy-badge coinvoy-badge--warn">' . esc_html__( 'unconfirmed', 'coinvoy-checkout' ) . '</span>' : ''; ?></td>
								<td class="coinvoy-break">
									<?php if ( $tx['url'] ) : ?>
										<a href="<?php echo esc_url( $tx['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( Coinvoy_Payment::short( $tx['txid'] ) ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $tx['txid'] ? $tx['txid'] : '—' ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo $tx['at'] ? esc_html( Coinvoy_Payment::format_time( $tx['at'] ) ) : '—'; ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>

			<div class="coinvoy-order__actions">
				<?php if ( ! $order->is_paid() && $quote ) : ?>
					<button type="button" class="button" data-coinvoy-check-order data-nonce="<?php echo esc_attr( wp_create_nonce( 'coinvoy_check_order_' . $order->get_id() ) ); ?>"><?php esc_html_e( 'Check payment status now', 'coinvoy-checkout' ); ?></button>
					<span class="coinvoy-order__result" data-coinvoy-check-result></span>
				<?php endif; ?>
				<span class="coinvoy-muted"><?php esc_html_e( 'Resend emails from "Order actions" on the right.', 'coinvoy-checkout' ); ?></span>
			</div>

			<?php
			$emails = array_reverse( $payment->emails() );
			$events = array_reverse( $payment->events() );
			if ( $emails || $events ) :
				?>
				<details class="coinvoy-order__history">
					<summary><?php esc_html_e( 'Emails and payment history', 'coinvoy-checkout' ); ?></summary>
					<?php if ( $emails ) : ?>
						<h4><?php esc_html_e( 'Emails sent', 'coinvoy-checkout' ); ?></h4>
						<ul>
							<?php
							foreach ( $emails as $row ) :
								$email = Coinvoy_Emails::get( $row['id'] );
								?>
								<li><?php echo esc_html( Coinvoy_Payment::format_time( $row['at'] ) . ' — ' . ( $email ? $email->get_title() : $row['id'] ) . ' → ' . $row['to'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( $events ) : ?>
						<h4><?php esc_html_e( 'Events', 'coinvoy-checkout' ); ?></h4>
						<ul class="coinvoy-order__events">
							<?php foreach ( array_slice( $events, 0, 30 ) as $event ) : ?>
								<li><span class="coinvoy-muted"><?php echo esc_html( Coinvoy_Payment::format_time( $event['at'] ) ); ?></span> <code><?php echo esc_html( $event['type'] ); ?></code> <?php echo esc_html( $event['message'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Badge colour for a state.
	 *
	 * @param string $state State.
	 * @return string
	 */
	private static function badge( $state ) {
		switch ( $state ) {
			case Coinvoy_Payment::PAID:
				return 'ok';
			case Coinvoy_Payment::REVIEW:
			case Coinvoy_Payment::EXPIRED:
				return 'bad';
			case Coinvoy_Payment::UNDERPAID:
			case Coinvoy_Payment::DETECTED:
				return 'warn';
			default:
				return 'off';
		}
	}

	/**
	 * AJAX: ask Coinvoy now.
	 */
	public static function ajax_check() {
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		check_ajax_referer( 'coinvoy_check_order_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders', $order_id ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'coinvoy-checkout' ) ), 403 );
		}

		$outcome = Coinvoy_Scheduler::check_payment( $order_id );
		$order   = wc_get_order( $order_id );

		$messages = array(
			''                         => __( 'Coinvoy has no payment for this order yet.', 'coinvoy-checkout' ),
			Coinvoy_Processor::PAID         => __( 'Payment found and confirmed. Reloading…', 'coinvoy-checkout' ),
			Coinvoy_Processor::UNDERPAID    => __( 'A partial payment was found. Reloading…', 'coinvoy-checkout' ),
			Coinvoy_Processor::REVIEW       => __( 'A payment was found but needs review. Reloading…', 'coinvoy-checkout' ),
			Coinvoy_Processor::DUPLICATE    => __( 'Nothing new: this payment was already recorded.', 'coinvoy-checkout' ),
			Coinvoy_Processor::IGNORED      => __( 'Nothing new to record.', 'coinvoy-checkout' ),
			Coinvoy_Processor::ALREADY_PAID => __( 'The order is already paid.', 'coinvoy-checkout' ),
			Coinvoy_Processor::BUSY         => __( 'A callback is being processed right now. Try again in a moment.', 'coinvoy-checkout' ),
			Coinvoy_Processor::DETECTED     => __( 'A payment is on its way and being confirmed. Reloading…', 'coinvoy-checkout' ),
			Coinvoy_Processor::UPDATED      => __( 'Nothing new: still waiting for the payment.', 'coinvoy-checkout' ),
			Coinvoy_Processor::EXPIRED      => __( 'The payment window has ended without payment.', 'coinvoy-checkout' ),
			Coinvoy_Processor::REFUSED      => __( 'The gateway answered with terms this site does not accept. See WooCommerce → Status → Logs.', 'coinvoy-checkout' ),
		);

		wp_send_json_success(
			array(
				'outcome' => $outcome,
				'reload'  => in_array( $outcome, array( Coinvoy_Processor::PAID, Coinvoy_Processor::UNDERPAID, Coinvoy_Processor::REVIEW, Coinvoy_Processor::DETECTED, Coinvoy_Processor::EXPIRED ), true ),
				'message' => isset( $messages[ $outcome ] ) ? $messages[ $outcome ] : $outcome,
				'status'  => $order ? $order->get_status() : '',
			)
		);
	}
}
