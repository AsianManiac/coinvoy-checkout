<?php
/**
 * Coinvoy payment data stored on a WooCommerce order.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the order meta this plugin keeps for one order.
 *
 * Changes are made on the order object; call save() (or $order->save()) to persist.
 */
final class Coinvoy_Payment {

	const CRYPTO = 'coinvoy';

	// Meta keys.
	const M_PAYMENT_ID = '_coinvoy_payment_id'; // Every pay_… id issued for the order (one row each).
	const M_QUOTES   = '_coinvoy_quotes';
	const M_TXS      = '_coinvoy_transactions';
	const M_LOG      = '_coinvoy_log';
	const M_STATE    = '_coinvoy_state';
	const M_SUMMARY  = '_coinvoy_summary';
	const M_DEADLINE = '_coinvoy_deadline';
	const M_EMAILS   = '_coinvoy_emails';
	const M_SKIP     = '_coinvoy_skip_core_emails';
	const M_FLAGS    = '_coinvoy_flags';

	// States.
	const AWAITING  = 'awaiting';  // Address/link issued, nothing seen yet.
	const DETECTED  = 'detected';  // Unconfirmed transaction seen.
	const PAID      = 'paid';      // Confirmed and enough.
	const UNDERPAID = 'underpaid'; // Confirmed but short; customer can top up.
	const REVIEW    = 'review';    // Needs a person (money on an old address, refused terms...).
	const EXPIRED   = 'expired';   // Window ended unpaid.

	/**
	 * The order.
	 *
	 * @var WC_Order
	 */
	public $order;

	/**
	 * Constructor.
	 *
	 * @param WC_Order $order Order.
	 */
	public function __construct( WC_Order $order ) {
		$this->order = $order;
	}

	/**
	 * Payment for an order paid (or being paid) with one of our gateways.
	 *
	 * @param WC_Order|int|null $order Order or id.
	 * @return self|null
	 */
	public static function from( $order ) {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order instanceof WC_Order || ! self::is_ours( $order ) ) {
			return null;
		}
		return new self( $order );
	}

	/**
	 * Whether the order uses one of our gateways (or did, before a gateway switch).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_ours( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		return self::CRYPTO === $order->get_payment_method();
	}

	/**
	 * Always "crypto" (kept for templates that check it).
	 *
	 * @return string
	 */
	public function method() {
		return 'crypto';
	}

	/* --------------------------------------------------------------------
	 * Callback URL
	 * ----------------------------------------------------------------- */

	/**
	 * The webhook URL sent with every payment. One URL for the whole shop: each event is
	 * signed by the gateway, so no per-order secret is needed.
	 *
	 * @return string
	 */
	public static function callback_url() {
		return rest_url( 'coinvoy/v1/webhook' );
	}

	/**
	 * The order this gateway payment belongs to.
	 *
	 * @param string $payment_id pay_… id.
	 * @return WC_Order|null
	 */
	public static function order_for_payment( $payment_id ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => self::M_PAYMENT_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => (string) $payment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'return'     => 'objects',
			)
		);
		return $orders ? $orders[0] : null;
	}

	/* --------------------------------------------------------------------
	 * Quotes: one per address / payment link handed to the customer
	 * ----------------------------------------------------------------- */

	/**
	 * All quotes, oldest first.
	 *
	 * @return array[]
	 */
	public function quotes() {
		$quotes = $this->order->get_meta( self::M_QUOTES );
		return is_array( $quotes ) ? array_values( $quotes ) : array();
	}

	/**
	 * The newest quote, or null.
	 *
	 * @return array|null
	 */
	public function quote() {
		$quotes = $this->quotes();
		return $quotes ? end( $quotes ) : null;
	}

	/**
	 * Add a quote (keeps the last 10).
	 *
	 * @param array $quote Quote.
	 */
	public function add_quote( array $quote ) {
		$quotes   = $this->quotes();
		$quotes[] = $quote;
		$this->order->update_meta_data( self::M_QUOTES, array_slice( $quotes, -10 ) );
	}

	/**
	 * Replace the newest quote (used to refresh amounts on a reused address).
	 *
	 * @param array $quote Quote.
	 */
	public function replace_last_quote( array $quote ) {
		$quotes = $this->quotes();
		if ( $quotes ) {
			$quotes[ count( $quotes ) - 1 ] = $quote;
		} else {
			$quotes[] = $quote;
		}
		$this->order->update_meta_data( self::M_QUOTES, $quotes );
	}

	/**
	 * Newest quote (gateway payment) for a coin.
	 *
	 * @param string $coin Coin id.
	 * @return array|null
	 */
	public function quote_for( $coin ) {
		$coin = Coinvoy_Coins::id( $coin );
		foreach ( array_reverse( $this->quotes() ) as $quote ) {
			if ( $quote['coin'] === $coin ) {
				return $quote;
			}
		}
		return null;
	}

	/**
	 * Newest quote for a gateway payment id.
	 *
	 * @param string $payment_id pay_… id.
	 * @return array|null
	 */
	public function quote_by_id( $payment_id ) {
		foreach ( array_reverse( $this->quotes() ) as $quote ) {
			if ( isset( $quote['payment_id'] ) && $quote['payment_id'] === $payment_id ) {
				return $quote;
			}
		}
		return null;
	}

	/* --------------------------------------------------------------------
	 * Transactions reported by Coinvoy
	 * ----------------------------------------------------------------- */

	/**
	 * Transactions keyed by txid (or a synthetic key).
	 *
	 * @return array<string,array>
	 */
	public function transactions() {
		$txs = $this->order->get_meta( self::M_TXS );
		return is_array( $txs ) ? $txs : array();
	}

	/**
	 * Store a transaction.
	 *
	 * @param string $key Key.
	 * @param array  $tx  Data.
	 */
	public function put_transaction( $key, array $tx ) {
		$txs         = $this->transactions();
		$txs[ $key ] = $tx;
		$this->order->update_meta_data( self::M_TXS, $txs );
	}

	/**
	 * Drop a transaction (an unconfirmed one replaced by its confirmation).
	 *
	 * @param string $key Key.
	 */
	public function forget_transaction( $key ) {
		$txs = $this->transactions();
		unset( $txs[ $key ] );
		$this->order->update_meta_data( self::M_TXS, $txs );
	}

	/**
	 * Confirmed transactions that count towards the order (not unconfirmed, not
	 * rejected because the payout went elsewhere).
	 *
	 * @return array<string,array>
	 */
	public function confirmed() {
		return array_filter(
			$this->transactions(),
			static function ( $tx ) {
				return empty( $tx['pending'] ) && empty( $tx['rejected'] );
			}
		);
	}

	/* --------------------------------------------------------------------
	 * State, summary, deadline
	 * ----------------------------------------------------------------- */

	/**
	 * Current state.
	 *
	 * @return string
	 */
	public function state() {
		$state = (string) $this->order->get_meta( self::M_STATE );
		return '' === $state ? self::AWAITING : $state;
	}

	/**
	 * Set the state.
	 *
	 * @param string $state State.
	 */
	public function set_state( $state ) {
		$this->order->update_meta_data( self::M_STATE, $state );
	}

	/**
	 * Translated state label.
	 *
	 * @param string|null $state State (current if null).
	 * @return string
	 */
	public function state_label( $state = null ) {
		$labels = array(
			self::AWAITING  => __( 'Waiting for payment', 'coinvoy-checkout' ),
			self::DETECTED  => __( 'Payment detected, confirming', 'coinvoy-checkout' ),
			self::PAID      => __( 'Paid', 'coinvoy-checkout' ),
			self::UNDERPAID => __( 'Partly paid', 'coinvoy-checkout' ),
			self::REVIEW    => __( 'Needs review', 'coinvoy-checkout' ),
			self::EXPIRED   => __( 'Expired', 'coinvoy-checkout' ),
		);
		$state  = null === $state ? $this->state() : $state;
		return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
	}

	/**
	 * Received / required / remaining figures from the last check.
	 *
	 * @return array
	 */
	public function summary() {
		$summary = $this->order->get_meta( self::M_SUMMARY );
		return is_array( $summary ) ? $summary : array();
	}

	/**
	 * Store the figures.
	 *
	 * @param array $summary Summary.
	 */
	public function set_summary( array $summary ) {
		$this->order->update_meta_data( self::M_SUMMARY, $summary );
	}

	/**
	 * Unix time the payment window ends (0 = not set).
	 *
	 * @return int
	 */
	public function deadline() {
		return (int) $this->order->get_meta( self::M_DEADLINE );
	}

	/**
	 * Set the deadline.
	 *
	 * @param int $timestamp Unix time.
	 */
	public function set_deadline( $timestamp ) {
		$this->order->update_meta_data( self::M_DEADLINE, (int) $timestamp );
	}

	/* --------------------------------------------------------------------
	 * Flags, event log, email log
	 * ----------------------------------------------------------------- */

	/**
	 * Whether a one-time flag is set.
	 *
	 * @param string $name Flag.
	 * @return bool
	 */
	public function has_flag( $name ) {
		$flags = $this->order->get_meta( self::M_FLAGS );
		return is_array( $flags ) && ! empty( $flags[ $name ] );
	}

	/**
	 * Set a one-time flag.
	 *
	 * @param string $name Flag.
	 */
	public function set_flag( $name ) {
		$flags          = $this->order->get_meta( self::M_FLAGS );
		$flags          = is_array( $flags ) ? $flags : array();
		$flags[ $name ] = time();
		$this->order->update_meta_data( self::M_FLAGS, $flags );
	}

	/**
	 * Add to the event log (last 60 kept).
	 *
	 * @param string $type    Short type: callback, status, email, quote, error...
	 * @param string $message Text.
	 * @param array  $data    Extra data.
	 */
	public function log( $type, $message, array $data = array() ) {
		$log   = $this->order->get_meta( self::M_LOG );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'at'      => time(),
			'type'    => $type,
			'message' => $message,
			'data'    => Coinvoy_Logger::redact( $data ),
		);
		$this->order->update_meta_data( self::M_LOG, array_slice( $log, -60 ) );
	}

	/**
	 * Event log, oldest first.
	 *
	 * @return array[]
	 */
	public function events() {
		$log = $this->order->get_meta( self::M_LOG );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Record a sent email.
	 *
	 * @param string $email_id  Email id.
	 * @param string $recipient Recipient(s).
	 */
	public function record_email( $email_id, $recipient ) {
		$emails   = $this->order->get_meta( self::M_EMAILS );
		$emails   = is_array( $emails ) ? $emails : array();
		$emails[] = array(
			'id' => $email_id,
			'to' => $recipient,
			'at' => time(),
		);
		$this->order->update_meta_data( self::M_EMAILS, array_slice( $emails, -40 ) );
	}

	/**
	 * Sent emails, oldest first.
	 *
	 * @return array[]
	 */
	public function emails() {
		$emails = $this->order->get_meta( self::M_EMAILS );
		return is_array( $emails ) ? $emails : array();
	}

	/**
	 * When an email was last sent, 0 if never.
	 *
	 * @param string $email_id Email id.
	 * @return int
	 */
	public function email_sent_at( $email_id ) {
		$at = 0;
		foreach ( $this->emails() as $row ) {
			if ( $row['id'] === $email_id ) {
				$at = max( $at, (int) $row['at'] );
			}
		}
		return $at;
	}

	/**
	 * Stop one WooCommerce email once (the Coinvoy email replaces it).
	 *
	 * @param string $core_email_id WooCommerce email id, e.g. customer_processing_order.
	 */
	public function skip_core_email_once( $core_email_id ) {
		$skip                   = $this->order->get_meta( self::M_SKIP );
		$skip                   = is_array( $skip ) ? $skip : array();
		$skip[ $core_email_id ] = time() + 15 * MINUTE_IN_SECONDS;
		$this->order->update_meta_data( self::M_SKIP, $skip );
	}

	/**
	 * Consume a skip marker. True when the email should be held back.
	 *
	 * @param string $core_email_id WooCommerce email id.
	 * @return bool
	 */
	public function consume_core_skip( $core_email_id ) {
		$skip = $this->order->get_meta( self::M_SKIP );
		if ( ! is_array( $skip ) || ! isset( $skip[ $core_email_id ] ) ) {
			return false;
		}
		$valid = (int) $skip[ $core_email_id ] >= time();
		unset( $skip[ $core_email_id ] );
		$this->order->update_meta_data( self::M_SKIP, $skip );
		$this->order->save_meta_data();
		return $valid;
	}

	/**
	 * Persist changes.
	 */
	public function save() {
		$this->order->save();
	}

	/* --------------------------------------------------------------------
	 * Everything templates and emails need, ready to print
	 * ----------------------------------------------------------------- */

	/**
	 * Display data for the payment page and emails.
	 *
	 * @return array
	 */
	public function view() {
		$quote    = $this->quote();
		$summary  = $this->summary();
		$coin     = $quote ? $quote['coin'] : '';
		$deadline = $this->deadline();
		$open     = $quote && in_array( $this->state(), array( self::AWAITING, self::DETECTED, self::UNDERPAID ), true )
			&& ( $this->order->needs_payment() || $this->order->has_status( 'on-hold' ) ) // A partly paid order waits on-hold for the rest.
			&& ( ! $deadline || $deadline > time() );

		// After a partial payment the customer sends only what is missing.
		$remaining = isset( $summary['remaining'] ) && (float) $summary['remaining'] > 0 ? (string) $summary['remaining'] : '';
		$send      = $quote ? ( '' !== $remaining ? $remaining : $quote['amount'] ) : '';

		$txs = array();
		foreach ( $this->transactions() as $tx ) {
			$txs[] = array(
				'txid'     => isset( $tx['txid'] ) ? $tx['txid'] : '',
				'txid_out' => '',
				'amount'   => isset( $tx['amount'] ) ? Coinvoy_Coins::format( $tx['amount'], $coin ) : '',
				'coin'     => $coin,
				'pending'  => ! empty( $tx['pending'] ),
				'rejected' => false,
				'url'      => isset( $tx['url'] ) ? (string) $tx['url'] : '',
				'at'       => isset( $tx['at'] ) ? (int) $tx['at'] : 0,
			);
		}

		$view = array(
			'method'        => 'crypto',
			'state'         => $this->state(),
			'state_label'   => $this->state_label(),
			'payment_id'    => $quote ? $quote['payment_id'] : '',
			'coin'          => $coin,
			'coin_label'    => $quote ? $quote['ticker'] . ' (' . $quote['network'] . ')' : '',
			'coin_logo'     => $quote && ! empty( $quote['logo'] ) ? $quote['logo'] : '',
			'network'       => $quote ? $quote['network'] : '',
			'bitcoin'       => $quote && isset( $quote['family'] ) && 'utxo' === $quote['family'],
			'unit'          => $quote ? $quote['ticker'] : '',
			'contract'      => $quote && ! empty( $quote['contract'] ) ? $quote['contract'] : '',
			'amount'        => $quote ? Coinvoy_Coins::format( $send, $coin ) : '',
			'amount_plain'  => $quote ? Coinvoy_Coins::format( $send, $coin, false ) : '',
			'amount_total'  => $quote ? Coinvoy_Coins::format( $quote['amount'], $coin ) : '',
			'address'       => $quote ? $quote['address_in'] : '',
			'extras'        => array(),
			'qr'            => $quote ? Coinvoy_Api::qr_url( self::wallet_uri( $quote, $send ) ) : '',
			'qr_address'    => $quote ? Coinvoy_Api::qr_url( $quote['address_in'] ) : '',
			'wallet_uri'    => $quote ? self::wallet_uri( $quote, $send ) : '',
			'open'          => $open,
			'payment_url'   => '',
			'fiat_total'    => self::money( $this->order->get_total(), $this->order->get_currency() ),
			'deadline'      => $deadline,
			'deadline_text' => $deadline ? self::format_time( $deadline ) : '',
			'received'      => isset( $summary['received_text'] ) ? $summary['received_text'] : '',
			'remaining'     => '' !== $remaining ? Coinvoy_Coins::format( $remaining, $coin ) : '',
			'progress'      => isset( $summary['progress'] ) ? (int) $summary['progress'] : 0,
			'reason'        => isset( $summary['reason'] ) ? $summary['reason'] : '',
			'settled'       => ! empty( $summary['settled_at'] ),
			'transactions'  => $txs,
			'page_url'      => $this->order->get_checkout_order_received_url(),
			'pay_again_url' => $this->order->needs_payment() ? $this->order->get_checkout_payment_url() : '',
		);

		/**
		 * Filter what the payment box, emails and admin show.
		 *
		 * @param array           $view    View data.
		 * @param Coinvoy_Payment $payment Payment.
		 */
		return apply_filters( 'coinvoy_payment_view', $view, $this );
	}

	/**
	 * Link that wallets understand: EIP-681 (token transfer or native send) or BIP21 for Bitcoin.
	 *
	 * @param array  $quote  Quote.
	 * @param string $amount Decimal amount.
	 * @return string
	 */
	public static function wallet_uri( array $quote, $amount ) {
		if ( isset( $quote['family'] ) && 'utxo' === $quote['family'] ) {
			// BIP21: bitcoin:<address>?amount=<BTC>.
			$btc = Coinvoy_Api::decimal( $amount );
			$btc = false !== strpos( $btc, '.' ) ? rtrim( rtrim( $btc, '0' ), '.' ) : $btc;
			return 'bitcoin:' . $quote['address_in'] . ( '' !== $btc && '0' !== $btc ? '?amount=' . $btc : '' );
		}
		$decimals = isset( $quote['decimals'] ) ? (int) $quote['decimals'] : 18;
		$atomic   = self::to_atomic( (string) $amount, $decimals );
		$chain    = isset( $quote['chain_id'] ) ? (int) $quote['chain_id'] : 1;
		return ! empty( $quote['contract'] )
			? 'ethereum:' . $quote['contract'] . '@' . $chain . '/transfer?address=' . $quote['address_in'] . '&uint256=' . $atomic
			: 'ethereum:' . $quote['address_in'] . '@' . $chain . '?value=' . $atomic;
	}

	/**
	 * "12.5", 6 -> "12500000" (string math, never floats).
	 *
	 * @param string $decimal  Amount.
	 * @param int    $decimals Coin decimals.
	 * @return string
	 */
	public static function to_atomic( $decimal, $decimals ) {
		$decimal = Coinvoy_Api::decimal( $decimal );
		$parts   = explode( '.', $decimal, 2 );
		$whole   = $parts[0];
		$frac    = isset( $parts[1] ) ? $parts[1] : '';
		$frac    = substr( str_pad( $frac, $decimals, '0' ), 0, $decimals );
		$atomic  = ltrim( $whole . $frac, '0' );
		return '' === $atomic ? '0' : $atomic;
	}

	/**
	 * A price as plain text in the store's format ("$49.90", "49,90 €").
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function money( $amount, $currency ) {
		$html = wc_price( $amount, array( 'currency' => $currency ) );
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Shorten a transaction id for display: first 10 … last 8 characters.
	 *
	 * @param string $txid Transaction id.
	 * @return string
	 */
	public static function short( $txid ) {
		$txid = (string) $txid;
		return strlen( $txid ) > 24 ? substr( $txid, 0, 10 ) . '…' . substr( $txid, -8 ) : $txid;
	}

	/**
	 * Changes whenever something the customer sees changes; the payment page reloads on it.
	 *
	 * @param array $view View data.
	 * @return string
	 */
	public static function fingerprint( array $view ) {
		return md5( $view['state'] . '|' . $view['received'] . '|' . count( $view['transactions'] ) . '|' . (int) $view['settled'] );
	}

	/**
	 * A QR code as base64 PNG for emails (embedded, since many mail apps block remote
	 * images). Cached a day; '' when the gateway cannot be reached, and the email then
	 * links the image instead.
	 *
	 * @param string $url QR URL from the view.
	 * @return string
	 */
	public static function qr_png( $url ) {
		if ( '' === (string) $url ) {
			return '';
		}
		$key = 'coinvoy_qr_' . md5( $url );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return (string) $hit;
		}
		$response = wp_remote_get( $url, array( 'timeout' => 5 ) );
		$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$png      = ( 200 === (int) wp_remote_retrieve_response_code( $response ) && 0 === strpos( $body, "\x89PNG" ) ) ? base64_encode( $body ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inline email image.
		set_transient( $key, $png, $png ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		return $png;
	}

	/**
	 * Date and time in the site's format and timezone.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	public static function format_time( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}
}
