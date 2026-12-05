<?php
/**
 * Records WooCommerce emails that the mail system rejected.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks WooCommerce email sending.
 *
 * A "sent" result only means WordPress handed the email to the mail system. It
 * does not prove that the customer received it.
 */
class Email_Tracker {

	/**
	 * Last error reported by wp_mail() during this request.
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_mail_failed', array( $this, 'remember_error' ) );
		add_filter( 'woocommerce_mail_callback_params', array( $this, 'forget_error' ) );
		add_action( 'woocommerce_email_sent', array( $this, 'on_email_sent' ), 10, 3 );
	}

	/**
	 * Clears any earlier error just before WooCommerce sends, so that a failed
	 * contact form email is not blamed on the store email that follows it.
	 *
	 * @param mixed $params Mail parameters, returned unchanged.
	 * @return mixed
	 */
	public function forget_error( $params ) {
		$this->last_error = '';
		return $params;
	}

	/**
	 * Keeps the wp_mail() error for the WooCommerce hook that fires right after it.
	 *
	 * @param \WP_Error|mixed $error Mail error.
	 * @return void
	 */
	public function remember_error( $error ) {
		if ( is_wp_error( $error ) ) {
			$this->last_error = $error->get_error_message();
		}
	}

	/**
	 * Records the result of a WooCommerce email.
	 *
	 * @param bool             $sent     Whether wp_mail() accepted the email.
	 * @param string           $email_id WooCommerce email ID.
	 * @param \WC_Email|mixed  $email    Email object.
	 * @return void
	 */
	public function on_email_sent( $sent, $email_id, $email = null ) {
		$order = ( $email instanceof \WC_Email && $email->object instanceof \WC_Order ) ? $email->object : null;

		$fields = array(
			'object_id' => $order ? $order->get_id() : 0,
			'source'    => sanitize_key( $email_id ),
			'context'   => $email instanceof \WC_Email ? sanitize_text_field( $email->get_title() ) : '',
		);

		if ( $sent ) {
			Repository::insert( Repository::EMAIL_SENT, $fields );
		} else {
			$fields['message'] = Repository::clean_text( $this->last_error );
			Repository::insert( Repository::EMAIL_FAILED, $fields );
		}

		$this->last_error = '';
	}
}
