<?php
/**
 * Records failed and successful order payments.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks payment results from order status changes.
 */
class Payment_Tracker {

	/**
	 * Statuses an order leaves when its payment attempt succeeds.
	 */
	const UNPAID_STATUSES = array( '', 'pending', 'failed', 'checkout-draft' );

	/**
	 * Registers WooCommerce hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_order_status_failed', array( $this, 'on_failed' ), 10, 3 );

		foreach ( array( 'processing', 'completed', 'on-hold' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( $this, 'on_success' ), 10, 3 );
		}
	}

	/**
	 * Records a failed payment.
	 *
	 * @param int              $order_id   Order ID.
	 * @param \WC_Order|mixed  $order      Order object.
	 * @param array<string, mixed> $transition Status transition data.
	 * @return void
	 */
	public function on_failed( $order_id, $order = null, $transition = array() ) {
		if ( ! $this->should_track( $order, $transition ) || 'failed' === ( $transition['from'] ?? '' ) ) {
			return;
		}

		$note = is_array( $transition ) && ! empty( $transition['note'] ) ? $transition['note'] : '';

		Repository::insert(
			Repository::PAYMENT_FAILED,
			$this->order_fields( $order ) + array( 'message' => Repository::clean_text( $note ) )
		);
	}

	/**
	 * Records a successful payment, which the failure rate needs as its baseline.
	 *
	 * @param int              $order_id   Order ID.
	 * @param \WC_Order|mixed  $order      Order object.
	 * @param array<string, mixed> $transition Status transition data.
	 * @return void
	 */
	public function on_success( $order_id, $order = null, $transition = array() ) {
		if ( ! $this->should_track( $order, $transition ) || ! in_array( $transition['from'] ?? '', self::UNPAID_STATUSES, true ) ) {
			return;
		}

		Repository::insert( Repository::PAYMENT_SUCCESS, $this->order_fields( $order ) );
	}

	/**
	 * Skips manual status edits and free orders, which are not payment attempts.
	 *
	 * @param \WC_Order|mixed $order      Order object.
	 * @param mixed           $transition Status transition data.
	 * @return bool
	 */
	private function should_track( $order, $transition ) {
		return $order instanceof \WC_Order
			&& is_array( $transition )
			&& empty( $transition['manual'] )
			&& (float) $order->get_total() > 0;
	}

	/**
	 * Returns the event fields shared by payment events.
	 *
	 * @param \WC_Order $order Order object.
	 * @return array<string, mixed>
	 */
	private function order_fields( \WC_Order $order ) {
		return array(
			'object_id' => $order->get_id(),
			'source'    => sanitize_key( $order->get_payment_method() ),
			'context'   => sanitize_text_field( $order->get_payment_method_title() ),
			'amount'    => (float) $order->get_total(),
			'currency'  => sanitize_text_field( $order->get_currency() ),
		);
	}
}
