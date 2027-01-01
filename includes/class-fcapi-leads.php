<?php
/**
 * WordPress lead, contact form, and registration CAPI tracking (works with or without WooCommerce).
 *
 * @package FunnelCAPI
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks major WordPress form plugins and user registration into FunnelCAPI Lead events.
 */
class FCAPI_Leads {

	/**
	 * Attaches WordPress lead-generation hooks safely when plugins are active.
	 */
	public static function init(): void {
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'handle_cf7' ), 10, 1 );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'handle_wpforms' ), 10, 4 );
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'handle_fluentform' ), 10, 3 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'handle_elementor_form' ), 10, 2 );
		add_action( 'gform_after_submission', array( __CLASS__, 'handle_gravity_form' ), 10, 2 );
		add_action( 'user_register', array( __CLASS__, 'handle_user_register' ), 20, 1 );
	}

	/**
	 * Contact Form 7 hook.
	 *
	 * @param mixed $contact_form WPCF7_ContactForm instance.
	 */
	public static function handle_cf7( mixed $contact_form ): void {
		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$title = ( is_object( $contact_form ) && method_exists( $contact_form, 'title' ) )
			? (string) $contact_form->title()
			: 'Contact Form 7';
		$posted = array();

		if ( class_exists( 'WPCF7_Submission' ) ) {
			$sub = WPCF7_Submission::get_instance();
			if ( $sub && method_exists( $sub, 'get_posted_data' ) ) {
				$raw = $sub->get_posted_data();
				if ( is_array( $raw ) ) {
					$posted = $raw;
				}
			}
		}

		$user_data = self::extract_user_data_from_flat( $posted );
		self::record_and_queue_lead( 'Lead', 'cf7', $title, $user_data );
	}

	/**
	 * WPForms completion hook.
	 *
	 * @param array<int|string, mixed> $fields    Submitted fields.
	 * @param array<string, mixed>     $entry     Raw entry array.
	 * @param array<string, mixed>     $form_data Form config.
	 * @param int                      $entry_id  Saved entry ID.
	 */
	public static function handle_wpforms( array $fields, array $entry, array $form_data, int $entry_id = 0 ): void {
		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$flat = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type  = strtolower( (string) ( $field['type'] ?? '' ) );
			$value = (string) ( $field['value'] ?? '' );
			if ( '' !== $value ) {
				$flat[ $type . '_' . wp_rand( 1, 999 ) ] = $value;
			}
		}

		$title     = (string) ( $form_data['settings']['form_title'] ?? 'WPForms' );
		$user_data = self::extract_user_data_from_flat( $flat );
		$seed      = $entry_id > 0 ? 'wpf_' . $entry_id : '';
		self::record_and_queue_lead( 'Lead', 'wpforms', $title, $user_data, $seed );
	}

	/**
	 * Fluent Forms submission hook.
	 *
	 * @param int                  $entry_id  Entry ID.
	 * @param array<string, mixed> $form_data Submitted data.
	 * @param mixed                $form      Form object.
	 */
	public static function handle_fluentform( int $entry_id, array $form_data, mixed $form = null ): void {
		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$title = ( is_object( $form ) && isset( $form->title ) ) ? (string) $form->title : 'Fluent Forms';
		self::record_and_queue_lead(
			'Lead',
			'fluentform',
			$title,
			self::extract_user_data_from_flat( $form_data ),
			$entry_id > 0 ? 'ff_' . $entry_id : ''
		);
	}

	/**
	 * Elementor Pro Forms submission hook.
	 *
	 * @param mixed $record  Elementor Form_Record instance.
	 * @param mixed $handler Elementor Ajax_Handler.
	 */
	public static function handle_elementor_form( mixed $record, mixed $handler = null ): void {
		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$flat  = array();
		$title = 'Elementor Form';
		if ( is_object( $record ) ) {
			if ( method_exists( $record, 'get_form_settings' ) ) {
				$title = (string) ( $record->get_form_settings( 'form_name' ) ?: $title );
			}
			if ( method_exists( $record, 'get' ) ) {
				$fields = $record->get( 'fields' );
				if ( is_array( $fields ) ) {
					foreach ( $fields as $key => $field ) {
						$flat[ (string) $key ] = is_array( $field ) ? (string) ( $field['value'] ?? '' ) : (string) $field;
					}
				}
			}
		}

		self::record_and_queue_lead( 'Lead', 'elementor', $title, self::extract_user_data_from_flat( $flat ) );
	}

	/**
	 * Gravity Forms submission hook.
	 *
	 * @param array<string, mixed> $entry Submitted entry.
	 * @param array<string, mixed> $form  Gravity Form array.
	 */
	public static function handle_gravity_form( array $entry, array $form ): void {
		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$flat = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$fid  = is_object( $field ) ? (string) $field->id : (string) ( $field['id'] ?? '' );
			$type = is_object( $field ) ? strtolower( (string) $field->type ) : strtolower( (string) ( $field['type'] ?? '' ) );
			if ( '' !== $fid && isset( $entry[ $fid ] ) && is_scalar( $entry[ $fid ] ) ) {
				$flat[ $type . '_' . $fid ] = (string) $entry[ $fid ];
			}
		}

		$title    = (string) ( $form['title'] ?? 'Gravity Forms' );
		$entry_id = (string) ( $entry['id'] ?? '' );
		self::record_and_queue_lead(
			'Lead',
			'gravityforms',
			$title,
			self::extract_user_data_from_flat( $flat ),
			'' !== $entry_id ? 'gf_' . $entry_id : ''
		);
	}

	/**
	 * Tracks new WordPress user registration as CompleteRegistration.
	 *
	 * @param int $user_id Newly registered user ID.
	 */
	public static function handle_user_register( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		$settings = FCAPI_Settings::get_all();
		if ( empty( $settings['track_leads'] ) || ! FCAPI_Attribution::has_consent() ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		self::record_and_queue_lead(
			'CompleteRegistration',
			'wp_user',
			'Account Registration',
			array(
				'em'          => (string) $user->user_email,
				'fn'          => (string) $user->first_name,
				'ln'          => (string) $user->last_name,
				'external_id' => (string) $user->ID,
			),
			'reg_' . $user_id
		);
	}

	/**
	 * Records a server-side lead/registration event and queues Meta CAPI delivery.
	 *
	 * @param string               $event_name Event name (Lead, Contact, CompleteRegistration).
	 * @param string               $source     Integration key.
	 * @param string               $label      Form or flow label.
	 * @param array<string, mixed> $pii        Extracted user PII fields.
	 * @param string               $seed_id    Optional deterministic event_id seed.
	 */
	public static function record_and_queue_lead( string $event_name, string $source, string $label, array $pii = array(), string $seed_id = '' ): bool {
		global $wpdb;

		$event_id = '' !== $seed_id
			? 'fcapi_' . substr( hash_hmac( 'sha256', $seed_id, wp_salt( 'auth' ) ), 0, 20 )
			: 'fcapi_' . $source . '_' . bin2hex( random_bytes( 8 ) );

		// The browser Pixel's event ID for this submission, so Meta counts it once.
		if ( 'Lead' === $event_name && isset( $_COOKIE['fcapi_lead_eid'] ) ) {
			$browser_id = sanitize_text_field( wp_unslash( $_COOKIE['fcapi_lead_eid'] ) );
			if ( preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $browser_id ) ) {
				$event_id = $browser_id;
			}
		}

		$table = $wpdb->prefix . 'fcapi_events';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom FunnelCAPI events table.
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE event_id = %s LIMIT 1',
				$table,
				$event_id
			)
		);
		if ( null !== $existing ) {
			return false;
		}

		$utms = FCAPI_Attribution::get_utms();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom FunnelCAPI events table.
		$wpdb->insert(
			$table,
			array(
				'session_hash' => FCAPI_Attribution::get_session_hash(),
				'event_name'   => sanitize_text_field( $event_name ),
				'event_id'     => $event_id,
				'order_id'     => null,
				'utm_source'   => '' !== $utms['utm_source'] ? $utms['utm_source'] : null,
				'utm_campaign' => '' !== $utms['utm_campaign'] ? $utms['utm_campaign'] : null,
				'event_value'  => 0.00,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%f', '%s' )
		);

		$user_data = array_merge(
			array(
				'client_ip_address' => FCAPI_Attribution::get_client_ip(),
				'client_user_agent' => FCAPI_Attribution::get_user_agent(),
				'fbc'               => FCAPI_Attribution::get_fbc(),
				'fbp'               => FCAPI_Attribution::get_fbp(),
			),
			$pii
		);

		if ( empty( $user_data['em'] ) && is_user_logged_in() && function_exists( 'wp_get_current_user' ) ) {
			$cur = wp_get_current_user();
			if ( $cur && $cur->ID > 0 ) {
				$user_data['em']          = (string) $cur->user_email;
				$user_data['fn']          = (string) $cur->first_name;
				$user_data['ln']          = (string) $cur->last_name;
				$user_data['external_id'] = (string) $cur->ID;
			}
		}

		$payload = array(
			'event_name'       => sanitize_text_field( $event_name ),
			'event_id'         => $event_id,
			'event_source_url' => home_url( '/' ),
			'user_data'        => $user_data,
			'custom_data'      => array(
				'content_name'     => substr( sanitize_text_field( $label ), 0, 128 ),
				'content_category' => sanitize_key( $source ),
			),
		);

		/**
		 * Filters server-side lead payload before queuing CAPI delivery.
		 *
		 * @param array<string, mixed> $payload Event payload array.
		 * @param string               $source  Form/lead source slug.
		 */
		$payload = apply_filters( 'fcapi_lead_event_payload', $payload, $source );

		return FCAPI_CAPI::queue_event( $payload );
	}

	/**
	 * Extracts sanitized Meta user_data keys from generic key-value form maps.
	 *
	 * @param array<int|string, mixed> $fields Flat form submission values.
	 * @return array<string, string>
	 */
	private static function extract_user_data_from_flat( array $fields ): array {
		$user = array();

		foreach ( $fields as $raw_key => $raw_val ) {
			if ( is_array( $raw_val ) ) {
				$raw_val = implode( ' ', array_filter( array_map( 'strval', $raw_val ) ) );
			}
			if ( ! is_scalar( $raw_val ) ) {
				continue;
			}
			$val = trim( (string) $raw_val );
			$key = strtolower( (string) $raw_key );
			if ( '' === $val ) {
				continue;
			}

			if ( empty( $user['em'] ) && ( false !== strpos( $key, 'email' ) || false !== strpos( $key, 'e-mail' ) || is_email( $val ) ) ) {
				$clean_email = sanitize_email( $val );
				if ( '' !== $clean_email ) {
					$user['em'] = $clean_email;
				}
			} elseif ( empty( $user['ph'] ) && ( false !== strpos( $key, 'phone' ) || false !== strpos( $key, 'tel' ) || false !== strpos( $key, 'mobile' ) ) ) {
				$user['ph'] = sanitize_text_field( $val );
			} elseif ( empty( $user['fn'] ) && ( false !== strpos( $key, 'first' ) || 'name' === $key || 'your-name' === $key ) ) {
				$user['fn'] = sanitize_text_field( $val );
			} elseif ( empty( $user['ln'] ) && false !== strpos( $key, 'last' ) ) {
				$user['ln'] = sanitize_text_field( $val );
			}
		}

		return $user;
	}
}
