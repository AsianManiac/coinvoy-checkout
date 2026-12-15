<?php
/**
 * REST endpoints: signed webhooks from the gateway, and the payment box's status poll.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/coinvoy/v1/webhook   Ed25519-signed events (see docs/API.md).
 * GET  /wp-json/coinvoy/v1/status    Payment box polling (order id + order key).
 */
final class Coinvoy_Callbacks {

	/** Order meta: time of the newest webhook event applied. */
	const M_LAST_EVENT = '_coinvoy_last_event_at';

	const NS = 'coinvoy/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true', // The signature is the check.
			)
		);
		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'order_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'key'      => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'check'    => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * A webhook from the gateway. 2xx = done; anything else makes the gateway retry later.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function webhook( WP_REST_Request $request ) {
		$body     = (string) $request->get_body();
		$verified = Coinvoy_Signature::verify( $body, (string) $request->get_header( 'x_coinvoy_signature' ), (string) $request->get_header( 'x_coinvoy_key_id' ) );
		if ( true !== $verified ) {
			Coinvoy_Logger::warning( 'Webhook refused: ' . $verified );
			return self::reply( array( 'error' => $verified ), 401 );
		}
		update_option( 'coinvoy_last_callback', time(), false );

		$event = json_decode( $body, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) || empty( $event['data']['id'] ) ) {
			return self::reply( array( 'error' => 'not an event' ), 400 );
		}
		$data = $event['data'];

		// Find the order: our own id travels in the metadata; the payment id must also be one we issued.
		$order_id = isset( $data['metadata']['wc_order_id'] ) ? absint( $data['metadata']['wc_order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		$payment  = $order ? Coinvoy_Payment::from( $order ) : null;
		if ( ! $payment || ! $payment->quote_by_id( (string) $data['id'] ) ) {
			$order   = Coinvoy_Payment::order_for_payment( (string) $data['id'] );
			$payment = $order ? Coinvoy_Payment::from( $order ) : null;
		}
		if ( ! $payment ) {
			Coinvoy_Logger::info( 'Webhook ' . $event['type'] . ' for unknown payment ' . $data['id'] . ' ignored.' );
			return self::reply( array( 'ok' => true, 'result' => 'unknown payment' ), 200 );
		}

		// Retries can arrive out of order. An event no newer than one already handled carries an
		// old snapshot, so use the gateway's current state instead (or skip it if that fails).
		$created = isset( $event['created_at'] ) ? (int) strtotime( (string) $event['created_at'] ) : 0;
		$last    = (int) $order->get_meta( self::M_LAST_EVENT );
		if ( $created && $last && $created <= $last ) {
			try {
				$data = Coinvoy_Api::payment( (string) $data['id'] );
			} catch ( Coinvoy_Api_Exception $e ) {
				Coinvoy_Logger::info( sprintf( 'Webhook %s for order #%s is older than the last one handled; skipped.', $event['type'], $order->get_order_number() ) );
				return self::reply( array( 'ok' => true, 'result' => 'stale' ), 200 );
			}
		}

		$result = Coinvoy_Processor::apply( $order->get_id(), $data, 'webhook' );

		if ( $created > $last && Coinvoy_Processor::BUSY !== $result ) {
			$fresh = wc_get_order( $order->get_id() ); // The processor saved its own copy.
			if ( $fresh ) {
				$fresh->update_meta_data( self::M_LAST_EVENT, $created );
				$fresh->save_meta_data();
			}
		}
		Coinvoy_Logger::info( sprintf( 'Webhook %s %s for order #%s: %s', isset( $event['id'] ) ? $event['id'] : '', $event['type'], $order->get_order_number(), $result ) );

		if ( Coinvoy_Processor::BUSY === $result ) {
			return self::reply( array( 'error' => 'busy, retry' ), 503 );
		}
		return self::reply( array( 'ok' => true, 'result' => $result ), 200 );
	}

	/**
	 * Status for the payment box. Also refreshes from the gateway (at most every 15 seconds),
	 * so payments show up even where webhooks cannot reach the shop.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function status( WP_REST_Request $request ) {
		$order   = wc_get_order( (int) $request['order_id'] );
		$payment = $order ? Coinvoy_Payment::from( $order ) : null;

		if ( ! $payment || ! hash_equals( $order->get_order_key(), (string) $request['key'] ) ) {
			return self::reply( array( 'error' => 'not_found' ), 404 );
		}

		$quote = $payment->quote();
		if ( $quote && ! empty( $quote['payment_id'] ) && 'yes' === Coinvoy_Settings::get( 'status_checks' ) ) {
			$check    = ! empty( $request['check'] );
			$throttle = 'coinvoy_poll_' . $order->get_id() . ( $check ? '_check' : '' );
			if ( ! get_transient( $throttle ) && ( ! $order->is_paid() || empty( $payment->summary()['settled_at'] ) ) ) {
				set_transient( $throttle, 1, $check ? 20 : 15 );
				Coinvoy_Scheduler::check_payment( $order->get_id(), $check ? 'customer' : 'status' );
				$order   = wc_get_order( $order->get_id() );
				$payment = Coinvoy_Payment::from( $order );
			}
		}

		$view = $payment->view();
		return self::reply(
			array(
				'state'       => $view['state'],
				'label'       => $view['state_label'],
				'paid'        => $order->is_paid() || Coinvoy_Payment::PAID === $view['state'],
				'status'      => $order->get_status(),
				'received'    => $view['received'],
				'remaining'   => $view['remaining'],
				'deadline'    => $view['deadline'],
				'message'     => Coinvoy_Checkout::state_message( $payment ),
				'fingerprint' => Coinvoy_Payment::fingerprint( $view ),
			),
			200
		);
	}

	/**
	 * JSON response that is never cached.
	 *
	 * @param array $data Body.
	 * @param int   $code Status.
	 * @return WP_REST_Response
	 */
	private static function reply( array $data, $code ) {
		$response = new WP_REST_Response( $data, $code );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}
}
