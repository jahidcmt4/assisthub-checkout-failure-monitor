<?php
/**
 * Plugin settings access and validation.
 *
 * @package CheckoutMonitor
 */

namespace CMFWC;

defined( 'ABSPATH' ) || exit;

/**
 * Settings stored in a single option.
 */
class Settings {

	const OPTION = 'cmfwc_settings';

	/**
	 * Returns all settings merged over the defaults.
	 *
	 * @return array{alerts_enabled: bool, alert_email: string, alert_threshold: int, capture_js: bool}
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'alerts_enabled'  => true,
				'alert_email'     => (string) get_option( 'admin_email' ),
				'alert_threshold' => 5,
				'capture_js'      => true,
			)
		);
	}

	/**
	 * Validates settings submitted through the Settings API.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array{alerts_enabled: bool, alert_email: string, alert_threshold: int, capture_js: bool}
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$raw     = trim( (string) ( $input['alert_email'] ?? '' ) );
		$email   = sanitize_email( $raw );

		// sanitize_email() can turn bad input into a different "valid" address.
		if ( ! is_email( $email ) || $email !== $raw ) {
			add_settings_error(
				self::OPTION,
				'cmfwc_invalid_email',
				__( 'Enter a valid alert email address. The previous address was kept.', 'assisthub-checkout-failure-monitor' )
			);
			$email = $current['alert_email'];
		}

		return array(
			'alerts_enabled'  => ! empty( $input['alerts_enabled'] ),
			'alert_email'     => $email,
			'alert_threshold' => min( 1000, max( 1, absint( $input['alert_threshold'] ?? 5 ) ) ),
			'capture_js'      => ! empty( $input['capture_js'] ),
		);
	}
}
