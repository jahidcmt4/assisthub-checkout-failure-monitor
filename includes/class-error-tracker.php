<?php
/**
 * Captures PHP, JavaScript and order-creation errors during checkout.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks checkout errors.
 */
class Error_Tracker {

	const AJAX_ACTION    = 'cmfwc_log_js_error';
	const NONCE_ACTION   = 'cmfwc_log_js_error';
	const IP_LIMIT       = 10;  // Reports per visitor per minute.
	const GLOBAL_LIMIT   = 300; // Reports per site per hour.
	const FATAL_TYPES    = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );
	const WC_AJAX_ROUTES = array( 'checkout', 'update_order_review', 'apply_coupon', 'remove_coupon' );

	/**
	 * Whether this request already recorded its fatal error.
	 *
	 * @var bool
	 */
	private $fatal_logged = false;

	/**
	 * Exception handler that was active before this plugin's handler.
	 *
	 * @var callable|null
	 */
	private $previous_exception_handler = null;

	/**
	 * Order created by the classic checkout during this request.
	 *
	 * @var int
	 */
	private $classic_order_id = 0;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		// WordPress's own fatal handler can stop the request before later shutdown
		// functions run, so the error is captured from both places.
		add_filter( 'wp_php_error_message', array( $this, 'on_wp_fatal' ), 10, 2 );
		register_shutdown_function( array( $this, 'on_shutdown' ) );

		// Debug tools such as Query Monitor handle uncaught errors themselves, and PHP
		// then reports no fatal error at all. Wrap such a handler only when one exists:
		// otherwise the normal fatal path above already sees the error, and rethrowing
		// from inside an exception handler makes PHP call that handler in a loop.
		$this->previous_exception_handler = set_exception_handler( array( $this, 'on_uncaught_exception' ) );

		if ( null === $this->previous_exception_handler ) {
			restore_exception_handler();
		}

		add_action( 'woocommerce_checkout_order_exception', array( $this, 'on_order_exception' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'remember_classic_order' ) );
		add_filter( 'woocommerce_add_error', array( $this, 'on_classic_error' ) );
		add_filter( 'rest_request_after_callbacks', array( $this, 'on_rest_response' ), 10, 3 );

		if ( Settings::all()['capture_js'] ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_script' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_log_js_error' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'ajax_log_js_error' ) );
		}
	}

	/**
	 * Records a fatal error from WordPress's fatal error handler.
	 *
	 * @param string $message Error message shown to the visitor.
	 * @param array  $error   Error data from error_get_last().
	 * @return string
	 */
	public function on_wp_fatal( $message, $error ) {
		$this->record_fatal( $error );
		return $message;
	}

	/**
	 * Records a fatal error when WordPress's handler did not run.
	 *
	 * @return void
	 */
	public function on_shutdown() {
		$this->record_fatal( error_get_last() );
	}

	/**
	 * Records an uncaught error, then hands it to the handler that would have
	 * received it, so the visitor sees the same result as without this plugin.
	 *
	 * @param \Throwable $exception Uncaught error.
	 * @return void
	 */
	public function on_uncaught_exception( $exception ) {
		$this->record_php_error(
			get_class( $exception ) . ': ' . $exception->getMessage(),
			$exception->getFile(),
			$exception->getLine()
		);

		call_user_func( $this->previous_exception_handler, $exception );
	}

	/**
	 * Saves a fatal error from error_get_last() data.
	 *
	 * @param mixed $error Error data.
	 * @return void
	 */
	private function record_fatal( $error ) {
		if ( ! is_array( $error ) || ! in_array( $error['type'] ?? 0, self::FATAL_TYPES, true ) ) {
			return;
		}

		// The stack trace can contain customer data passed as arguments.
		$this->record_php_error( strtok( (string) $error['message'], "\n" ), (string) $error['file'], (int) $error['line'] );
	}

	/**
	 * Saves a PHP error if it happened during a checkout request.
	 *
	 * @param string $message Error message without a stack trace.
	 * @param string $file    File path.
	 * @param int    $line    Line number.
	 * @return void
	 */
	private function record_php_error( $message, $file, $line ) {
		if ( $this->fatal_logged ) {
			return;
		}

		// Logging must never make an already broken request worse.
		try {
			if ( ! $this->is_checkout_request() ) {
				return;
			}

			$this->fatal_logged = true;

			Repository::insert_or_count(
				Repository::PHP_ERROR,
				array(
					'source'  => self::component_from_path( $file ),
					'message' => Repository::clean_text( $message ),
					'context' => Repository::clean_text( $file ) . ':' . absint( $line ),
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Checks whether the current request is a cart or checkout request.
	 *
	 * The values are compared to fixed strings and never stored or used to change
	 * data, so no nonce is involved.
	 *
	 * @return bool
	 */
	private function is_checkout_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wc_ajax = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) : '';
		if ( in_array( $wc_ajax, self::WC_AJAX_ROUTES, true ) ) {
			return true;
		}

		// Decoded first, because sanitizing removes the %2F in ?rest_route=%2Fwc%2Fstore.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( false !== strpos( $uri, 'wc/store/' ) && ( false !== strpos( $uri, '/checkout' ) || false !== strpos( $uri, '/cart' ) ) ) {
			return true;
		}

		if ( did_action( 'wp' ) && function_exists( 'is_checkout' ) ) {
			return is_checkout() || is_cart();
		}

		// A fatal error before the main query loads: compare the URL to the page paths.
		if ( did_action( 'init' ) && function_exists( 'wc_get_page_permalink' ) ) {
			$path = untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
			foreach ( array( 'checkout', 'cart' ) as $page ) {
				$page_path = untrailingslashit( (string) wp_parse_url( wc_get_page_permalink( $page ), PHP_URL_PATH ) );
				if ( '' !== $page_path && 0 === strpos( $path, $page_path ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Names the plugin or theme a file belongs to.
	 *
	 * @param string $file Absolute file path.
	 * @return string
	 */
	private static function component_from_path( $file ) {
		$file = wp_normalize_path( $file );

		if ( preg_match( '#/(plugins|mu-plugins|themes)/([^/]+)#', $file, $matches ) ) {
			$label = 'themes' === $matches[1] ? 'theme' : 'plugin';
			return $label . ':' . sanitize_file_name( $matches[2] );
		}

		return 'wordpress';
	}

	/**
	 * Records an order that could not be created in the classic checkout.
	 *
	 * @param \WC_Order|mixed $order Discarded order.
	 * @return void
	 */
	public function on_order_exception( $order ) {
		Repository::insert_or_count(
			Repository::CHECKOUT_ERROR,
			array(
				'object_id' => $order instanceof \WC_Order ? $order->get_id() : 0,
				'source'    => 'classic-checkout',
				'message'   => __( 'The order could not be created during checkout.', 'assisthub-checkout-failure-monitor' ),
			)
		);
	}

	/**
	 * Marks the point in a classic checkout where validation has passed and the
	 * payment is about to run.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function remember_classic_order( $order_id ) {
		$this->classic_order_id = absint( $order_id );
	}

	/**
	 * Records payment errors from the classic checkout.
	 *
	 * Gateways report these as error notices, sometimes without changing the order
	 * status. Customer validation errors happen before the order exists, so they
	 * are not recorded here.
	 *
	 * @param string $message Error notice.
	 * @return string
	 */
	public function on_classic_error( $message ) {
		// A failed order status was already recorded as a failed payment.
		if ( $this->classic_order_id && ! did_action( 'woocommerce_order_status_failed' ) ) {
			Repository::insert_or_count(
				Repository::CHECKOUT_ERROR,
				array(
					'object_id' => $this->classic_order_id,
					'source'    => 'classic-checkout',
					'message'   => Repository::clean_text( (string) $message ),
				)
			);
		}

		return $message;
	}

	/**
	 * Records payment and server errors from the block checkout's Store API.
	 *
	 * Customer validation errors, such as a missing address, are ignored.
	 *
	 * @param mixed            $response Response or error.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function on_rest_response( $response, $handler, $request ) {
		if (
			! $request instanceof \WP_REST_Request
			|| false === strpos( $request->get_route(), '/wc/store/' )
			|| false === strpos( $request->get_route(), '/checkout' )
		) {
			return $response;
		}

		if ( is_wp_error( $response ) ) {
			$code    = $response->get_error_code();
			$message = $response->get_error_message();
			$data    = $response->get_error_data();
			$status  = is_array( $data ) ? absint( $data['status'] ?? 0 ) : 0;
		} elseif ( $response instanceof \WP_REST_Response ) {
			$data    = (array) $response->get_data();
			$code    = (string) ( $data['code'] ?? '' );
			$message = (string) ( $data['message'] ?? '' );
			$status  = $response->get_status();
		} else {
			return $response;
		}

		$is_payment_error = 'woocommerce_rest_checkout_process_payment_error' === $code;

		// A failed order status was already recorded as a failed payment.
		if ( ( $is_payment_error || $status >= 500 ) && ! did_action( 'woocommerce_order_status_failed' ) ) {
			Repository::insert_or_count(
				Repository::CHECKOUT_ERROR,
				array(
					'source'  => 'block-checkout',
					'message' => Repository::clean_text( $message ),
					'context' => sanitize_key( $code ),
				)
			);
		}

		return $response;
	}

	/**
	 * Loads the error reporter on cart and checkout pages.
	 *
	 * @return void
	 */
	public function enqueue_script() {
		$on_checkout = is_checkout() && ! is_wc_endpoint_url( 'order-received' );

		if ( ! $on_checkout && ! is_cart() ) {
			return;
		}

		// Loaded in the head so that errors from later scripts are caught.
		wp_enqueue_script( 'cmfwc-error-reporter', CMFWC_URL . 'assets/js/error-reporter.js', array(), CMFWC_VERSION, false );
		wp_localize_script(
			'cmfwc-error-reporter',
			'cmfwcReporter',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Saves a JavaScript error reported from the cart or checkout page.
	 *
	 * @return void
	 */
	public function ajax_log_js_error() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}

		if ( $this->is_rate_limited() ) {
			wp_send_json_error( null, 429 );
		}

		$message = isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '';
		$script  = isset( $_POST['source'] ) ? esc_url_raw( wp_unslash( $_POST['source'] ) ) : '';
		$page    = isset( $_POST['page'] ) ? esc_url_raw( wp_unslash( $_POST['page'] ) ) : '';
		$line    = isset( $_POST['line'] ) ? absint( $_POST['line'] ) : 0;

		if ( '' === $message ) {
			wp_send_json_error( null, 400 );
		}

		Repository::insert_or_count(
			Repository::JS_ERROR,
			array(
				'source'  => self::strip_url( $script ),
				'message' => Repository::clean_text( $message ),
				'context' => self::strip_url( $page ) . ( $line ? ' : ' . $line : '' ),
			)
		);

		wp_send_json_success();
	}

	/**
	 * Limits reports per visitor and per site, because this endpoint is public.
	 * The visitor key is a salted hash that expires after a minute.
	 *
	 * @return bool
	 */
	private function is_rate_limited() {
		$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_key     = 'cmfwc_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$global_key = 'cmfwc_rl_global';
		$ip_count   = (int) get_transient( $ip_key );
		$all_count  = (int) get_transient( $global_key );

		if ( $ip_count >= self::IP_LIMIT || $all_count >= self::GLOBAL_LIMIT ) {
			return true;
		}

		set_transient( $ip_key, $ip_count + 1, MINUTE_IN_SECONDS );
		set_transient( $global_key, $all_count + 1, HOUR_IN_SECONDS );

		return false;
	}

	/**
	 * Removes the query string and fragment, which can contain personal data.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function strip_url( $url ) {
		$parts = wp_parse_url( $url );

		if ( empty( $parts['path'] ) && empty( $parts['host'] ) ) {
			return '';
		}

		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host      = $parts['host'] ?? '';
		$prefix    = ( '' === $host || $host === $site_host ) ? '' : $host;

		return $prefix . ( $parts['path'] ?? '' );
	}
}
