<?php
/**
 * Server-side landing attribution (_fbc, UTMs), session hashing, and consent gate.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles landing cookies, cookieless session hashing, and consent evaluation.
 */
class FCAPI_Attribution {

	public const FBC_COOKIE = '_fbc';
	public const FBP_COOKIE = '_fbp';
	public const UTM_COOKIE = 'fcapi_utm';

	/**
	 * Captures fbclid and UTM parameters on storefront requests.
	 */
	public static function capture_landing_params(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public landing query parameters.
		if ( isset( $_GET['fbclid'] ) ) {
			$fbclid = sanitize_text_field( (string) wp_unslash( $_GET['fbclid'] ) );
			if ( '' !== $fbclid && strlen( $fbclid ) <= 255 && preg_match( '/^[A-Za-z0-9._-]+$/', $fbclid ) ) {
				$fbc = self::format_fbc( $fbclid, time() );
				self::set_first_party_cookie( self::FBC_COOKIE, $fbc, time() + ( 90 * DAY_IN_SECONDS ) );
				$_COOKIE[ self::FBC_COOKIE ] = $fbc;
			}
		}

		$utm_source   = isset( $_GET['utm_source'] ) ? substr( sanitize_text_field( (string) wp_unslash( $_GET['utm_source'] ) ), 0, 128 ) : '';
		$utm_campaign = isset( $_GET['utm_campaign'] ) ? substr( sanitize_text_field( (string) wp_unslash( $_GET['utm_campaign'] ) ), 0, 128 ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' !== $utm_source || '' !== $utm_campaign ) {
			$existing = self::get_utms();
			$utms     = array(
				'utm_source'   => '' !== $utm_source ? $utm_source : $existing['utm_source'],
				'utm_campaign' => '' !== $utm_campaign ? $utm_campaign : $existing['utm_campaign'],
			);
			$encoded  = (string) wp_json_encode( $utms );
			self::set_first_party_cookie( self::UTM_COOKIE, $encoded, 0 );
			$_COOKIE[ self::UTM_COOKIE ] = $encoded;
		}
	}

	/**
	 * Formats an fbclid into Meta's _fbc cookie specification.
	 */
	public static function format_fbc( string $fbclid, int $timestamp ): string {
		return sprintf( 'fb.1.%d.%s', $timestamp, $fbclid );
	}

	/**
	 * Returns sanitized _fbc cookie if present.
	 */
	public static function get_fbc(): string {
		if ( ! isset( $_COOKIE[ self::FBC_COOKIE ] ) ) {
			return '';
		}
		return substr( sanitize_text_field( (string) wp_unslash( $_COOKIE[ self::FBC_COOKIE ] ) ), 0, 255 );
	}

	/**
	 * Returns sanitized _fbp cookie if present.
	 */
	public static function get_fbp(): string {
		if ( ! isset( $_COOKIE[ self::FBP_COOKIE ] ) ) {
			return '';
		}
		return substr( sanitize_text_field( (string) wp_unslash( $_COOKIE[ self::FBP_COOKIE ] ) ), 0, 255 );
	}

	/**
	 * Returns captured landing UTM source and campaign.
	 *
	 * @return array{utm_source: string, utm_campaign: string}
	 */
	public static function get_utms(): array {
		$utms = array(
			'utm_source'   => '',
			'utm_campaign' => '',
		);

		if ( ! isset( $_COOKIE[ self::UTM_COOKIE ] ) ) {
			return $utms;
		}

		$raw_cookie = sanitize_text_field( (string) wp_unslash( $_COOKIE[ self::UTM_COOKIE ] ) );
		$decoded    = json_decode( $raw_cookie, true );
		if ( is_array( $decoded ) ) {
			$utms['utm_source']   = substr( sanitize_text_field( (string) ( $decoded['utm_source'] ?? '' ) ), 0, 128 );
			$utms['utm_campaign'] = substr( sanitize_text_field( (string) ( $decoded['utm_campaign'] ?? '' ) ), 0, 128 );
		}

		return $utms;
	}

	/**
	 * Generates a 32-char daily-salted SHA-256 session hash (cookieless fallback).
	 */
	public static function get_session_hash(): string {
		$ip = self::get_client_ip();
		$ua = self::get_user_agent();

		return substr( hash_hmac( 'sha256', $ip . '|' . $ua . '|' . gmdate( 'Y-m-d' ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Returns sanitized client IP address.
	 */
	public static function get_client_ip(): string {
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Returns sanitized client User-Agent string.
	 */
	public static function get_user_agent(): string {
		if ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return '';
		}
		return substr( sanitize_text_field( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 512 );
	}

	/**
	 * Evaluates tracking consent before firing Pixel or CAPI events.
	 */
	public static function has_consent(): bool {
		$settings = FCAPI_Settings::get_all();
		$consent  = true;

		if ( ! empty( $settings['consent_required'] ) ) {
			$cookie_name = (string) ( $settings['consent_cookie'] ?? '' );
			$consent     = false;

			if ( '' !== $cookie_name && isset( $_COOKIE[ $cookie_name ] ) ) {
				$raw_val = strtolower( trim( sanitize_text_field( (string) wp_unslash( $_COOKIE[ $cookie_name ] ) ) ) );
				$denied  = array( '', '0', 'false', 'no', 'deny', 'denied', 'reject', 'rejected' );
				$consent = ! in_array( $raw_val, $denied, true );
			}
		}

		/**
		 * Filters whether tracking consent is granted for the current request.
		 *
		 * @param bool $consent Evaluated consent status.
		 */
		return (bool) apply_filters( 'fcapi_has_tracking_consent', $consent );
	}

	/**
	 * Writes a first-party cookie safely when headers have not yet been sent.
	 */
	private static function set_first_party_cookie( string $name, string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => defined( 'COOKIEPATH' ) ? (string) COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? (string) COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}
}
