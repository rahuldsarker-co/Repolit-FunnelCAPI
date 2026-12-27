<?php
/**
 * Encrypted BYOK settings store and wp-config.php constant overrides.
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages plugin credentials and consent settings securely at rest.
 */
class FCAPI_Settings {

	public const OPTION_NAME = 'fcapi_settings';

	/**
	 * Returns full settings including decrypted token and constant lock flags.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$defaults = array(
			'pixel_id'          => '',
			'access_token'      => '',
			'test_event_code'   => '',
			'consent_required'  => false,
			'consent_cookie'    => '',
			'consent_js_hook'   => '',
			'track_leads'       => true,
			'purchase_statuses' => array( 'processing', 'completed' ),
		);

		$settings = wp_parse_args( $stored, $defaults );

		$pixel_locked = defined( 'FCAPI_PIXEL_ID' ) && '' !== (string) FCAPI_PIXEL_ID;
		$token_locked = defined( 'FCAPI_META_TOKEN' ) && '' !== (string) FCAPI_META_TOKEN;

		$decrypted_token = self::decrypt( (string) $settings['access_token'] );

		return array(
			'pixel_id'            => $pixel_locked ? sanitize_text_field( (string) FCAPI_PIXEL_ID ) : sanitize_text_field( (string) $settings['pixel_id'] ),
			'access_token'        => $token_locked ? (string) FCAPI_META_TOKEN : $decrypted_token,
			'test_event_code'     => sanitize_text_field( (string) $settings['test_event_code'] ),
			'consent_required'    => (bool) $settings['consent_required'],
			'consent_cookie'      => sanitize_text_field( (string) $settings['consent_cookie'] ),
			'consent_js_hook'     => sanitize_text_field( (string) $settings['consent_js_hook'] ),
			'track_leads'         => (bool) $settings['track_leads'],
			'purchase_statuses'   => self::sanitize_purchase_statuses( $settings['purchase_statuses'] ),
			'pixel_id_locked'     => $pixel_locked,
			'access_token_locked' => $token_locked,
		);
	}

	/**
	 * Returns safe settings for admin REST/UI responses (never exposes plaintext token).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_public(): array {
		$settings = self::get_all();
		$token    = (string) $settings['access_token'];
		unset( $settings['access_token'] );

		$settings['has_access_token']    = '' !== $token;
		$settings['access_token_source'] = $settings['access_token_locked']
			? 'constant'
			: ( '' !== $token ? 'db' : 'none' );

		return $settings;
	}

	/**
	 * Sanitizes, encrypts token, and persists settings.
	 *
	 * @param array<string, mixed> $input Raw settings payload.
	 * @return array<string, mixed> Updated full settings.
	 */
	public static function save( array $input ): array {
		$existing = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$encrypted_token = isset( $existing['access_token'] ) ? (string) $existing['access_token'] : '';

		if ( ! empty( $input['clear_access_token'] ) ) {
			$encrypted_token = '';
		} elseif ( isset( $input['access_token'] ) && '' !== trim( (string) $input['access_token'] ) ) {
			$encrypted_token = self::encrypt( sanitize_text_field( (string) $input['access_token'] ) );
		}

		$to_store = array(
			'pixel_id'          => isset( $input['pixel_id'] ) ? sanitize_text_field( (string) $input['pixel_id'] ) : sanitize_text_field( (string) ( $existing['pixel_id'] ?? '' ) ),
			'access_token'      => $encrypted_token,
			'test_event_code'   => isset( $input['test_event_code'] ) ? sanitize_text_field( (string) $input['test_event_code'] ) : sanitize_text_field( (string) ( $existing['test_event_code'] ?? '' ) ),
			'consent_required'  => array_key_exists( 'consent_required', $input ) ? (bool) $input['consent_required'] : (bool) ( $existing['consent_required'] ?? false ),
			'consent_cookie'    => isset( $input['consent_cookie'] ) ? sanitize_text_field( (string) $input['consent_cookie'] ) : sanitize_text_field( (string) ( $existing['consent_cookie'] ?? '' ) ),
			'consent_js_hook'   => isset( $input['consent_js_hook'] ) ? sanitize_text_field( (string) $input['consent_js_hook'] ) : sanitize_text_field( (string) ( $existing['consent_js_hook'] ?? '' ) ),
			'track_leads'       => array_key_exists( 'track_leads', $input ) ? (bool) $input['track_leads'] : (bool) ( $existing['track_leads'] ?? true ),
			'purchase_statuses' => array_key_exists( 'purchase_statuses', $input ) ? self::sanitize_purchase_statuses( $input['purchase_statuses'] ) : self::sanitize_purchase_statuses( $existing['purchase_statuses'] ?? array( 'processing', 'completed' ) ),
		);

		update_option( self::OPTION_NAME, $to_store, false );

		return self::get_all();
	}

	/**
	 * Sanitizes allowed WooCommerce order statuses that trigger Purchase tracking.
	 *
	 * @param mixed $raw Raw status list.
	 * @return array<int, string>
	 */
	public static function sanitize_purchase_statuses( mixed $raw ): array {
		$allowed = array( 'processing', 'completed', 'on-hold' );
		if ( ! is_array( $raw ) ) {
			return array( 'processing', 'completed' );
		}

		$clean = array();
		foreach ( $raw as $status ) {
			if ( ! is_scalar( $status ) ) {
				continue;
			}
			$slug = strtolower( trim( str_replace( 'wc-', '', (string) $status ) ) );
			if ( in_array( $slug, $allowed, true ) && ! in_array( $slug, $clean, true ) ) {
				$clean[] = $slug;
			}
		}

		return ! empty( $clean ) ? $clean : array( 'processing', 'completed' );
	}

	/**
	 * Encrypts a secret string using Sodium or OpenSSL Encrypt-then-MAC fallback.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$key   = substr( self::derive_key( 'fcapi_sodium_key' ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = sodium_crypto_secretbox( $plaintext, $nonce, $key );

			return 's1:' . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$enc_key    = self::derive_key( 'fcapi_openssl_enc' );
		$mac_key    = self::derive_key( 'fcapi_openssl_mac' );
		$iv         = random_bytes( 16 );
		$ciphertext = openssl_encrypt( $plaintext, 'aes-256-cbc', $enc_key, OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return '';
		}

		$mac = hash_hmac( 'sha256', $iv . $ciphertext, $mac_key, true );

		return 'o1:' . base64_encode( $mac . $iv . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypts a value encrypted by self::encrypt(). Fails closed to empty string.
	 */
	public static function decrypt( string $encoded ): string {
		if ( '' === $encoded ) {
			return '';
		}

		if ( str_starts_with( $encoded, 's1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}

			$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$box   = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$key   = substr( self::derive_key( 'fcapi_sodium_key' ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
			$plain = sodium_crypto_secretbox_open( $box, $nonce, $key );

			return false === $plain ? '' : $plain;
		}

		if ( str_starts_with( $encoded, 'o1:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $encoded, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( false === $raw || strlen( $raw ) <= 48 ) {
				return '';
			}

			$mac        = substr( $raw, 0, 32 );
			$iv         = substr( $raw, 32, 16 );
			$ciphertext = substr( $raw, 48 );

			$mac_key  = self::derive_key( 'fcapi_openssl_mac' );
			$expected = hash_hmac( 'sha256', $iv . $ciphertext, $mac_key, true );
			if ( ! hash_equals( $expected, $mac ) ) {
				return '';
			}

			$enc_key = self::derive_key( 'fcapi_openssl_enc' );
			$plain   = openssl_decrypt( $ciphertext, 'aes-256-cbc', $enc_key, OPENSSL_RAW_DATA, $iv );

			return false === $plain ? '' : $plain;
		}

		return '';
	}

	/**
	 * Derives a domain-separated 32-byte key from WordPress auth salt.
	 */
	private static function derive_key( string $context ): string {
		return hash_hmac( 'sha256', $context, wp_salt( 'auth' ), true );
	}
}
