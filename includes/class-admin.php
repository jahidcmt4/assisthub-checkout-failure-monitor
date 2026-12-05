<?php
/**
 * Admin dashboard and settings screens.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the WooCommerce > Checkout Monitor screen.
 */
class Admin {

	const PAGE       = 'cmfwc-monitor';
	const CAPABILITY = 'manage_woocommerce';
	const PER_PAGE   = 20;
	const GROUP      = 'cmfwc_settings_group';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_cmfwc_clear_logs', array( $this, 'handle_clear_logs' ) );
		add_action( 'admin_post_cmfwc_test_alert', array( $this, 'handle_test_alert' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( $this, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CMFWC_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Adds the submenu under WooCommerce.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Checkout Monitor', 'assisthub-checkout-failure-monitor' ),
			__( 'Checkout Monitor', 'assisthub-checkout-failure-monitor' ),
			self::CAPABILITY,
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Lets shop managers save the settings, not only administrators.
	 *
	 * @return string
	 */
	public function settings_capability() {
		return self::CAPABILITY;
	}

	/**
	 * Adds a Dashboard link to the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $this->url() ),
				esc_html__( 'Dashboard', 'assisthub-checkout-failure-monitor' )
			)
		);
		return $links;
	}

	/**
	 * Loads the stylesheet on this plugin's screen only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( false !== strpos( $hook, self::PAGE ) ) {
			wp_enqueue_style( 'cmfwc-admin', CMFWC_URL . 'assets/css/admin.css', array(), CMFWC_VERSION );
		}
	}

	/**
	 * Builds a URL to this screen.
	 *
	 * @param array<string, string|int> $args Query arguments.
	 * @return string
	 */
	private function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Deletes all logged events.
	 *
	 * @return void
	 */
	public function handle_clear_logs() {
		$this->verify_post_action( 'cmfwc_clear_logs' );
		Repository::clear();
		$this->redirect_with_notice( 'cleared' );
	}

	/**
	 * Sends a test alert to the saved address.
	 *
	 * @return void
	 */
	public function handle_test_alert() {
		$this->verify_post_action( 'cmfwc_test_alert' );

		$sent = Alerts::send( Settings::all()['alert_email'], array(), true );

		$this->redirect_with_notice( $sent ? 'test_sent' : 'test_failed' );
	}

	/**
	 * Stops the request unless the user is allowed and the nonce is valid.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function verify_post_action( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'assisthub-checkout-failure-monitor' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Returns to the settings tab with a status message.
	 *
	 * @param string $notice Notice key.
	 * @return void
	 */
	private function redirect_with_notice( $notice ) {
		wp_safe_redirect(
			$this->url(
				array(
					'tab'          => 'settings',
					'cmfwc_notice' => $notice,
				)
			)
		);
		exit;
	}

	/**
	 * Reads a whitelisted value from the query string. These values only choose
	 * what to display, so they need no nonce.
	 *
	 * @param string   $key     Query key.
	 * @param string[] $allowed Allowed values.
	 * @param string   $default_value Fallback value.
	 * @return string
	 */
	private function query_choice( $key, array $allowed, $default_value ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value = isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
		return in_array( $value, $allowed, true ) ? $value : $default_value;
	}

	/**
	 * Returns the current page number.
	 *
	 * @return int
	 */
	private function current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	}

	/**
	 * Formats a stored UTC date in the site's timezone.
	 *
	 * @param string $utc Stored date.
	 * @return string
	 */
	private function format_date( $utc ) {
		return (string) wp_date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
			strtotime( $utc . ' UTC' )
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'assisthub-checkout-failure-monitor' ), 403 );
		}

		$tabs = array(
			'overview' => __( 'Overview', 'assisthub-checkout-failure-monitor' ),
			'payments' => __( 'Failed Payments', 'assisthub-checkout-failure-monitor' ),
			'errors'   => __( 'Checkout Errors', 'assisthub-checkout-failure-monitor' ),
			'emails'   => __( 'Order Emails', 'assisthub-checkout-failure-monitor' ),
			'timeline' => __( 'Update Timeline', 'assisthub-checkout-failure-monitor' ),
			'settings' => __( 'Settings', 'assisthub-checkout-failure-monitor' ),
		);

		$tab  = $this->query_choice( 'tab', array_keys( $tabs ), 'overview' );
		$days = (int) $this->query_choice( 'days', array( '1', '7' ), '7' );
		$from = time() - $days * DAY_IN_SECONDS;

		echo '<div class="wrap cmfwc-wrap">';
		echo '<h1>' . esc_html__( 'Checkout Monitor', 'assisthub-checkout-failure-monitor' ) . '</h1>';

		$this->render_notice();

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab %s">%s</a>',
				esc_url( $this->url( array( 'tab' => $key ) ) ),
				esc_attr( $tab === $key ? 'nav-tab-active' : '' ),
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'settings' !== $tab ) {
			$this->render_range_links( $tab, $days );
		}

		switch ( $tab ) {
			case 'payments':
				$this->render_payments( $from );
				break;
			case 'errors':
				$this->render_errors( $from );
				break;
			case 'emails':
				$this->render_emails( $from );
				break;
			case 'timeline':
				$this->render_timeline( $from );
				break;
			case 'settings':
				$this->render_settings();
				break;
			default:
				$this->render_overview( $from );
		}

		echo '</div>';
	}

	/**
	 * Shows the result of a settings action.
	 *
	 * @return void
	 */
	private function render_notice() {
		$messages = array(
			'cleared'     => array( 'success', __( 'All logs were deleted.', 'assisthub-checkout-failure-monitor' ) ),
			'test_sent'   => array( 'success', __( 'The test alert was handed to your mail system. Check your inbox.', 'assisthub-checkout-failure-monitor' ) ),
			'test_failed' => array( 'error', __( 'The test alert could not be sent. Check your site\'s email setup.', 'assisthub-checkout-failure-monitor' ) ),
		);

		$key = $this->query_choice( 'cmfwc_notice', array_keys( $messages ), '' );

		if ( '' !== $key ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $messages[ $key ][0] ),
				esc_html( $messages[ $key ][1] )
			);
		}
	}

	/**
	 * Renders the time range switcher.
	 *
	 * @param string $tab  Current tab.
	 * @param int    $days Current range.
	 * @return void
	 */
	private function render_range_links( $tab, $days ) {
		$ranges = array(
			1 => __( 'Last 24 hours', 'assisthub-checkout-failure-monitor' ),
			7 => __( 'Last 7 days', 'assisthub-checkout-failure-monitor' ),
		);

		echo '<ul class="subsubsub cmfwc-range">';
		foreach ( $ranges as $value => $label ) {
			printf(
				'<li><a href="%s" class="%s">%s</a></li>',
				esc_url(
					$this->url(
						array(
							'tab'  => $tab,
							'days' => $value,
						)
					)
				),
				esc_attr( $days === $value ? 'current' : '' ),
				esc_html( $label )
			);
		}
		echo '</ul><div class="clear"></div>';
	}

	/**
	 * Renders the overview tab.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_overview( $from ) {
		$totals    = Repository::totals_by_type( $from );
		$failed    = $totals[ Repository::PAYMENT_FAILED ] ?? 0;
		$succeeded = $totals[ Repository::PAYMENT_SUCCESS ] ?? 0;
		$attempts  = $failed + $succeeded;
		$errors    = ( $totals[ Repository::PHP_ERROR ] ?? 0 ) + ( $totals[ Repository::JS_ERROR ] ?? 0 ) + ( $totals[ Repository::CHECKOUT_ERROR ] ?? 0 );
		$emails    = $totals[ Repository::EMAIL_FAILED ] ?? 0;
		$rate      = $attempts ? round( $failed / $attempts * 100, 1 ) : null;

		$this->render_status( $failed + $errors + $emails );

		echo '<div class="cmfwc-cards">';
		$this->render_card( __( 'Failed payments', 'assisthub-checkout-failure-monitor' ), number_format_i18n( $failed ) );
		$this->render_card_html( __( 'Failed payment value', 'assisthub-checkout-failure-monitor' ), $this->format_amounts( Repository::failed_amounts( $from ) ) );
		$this->render_card( __( 'Payment failure rate', 'assisthub-checkout-failure-monitor' ), null === $rate ? '—' : number_format_i18n( $rate, 1 ) . '%' );
		$this->render_card( __( 'Checkout errors', 'assisthub-checkout-failure-monitor' ), number_format_i18n( $errors ) );
		$this->render_card( __( 'Failed order emails', 'assisthub-checkout-failure-monitor' ), number_format_i18n( $emails ) );
		echo '</div>';

		$this->render_chart();
		$this->render_gateways( $from );
	}

	/**
	 * Renders the status banner.
	 *
	 * @param int $problems Number of problems in the selected range.
	 * @return void
	 */
	private function render_status( $problems ) {
		$is_clear = 0 === $problems;

		printf(
			'<div class="cmfwc-status %s">%s</div>',
			esc_attr( $is_clear ? 'is-clear' : 'is-warning' ),
			esc_html(
				$is_clear
					? __( 'No checkout problems recorded in this period.', 'assisthub-checkout-failure-monitor' )
					: sprintf(
						/* translators: %s: number of problems */
						_n( '%s checkout problem recorded in this period.', '%s checkout problems recorded in this period.', $problems, 'assisthub-checkout-failure-monitor' ),
						number_format_i18n( $problems )
					)
			)
		);
	}

	/**
	 * Renders a stat card with a plain text value.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function render_card( $label, $value ) {
		printf(
			'<div class="cmfwc-card"><span class="cmfwc-card-label">%s</span><strong class="cmfwc-card-value">%s</strong></div>',
			esc_html( $label ),
			esc_html( $value )
		);
	}

	/**
	 * Renders a stat card whose value contains WooCommerce price markup.
	 *
	 * @param string $label Label.
	 * @param string $value Value HTML.
	 * @return void
	 */
	private function render_card_html( $label, $value ) {
		printf(
			'<div class="cmfwc-card"><span class="cmfwc-card-label">%s</span><strong class="cmfwc-card-value">%s</strong></div>',
			esc_html( $label ),
			wp_kses_post( $value )
		);
	}

	/**
	 * Formats totals per currency. Different currencies cannot be added together.
	 *
	 * @param array<string, float> $amounts Amounts by currency.
	 * @return string HTML.
	 */
	private function format_amounts( array $amounts ) {
		if ( ! $amounts ) {
			return '—';
		}

		$parts = array();
		foreach ( $amounts as $currency => $amount ) {
			$parts[] = wc_price( $amount, array( 'currency' => $currency ) );
		}
		return implode( '<br>', $parts );
	}

	/**
	 * Renders a bar chart of problems for the last 7 days.
	 *
	 * @return void
	 */
	private function render_chart() {
		$counts = Repository::daily_problems( time() - 7 * DAY_IN_SECONDS );
		$max    = $counts ? max( $counts ) : 0;

		echo '<div class="cmfwc-panel"><h2>' . esc_html__( 'Problems per day', 'assisthub-checkout-failure-monitor' ) . '</h2><div class="cmfwc-chart">';

		for ( $i = 6; $i >= 0; $i-- ) {
			$timestamp = time() - $i * DAY_IN_SECONDS;
			$count     = $counts[ wp_date( 'Y-m-d', $timestamp ) ] ?? 0;
			$height    = $max ? (int) round( $count / $max * 100 ) : 0;

			printf(
				'<div class="cmfwc-chart-day"><span class="cmfwc-chart-count">%1$s</span><span class="cmfwc-chart-track"><span class="cmfwc-chart-bar" style="height:%2$d%%"></span></span><span class="cmfwc-chart-label">%3$s</span></div>',
				esc_html( number_format_i18n( $count ) ),
				absint( $height ),
				esc_html( (string) wp_date( 'M j', $timestamp ) )
			);
		}

		echo '</div></div>';
	}

	/**
	 * Renders the gateway health table.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_gateways( $from ) {
		$gateways = Repository::gateway_stats( $from );

		echo '<div class="cmfwc-panel"><h2>' . esc_html__( 'Gateway health', 'assisthub-checkout-failure-monitor' ) . '</h2>';

		if ( ! $gateways ) {
			$this->render_empty( __( 'No payment attempts recorded yet.', 'assisthub-checkout-failure-monitor' ) );
			echo '</div>';
			return;
		}

		$this->table_open(
			array(
				__( 'Gateway', 'assisthub-checkout-failure-monitor' ),
				__( 'Successful', 'assisthub-checkout-failure-monitor' ),
				__( 'Failed', 'assisthub-checkout-failure-monitor' ),
				__( 'Failure rate', 'assisthub-checkout-failure-monitor' ),
			)
		);

		foreach ( $gateways as $gateway ) {
			$failed    = (int) $gateway->failed;
			$succeeded = (int) $gateway->succeeded;
			$label     = '' !== $gateway->title ? $gateway->title : $gateway->source;

			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s%%</td></tr>',
				esc_html( '' !== $label ? $label : __( 'Unknown', 'assisthub-checkout-failure-monitor' ) ),
				esc_html( number_format_i18n( $succeeded ) ),
				esc_html( number_format_i18n( $failed ) ),
				esc_html( number_format_i18n( $failed / max( 1, $failed + $succeeded ) * 100, 1 ) )
			);
		}

		$this->table_close();
		echo '</div>';
	}

	/**
	 * Renders the failed payments tab.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_payments( $from ) {
		$types = array( Repository::PAYMENT_FAILED );
		$rows  = $this->page_rows( $types, $from );

		if ( ! $rows ) {
			$this->render_empty( __( 'No failed payments in this period.', 'assisthub-checkout-failure-monitor' ) );
			return;
		}

		$this->table_open(
			array(
				__( 'Time', 'assisthub-checkout-failure-monitor' ),
				__( 'Order', 'assisthub-checkout-failure-monitor' ),
				__( 'Gateway', 'assisthub-checkout-failure-monitor' ),
				__( 'Amount', 'assisthub-checkout-failure-monitor' ),
				__( 'Reason', 'assisthub-checkout-failure-monitor' ),
			)
		);

		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $this->format_date( $row->created_at ) ) . '</td><td>';
			$this->render_order_link( (int) $row->object_id );
			printf(
				'</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( '' !== $row->context ? $row->context : $row->source ),
				wp_kses_post( wc_price( (float) $row->amount, array( 'currency' => $row->currency ) ) ),
				esc_html( '' !== (string) $row->message ? $row->message : __( 'The gateway did not give a reason.', 'assisthub-checkout-failure-monitor' ) )
			);
		}

		$this->table_close();
		$this->render_pagination( $types, $from );
	}

	/**
	 * Renders the checkout errors tab.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_errors( $from ) {
		$types = array( Repository::PHP_ERROR, Repository::JS_ERROR, Repository::CHECKOUT_ERROR );
		$rows  = $this->page_rows( $types, $from );

		if ( ! $rows ) {
			$this->render_empty( __( 'No checkout errors in this period.', 'assisthub-checkout-failure-monitor' ) );
			return;
		}

		$labels = array(
			Repository::PHP_ERROR      => __( 'PHP', 'assisthub-checkout-failure-monitor' ),
			Repository::JS_ERROR       => __( 'JavaScript', 'assisthub-checkout-failure-monitor' ),
			Repository::CHECKOUT_ERROR => __( 'Checkout', 'assisthub-checkout-failure-monitor' ),
		);

		$this->table_open(
			array(
				__( 'Last seen', 'assisthub-checkout-failure-monitor' ),
				__( 'Type', 'assisthub-checkout-failure-monitor' ),
				__( 'Error', 'assisthub-checkout-failure-monitor' ),
				__( 'Source', 'assisthub-checkout-failure-monitor' ),
				__( 'Where', 'assisthub-checkout-failure-monitor' ),
				__( 'Count', 'assisthub-checkout-failure-monitor' ),
			)
		);

		foreach ( $rows as $row ) {
			printf(
				'<tr><td>%s</td><td>%s</td><td class="cmfwc-code">%s</td><td class="cmfwc-code">%s</td><td class="cmfwc-code">%s</td><td>%s</td></tr>',
				esc_html( $this->format_date( $row->last_seen ) ),
				esc_html( $labels[ $row->type ] ?? $row->type ),
				esc_html( (string) $row->message ),
				esc_html( $row->source ),
				esc_html( $row->context ),
				esc_html( number_format_i18n( (int) $row->occurrences ) )
			);
		}

		$this->table_close();
		$this->render_pagination( $types, $from );
	}

	/**
	 * Renders the order emails tab.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_emails( $from ) {
		$totals = Repository::totals_by_type( $from );
		$types  = array( Repository::EMAIL_FAILED );
		$rows   = $this->page_rows( $types, $from );

		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: accepted email count, 2: failed email count */
					__( 'Accepted by the mail system: %1$s. Failed: %2$s. "Accepted" does not prove that the customer received the email.', 'assisthub-checkout-failure-monitor' ),
					number_format_i18n( $totals[ Repository::EMAIL_SENT ] ?? 0 ),
					number_format_i18n( $totals[ Repository::EMAIL_FAILED ] ?? 0 )
				)
			)
		);

		if ( ! $rows ) {
			$this->render_empty( __( 'No failed order emails in this period.', 'assisthub-checkout-failure-monitor' ) );
			return;
		}

		$this->table_open(
			array(
				__( 'Time', 'assisthub-checkout-failure-monitor' ),
				__( 'Order', 'assisthub-checkout-failure-monitor' ),
				__( 'Email', 'assisthub-checkout-failure-monitor' ),
				__( 'Error', 'assisthub-checkout-failure-monitor' ),
			)
		);

		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $this->format_date( $row->created_at ) ) . '</td><td>';
			$this->render_order_link( (int) $row->object_id );
			printf(
				'</td><td>%s</td><td>%s</td></tr>',
				esc_html( '' !== $row->context ? $row->context : $row->source ),
				esc_html( '' !== (string) $row->message ? $row->message : __( 'The mail system did not give a reason.', 'assisthub-checkout-failure-monitor' ) )
			);
		}

		$this->table_close();
		$this->render_pagination( $types, $from );
	}

	/**
	 * Renders site changes with problem counts before and after each one.
	 *
	 * The two periods always have the same length, so a recent update is not
	 * compared against a longer history. The result is a timing clue, not proof.
	 *
	 * @param int $from Start timestamp.
	 * @return void
	 */
	private function render_timeline( $from ) {
		$types = array( Repository::SITE_UPDATE, Repository::SITE_ACTIVATE, Repository::SITE_DEACTIVATE );
		$rows  = $this->page_rows( $types, $from );

		if ( ! $rows ) {
			$this->render_empty( __( 'No plugin, theme or WordPress changes in this period.', 'assisthub-checkout-failure-monitor' ) );
			return;
		}

		$labels = array(
			Repository::SITE_UPDATE     => __( 'Updated', 'assisthub-checkout-failure-monitor' ),
			Repository::SITE_ACTIVATE   => __( 'Activated', 'assisthub-checkout-failure-monitor' ),
			Repository::SITE_DEACTIVATE => __( 'Deactivated', 'assisthub-checkout-failure-monitor' ),
		);

		echo '<p>' . esc_html__( 'Problem counts compare equal periods of up to 24 hours before and after each change. An increase is a clue to check, not proof of the cause.', 'assisthub-checkout-failure-monitor' ) . '</p>';

		$this->table_open(
			array(
				__( 'Time', 'assisthub-checkout-failure-monitor' ),
				__( 'Change', 'assisthub-checkout-failure-monitor' ),
				__( 'Name', 'assisthub-checkout-failure-monitor' ),
				__( 'Version', 'assisthub-checkout-failure-monitor' ),
				__( 'Problems before', 'assisthub-checkout-failure-monitor' ),
				__( 'Problems after', 'assisthub-checkout-failure-monitor' ),
			)
		);

		foreach ( $rows as $row ) {
			$time    = (int) strtotime( $row->created_at . ' UTC' );
			$end     = min( time(), $time + DAY_IN_SECONDS );
			$elapsed = $end - $time;
			$before  = Repository::count_occurrences( Repository::problem_types(), $time - $elapsed, $time );
			$after   = Repository::count_occurrences( Repository::problem_types(), $time, $end );
			$flagged = $after >= 3 && $after >= 2 * max( 1, $before );

			printf(
				'<tr class="%s"><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s%s</td></tr>',
				esc_attr( $flagged ? 'cmfwc-flagged' : '' ),
				esc_html( $this->format_date( $row->created_at ) ),
				esc_html( $labels[ $row->type ] ?? $row->type ),
				esc_html( (string) $row->message ),
				esc_html( $row->context ),
				esc_html( number_format_i18n( $before ) ),
				esc_html( number_format_i18n( $after ) ),
				$flagged ? ' <span class="cmfwc-badge">' . esc_html__( 'Increase', 'assisthub-checkout-failure-monitor' ) . '</span>' : ''
			);
		}

		$this->table_close();
		$this->render_pagination( $types, $from );
	}

	/**
	 * Renders the settings tab.
	 *
	 * @return void
	 */
	private function render_settings() {
		$settings = Settings::all();
		$name     = Settings::OPTION;

		settings_errors( Settings::OPTION );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="cmfwc-panel">
			<?php settings_fields( self::GROUP ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Email alerts', 'assisthub-checkout-failure-monitor' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[alerts_enabled]" value="1" <?php checked( $settings['alerts_enabled'] ); ?>>
							<?php esc_html_e( 'Email me when checkout problems spike', 'assisthub-checkout-failure-monitor' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cmfwc-alert-email"><?php esc_html_e( 'Alert email', 'assisthub-checkout-failure-monitor' ); ?></label></th>
					<td>
						<input id="cmfwc-alert-email" class="regular-text" type="email" name="<?php echo esc_attr( $name ); ?>[alert_email]" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" required>
						<p class="description"><?php esc_html_e( 'If your site cannot send email, this alert cannot reach you either. Send a test alert to check.', 'assisthub-checkout-failure-monitor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cmfwc-alert-threshold"><?php esc_html_e( 'Alert threshold', 'assisthub-checkout-failure-monitor' ); ?></label></th>
					<td>
						<input id="cmfwc-alert-threshold" class="small-text" type="number" min="1" max="1000" name="<?php echo esc_attr( $name ); ?>[alert_threshold]" value="<?php echo esc_attr( (string) $settings['alert_threshold'] ); ?>">
						<?php esc_html_e( 'problems in one hour', 'assisthub-checkout-failure-monitor' ); ?>
						<p class="description"><?php esc_html_e( 'Counts failed payments, checkout errors and failed order emails. Busy stores see some normal card declines, so raise this number if alerts arrive too often. You get at most one alert every 6 hours.', 'assisthub-checkout-failure-monitor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'JavaScript errors', 'assisthub-checkout-failure-monitor' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[capture_js]" value="1" <?php checked( $settings['capture_js'] ); ?>>
							<?php esc_html_e( 'Record JavaScript errors on the cart and checkout pages', 'assisthub-checkout-failure-monitor' ); ?>
						</label>
					</td>
				</tr>
			</table>
			<div class="cmfwc-settings-footer">
				<?php submit_button( '', 'primary', 'submit', false ); ?>
			</div>
		</form>

		<div class="cmfwc-panel cmfwc-actions">
			<h2><?php esc_html_e( 'Tools', 'assisthub-checkout-failure-monitor' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cmfwc_test_alert">
				<?php wp_nonce_field( 'cmfwc_test_alert' ); ?>
				<?php submit_button( __( 'Send test alert', 'assisthub-checkout-failure-monitor' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete all Checkout Monitor logs? This cannot be undone.', 'assisthub-checkout-failure-monitor' ) ); ?>');">
				<input type="hidden" name="action" value="cmfwc_clear_logs">
				<?php wp_nonce_field( 'cmfwc_clear_logs' ); ?>
				<?php submit_button( __( 'Delete all logs', 'assisthub-checkout-failure-monitor' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Returns the rows for the current page of a list.
	 *
	 * @param string[] $types Event types.
	 * @param int      $from  Start timestamp.
	 * @return object[]
	 */
	private function page_rows( array $types, $from ) {
		return Repository::events( $types, $from, self::PER_PAGE, ( $this->current_page() - 1 ) * self::PER_PAGE );
	}

	/**
	 * Renders a link to an order, or its number if the order was deleted.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function render_order_link( $order_id ) {
		if ( ! $order_id ) {
			echo '—';
			return;
		}

		$order = wc_get_order( $order_id );

		if ( $order ) {
			printf(
				'<a href="%s">#%s</a>',
				esc_url( $order->get_edit_order_url() ),
				esc_html( $order->get_order_number() )
			);
		} else {
			printf( '#%d', absint( $order_id ) );
		}
	}

	/**
	 * Opens a list table.
	 *
	 * @param string[] $columns Column labels.
	 * @return void
	 */
	private function table_open( array $columns ) {
		echo '<div class="cmfwc-table-wrap"><table class="widefat striped cmfwc-table"><thead><tr>';
		foreach ( $columns as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	}

	/**
	 * Closes a list table.
	 *
	 * @return void
	 */
	private function table_close() {
		echo '</tbody></table></div>';
	}

	/**
	 * Renders an empty state.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function render_empty( $message ) {
		echo '<p class="cmfwc-empty">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Renders pagination links.
	 *
	 * @param string[] $types Event types.
	 * @param int      $from  Start timestamp.
	 * @return void
	 */
	private function render_pagination( array $types, $from ) {
		$total = (int) ceil( Repository::count_events( $types, $from ) / self::PER_PAGE );

		if ( $total < 2 ) {
			return;
		}

		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $this->current_page(),
				'total'   => $total,
			)
		);

		echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) $links ) . '</div></div>';
	}
}
