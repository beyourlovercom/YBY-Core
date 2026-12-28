<?php
/**
 * BYL ERP WordPress Connector foundation.
 *
 * @package YBY_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-yby-subscriber-snapshot.php';
// Creator provider is loaded lazily below to coexist with standalone WWW Canary.
require_once __DIR__ . '/class-yby-native-subscriber-snapshot.php';
require_once __DIR__ . '/class-yby-connector-newsletter-readonly.php';
require_once __DIR__ . '/class-yby-content-erp-contract.php';
require_once __DIR__ . '/class-yby-blog-erp-contract.php';
require_once __DIR__ . '/class-yby-connector-affiliate-welcome.php';

/**
 * Connector foundation settings and truthful environment detection.
 */
class YBY_Connector {
	const OPTION = 'yby_core_connector_options';
	const SECRET_OPTION = 'yby_core_connector_secret';
	const CONTRACT_VERSION = '1';
	const TIMESTAMP_TOLERANCE = 300;
	const NONCE_TTL = 600;
	const RATE_LIMIT_WINDOW = 60;
	const RATE_LIMIT_MAX_REQUESTS = 60;
	const SNAPSHOT_MAX_LIMIT = 100;
	const REST_NAMESPACE = 'andy-core/v1/erp';

	/**
	 * Register connector-owned WooCommerce order status hooks.
	 */
	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_completed_delivered_status' ), 10, 0 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_completed_delivered_status' ), 10, 1 );
		add_filter( 'woocommerce_order_is_paid', array( __CLASS__, 'delivered_order_is_paid' ), 10, 2 );
		// The callback itself is default-OFF, including when the site opts in from its child theme.
		add_filter( 'affwp_email_tags', array( 'YBY_Connector_Affiliate_Welcome', 'tags' ) );
		add_filter( 'affwp_notify_on_approval', array( 'YBY_Connector_Affiliate_Welcome', 'allow_native_approval' ), PHP_INT_MAX );
	}

	/**
	 * Register the ERP completed-and-delivered WooCommerce order status.
	 *
	 * @return void
	 */
	public static function register_completed_delivered_status() {
		register_post_status(
			'wc-delivered',
			array(
				'label'                     => 'Completed & Delivered / 完结&送达',
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop(
					'Completed & Delivered / 完结&送达 <span class="count">(%s)</span>',
					'Completed & Delivered / 完结&送达 <span class="count">(%s)</span>',
					'yby-core'
				),
			)
		);
	}

	/**
	 * Add the status to WooCommerce's order-status list.
	 *
	 * @param array<string, string> $statuses Existing order statuses.
	 * @return array<string, string>
	 */
	public static function add_completed_delivered_status( $statuses ) {
		$updated_statuses = array();
		$inserted         = false;

		foreach ( $statuses as $status_key => $status_label ) {
			$updated_statuses[ $status_key ] = $status_label;

			if ( 'wc-completed' === $status_key ) {
				$updated_statuses['wc-delivered'] = 'Completed & Delivered / 完结&送达';
				$inserted                         = true;
			}
		}

		if ( ! $inserted ) {
			$updated_statuses['wc-delivered'] = 'Completed & Delivered / 完结&送达';
		}

		return $updated_statuses;
	}

	/**
	 * Preserve the native paid readback for confirmed delivered orders.
	 *
	 * Do not extend wc_get_is_paid_statuses(): Woo uses that global list
	 * to fire payment-status transition hooks. This filter is read-only
	 * and requires the stored date in edit context, not a view fallback.
	 *
	 * @param bool     $is_paid Existing WooCommerce result.
	 * @param WC_Order $order   Current order.
	 * @return bool
	 */
	public static function delivered_order_is_paid( $is_paid, $order ) {
		if ( ! ( $order instanceof WC_Order ) || 'delivered' !== $order->get_status( 'edit' ) ) {
			return $is_paid;
		}

		$paid_at = $order->get_date_paid( 'edit' );
		return $paid_at instanceof DateTimeInterface && $paid_at->getTimestamp() > 0;
	}

	public static function defaults() {
		return array(
			'enabled'        => false,
			'connection_key' => '',
			'key_id'         => '',
		);
	}

	/**
	 * Canonical signing string: METHOD + "\n" + exact PATH_WITH_QUERY + "\n" +
	 * TIMESTAMP + "\n" + NONCE + "\n" + CONNECTION_KEY + "\n" +
	 * IDEMPOTENCY_KEY + "\n" + SHA256(RAW_BODY).
	 */
	public static function canonical_string( $method, $path_with_query, $timestamp, $nonce, $connection_key, $idempotency_key, $body = '' ) {
		return strtoupper( (string) $method ) . "\n" . (string) $path_with_query . "\n" . (string) $timestamp . "\n" . (string) $nonce . "\n" . (string) $connection_key . "\n" . (string) $idempotency_key . "\n" . hash( 'sha256', (string) $body );
	}

	public static function sign( $method, $path_with_query, $timestamp, $nonce, $connection_key, $idempotency_key, $body, $secret ) {
		return hash_hmac( 'sha256', self::canonical_string( $method, $path_with_query, $timestamp, $nonce, $connection_key, $idempotency_key, $body ), (string) $secret );
	}

	public static function secret_configured() { return '' !== self::get_secret(); }

	/** Generate/rotate and return the secret only to the immediate admin response. */
	public static function generate_secret() {
		$secret = function_exists( 'wp_generate_password' ) ? wp_generate_password( 64, true, true ) : bin2hex( random_bytes( 32 ) );
		return self::store_secret( $secret ) ? $secret : false;
	}

	private static function get_secret() {
		$stored = get_option( self::SECRET_OPTION, array() );
		if ( ! is_array( $stored ) || empty( $stored['ciphertext'] ) || empty( $stored['iv'] ) ) { return ''; }
		return self::decrypt_secret( $stored['ciphertext'], $stored['iv'] );
	}

	private static function store_secret( $secret ) {
		$encrypted = self::encrypt_secret( $secret );
		if ( false === $encrypted ) { return false; }
		$stored = array( 'ciphertext' => $encrypted['ciphertext'], 'iv' => $encrypted['iv'], 'mac' => $encrypted['mac'], 'version' => 1 );
		return false === get_option( self::SECRET_OPTION, false ) ? add_option( self::SECRET_OPTION, $stored, '', false ) : update_option( self::SECRET_OPTION, $stored, false );
	}

	private static function encryption_key() {
		$salts = array();
		foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY' ) as $constant ) {
			if ( ! defined( $constant ) || '' === constant( $constant ) ) { return ''; }
			$salts[] = constant( $constant );
		}
		return hash( 'sha256', implode( '|', $salts ), true );
	}

	private static function encrypt_secret( $secret ) {
		$key = self::encryption_key();
		if ( ! function_exists( 'openssl_encrypt' ) || '' === $key ) { return false; }
		$iv = function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 );
		$ciphertext = openssl_encrypt( (string) $secret, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ciphertext ) { return false; }
		$ciphertext = base64_encode( $ciphertext );
		$encoded_iv = base64_encode( $iv );
		return array( 'ciphertext' => $ciphertext, 'iv' => $encoded_iv, 'mac' => hash_hmac( 'sha256', $encoded_iv . '|' . $ciphertext, $key ) );
	}

	private static function decrypt_secret( $ciphertext, $iv ) {
		$key = self::encryption_key();
		if ( ! function_exists( 'openssl_decrypt' ) || '' === $key ) { return ''; }
		$stored = get_option( self::SECRET_OPTION, array() );
		if ( ! is_string( $ciphertext ) || ! is_string( $iv ) || ! is_array( $stored ) || ! is_string( $stored['mac'] ?? null ) || '' === $stored['mac'] || ! hash_equals( $stored['mac'], hash_hmac( 'sha256', $iv . '|' . $ciphertext, $key ) ) ) { return ''; }
		$decoded_ciphertext = base64_decode( (string) $ciphertext, true );
		$decoded_iv = base64_decode( (string) $iv, true );
		if ( false === $decoded_ciphertext || '' === $decoded_ciphertext || false === $decoded_iv || 16 !== strlen( $decoded_iv ) ) { return ''; }
		$plain = openssl_decrypt( $decoded_ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $decoded_iv );
		return false === $plain ? '' : (string) $plain;
	}

	public static function authenticate( $request ) {
		$scoped = YBY_Connector_Newsletter_Readonly::authenticate( $request );
		if ( null !== $scoped ) { return $scoped; }
		if ( ! self::is_https() ) { return self::auth_error( 'AUTH_INVALID', 'HTTPS is required.', 403, false ); }
		$options = self::get_options();
		$secret = self::get_secret();
		$headers = array();
		foreach ( array( 'connection_key' => 'X-YBY-Connection-Key', 'key_id' => 'X-YBY-Key-Id', 'timestamp' => 'X-YBY-Timestamp', 'nonce' => 'X-YBY-Nonce', 'idempotency_key' => 'X-YBY-Idempotency-Key', 'signature' => 'X-YBY-Signature' ) as $key => $header ) { $headers[ $key ] = self::request_header( $request, $header ); }
		$headers['signature_version'] = self::request_header_exact( $request, 'X-YBY-Signature-Version' );
		if ( 'v1' !== $headers['signature_version'] ) { return self::auth_error( 'CONTRACT_VERSION_UNSUPPORTED', 'Signature version must be v1.', 400, false ); }
		if ( empty( $options['enabled'] ) || ! self::has_identity( $options ) || '' === $secret || $headers['connection_key'] !== $options['connection_key'] || $headers['key_id'] !== $options['key_id'] ) { return self::auth_error( 'AUTH_INVALID', 'Request identity is invalid.', 401, false ); }
		if ( ! ctype_digit( $headers['timestamp'] ) || abs( time() - (int) $headers['timestamp'] ) > self::TIMESTAMP_TOLERANCE ) { return self::auth_error( 'AUTH_INVALID', 'Request timestamp is stale or invalid.', 401, false ); }
		if ( ! preg_match( '/^[A-Za-z0-9._:-]{8,128}$/', $headers['nonce'] ) || '' === $headers['signature'] ) { return self::auth_error( 'AUTH_INVALID', 'Request authentication fields are invalid.', 401, false ); }
		$expected = self::sign( self::request_method( $request ), self::request_path_with_query( $request ), $headers['timestamp'], $headers['nonce'], $headers['connection_key'], $headers['idempotency_key'], self::request_body( $request ), $secret );
		if ( ! hash_equals( $expected, $headers['signature'] ) ) { return self::auth_error( 'AUTH_INVALID', 'Request signature is invalid.', 401, false ); }
		$nonce_key = 'yby_conn_nonce_' . hash( 'sha256', $headers['key_id'] . ':' . $headers['connection_key'] . ':' . $headers['nonce'] );
		if ( get_transient( $nonce_key ) ) { return self::auth_error( 'REPLAY_DETECTED', 'Request nonce has already been used.', 409, false ); }
		$rate_key = 'yby_conn_rate_' . hash( 'sha256', $headers['key_id'] . ':' . $headers['connection_key'] );
		$count = (int) get_transient( $rate_key );
		if ( $count >= self::RATE_LIMIT_MAX_REQUESTS ) { return self::auth_error( 'RATE_LIMITED', 'Rate limit exceeded.', 429, true ); }
		set_transient( $nonce_key, 1, self::NONCE_TTL );
		set_transient( $rate_key, $count + 1, self::RATE_LIMIT_WINDOW );
		return true;
	}

	private static function auth_error( $code, $message, $status, $retryable ) {
		return new WP_Error( $code, $message, array( 'status' => (int) $status, 'retryable' => (bool) $retryable ) );
	}

	public static function is_https() { return function_exists( 'is_ssl' ) && is_ssl(); }

	public static function register_routes() {
        // The standalone WWW Creator Canary owns this route while active.
        // Defer loading its identically named class until REST initialization;
        // eager require_once at plugin load can PHP-fatal when both are installed.
        $canary_callback = array('YBY_Creator_Readonly_History', 'register_routes');
        if (defined('BYL_CREATOR_REMOTE_API_ENABLED') &&
            BYL_CREATOR_REMOTE_API_ENABLED === true &&
            false === has_action('rest_api_init', $canary_callback)) {
            if (!class_exists('YBY_Creator_Readonly_History', false)) {
                require_once __DIR__ . '/class-yby-creator-readonly-history.php';
            }
            YBY_Creator_Readonly_History::register_routes();
        }
		register_rest_route( self::REST_NAMESPACE, '/health', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'dispatch_health' ), 'permission_callback' => '__return_true' ) );
		foreach ( array( 'affiliates', 'coupons', 'referrals', 'payouts', 'subscribers', 'email-templates', 'woo-email-settings' ) as $resource ) {
			register_rest_route( self::REST_NAMESPACE, '/snapshot/' . $resource, array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'dispatch_snapshot' ), 'permission_callback' => '__return_true' ) );
		}
		register_rest_route( self::REST_NAMESPACE, '/woo-email/manage', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_woo_email_manage' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/affiliates/welcome/send', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_queued_welcome' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/affiliates/provision', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_affiliate_provision' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/affiliates/check', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_affiliate_check' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/affiliates/(?P<affiliate_id>\\d+)/status', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_affiliate_status' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/coupons/check', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_coupon_check' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/coupons/provision', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_coupon_provision' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/payouts/complete', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_payout_complete' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/wordpress/users/(?P<user_id>\\d+)/password', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_wordpress_password' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( self::REST_NAMESPACE, '/content/preview', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_content_preview' ), 'permission_callback' => '__return_true' ) );
		foreach ( array( 'preview', 'publish', 'status' ) as $action ) {
			register_rest_route( self::REST_NAMESPACE, '/blog/' . $action, array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_blog_' . $action ), 'permission_callback' => '__return_true' ) );
		}
		register_rest_route( self::REST_NAMESPACE, '/content/publish', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'dispatch_content_publish' ), 'permission_callback' => '__return_true' ) );
	}


	public static function dispatch_content_preview( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) {
			return self::error_response( $auth, $request );
		}

		$input = YBY_Content_ERP_Contract::validate(
			self::json_params( $request ),
			self::request_header( $request, 'X-YBY-Connection-Key' )
		);
		if ( is_wp_error( $input ) ) {
			return self::error_response( $input, $request );
		}

		return array(
			'ok'               => true,
			'contract_version' => self::CONTRACT_VERSION,
			'request_id'       => self::request_id(),
			'connection_key'   => self::request_header( $request, 'X-YBY-Connection-Key' ),
			'data'             => YBY_Content_ERP_Contract::preview( $input ),
		);
	}

	public static function dispatch_blog_preview( $request ) {
		return self::dispatch_blog_read( $request, 'preview' );
	}

	public static function dispatch_blog_status( $request ) {
		return self::dispatch_blog_read( $request, 'status' );
	}

	private static function dispatch_blog_read( $request, $operation ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$result = YBY_Blog_ERP_Contract::$operation( self::json_params( $request ) );
		return is_wp_error( $result ) ? self::error_response( $result, $request ) : self::mutation_success( $result, $request, self::request_id() );
	}

	public static function dispatch_blog_publish( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		$rid = self::request_id();
		$endpoint = '/blog/publish';
		$input = YBY_Blog_ERP_Contract::validate( self::json_params( $request ) );
		if ( is_wp_error( $input ) ) { return self::mutation_failure( $input->get_error_code(), $input->get_error_message(), self::error_status( $input ), false, $request, $rid, $endpoint, $key ); }
		$begin = YBY_Connector_Idempotency::begin( self::request_header( $request, 'X-YBY-Connection-Key' ), 'blog.publish', $key, $input );
		if ( is_wp_error( $begin ) ) { return self::mutation_failure( $begin->get_error_code(), $begin->get_error_message(), self::error_status( $begin ), false, $request, $rid, $endpoint, $key ); }
		if ( 'replay' === $begin['status'] ) { return self::mutation_success( $begin['record']['result'], $request, $rid ); }
		if ( 'failed' === $begin['status'] ) { return self::mutation_failure( $begin['record']['failure_code'], 'Previous publication requires reconciliation.', 409, false, $request, $rid, $endpoint, $key ); }
		try { $result = YBY_Blog_ERP_Contract::publish( $input ); }
		catch ( Throwable $e ) { $result = new WP_Error( 'BLOG_WRITE_REVIEW', 'Review the actual post before retrying.', array( 'status' => 502 ) ); }
		if ( is_wp_error( $result ) ) {
			YBY_Connector_Idempotency::fail( $begin['id'], $result->get_error_code(), false );
			return self::mutation_failure( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), false, $request, $rid, $endpoint, $key );
		}
		if ( true !== YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) { return self::mutation_failure( 'BLOG_WRITE_REVIEW', 'Provider result requires reconciliation.', 502, false, $request, $rid, $endpoint, $key ); }
		self::audit( $request, $rid, $endpoint, $key, $result, 'OK', true, false );
		return self::mutation_success( $result, $request, $rid );
	}

	public static function dispatch_content_publish( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) {
			return self::error_response( $auth, $request );
		}

		$request_id      = self::request_id();
		$endpoint        = '/content/publish';
		$idempotency_key = self::request_header( $request, 'X-YBY-Idempotency-Key' );

		if ( '' === $idempotency_key ) {
			return self::mutation_failure(
				'VALIDATION_FAILED',
				'X-YBY-Idempotency-Key is required.',
				400,
				false,
				$request,
				$request_id,
				$endpoint,
				$idempotency_key
			);
		}

		$input = YBY_Content_ERP_Contract::validate(
			self::json_params( $request ),
			self::request_header( $request, 'X-YBY-Connection-Key' )
		);
		if ( is_wp_error( $input ) ) {
			return self::mutation_failure(
				$input->get_error_code(),
				$input->get_error_message(),
				self::error_status( $input ),
				! empty( $input->get_error_data()['retryable'] ),
				$request,
				$request_id,
				$endpoint,
				$idempotency_key
			);
		}

		$begin = YBY_Connector_Idempotency::begin(
			$input['connection_key'],
			'content.publish',
			$idempotency_key,
			$input
		);
		if ( is_wp_error( $begin ) ) {
			return self::mutation_failure(
				$begin->get_error_code(),
				$begin->get_error_message(),
				self::error_status( $begin ),
				! empty( $begin->get_error_data()['retryable'] ),
				$request,
				$request_id,
				$endpoint,
				$idempotency_key,
				$input
			);
		}

		if ( 'replay' === $begin['status'] ) {
			self::audit( $request, $request_id, $endpoint, $idempotency_key, $begin['record']['result'], 'OK', true, false );
			return self::mutation_success( $begin['record']['result'], $request, $request_id );
		}

		if ( 'failed' === $begin['status'] ) {
			$failed_code = $begin['record']['failure_code'];
			return self::mutation_failure(
				$failed_code,
				'The previous mutation failed.',
				self::failure_replay_status( $failed_code ),
				false,
				$request,
				$request_id,
				$endpoint,
				$idempotency_key,
				$input
			);
		}

		$result = YBY_Content_ERP_Contract::publish( $input );
		if ( is_wp_error( $result ) ) {
			$retryable = ! empty( $result->get_error_data()['retryable'] );
			YBY_Connector_Idempotency::fail( $begin['id'], $result->get_error_code(), $retryable );
			return self::mutation_failure(
				$result->get_error_code(),
				$result->get_error_message(),
				self::error_status( $result ),
				$retryable,
				$request,
				$request_id,
				$endpoint,
				$idempotency_key,
				$input,
				$result
			);
		}

		if ( ! YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) {
			return self::mutation_failure(
				'IDEMPOTENCY_UNAVAILABLE',
				'Could not persist mutation result.',
				503,
				true,
				$request,
				$request_id,
				$endpoint,
				$idempotency_key,
				$input
			);
		}

		self::audit( $request, $request_id, $endpoint, $idempotency_key, $result, 'OK', true, false );
		return self::mutation_success( $result, $request, $request_id );
	}

	public static function dispatch_coupon_check( $request ) {
		$auth = self::authenticate( $request ); if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$body = self::json_params( $request ); $input = self::validate_coupon_check_input( $body );
		if ( is_wp_error( $input ) ) { return self::error_response( $input, $request ); }
		if ( ! self::woocommerce_coupon_ready() ) { return self::error_response( self::provider_unavailable(), $request ); }
		$found = self::find_coupon_by_normalized_code( $input['normalized_code'] );
		$data = $found ? array( 'available' => false, 'coupon_id' => (int) $found->get_id(), 'code' => (string) $found->get_code(), 'linked_affiliate_id' => self::coupon_affiliate_id( $found ), 'normalized_code' => $input['normalized_code'] ) : array( 'available' => true, 'normalized_code' => $input['normalized_code'] );
		$response = array( 'ok' => true, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => self::request_id(), 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'data' => $data );
		return new WP_REST_Response( $response, 200 );
	}

	public static function dispatch_coupon_provision( $request ) {
		return self::dispatch_mutation( $request, 'coupon.provision', '/coupons/provision', 'coupon_provision' );
	}

	/** Narrow one-recipient, one-new-affiliate welcome operation. No arbitrary mail endpoint. */
	public static function dispatch_woo_email_manage( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) return self::error_response( $auth, $request );
		$id = self::request_id(); $key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		$endpoint = '/woo-email/manage';
		require_once __DIR__ . '/class-yby-woo-email-settings-snapshot.php';
		require_once __DIR__ . '/class-yby-woo-email-manager.php';
		try { $result = YBY_Woo_Email_Manager::run( self::json_params( $request ), $key ); }
		catch ( Throwable $e ) { $result = new WP_Error( 'PROVIDER_UNAVAILABLE', 'Woo email operation requires review.', array( 'status'=>503 ) ); }
		if ( is_wp_error( $result ) ) return self::mutation_failure( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), false, $request, $id, $endpoint, $key );
		self::audit( $request, $id, $endpoint, $key, array(), 'OK', true, false );
		return self::mutation_success( $result, $request, $id );
	}

	public static function dispatch_queued_welcome( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) return self::error_response( $auth, $request );
		$request_id = self::request_id();
		$key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		$endpoint = '/affiliates/welcome/send';
		$fail = static function ( $code, $message, $status ) use ( $request, $request_id, $endpoint, $key ) {
			return self::mutation_failure( $code, $message, $status, false, $request, $request_id, $endpoint, $key );
		};
		if ( ! YBY_Connector_Affiliate_Welcome::center_enabled() || ! YBY_Connector_Affiliate_Welcome::ready() || ! filter_var( ini_get( 'zend.exception_ignore_args' ), FILTER_VALIDATE_BOOLEAN ) || ! self::woocommerce_coupon_ready() || ! self::affiliate_provider_ready( 'status' ) ) return $fail( 'PROVIDER_UNAVAILABLE', 'Queued welcome is unavailable.', 503 );
		$body = self::json_params( $request );
		$required = array( 'erp_kol_id', 'affiliate_id', 'coupon_id', 'coupon_code', 'recipient', 'initial_password', 'subject', 'body' );
		if ( '' === $key || ! is_array( $body ) || count( $body ) !== count( $required ) || array_diff( $required, array_keys( $body ) ) ) return $fail( 'VALIDATION_FAILED', 'Invalid welcome request.', 400 );
		foreach ( array( 'erp_kol_id', 'affiliate_id', 'coupon_id' ) as $field ) {
			if ( ! is_int( $body[$field] ) || $body[$field] < 1 ) return $fail( 'VALIDATION_FAILED', 'Invalid welcome identity.', 400 );
		}
		foreach ( array( 'coupon_code', 'recipient', 'initial_password', 'subject', 'body' ) as $field ) {
			if ( ! is_string( $body[$field] ) || '' === trim( $body[$field] ) ) return $fail( 'VALIDATION_FAILED', 'Invalid welcome fields.', 400 );
		}
		if ( ! is_email( $body['recipient'] ) || ! self::valid_wordpress_password( $body['initial_password'] ) || strlen( $body['coupon_code'] ) > 255
			|| strlen( $body['subject'] ) > 250 || preg_match( '/[\r\n{}<>]/', $body['subject'] ) || strlen( $body['body'] ) > 20000
			|| ! YBY_Connector_Affiliate_Welcome::valid_center_template( $body['body'] ) ) return $fail( 'VALIDATION_FAILED', 'Invalid welcome template or identity.', 400 );
		$input = array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'erp_kol_id' => $body['erp_kol_id'], 'normalized_code' => strtolower( trim( $body['coupon_code'] ) ) );
		$result = array( 'affiliate_id' => $body['affiliate_id'], 'coupon_id' => $body['coupon_id'] );
		$template = array( 'recipient' => $body['recipient'], 'subject' => $body['subject'], 'body' => wp_kses_post( $body['body'] ) );
		try { $status = YBY_Connector_Affiliate_Welcome::complete( $input, $result, $body['initial_password'], $template ); }
		catch ( Throwable $e ) { $status = 'needs_review'; }
		unset( $body, $template );
		$result['welcome_status'] = $status;
		self::audit( $request, $request_id, $endpoint, $key, $result, 'mail_accepted' === $status ? 'OK' : 'WELCOME_MAIL_NEEDS_REVIEW', 'mail_accepted' === $status, false );
		return self::mutation_success( $result, $request, $request_id );
	}

	public static function dispatch_affiliate_provision( $request ) {
		return self::dispatch_mutation( $request, 'affiliate.provision', '/affiliates/provision', 'provision' );
	}

	public static function dispatch_affiliate_check( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$input = self::validate_affiliate_check_input( self::json_params( $request ) );
		if ( is_wp_error( $input ) ) { return self::error_response( $input, $request ); }
		if ( ! self::provider_available( 'affiliatewp' ) || ! function_exists( 'affiliate_wp' ) || ! is_object( affiliate_wp() ) || ! function_exists( 'affwp_get_affiliate_by' ) ) { return self::error_response( self::provider_unavailable(), $request ); }
		$user = get_user_by( 'email', $input['email'] );
		$data = array( 'available' => ! $user );
		if ( $user && ! empty( $user->ID ) ) {
			$data['wp_user_id'] = (int) $user->ID;
			$data['user_login'] = (string) $user->user_login;
			$affiliate = affwp_get_affiliate_by( 'user_id', (int) $user->ID );
			if ( self::affiliate_lookup_failed( $affiliate ) ) return self::error_response( self::provider_unavailable(), $request );
			$affiliate_id = self::affiliate_id_from_object( $affiliate );
			if ( null !== $affiliate_id && $affiliate_id > 0 ) { $data['affiliate_id'] = $affiliate_id; $data['affiliate_status'] = (string) $affiliate->status; }
		}
		return new WP_REST_Response( array( 'ok' => true, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => self::request_id(), 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'data' => $data ), 200 );
	}

	public static function dispatch_wordpress_password( $request ) {
		$auth = self::authenticate( $request ); if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$request_id = self::request_id(); $endpoint = '/wordpress/users/{user_id}/password'; $key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		if ( '' === $key ) { return self::mutation_failure( 'VALIDATION_FAILED', 'X-YBY-Idempotency-Key is required.', 400, false, $request, $request_id, $endpoint, $key ); }
		$input = self::validate_wordpress_password_input( $request, self::json_params( $request ) );
		if ( is_wp_error( $input ) ) { return self::mutation_failure( $input->get_error_code(), $input->get_error_message(), 400, false, $request, $request_id, $endpoint, $key ); }
		$begin = YBY_Connector_Idempotency::begin( $input['connection_key'], 'wordpress.password.update', $key, $input );
		if ( is_wp_error( $begin ) ) { return self::mutation_failure( $begin->get_error_code(), $begin->get_error_message(), self::error_status( $begin ), ! empty( $begin->get_error_data()['retryable'] ), $request, $request_id, $endpoint, $key, $input ); }
		if ( 'replay' === $begin['status'] ) { self::audit( $request, $request_id, $endpoint, $key, $begin['record']['result'], 'OK', true, false ); return self::mutation_success( $begin['record']['result'], $request, $request_id ); }
		if ( 'failed' === $begin['status'] ) { $failed_code = $begin['record']['failure_code']; return self::mutation_failure( $failed_code, 'The previous mutation failed.', self::failure_replay_status( $failed_code ), false, $request, $request_id, $endpoint, $key, $input ); }
		$result = self::update_wordpress_password( $input );
		if ( is_wp_error( $result ) ) {
			$retryable = ! empty( $result->get_error_data()['retryable'] ); YBY_Connector_Idempotency::fail( $begin['id'], $result->get_error_code(), $retryable );
			return self::mutation_failure( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), $retryable, $request, $request_id, $endpoint, $key, $input, $result );
		}
		if ( ! YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) { return self::mutation_failure( 'IDEMPOTENCY_UNAVAILABLE', 'Could not persist mutation result.', 503, true, $request, $request_id, $endpoint, $key, $input ); }
		self::audit( $request, $request_id, $endpoint, $key, $result, 'OK', true, false ); return self::mutation_success( $result, $request, $request_id );
	}

	private static function update_wordpress_password( $input ) {
		$binding = YBY_Connector_Affiliate_Bindings::by_kol( $input['connection_key'], $input['erp_kol_id'] );
		if ( ! is_array( $binding ) || 'ready' !== (string) ( $binding['state'] ?? '' ) || (int) ( $binding['wp_user_id'] ?? 0 ) !== $input['wp_user_id'] || (int) ( $binding['affiliate_id'] ?? 0 ) !== $input['affiliate_id'] ) { return new WP_Error( 'BINDING_MISMATCH', 'The durable Affiliate binding does not match the requested identity.', array( 'status' => 409, 'retryable' => false ) ); }
		if ( ! self::wordpress_password_provider_ready() ) { return self::provider_failure( 'PROVIDER_UNAVAILABLE', 'The required provider is unavailable.' ); }
		$user = get_user_by( 'id', $input['wp_user_id'] );
		if ( ! $user || (int) ( $user->ID ?? 0 ) !== $input['wp_user_id'] ) { return new WP_Error( 'WP_USER_NOT_FOUND', 'WordPress user was not found.', array( 'status' => 404, 'retryable' => false ) ); }
		$affiliate = affwp_get_affiliate( $input['affiliate_id'] ); if ( is_wp_error( $affiliate ) ) { return self::provider_failure( 'PROVIDER_READ_FAILED', 'Affiliate provider read failed.' ); } $affiliate_id = self::affiliate_id_from_object( $affiliate );
		if ( ! $affiliate || null === $affiliate_id ) { return new WP_Error( 'AFFILIATE_NOT_FOUND', 'Affiliate was not found.', array( 'status' => 404, 'retryable' => false ) ); }
		if ( $affiliate_id !== $input['affiliate_id'] || (int) ( $affiliate->user_id ?? 0 ) !== $input['wp_user_id'] ) { return new WP_Error( 'PROVIDER_IDENTITY_MISMATCH', 'Provider identity does not match the requested binding.', array( 'status' => 409, 'retryable' => false ) ); }
		$updated = wp_update_user( array( 'ID' => $input['wp_user_id'], 'user_pass' => $input['password'] ) );
		if ( is_wp_error( $updated ) || ! $updated ) { return self::provider_failure( 'PROVIDER_WRITE_FAILED', 'WordPress password update failed.' ); }
		$read = get_user_by( 'id', $input['wp_user_id'] );
		if ( ! $read || empty( $read->user_pass ) || ! wp_check_password( $input['password'], $read->user_pass, $input['wp_user_id'] ) ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'WordPress password read-back failed.' ); }
		return array( 'wordpress_user_id' => $input['wp_user_id'], 'affiliate_id' => $input['affiliate_id'], 'password_updated' => true );
	}

	private static function wordpress_password_provider_ready() { return self::provider_available( 'affiliatewp' ) && function_exists( 'affiliate_wp' ) && is_object( affiliate_wp() ) && function_exists( 'affwp_get_affiliate' ) && function_exists( 'get_user_by' ) && function_exists( 'wp_update_user' ) && function_exists( 'wp_check_password' ); }

	public static function dispatch_affiliate_status( $request ) {
		return self::dispatch_mutation( $request, 'affiliate.status', '/affiliates/{affiliate_id}/status', 'status' );
	}

	public static function dispatch_payout_complete( $request ) {
		$auth = self::authenticate( $request ); if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$request_id = self::request_id(); $endpoint = '/payouts/complete'; $key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		if ( '' === $key ) { return self::mutation_failure( 'VALIDATION_FAILED', 'X-YBY-Idempotency-Key is required.', 400, false, $request, $request_id, $endpoint, $key ); }
		$input = self::validate_payout_input( $request, self::json_params( $request ) );
		if ( is_wp_error( $input ) ) { return self::mutation_failure( $input->get_error_code(), $input->get_error_message(), 400, false, $request, $request_id, $endpoint, $key ); }
		$begin = YBY_Connector_Idempotency::begin( $input['connection_key'], 'payout.complete', $key, $input );
		if ( is_wp_error( $begin ) ) { return self::mutation_failure( $begin->get_error_code(), $begin->get_error_message(), self::error_status( $begin ), ! empty( $begin->get_error_data()['retryable'] ), $request, $request_id, $endpoint, $key, $input ); }
		if ( 'replay' === $begin['status'] ) { return self::mutation_success( $begin['record']['result'], $request, $request_id ); }
		if ( 'failed' === $begin['status'] ) { $failed_code = $begin['record']['failure_code']; return self::mutation_failure( $failed_code, 'The previous mutation failed.', self::failure_replay_status( $failed_code ), false, $request, $request_id, $endpoint, $key, $input ); }
		$finish = function ( $code, $message, $status, $retryable, $error = null ) use ( $begin, $request, $request_id, $endpoint, $key, $input ) { YBY_Connector_Idempotency::fail( $begin['id'], $code, $retryable ); return self::mutation_failure( $code, $message, $status, $retryable, $request, $request_id, $endpoint, $key, $input, $error ); };
		if ( ! self::payout_provider_ready() ) { return $finish( 'PROVIDER_UNAVAILABLE', 'AffiliateWP payout provider is unavailable.', 503, true ); }
		$fingerprint = YBY_Connector_Idempotency::fingerprint( $input ); $owner = hash( 'sha256', $request_id . ':' . microtime( true ) );
		$binding = YBY_Connector_Payout_Bindings::reserve( $input['connection_key'], (string) $input['erp_payout_request_id'], $fingerprint, $owner );
		if ( is_wp_error( $binding ) ) { return $finish( $binding->get_error_code(), $binding->get_error_message(), self::error_status( $binding ), ! empty( $binding->get_error_data()['retryable'] ), $binding ); }
		if ( 'busy' === $binding['status'] ) { return $finish( 'PAYOUT_IN_PROGRESS', 'This ERP payout request is already processing.', 409, true ); }
		$row = $binding['row']; $payout_id = absint( $row['payout_id'] ?? 0 );
		if ( ! $payout_id && 'acquired' === $binding['status'] ) { $recovered = self::recover_payout( $input ); if ( is_wp_error( $recovered ) ) { return $finish( $recovered->get_error_code(), $recovered->get_error_message(), self::error_status( $recovered ), ! empty( $recovered->get_error_data()['retryable'] ), $recovered ); } if ( $recovered ) { $payout_id = $recovered; if ( ! YBY_Connector_Payout_Bindings::set_payout( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner, $payout_id ) ) { return $finish( 'PROVIDER_SYNC_FAILED', 'Recovered payout identity could not be persisted.', 503, true ); } } }
		if ( $payout_id ) { if ( 'ready' !== $binding['status'] && ! YBY_Connector_Payout_Bindings::renew( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner ) ) { return $finish( 'PAYOUT_IN_PROGRESS', 'Payout reconciliation lease was lost.', 503, true ); } $result = self::reconcile_payout( $input, $payout_id ); if ( is_wp_error( $result ) ) { return $finish( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), true, $result ); } if ( 'ready' !== $binding['status'] && ! YBY_Connector_Payout_Bindings::finalize( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner, $payout_id ) ) { return $finish( 'PROVIDER_SYNC_FAILED', 'Payout reconciliation finalization needs retry.', 503, true ); } if ( ! YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) { return $finish( 'IDEMPOTENCY_UNAVAILABLE', 'Could not persist mutation result.', 503, true ); } self::audit( $request, $request_id, $endpoint, $key, $result, 'OK', true, false ); return self::mutation_success( $result, $request, $request_id ); }
		$provider_check = self::validate_payout_provider_inputs( $input ); if ( is_wp_error( $provider_check ) ) { return $finish( $provider_check->get_error_code(), $provider_check->get_error_message(), self::error_status( $provider_check ), false, $provider_check ); }
		$claimed = array(); foreach ( $input['referral_ids'] as $referral_id ) { if ( ! YBY_Connector_Payout_Bindings::claim( $input['connection_key'], (string) $input['erp_payout_request_id'], $referral_id ) ) { YBY_Connector_Payout_Bindings::release_claims( $input['connection_key'], (string) $input['erp_payout_request_id'], $claimed ); YBY_Connector_Payout_Bindings::release_processing( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner ); return $finish( 'REFERRAL_NOT_ELIGIBLE', 'A referral is already claimed by another payout request.', 409, false ); } $claimed[] = $referral_id; }
		if ( ! YBY_Connector_Payout_Bindings::renew( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner ) ) { YBY_Connector_Payout_Bindings::release_claims( $input['connection_key'], (string) $input['erp_payout_request_id'], $claimed ); YBY_Connector_Payout_Bindings::release_processing( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner ); return $finish( 'PAYOUT_IN_PROGRESS', 'Payout reservation lease was lost.', 503, true ); }
		$created = affwp_add_payout( array( 'affiliate_id' => $input['affiliate_id'], 'referrals' => $input['referral_ids'], 'amount' => $input['amount'], 'payout_method' => 'manual', 'status' => 'paid', 'date' => $input['paid_at'] ) );
		$payout_id = is_object( $created ) ? self::payout_id_from_object( $created ) : absint( $created );
		if ( ! $payout_id || ! YBY_Connector_Payout_Bindings::set_payout( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner, $payout_id ) ) { $adopted = self::recover_payout( $input ); if ( ! is_wp_error( $adopted ) && $adopted && YBY_Connector_Payout_Bindings::set_payout( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner, $adopted ) ) { $payout_id = $adopted; } else { return $finish( 'PROVIDER_SYNC_FAILED', 'Provider payout was created but its Connector identity could not be reconciled.', 503, true, is_wp_error( $adopted ) ? $adopted : null ); } }
		$result = self::reconcile_payout( $input, $payout_id );
		if ( is_wp_error( $result ) ) { return $finish( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), true, $result ); }
		if ( ! YBY_Connector_Payout_Bindings::finalize( $input['connection_key'], (string) $input['erp_payout_request_id'], $owner, $payout_id ) ) { return $finish( 'PROVIDER_SYNC_FAILED', 'Payout was paid but Connector finalization needs retry.', 503, true ); }
		if ( ! YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) { return $finish( 'IDEMPOTENCY_UNAVAILABLE', 'Could not persist mutation result.', 503, true ); }
		self::audit( $request, $request_id, $endpoint, $key, $result, 'OK', true, false ); return self::mutation_success( $result, $request, $request_id );
	}

	private static function dispatch_mutation( $request, $action, $endpoint, $operation ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$request_id = self::request_id();
		$idempotency_key = self::request_header( $request, 'X-YBY-Idempotency-Key' );
		if ( '' === $idempotency_key ) { return self::mutation_failure( 'VALIDATION_FAILED', 'X-YBY-Idempotency-Key is required.', 400, false, $request, $request_id, $endpoint, $idempotency_key ); }
		$body = self::json_params( $request );
		// The optional one-time welcome secret is never part of Coupon identity, audit or replay storage.
		$welcome_password = null;
		if ( 'coupon_provision' === $operation && array_key_exists( 'initial_password', $body ) ) {
			if ( ! YBY_Connector_Affiliate_Welcome::ready() || ! self::valid_wordpress_password( $body['initial_password'] ) ) return self::mutation_failure( 'VALIDATION_FAILED', 'Welcome email is unavailable or invalid.', 400, false, $request, $request_id, $endpoint, $idempotency_key );
			$welcome_password = $body['initial_password']; unset( $body['initial_password'] );
		}
		$input = 'provision' === $operation ? self::validate_provision_input( $request, $body ) : ( 'status' === $operation ? self::validate_status_input( $request, $body ) : self::validate_coupon_provision_input( $request, $body ) );
		if ( is_wp_error( $input ) ) { return self::mutation_failure( $input->get_error_code(), $input->get_error_message(), 400, false, $request, $request_id, $endpoint, $idempotency_key ); }
		if ( ( 'coupon_provision' === $operation && ( ! self::woocommerce_coupon_ready() || ! self::affiliate_provider_ready( 'status' ) ) ) || ( 'coupon_provision' !== $operation && ! self::affiliate_provider_ready( $operation ) ) ) { return self::mutation_failure( 'PROVIDER_UNAVAILABLE', 'The required provider is unavailable.', 503, true, $request, $request_id, $endpoint, $idempotency_key, $input ); }
		if ( 'status' === $operation && ! array_key_exists( $input['status'], affwp_get_affiliate_statuses() ) ) { return self::mutation_failure( 'VALIDATION_FAILED', 'Affiliate status is not supported.', 400, false, $request, $request_id, $endpoint, $idempotency_key, $input ); }
		$begin = YBY_Connector_Idempotency::begin( self::request_header( $request, 'X-YBY-Connection-Key' ), $action, $idempotency_key, $input );
		if ( is_wp_error( $begin ) ) { return self::mutation_failure( $begin->get_error_code(), $begin->get_error_message(), self::error_status( $begin ), ! empty( $begin->get_error_data()['retryable'] ), $request, $request_id, $endpoint, $idempotency_key, $input ); }
		if ( 'replay' === $begin['status'] ) { self::audit( $request, $request_id, $endpoint, $idempotency_key, $begin['record']['result'], 'OK', true, false ); $replay = $begin['record']['result']; if ( 'coupon_provision' === $operation ) $replay = self::complete_native_welcome( $input, $replay, $welcome_password ); return self::mutation_success( $replay, $request, $request_id ); }
		if ( 'failed' === $begin['status'] ) { $failed_code = $begin['record']['failure_code']; return self::mutation_failure( $failed_code, 'The previous mutation failed.', self::failure_replay_status( $failed_code ), false, $request, $request_id, $endpoint, $idempotency_key, $input ); }
		$defer = 'provision' === $operation && ! empty( $input['defer_welcome'] );
		$suppress = static function () { return false; };
		if ( $defer ) add_filter( 'affwp_notify_on_approval', $suppress, PHP_INT_MAX );
		try { $result = 'provision' === $operation ? self::provision_affiliate( $input ) : ( 'status' === $operation ? self::set_affiliate_status( $input ) : self::provision_coupon( $input ) ); }
		finally { if ( $defer ) remove_filter( 'affwp_notify_on_approval', $suppress, PHP_INT_MAX ); }
		if ( $defer && ! is_wp_error( $result ) && ! YBY_Connector_Affiliate_Welcome::enroll( $input, $result ) ) $result = self::provider_failure( 'WELCOME_ENROLLMENT_FAILED', 'New account welcome enrollment could not be verified; review the account, do not recreate.' );
		if ( is_wp_error( $result ) ) {
			$retryable = ! empty( $result->get_error_data()['retryable'] );
			YBY_Connector_Idempotency::fail( $begin['id'], $result->get_error_code(), $retryable );
			return self::mutation_failure( $result->get_error_code(), $result->get_error_message(), self::error_status( $result ), $retryable, $request, $request_id, $endpoint, $idempotency_key, $input, $result );
		}
		if ( ! YBY_Connector_Idempotency::succeed( $begin['id'], $result ) ) { return self::mutation_failure( 'IDEMPOTENCY_UNAVAILABLE', 'Could not persist mutation result.', 503, true, $request, $request_id, $endpoint, $idempotency_key, $input ); }
		self::audit( $request, $request_id, $endpoint, $idempotency_key, $result, 'OK', true, false );
		if ( 'coupon_provision' === $operation ) $result = self::complete_native_welcome( $input, $result, $welcome_password );
		return self::mutation_success( $result, $request, $request_id );
	}

	private static function complete_native_welcome( $input, $result, $password ) {
		try { $status = YBY_Connector_Affiliate_Welcome::complete( $input, $result, $password ); }
		catch ( Throwable $e ) { $status = 'needs_review'; }
		if ( null !== $status ) $result['welcome_status'] = $status;
		return $result;
	}

	private static function provision_affiliate( $input ) {
		if ( 'reuse_verified' !== ( $input['existing_account_policy'] ?? '' ) ) return self::provision_affiliate_locked( $input );
		// Serialize connector reuse by WP user across different KOL IDs. The DB session
		// releases the lock on disconnect; fail closed if the provider cannot acquire it.
		global $wpdb;
		$lock = 'yby_aff_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $input['expected_wp_user_id'] ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new WP_Error( 'PROVISION_IN_PROGRESS', 'WordPress user provisioning is busy; retry safely.', array( 'status' => 409, 'retryable' => true ) );
		}
		try { return self::provision_affiliate_locked( $input ); }
		finally { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
	}

	private static function provision_affiliate_locked( $input ) {
		$connection = $input['connection_key']; $kol = $input['erp_kol_id'];
		$owner_hash = self::provision_lease_owner();
		$reservation = YBY_Connector_Affiliate_Bindings::reserve( $connection, $kol, $owner_hash );
		if ( is_wp_error( $reservation ) ) { return $reservation; }
		if ( 'ready' === $reservation['status'] ) { return self::read_bound_result( $reservation['row'], false, false, $input ); }
		if ( 'busy' === $reservation['status'] ) { return new WP_Error( 'PROVISION_IN_PROGRESS', 'Affiliate provisioning for this ERP KOL is already processing.', array( 'status' => 409, 'retryable' => true ) ); }
		$lease_failure = function () use ( $connection, $kol, $owner_hash ) {
			YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash );
			return new WP_Error( 'PROVISION_IN_PROGRESS', 'Affiliate provisioning reservation was lost; retry safely.', array( 'status' => 503, 'retryable' => true ) );
		};
		$provider_failure = function ( $code, $message ) use ( $connection, $kol, $owner_hash ) { YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash ); return self::provider_failure( $code, $message ); };
		$conflict_failure = function ( $code, $message ) use ( $connection, $kol, $owner_hash ) { YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash ); return new WP_Error( $code, $message, array( 'status' => 409, 'retryable' => false ) ); };
		if ( ! YBY_Connector_Affiliate_Bindings::renew( $connection, $kol, $owner_hash ) ) { return $lease_failure(); }
		if ( isset( $input['affiliate_url_slug'] ) && $input['affiliate_url_slug'] !== $input['preferred_username'] ) {
			$slug_preflight = self::erp_slug_preflight( $input['affiliate_url_slug'] );
			if ( is_wp_error( $slug_preflight ) ) {
				YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash );
				return $slug_preflight;
			}
		}
		$user = get_user_by( 'email', $input['email'] ); $created_user = false;
		$reuse_verified = 'reuse_verified' === ( $input['existing_account_policy'] ?? '' );
		if ( $reuse_verified && ( ! $user || (int) $user->ID !== $input['expected_wp_user_id'] || strcasecmp( (string) $user->user_email, $input['email'] ) !== 0 ) ) { return $conflict_failure( 'PROVIDER_IDENTITY_MISMATCH', 'The verified WordPress user no longer matches this email.' ); }
		if ( ! empty( $input['strict_create'] ) && $user ) {
			$existing_affiliate = function_exists( 'affwp_get_affiliate_by' ) ? affwp_get_affiliate_by( 'user_id', (int) $user->ID ) : false;
			if ( is_wp_error( $existing_affiliate ) ) { $existing_affiliate = false; }
			return $conflict_failure( $existing_affiliate ? 'AFFILIATE_CONFLICT' : 'WP_USER_CONFLICT', $existing_affiliate ? 'An Affiliate already exists for this WordPress user.' : 'A WordPress user already exists for this email.' );
		}
		if ( ! $user ) {
			$base = sanitize_user( $input['preferred_username'], true );
			if ( '' === $base ) { return $provider_failure( 'PROVIDER_WRITE_FAILED', 'Username could not be resolved.' ); }
			if ( ! empty( $input['strict_create'] ) ) {
				// ERP Username is an explicit immutable login, not a suggestion to append a KOL ID.
				if ( $base !== $input['preferred_username'] || username_exists( $base ) ) {
					return $conflict_failure( 'WP_USER_CONFLICT', 'Requested WordPress Username is unavailable.' );
				}
				$username = $base;
			} else {
				$username = self::resolve_username( $base, $connection, $kol );
			}
			if ( false === $username ) { return $provider_failure( 'PROVIDER_WRITE_FAILED', 'Username could not be resolved safely.' ); }
			if ( ! YBY_Connector_Affiliate_Bindings::renew( $connection, $kol, $owner_hash ) ) { return $lease_failure(); }
			$password = ! empty( $input['strict_create'] ) ? $input['password'] : wp_generate_password( 32, true, true );
			$user_id = wp_insert_user( array( 'user_login' => ! empty( $input['strict_create'] ) ? $username : substr( $username, 0, 60 ), 'user_pass' => $password, 'user_email' => $input['email'], 'display_name' => $input['display_name'], 'first_name' => $input['display_name'], 'last_name' => '', 'role' => 'subscriber' ) );
			unset( $password );
			if ( is_wp_error( $user_id ) ) {
				if ( ! empty( $input['strict_create'] ) && get_user_by( 'email', $input['email'] ) ) { return $conflict_failure( 'WP_USER_CONFLICT', 'A WordPress user was created concurrently for this email.' ); }
				return $provider_failure( 'PROVIDER_WRITE_FAILED', 'WordPress user creation failed.' );
			}
			$user = get_user_by( 'id', $user_id ); $created_user = true;
		}
		if ( ! $user || empty( $user->ID ) ) { return $provider_failure( 'PROVIDER_READBACK_FAILED', 'WordPress user read-back failed.' ); }
		if ( $created_user && (string) get_user_meta( (int) $user->ID, 'first_name', true ) !== (string) $input['display_name'] ) {
			return $provider_failure( 'PROVIDER_READBACK_FAILED', 'New Affiliate display name read-back failed.' );
		}
		$affiliate = function_exists( 'affwp_get_affiliate_by' ) ? affwp_get_affiliate_by( 'user_id', (int) $user->ID ) : false;
		if ( $reuse_verified && self::affiliate_lookup_failed( $affiliate ) ) return $provider_failure( 'PROVIDER_READ_FAILED', 'Affiliate lookup failed; no account was created.' );
		if ( is_wp_error( $affiliate ) ) { $affiliate = false; }
		$created_affiliate = false;
		if ( ! empty( $input['strict_create'] ) && $affiliate && ! $created_user ) {
			return $conflict_failure( 'AFFILIATE_CONFLICT', 'An Affiliate already exists for this WordPress user.' );
		}
		if ( ! empty( $input['strict_create'] ) && $affiliate && $created_user ) {
			// AffiliateWP may auto-register an Affiliate from the just-created Subscriber.
			// This is part of this exact create request, not permission to reuse a pre-existing account.
			$created_affiliate = true;
		}
		if ( is_wp_error( $affiliate ) || ! $affiliate ) {
			if ( ! YBY_Connector_Affiliate_Bindings::renew( $connection, $kol, $owner_hash ) ) { return $lease_failure(); }
			if ( ! empty( $input['strict_create'] ) ) {
				$affiliate = affwp_get_affiliate_by( 'user_id', (int) $user->ID );
				if ( is_wp_error( $affiliate ) ) { $affiliate = false; }
				if ( $affiliate && ! $created_user ) { return $conflict_failure( 'AFFILIATE_CONFLICT', 'An Affiliate was created concurrently for this WordPress user.' ); }
				if ( $affiliate && $created_user ) { $created_affiliate = true; }
			}
			if ( ! $affiliate ) {
				$affiliate_id = affwp_add_affiliate( array( 'user_id' => (int) $user->ID, 'status' => 'active', 'payment_email' => $input['payment_email'] ) );
				if ( ! $affiliate_id ) { return $provider_failure( 'PROVIDER_WRITE_FAILED', 'Affiliate creation failed.' ); }
				$affiliate = affwp_get_affiliate( $affiliate_id ); $created_affiliate = true;
			}
		}
		$affiliate_id = self::affiliate_id_from_object( $affiliate );
		if ( ! $affiliate || null === $affiliate_id || $affiliate_id < 1 ) { return $provider_failure( 'PROVIDER_READBACK_FAILED', 'Affiliate read-back failed.' ); }
		$other = YBY_Connector_Affiliate_Bindings::by_affiliate( $connection, $affiliate_id );
		if ( $other && (int) $other['erp_kol_id'] !== $kol ) { YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash ); return new WP_Error( 'AFFILIATE_ID_CONFLICT', 'Affiliate is already bound to another ERP KOL.', array( 'status' => 409, 'retryable' => false ) ); }
		if ( 'pending' === (string) $affiliate->status && ( ! $reuse_verified || $created_affiliate ) ) {
			// ERP-created affiliates must be approved even when AffiliateWP auto-registers
			// them as pending during wp_insert_user(). Never re-enable inactive/rejected accounts.
			if ( ! function_exists( 'affwp_set_affiliate_status' ) || ! YBY_Connector_Affiliate_Bindings::renew( $connection, $kol, $owner_hash ) || ! affwp_set_affiliate_status( $affiliate_id, 'active' ) ) {
				return $provider_failure( 'PROVIDER_WRITE_FAILED', 'ERP affiliate automatic approval failed.' );
			}
		} elseif ( 'active' !== (string) $affiliate->status && ( ! $reuse_verified || $created_affiliate ) ) {
			return $provider_failure( 'PROVIDER_READBACK_FAILED', 'ERP affiliate is not active; non-pending status was preserved.' );
		}
		$expected_status = $reuse_verified && ! $created_affiliate ? (string) $affiliate->status : 'active';
		$affiliate = affwp_get_affiliate( $affiliate_id );
		if ( ! $affiliate || self::affiliate_id_from_object( $affiliate ) !== $affiliate_id || ( $reuse_verified && (int) $affiliate->user_id !== (int) $user->ID ) || $expected_status !== (string) $affiliate->status ) { return $provider_failure( 'PROVIDER_READBACK_FAILED', 'Affiliate provider read-back did not match.' ); }
		$slug_result = self::erp_slug_result( $input, $user, $affiliate_id, true );
		if ( is_wp_error( $slug_result ) ) {
			YBY_Connector_Affiliate_Bindings::release( $connection, $kol, $owner_hash );
			return $slug_result;
		}
		$stored = YBY_Connector_Affiliate_Bindings::finalize( $connection, $kol, $owner_hash, (int) $user->ID, $affiliate_id );
		if ( ! $stored ) { $stored = YBY_Connector_Affiliate_Bindings::by_kol( $connection, $kol ); }
		if ( ! $stored || 'ready' !== (string) ( $stored['state'] ?? '' ) ) { return new WP_Error( 'PROVISION_IN_PROGRESS', 'Affiliate provisioning reservation was taken over; retry safely.', array( 'status' => 503, 'retryable' => true ) ); }
		if ( (int) $stored['affiliate_id'] !== $affiliate_id ) { return new WP_Error( 'AFFILIATE_ID_CONFLICT', 'Affiliate binding could not be established safely.', array( 'status' => 409, 'retryable' => false ) ); }
		return array_merge( array( 'wp_user_id' => (int) $user->ID, 'affiliate_id' => $affiliate_id, 'affiliate_status' => $expected_status, 'created_user' => $created_user, 'created_affiliate' => $created_affiliate ), $slug_result );
	}

	/**
	 * AffiliateWP Custom Affiliate Slugs uses 'custom_slug' in affiliatemeta and
	 * resolves it through its own affwp_tracking_get_affiliate_id filter.
	 * Only signed ERP strict-create calls may request a distinct value.
	 */
	private static function erp_slug_addon() {
		if ( ! function_exists( 'affiliatewp_custom_affiliate_slugs' ) || ! function_exists( 'affwp_get_affiliate_meta' ) || ! function_exists( 'affwp_update_affiliate_meta' ) ) {
			return false;
		}
		$addon = affiliatewp_custom_affiliate_slugs();
		return is_object( $addon ) && isset( $addon->base ) && is_object( $addon->base ) && method_exists( $addon->base, 'check' ) && method_exists( $addon->base, 'get_affiliate_id_from_slug' ) ? $addon->base : false;
	}

	private static function erp_slug_preflight( $slug ) {
		$addon = self::erp_slug_addon();
		if ( ! $addon ) { return self::provider_failure( 'PROVIDER_UNAVAILABLE', 'AffiliateWP Custom Affiliate Slugs addon is unavailable.' ); }
		if ( username_exists( $slug ) || $addon->check( $slug ) ) {
			return new WP_Error( 'AFFILIATE_CONFLICT', 'The custom Affiliate URL slug is already taken.', array( 'status' => 409, 'retryable' => false ) );
		}
		return true;
	}

	private static function erp_slug_result( $input, $user, $affiliate_id, $may_write ) {
		if ( ! isset( $input['affiliate_url_slug'] ) ) { return array(); }
		$requested = $input['affiliate_url_slug'];
		$actual_login = (string) ( $user->user_login ?? '' );
		if ( '' === $actual_login || ( ! empty( $input['strict_create'] ) && $actual_login !== $input['preferred_username'] ) ) {
			return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'WordPress Username does not match ERP request.' );
		}
		$custom = $requested !== $actual_login;
		if ( $custom ) {
			$addon = self::erp_slug_addon();
			if ( ! $addon ) { return self::provider_failure( 'PROVIDER_UNAVAILABLE', 'AffiliateWP Custom Affiliate Slugs is unavailable.' ); }
			$existing = (string) affwp_get_affiliate_meta( $affiliate_id, 'custom_slug', true );
			if ( $existing !== $requested ) {
				if ( ! $may_write ) { return new WP_Error( 'PROVIDER_IDENTITY_MISMATCH', 'The bound Affiliate URL differs from the ERP request.', array( 'status' => 409, 'retryable' => false ) ); }
				if ( username_exists( $requested ) || ( $addon->check( $requested ) && (int) $addon->get_affiliate_id_from_slug( $requested ) !== (int) $affiliate_id ) ) {
					return new WP_Error( 'AFFILIATE_CONFLICT', 'The custom Affiliate URL slug is already in use.', array( 'status' => 409, 'retryable' => false ) );
				}
				affwp_update_affiliate_meta( $affiliate_id, 'custom_slug', $requested );
			}
			if ( (string) affwp_get_affiliate_meta( $affiliate_id, 'custom_slug', true ) !== $requested
				|| (int) $addon->get_affiliate_id_from_slug( $requested ) !== (int) $affiliate_id ) {
				return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Custom Affiliate Slug could not be verified.' );
			}
		}
		if ( ! function_exists( 'affwp_get_affiliate_referral_url' ) ) {
			return self::provider_failure( 'PROVIDER_UNAVAILABLE', 'AffiliateWP referral URL generation is unavailable.' );
		}
		$url = affwp_get_affiliate_referral_url( array( 'affiliate_id' => $affiliate_id, 'format' => $custom ? 'slug' : 'username' ) );
		if ( ! is_string( $url ) || '' === $url ) {
			return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Affiliate referral URL generation failed.' );
		}
		return array( 'affiliate_url_slug' => $requested, 'affiliate_referral_url' => $url );
	}

	private static function provision_lease_owner() {
		$entropy = function_exists( 'random_bytes' ) ? random_bytes( 32 ) : uniqid( 'yby-', true );
		return hash( 'sha256', (string) $entropy . microtime( true ) );
	}

	private static function read_bound_result( $binding, $created_user, $created_affiliate, $input = null ) {
		$affiliate = affwp_get_affiliate( (int) $binding['affiliate_id'] );
		$user = get_user_by( 'id', (int) $binding['wp_user_id'] );
		$affiliate_id = self::affiliate_id_from_object( $affiliate );
		if ( ! $affiliate || ! $user || null === $affiliate_id || $affiliate_id !== (int) $binding['affiliate_id'] || (int) $affiliate->user_id !== (int) $binding['wp_user_id'] ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Bound provider identity read-back failed.' ); }
		if ( is_array( $input ) ) {
			// Only the authenticated ERP provisioning flow may auto-approve an
			// already bound pending affiliate. Require the exact KOL and user email.
			if ( 'active' !== (string) ( $input['requested_affiliate_status'] ?? '' ) || (int) $binding['erp_kol_id'] !== (int) $input['erp_kol_id'] || strcasecmp( (string) $user->user_email, (string) $input['email'] ) !== 0 ) {
				return new WP_Error( 'PROVIDER_IDENTITY_MISMATCH', 'ERP binding and WordPress identity differ.', array( 'status' => 409, 'retryable' => false ) );
			}
			$reuse_verified = 'reuse_verified' === ( $input['existing_account_policy'] ?? '' );
			if ( $reuse_verified && (int) $user->ID !== $input['expected_wp_user_id'] ) { return new WP_Error( 'PROVIDER_IDENTITY_MISMATCH', 'The bound WordPress user differs from the verified user.', array( 'status' => 409, 'retryable' => false ) ); }
			if ( ! $reuse_verified && 'pending' === (string) $affiliate->status ) {
				if ( ! function_exists( 'affwp_set_affiliate_status' ) || ! affwp_set_affiliate_status( $affiliate_id, 'active' ) ) {
					return self::provider_failure( 'PROVIDER_WRITE_FAILED', 'ERP-bound Affiliate pending approval failed.' );
				}
				$affiliate = affwp_get_affiliate( $affiliate_id );
				if ( ! $affiliate || self::affiliate_id_from_object( $affiliate ) !== $affiliate_id || 'active' !== (string) $affiliate->status ) {
					return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'ERP-bound Affiliate approval read-back failed.' );
				}
			}
		}
		$slug_result = is_array( $input ) ? self::erp_slug_result( $input, $user, $affiliate_id, false ) : array();
		if ( is_wp_error( $slug_result ) ) { return $slug_result; }
		return array_merge( array( 'wp_user_id' => (int) $user->ID, 'affiliate_id' => $affiliate_id, 'affiliate_status' => (string) $affiliate->status, 'created_user' => (bool) $created_user, 'created_affiliate' => (bool) $created_affiliate ), $slug_result );
	}

	private static function set_affiliate_status( $input ) {
		$id = $input['affiliate_id']; $affiliate = affwp_get_affiliate( $id );
		if ( ! $affiliate ) { return new WP_Error( 'AFFILIATE_NOT_FOUND', 'Affiliate was not found.', array( 'status' => 404, 'retryable' => false ) ); }
		if ( (string) $affiliate->status !== $input['status'] && ( ! function_exists( 'affwp_set_affiliate_status' ) || ! affwp_set_affiliate_status( $id, $input['status'] ) ) ) { return self::provider_failure( 'PROVIDER_WRITE_FAILED', 'Affiliate status update failed.' ); }
		$read = affwp_get_affiliate( $id );
		if ( ! $read || self::affiliate_id_from_object( $read ) !== $id || (string) $read->status !== $input['status'] ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Affiliate status read-back did not match.' ); }
		return array( 'affiliate_id' => $id, 'status' => (string) $read->status );
	}

	private static function provision_coupon( $input ) {
		$connection = $input['connection_key']; $normalized = $input['normalized_code']; $owner = self::provision_lease_owner();
		// Provider truth and exact Affiliate validation precede the durable lease.
		if ( self::find_coupon_by_normalized_code( $input['code'] ) ) { return new WP_Error( 'COUPON_CONFLICT', 'Coupon code already exists.', array( 'status' => 409, 'retryable' => false ) ); }
		$affiliate = affwp_get_affiliate( $input['affiliate_id'] );
		if ( ! $affiliate || self::affiliate_id_from_object( $affiliate ) !== $input['affiliate_id'] ) { return new WP_Error( 'AFFILIATE_NOT_FOUND', 'Affiliate was not found.', array( 'status' => 404, 'retryable' => false ) ); }
		$reservation = YBY_Connector_Coupon_Bindings::reserve( $connection, $normalized, $input['code'], $owner );
		if ( 'ready' === $reservation['status'] ) { return new WP_Error( 'COUPON_CONFLICT', 'Coupon code is already bound.', array( 'status' => 409, 'retryable' => false ) ); }
		if ( 'busy' === $reservation['status'] ) { return new WP_Error( 'PROVISION_IN_PROGRESS', 'Coupon provisioning for this code is already processing.', array( 'status' => 409, 'retryable' => true ) ); }
		$release = function ( $error ) use ( $connection, $normalized, $owner ) { YBY_Connector_Coupon_Bindings::release( $connection, $normalized, $owner ); return $error; };
		// Re-check under the global normalized-code lease to close the check/acquire race.
		if ( self::find_coupon_by_normalized_code( $input['code'] ) ) { return $release( new WP_Error( 'COUPON_CONFLICT', 'Coupon code already exists.', array( 'status' => 409, 'retryable' => false ) ) ); }
		if ( ! YBY_Connector_Coupon_Bindings::renew( $normalized, $owner ) ) { return $release( new WP_Error( 'PROVISION_IN_PROGRESS', 'Coupon provisioning reservation was lost; retry safely.', array( 'status' => 503, 'retryable' => true ) ) ); }
		$coupon = new WC_Coupon(); $coupon->set_code( $input['code'] ); $coupon->set_discount_type( $input['discount_type'] ); $coupon->set_amount( $input['amount'] ); $coupon->set_date_expires( $input['expiry_timestamp'] ); $coupon->update_meta_data( 'affwp_discount_affiliate', (string) $input['affiliate_id'] );
		try { $coupon->save(); } catch ( Exception $e ) { return $release( self::provider_failure( 'PROVIDER_WRITE_FAILED', 'Coupon creation failed.' ) ); }
		if ( ! $coupon->get_id() ) { return $release( self::provider_failure( 'PROVIDER_WRITE_FAILED', 'Coupon creation failed.' ) ); }
		$created_id = (int) $coupon->get_id(); $read = null; $read_error = false;
		try { $read = new WC_Coupon( $created_id ); } catch ( Exception $e ) { $read_error = true; }
		$linked = $read ? self::coupon_affiliate_id( $read ) : null;
		if ( $read_error || ! $read || self::normalize_coupon_code( $read->get_code() ) !== $normalized || (string) $read->get_discount_type() !== $input['discount_type'] || ! self::decimal_equal( $read->get_amount(), $input['amount'] ) || (int) $linked !== (int) $input['affiliate_id'] || ! self::coupon_expiry_matches( $read, $input['expiry_timestamp'] ) ) {
			return self::compensate_created_coupon( $connection, $normalized, $owner, $created_id, $release );
		}
		if ( ! YBY_Connector_Coupon_Bindings::finalize( $connection, $normalized, $owner, $created_id, $input['affiliate_id'], $input['erp_kol_id'] ) ) {
			$row = YBY_Connector_Coupon_Bindings::by_code( $normalized );
			if ( self::coupon_binding_matches( $row, $created_id, $input['affiliate_id'], $input['erp_kol_id'], $normalized ) ) { return self::coupon_result( $read, $input['affiliate_id'] ); }
			return new WP_Error( 'PROVISION_IN_PROGRESS', 'Coupon reservation state could not be proven safe.', array( 'status' => 503, 'retryable' => true ) );
		}
		$row = YBY_Connector_Coupon_Bindings::by_code( $normalized ); return self::coupon_binding_matches( $row, $created_id, $input['affiliate_id'], $input['erp_kol_id'], $normalized ) ? self::coupon_result( $read, $input['affiliate_id'] ) : new WP_Error( 'PROVISION_IN_PROGRESS', 'Coupon reservation finalization could not be verified.', array( 'status' => 503, 'retryable' => true ) );
	}

	private static function compensate_created_coupon( $connection, $normalized, $owner, $coupon_id, $release ) {
		$row = YBY_Connector_Coupon_Bindings::by_code( $normalized );
		if ( ! self::coupon_reservation_owned( $row, $normalized, $owner ) ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Coupon read-back failed and reservation ownership could not be proven.' ); }
		try { $coupon = new WC_Coupon( (int) $coupon_id ); $coupon->delete( true ); } catch ( Exception $e ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Coupon read-back failed and safe cleanup could not be completed.' ); }
		$remaining = self::find_coupon_by_normalized_code( $normalized );
		if ( $remaining && (int) $remaining->get_id() !== (int) $coupon_id ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Coupon read-back failed and provider state is ambiguous.' ); }
		if ( $remaining ) { return self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Coupon cleanup could not be verified.' ); }
		return $release( self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Coupon provider read-back did not match.' ) );
	}

	private static function coupon_reservation_owned( $row, $normalized, $owner ) { return is_array( $row ) && (string) ( $row['normalized_code'] ?? '' ) === (string) $normalized && 'processing' === (string) ( $row['state'] ?? '' ) && (string) ( $row['lease_owner_hash'] ?? '' ) === (string) $owner && ! empty( $row['lease_expires_at'] ) && strtotime( (string) $row['lease_expires_at'] . ' UTC' ) >= time(); }
	private static function coupon_binding_matches( $row, $coupon_id, $affiliate_id, $kol, $normalized ) { if ( ! is_array( $row ) || 'ready' !== (string) ( $row['state'] ?? '' ) || (int) ( $row['coupon_id'] ?? 0 ) !== (int) $coupon_id || (int) ( $row['affiliate_id'] ?? 0 ) !== (int) $affiliate_id || (int) ( $row['erp_kol_id'] ?? 0 ) !== (int) $kol || (string) ( $row['normalized_code'] ?? '' ) !== (string) $normalized ) { return false; } $coupon = new WC_Coupon( (int) $coupon_id ); return (int) $coupon->get_id() === (int) $coupon_id && (int) self::coupon_affiliate_id( $coupon ) === (int) $affiliate_id; }
	private static function coupon_result( $coupon, $affiliate_id ) { return array( 'coupon_id' => (int) $coupon->get_id(), 'code' => (string) $coupon->get_code(), 'normalized_code' => self::normalize_coupon_code( $coupon->get_code() ), 'affiliate_id' => (int) $affiliate_id, 'discount_type' => (string) $coupon->get_discount_type(), 'amount' => (string) $coupon->get_amount(), 'date_expires' => self::provider_date( $coupon->get_date_expires() ) ); }
	private static function coupon_binding_result( $row ) { $coupon = new WC_Coupon( (int) $row['coupon_id'] ); $linked = self::coupon_affiliate_id( $coupon ); return $coupon->get_id() && $linked === (int) $row['affiliate_id'] ? self::coupon_result( $coupon, $linked ) : self::provider_failure( 'PROVIDER_READBACK_FAILED', 'Bound coupon read-back failed.' ); }
	private static function coupon_expiry_matches( $coupon, $timestamp ) { $date = $coupon->get_date_expires(); return null === $timestamp ? ! $date : ( $date instanceof DateTimeInterface && abs( $date->getTimestamp() - $timestamp ) <= 1 ); }
	private static function decimal_equal( $left, $right ) { return self::canonical_decimal( $left ) === self::canonical_decimal( $right ); }
	private static function canonical_decimal( $value ) { $value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $value, 6, false ) : (string) $value; if ( ! preg_match( '/^\d+(?:\.\d{1,6})?$/', (string) $value ) ) { return false; } list( $whole, $fraction ) = array_pad( explode( '.', (string) $value, 2 ), 2, '' ); $whole = ltrim( $whole, '0' ); $whole = '' === $whole ? '0' : $whole; $fraction = rtrim( $fraction, '0' ); return '' === $fraction ? $whole : $whole . '.' . $fraction; }
	private static function decimal_at_most_100( $value ) { $canonical = self::canonical_decimal( $value ); if ( false === $canonical ) { return false; } list( $whole, $fraction ) = array_pad( explode( '.', $canonical, 2 ), 2, '' ); if ( strlen( $whole ) < 3 ) { return true; } if ( strlen( $whole ) > 3 || '100' !== $whole ) { return false; } return '' === $fraction; }
	private static function coupon_affiliate_id( $coupon ) { $value = function_exists( 'get_post_meta' ) ? get_post_meta( (int) $coupon->get_id(), 'affwp_discount_affiliate', true ) : ''; return is_numeric( $value ) && (int) $value > 0 ? (int) $value : null; }
	private static function normalize_coupon_code( $code ) { $code = trim( (string) $code ); return function_exists( 'wc_strtolower' ) ? wc_strtolower( $code ) : strtolower( $code ); }
	private static function find_coupon_by_normalized_code( $display_code ) { if ( ! function_exists( 'wc_get_coupon_id_by_code' ) ) { return false; } $id = wc_get_coupon_id_by_code( self::normalize_coupon_code( $display_code ) ); return $id ? new WC_Coupon( (int) $id ) : false; }
	private static function woocommerce_coupon_ready() { return self::provider_available( 'woocommerce' ) && class_exists( 'WC_Coupon' ) && function_exists( 'wc_get_coupon_id_by_code' ); }

	/**
	 * AffiliateWP 2.37.x returns invalid_affiliate_field when the fixed user_id
	 * lookup has no row. A database error or unknown provider error is not absence.
	 */
	private static function affiliate_lookup_failed( $affiliate ) {
		global $wpdb;
		return ! empty( $wpdb->last_error ) || ( is_wp_error( $affiliate ) && ! in_array( $affiliate->get_error_code(), array( 'affiliate_not_found', 'invalid_affiliate_field' ), true ) );
	}

	private static function affiliate_id_from_object( $affiliate ) {
		if ( ! is_object( $affiliate ) ) { return null; }
		if ( isset( $affiliate->affiliate_id ) ) { return (int) $affiliate->affiliate_id; }
		if ( isset( $affiliate->ID ) ) { return (int) $affiliate->ID; }
		return null;
	}

	private static function affiliate_provider_ready( $operation ) {
		if ( ! self::provider_available( 'affiliatewp' ) || ! function_exists( 'affiliate_wp' ) || ! is_object( affiliate_wp() ) || ! function_exists( 'affwp_get_affiliate' ) || ! function_exists( 'affwp_set_affiliate_status' ) || ! function_exists( 'affwp_get_affiliate_statuses' ) ) { return false; }
		return 'status' === $operation || ( function_exists( 'affwp_get_affiliate_by' ) && function_exists( 'affwp_add_affiliate' ) );
	}

	private static function resolve_username( $base, $connection, $kol ) {
		$seed = substr( hash( 'sha256', $connection . ':' . $kol ), 0, 12 );
		$candidates = array( $base . '-' . $kol, $base . '-' . $seed, $base . '-' . $kol . '-' . substr( $seed, 0, 6 ), $base . '-' . $seed . '-1', $base . '-' . $seed . '-2' );
		foreach ( $candidates as $candidate ) { $candidate = substr( $candidate, 0, 60 ); if ( '' !== $candidate && ! username_exists( $candidate ) ) { return $candidate; } }
		return false;
	}

	private static function failure_replay_status( $code ) {
		if ( in_array( $code, array( 'AFFILIATE_NOT_FOUND', 'WP_USER_NOT_FOUND' ), true ) ) { return 404; }
		if ( in_array( $code, array( 'IDEMPOTENCY_CONFLICT', 'AFFILIATE_ID_CONFLICT', 'WP_USER_CONFLICT', 'AFFILIATE_CONFLICT', 'COUPON_CONFLICT', 'BINDING_MISMATCH', 'PROVIDER_IDENTITY_MISMATCH', 'TARGET_SITE_MISMATCH', 'CONTENT_BINDING_CONFLICT' ), true ) ) { return 409; }
		return in_array( $code, array( 'PROVIDER_UNAVAILABLE', 'PROVIDER_WRITE_FAILED', 'PROVIDER_READ_FAILED', 'PROVIDER_READBACK_FAILED', 'PROVIDER_SYNC_FAILED', 'IDEMPOTENCY_UNAVAILABLE', 'AFFILIATE_BINDING_UNAVAILABLE', 'PROVISION_IN_PROGRESS', 'PAYOUT_IN_PROGRESS' ), true ) ? 503 : 400;
	}

	private static function validate_payout_input( $request, $body ) {
		$required = array( 'erp_payout_request_id', 'affiliate_id', 'referral_ids', 'amount', 'currency', 'payout_method', 'paypal_transaction_id', 'paid_at' );
		if ( ! is_array( $body ) || count( $body ) !== count( $required ) || array_diff( $required, array_keys( $body ) ) || array_diff( array_keys( $body ), $required ) ) { return self::validation_error(); }
		foreach ( array( 'erp_payout_request_id', 'affiliate_id' ) as $key ) { if ( ! ( is_int( $body[ $key ] ) || ( is_string( $body[ $key ] ) && ctype_digit( $body[ $key ] ) ) ) || (int) $body[ $key ] < 1 ) { return self::validation_error(); } }
		if ( ! is_array( $body['referral_ids'] ) || count( $body['referral_ids'] ) < 1 || count( $body['referral_ids'] ) > 100 ) { return self::validation_error(); }
		$ids = array(); foreach ( $body['referral_ids'] as $id ) { if ( ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) || (int) $id < 1 ) { return self::validation_error(); } $ids[] = (int) $id; } if ( count( array_unique( $ids ) ) !== count( $ids ) ) { return self::validation_error(); } sort( $ids, SORT_NUMERIC );
		if ( ! is_scalar( $body['amount'] ) || ! preg_match( '/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/', (string) $body['amount'] ) || '0' === self::canonical_decimal( $body['amount'] ) ) { return self::validation_error(); }
		if ( ! is_string( $body['currency'] ) || ! preg_match( '/^[A-Z]{3}$/', $body['currency'] ) || ! is_string( $body['payout_method'] ) || 'paypal_manual' !== $body['payout_method'] || ! is_scalar( $body['paypal_transaction_id'] ) || '' === trim( (string) $body['paypal_transaction_id'] ) || strlen( (string) $body['paypal_transaction_id'] ) > 255 || ! is_string( $body['paid_at'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $body['paid_at'] ) ) { return self::validation_error(); }
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $body['paid_at'] ); if ( ! $date || $date->format( 'Y-m-d' ) !== $body['paid_at'] ) { return self::validation_error(); }
		return array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'erp_payout_request_id' => (int) $body['erp_payout_request_id'], 'affiliate_id' => (int) $body['affiliate_id'], 'referral_ids' => $ids, 'amount' => self::canonical_decimal( $body['amount'] ), 'currency' => $body['currency'], 'payout_method' => 'paypal_manual', 'paypal_transaction_id' => (string) $body['paypal_transaction_id'], 'paid_at' => $body['paid_at'] );
	}

	private static function payout_provider_ready() { return self::provider_available( 'affiliatewp' ) && function_exists( 'affwp_get_affiliate' ) && function_exists( 'affwp_add_payout' ) && function_exists( 'affwp_set_referral_status' ) && function_exists( 'affiliate_wp' ) && is_object( affiliate_wp() ) && isset( affiliate_wp()->referrals ) && method_exists( affiliate_wp()->referrals, 'update' ) && ( function_exists( 'affwp_get_payout' ) || isset( affiliate_wp()->affiliates->payouts ) ) && isset( affiliate_wp()->affiliates->payouts ) && is_object( affiliate_wp()->affiliates->payouts ) && method_exists( affiliate_wp()->affiliates->payouts, 'get_payouts' ); }
	private static function payout_id_from_object( $payout ) { return is_object( $payout ) ? absint( $payout->payout_id ?? ( $payout->ID ?? ( $payout->id ?? 0 ) ) ) : 0; }
	private static function referral_id_from_object( $referral ) { return is_object( $referral ) ? absint( $referral->referral_id ?? ( $referral->ID ?? ( $referral->id ?? 0 ) ) ) : 0; }
	private static function provider_referral( $id ) { if ( function_exists( 'affwp_get_referral' ) ) { return affwp_get_referral( $id ); } $provider = affiliate_wp(); return isset( $provider->referrals ) && method_exists( $provider->referrals, 'get' ) ? $provider->referrals->get( $id ) : false; }
	private static function provider_payout( $id ) { if ( function_exists( 'affwp_get_payout' ) ) { return affwp_get_payout( $id ); } $provider = affiliate_wp(); return isset( $provider->affiliates->payouts ) && method_exists( $provider->affiliates->payouts, 'get' ) ? $provider->affiliates->payouts->get( $id ) : false; }
	private static function recover_payout( $input ) {
		$ids = array(); $evidence = false;
		$provider = function_exists( 'affiliate_wp' ) ? affiliate_wp() : null; $collection = is_object( $provider ) && isset( $provider->affiliates->payouts ) ? $provider->affiliates->payouts : null;
		if ( ! is_object( $collection ) || ! method_exists( $collection, 'get_payouts' ) ) { return new WP_Error( 'PROVIDER_SYNC_FAILED', 'Payout recovery collection is unavailable.', array( 'status' => 503, 'retryable' => true ) ); }
		$found = $collection->get_payouts( array( 'number' => 0, 'affiliate_id' => $input['affiliate_id'], 'payout_method' => 'manual', 'status' => 'paid', 'date' => $input['paid_at'] ) );
		if ( ! is_array( $found ) ) { return new WP_Error( 'PROVIDER_SYNC_FAILED', 'Payout recovery collection read-back is unavailable.', array( 'status' => 503, 'retryable' => true ) ); }
		foreach ( $found as $payout ) { $id = is_object( $payout ) ? self::payout_id_from_object( $payout ) : absint( $payout ); if ( $id ) { $evidence = true; $ids[] = $id; } }
		foreach ( $input['referral_ids'] as $referral_id ) { $referral = self::provider_referral( $referral_id ); if ( ! $referral ) { return new WP_Error( 'PROVIDER_SYNC_FAILED', 'Referral recovery read-back is unavailable.', array( 'status' => 503, 'retryable' => true ) ); } if ( ! empty( $referral->payout_id ) ) { $evidence = true; $ids[] = absint( $referral->payout_id ); } }
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) { return false; }
		$matches = array(); foreach ( $ids as $id ) { if ( self::payout_matches_request( $input, $id, true ) ) { $matches[] = $id; } }
		if ( 1 === count( $matches ) ) { return (int) $matches[0]; }
		return new WP_Error( 'PROVIDER_SYNC_FAILED', $evidence ? 'Provider payout recovery is ambiguous or not exact.' : 'Provider payout recovery could not be proven exact.', array( 'status' => 503, 'retryable' => true ) );
	}
	private static function payout_referral_ids( $payout ) {
		$refs = array();
		if ( function_exists( 'affwp_get_payout_referrals' ) ) { $refs = (array) affwp_get_payout_referrals( $payout ); }
		elseif ( is_object( $payout ) && method_exists( $payout, 'get_referral_ids' ) ) { $refs = (array) $payout->get_referral_ids(); }
		elseif ( is_object( $payout ) && isset( $payout->referrals ) ) { $refs = is_array( $payout->referrals ) ? $payout->referrals : explode( ',', (string) $payout->referrals ); }
		$ids = array(); foreach ( $refs as $ref ) { $ids[] = is_object( $ref ) ? self::referral_id_from_object( $ref ) : absint( $ref ); }
		$ids = array_values( array_filter( $ids ) ); sort( $ids, SORT_NUMERIC ); return $ids;
	}
	private static function payout_matches_request( $input, $payout_id, $recovery = false ) {
		$payout = self::provider_payout( $payout_id ); if ( ! $payout || self::payout_id_from_object( $payout ) !== (int) $payout_id || (int) ( $payout->affiliate_id ?? 0 ) !== $input['affiliate_id'] || self::canonical_decimal( (string) ( $payout->amount ?? '' ) ) !== $input['amount'] || 'manual' !== (string) ( $payout->payout_method ?? '' ) || 'paid' !== strtolower( (string) ( $payout->status ?? '' ) ) || self::payout_local_date( $payout->date ?? '' ) !== $input['paid_at'] ) { return false; }
		if ( self::payout_referral_ids( $payout ) !== $input['referral_ids'] ) { return false; }
		foreach ( $input['referral_ids'] as $id ) { $ref = self::provider_referral( $id ); $ref_payout_id = $ref ? (int) ( $ref->payout_id ?? 0 ) : 0; $ref_status = $ref ? strtolower( (string) ( $ref->status ?? '' ) ) : ''; if ( ! $ref || (int) ( $ref->affiliate_id ?? 0 ) !== $input['affiliate_id'] || strtoupper( (string) ( $ref->currency ?? '' ) ) !== $input['currency'] || ( ! $recovery && $ref_payout_id !== (int) $payout_id ) || ( $recovery && $ref_payout_id && $ref_payout_id !== (int) $payout_id ) || ( ! $recovery && 'paid' !== $ref_status ) || ( $recovery && ! in_array( $ref_status, array( 'unpaid', 'paid' ), true ) ) ) { return false; } }
		return true;
	}
	private static function payout_local_date( $value ) { if ( $value instanceof DateTimeInterface ) { $value = $value->format( 'Y-m-d H:i:s' ); } $value = (string) $value; return function_exists( 'get_date_from_gmt' ) ? substr( get_date_from_gmt( $value, 'Y-m-d H:i:s' ), 0, 10 ) : substr( $value, 0, 10 ); }
	private static function validate_payout_provider_inputs( $input ) {
		$affiliate = affwp_get_affiliate( $input['affiliate_id'] ); if ( ! $affiliate || self::affiliate_id_from_object( $affiliate ) !== $input['affiliate_id'] ) { return new WP_Error( 'AFFILIATE_NOT_FOUND', 'Affiliate was not found.', array( 'status' => 404, 'retryable' => false ) ); }
		$sum = '0'; foreach ( $input['referral_ids'] as $id ) { $referral = self::provider_referral( $id ); if ( ! $referral || self::referral_id_from_object( $referral ) !== $id || (int) ( $referral->affiliate_id ?? 0 ) !== $input['affiliate_id'] || 'unpaid' !== strtolower( (string) ( $referral->status ?? '' ) ) || ! empty( $referral->payout_id ) || strtoupper( (string) ( $referral->currency ?? '' ) ) !== $input['currency'] ) { return new WP_Error( 'REFERRAL_NOT_ELIGIBLE', 'Referral set is not wholly eligible for this payout.', array( 'status' => 409, 'retryable' => false ) ); } $sum = self::decimal_add( $sum, (string) ( $referral->amount ?? '' ) ); }
		if ( $sum !== $input['amount'] ) { return new WP_Error( 'VALIDATION_FAILED', 'Referral amount sum does not equal payout amount.', array( 'status' => 400, 'retryable' => false ) ); } return true;
	}
	private static function reconcile_payout( $input, $payout_id ) {
		$payout = self::provider_payout( $payout_id ); if ( ! $payout ) { return self::provider_failure( 'PROVIDER_SYNC_FAILED', 'Payout read-back is unavailable.' ); }
		$ids = self::payout_referral_ids( $payout );
		$amount = self::canonical_decimal( (string) ( $payout->amount ?? '' ) ); $date = self::payout_local_date( $payout->date ?? '' );
		if ( self::payout_id_from_object( $payout ) !== (int) $payout_id || (int) ( $payout->affiliate_id ?? 0 ) !== $input['affiliate_id'] || $amount !== $input['amount'] || 'manual' !== (string) ( $payout->payout_method ?? '' ) || 'paid' !== strtolower( (string) ( $payout->status ?? '' ) ) || $date !== $input['paid_at'] ) { return self::provider_failure( 'PROVIDER_SYNC_FAILED', 'Payout provider read-back does not match the exact request.' ); }
		foreach ( $input['referral_ids'] as $id ) { $ref = self::provider_referral( $id ); if ( ! $ref || strtoupper( (string) ( $ref->currency ?? '' ) ) !== $input['currency'] || (int) ( $ref->payout_id ?? 0 ) !== (int) $payout_id || 'paid' !== strtolower( (string) ( $ref->status ?? '' ) ) ) { $provider = affiliate_wp(); $updated = isset( $provider->referrals ) && method_exists( $provider->referrals, 'update' ) ? $provider->referrals->update( $id, array( 'payout_id' => $payout_id ), '', 'referral' ) : false; $status_updated = affwp_set_referral_status( $id, 'paid' ); if ( ! $updated && ! $status_updated ) { return self::provider_failure( 'PROVIDER_SYNC_FAILED', 'Referral payout repair could not be applied.' ); } $ref = self::provider_referral( $id ); } if ( ! $ref || strtoupper( (string) ( $ref->currency ?? '' ) ) !== $input['currency'] || (int) ( $ref->payout_id ?? 0 ) !== (int) $payout_id || 'paid' !== strtolower( (string) ( $ref->status ?? '' ) ) ) { return self::provider_failure( 'PROVIDER_SYNC_FAILED', 'Referral payout read-back needs retry.' ); } }
		$payout = self::provider_payout( $payout_id ); $final_ids = self::payout_referral_ids( $payout ); if ( $final_ids !== $input['referral_ids'] ) { return self::provider_failure( 'PROVIDER_SYNC_FAILED', 'Payout referral read-back needs retry.' ); }
		return array( 'payout_id' => (int) $payout_id, 'affiliate_id' => $input['affiliate_id'], 'referral_ids' => $input['referral_ids'], 'amount' => $input['amount'], 'currency' => $input['currency'], 'payout_method' => 'paypal_manual', 'status' => 'paid', 'date' => $input['paid_at'] );
	}
	private static function decimal_add( $left, $right ) { $a = explode( '.', self::canonical_decimal( $left ) ); $b = explode( '.', self::canonical_decimal( $right ) ); $scale = max( strlen( $a[1] ?? '' ), strlen( $b[1] ?? '' ) ); $ai = (int) ( $a[0] . str_pad( $a[1] ?? '', $scale, '0' ) ); $bi = (int) ( $b[0] . str_pad( $b[1] ?? '', $scale, '0' ) ); $sum = (string) ( $ai + $bi ); if ( $scale ) { $sum = str_pad( $sum, $scale + 1, '0', STR_PAD_LEFT ); $sum = substr( $sum, 0, -$scale ) . '.' . substr( $sum, -$scale ); } return self::canonical_decimal( $sum ); }

	private static function validate_provision_input( $request, $body ) {
		$defer = is_array( $body ) && array_key_exists( 'defer_welcome', $body );
		if ( $defer ) {
			if ( true !== $body['defer_welcome'] || ! YBY_Connector_Affiliate_Welcome::ready() ) return self::validation_error();
			unset( $body['defer_welcome'] );
		}
		$required = array( 'erp_kol_id', 'email', 'display_name', 'preferred_username', 'requested_affiliate_status', 'payment_email' );
		$strict = array_merge( $required, array( 'password', 'existing_account_policy' ) );
		$strict_with_slug = array_merge( $strict, array( 'affiliate_url_slug' ) );
		$is_strict = is_array( $body ) && (
			( count( $body ) === count( $strict ) && ! array_diff( $strict, array_keys( $body ) ) && ! array_diff( array_keys( $body ), $strict ) )
			|| ( count( $body ) === count( $strict_with_slug ) && ! array_diff( $strict_with_slug, array_keys( $body ) ) && ! array_diff( array_keys( $body ), $strict_with_slug ) )
		);
		$reuse_fields = array_merge( $required, array( 'existing_account_policy', 'expected_wp_user_id' ) );
		$is_reuse = is_array( $body ) && count( $body ) === count( $reuse_fields ) && ! array_diff( $reuse_fields, array_keys( $body ) ) && ! array_diff( array_keys( $body ), $reuse_fields ) && 'reuse_verified' === $body['existing_account_policy'] && is_int( $body['expected_wp_user_id'] ) && $body['expected_wp_user_id'] > 0;
		$is_legacy = is_array( $body ) && count( $body ) === count( $required ) && ! array_diff( $required, array_keys( $body ) ) && ! array_diff( array_keys( $body ), $required );
		if ( ( ! $is_legacy && ! $is_strict && ! $is_reuse ) || 'active' !== (string) $body['requested_affiliate_status'] ) { return self::validation_error(); }
		if ( $is_strict && ( ! is_string( $body['existing_account_policy'] ) || 'reject' !== $body['existing_account_policy'] || ! self::valid_wordpress_password( $body['password'] ) ) ) { return self::validation_error(); }
		foreach ( array( 'email', 'display_name', 'preferred_username', 'requested_affiliate_status', 'payment_email' ) as $field ) { if ( ! isset( $body[ $field ] ) || ! is_scalar( $body[ $field ] ) ) { return self::validation_error(); } }
		$kol = $body['erp_kol_id'];
		if ( ! ( is_int( $kol ) || ( is_string( $kol ) && ctype_digit( $kol ) ) ) || (int) $kol < 1 || (int) $kol > PHP_INT_MAX ) { return self::validation_error(); }
		$email = trim( (string) $body['email'] ); $payment = trim( (string) $body['payment_email'] );
		if ( ! is_email( $email ) || ! is_email( $payment ) ) { return self::validation_error(); }
		$display = trim( wp_strip_all_tags( (string) $body['display_name'] ) ); $username = $is_strict ? (string) $body['preferred_username'] : trim( (string) $body['preferred_username'] );
		if ( '' === $display || strlen( $display ) > 120 || '' === $username ) { return self::validation_error(); }
		$input = array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'erp_kol_id' => (int) $kol, 'email' => strtolower( $email ), 'display_name' => $display, 'preferred_username' => $username, 'requested_affiliate_status' => 'active', 'payment_email' => strtolower( $payment ) );
		if ( $is_strict ) { $input['strict_create'] = true; $input['password'] = $body['password']; $input['existing_account_policy'] = 'reject'; }
		if ( $is_reuse ) { $input['existing_account_policy'] = 'reuse_verified'; $input['expected_wp_user_id'] = $body['expected_wp_user_id']; }
		if ( $defer ) { if ( ! $is_strict ) return self::validation_error(); $input['defer_welcome'] = true; }
		if ( array_key_exists( 'affiliate_url_slug', $body ) ) {
			$slug = $body['affiliate_url_slug'];
			if ( ! $is_strict || ! is_string( $slug ) || '' === $slug ) {
				return self::validation_error();
			}
			$input['affiliate_url_slug'] = $slug;
		}
		return $input;
	}

	private static function validate_affiliate_check_input( $body ) {
		if ( ! is_array( $body ) || 1 !== count( $body ) || ! array_key_exists( 'email', $body ) || ! is_string( $body['email'] ) ) { return self::validation_error(); }
		$email = trim( $body['email'] );
		return is_email( $email ) ? array( 'email' => strtolower( $email ) ) : self::validation_error();
	}

	private static function validate_status_input( $request, $body ) {
		$id = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'affiliate_id' ) : null;
		if ( ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) || (int) $id < 1 || ! is_array( $body ) || 1 !== count( $body ) || ! array_key_exists( 'status', $body ) || ! is_scalar( $body['status'] ) || '' === (string) $body['status'] ) { return self::validation_error(); }
		return array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'affiliate_id' => (int) $id, 'status' => (string) $body['status'] );
	}

	private static function valid_wordpress_password( $password ) {
		return is_string( $password ) && 1 === preg_match( '/^[A-Za-z].{6,}$/usD', $password );
	}
	private static function validate_wordpress_password_input( $request, $body ) {
		$user_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'user_id' ) : null;
		$fields = array( 'erp_kol_id', 'affiliate_id', 'password' );
		if ( ! ( is_int( $user_id ) || ( is_string( $user_id ) && ctype_digit( $user_id ) ) ) || (int) $user_id < 1 || ! is_array( $body ) || count( $body ) !== 3 || array_diff( $fields, array_keys( $body ) ) || array_diff( array_keys( $body ), $fields ) || ! ( is_int( $body['erp_kol_id'] ) || ( is_string( $body['erp_kol_id'] ) && ctype_digit( $body['erp_kol_id'] ) ) ) || ! ( is_int( $body['affiliate_id'] ) || ( is_string( $body['affiliate_id'] ) && ctype_digit( $body['affiliate_id'] ) ) ) || (int) $body['erp_kol_id'] < 1 || (int) $body['affiliate_id'] < 1 || ! self::valid_wordpress_password( $body['password'] ) ) { return self::validation_error(); }
		return array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'wp_user_id' => (int) $user_id, 'erp_kol_id' => (int) $body['erp_kol_id'], 'affiliate_id' => (int) $body['affiliate_id'], 'password' => $body['password'] );
	}

	private static function validate_coupon_check_input( $body ) { if ( ! is_array( $body ) || 1 !== count( $body ) || ! array_key_exists( 'code', $body ) || ! is_scalar( $body['code'] ) ) { return self::validation_error(); } $code = trim( (string) $body['code'] ); if ( '' === $code || strlen( $code ) > 255 ) { return self::validation_error(); } return array( 'code' => $code, 'normalized_code' => self::normalize_coupon_code( $code ) ); }

	private static function validate_coupon_provision_input( $request, $body ) {
		$required = array( 'erp_kol_id', 'affiliate_id', 'code', 'discount_type', 'amount', 'expiry' );
		if ( ! is_array( $body ) || array_diff( $required, array_keys( $body ) ) || array_diff( array_keys( $body ), $required ) || 6 !== count( $body ) ) { return self::validation_error(); }
		foreach ( array( 'erp_kol_id', 'affiliate_id' ) as $key ) { if ( ! ( is_int( $body[ $key ] ) || ( is_string( $body[ $key ] ) && ctype_digit( $body[ $key ] ) ) ) || (int) $body[ $key ] < 1 ) { return self::validation_error(); } }
		if ( ! is_scalar( $body['code'] ) ) { return self::validation_error(); }
		$display_code = trim( (string) $body['code'] );
		if ( '' === $display_code || strlen( $display_code ) > 255 || ( function_exists( 'wc_sanitize_coupon_code' ) && wc_sanitize_coupon_code( $display_code ) !== $display_code ) || ! is_scalar( $body['discount_type'] ) || ! in_array( (string) $body['discount_type'], array( 'percent', 'fixed_cart', 'fixed_product' ), true ) || ! is_scalar( $body['amount'] ) || ! preg_match( '/^(?:0|[1-9]\d*)(?:\.\d{1,6})?$/', (string) $body['amount'] ) ) { return self::validation_error(); }
		if ( 'percent' === (string) $body['discount_type'] && ! self::decimal_at_most_100( (string) $body['amount'] ) ) { return self::validation_error(); }
		$timestamp = null; if ( null !== $body['expiry'] ) { if ( ! is_scalar( $body['expiry'] ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(Z|[+-]\d{2}:\d{2})$/', (string) $body['expiry'], $parts ) ) { return self::validation_error(); } $warning = false; set_error_handler( function () use ( &$warning ) { $warning = true; } ); try { $date = new DateTimeImmutable( (string) $body['expiry'] ); } catch ( Exception $e ) { $date = false; } restore_error_handler(); if ( $warning || ! $date || $date->format( 'Y-m-d\\TH:i:s' ) !== implode( '-', array_slice( $parts, 1, 3 ) ) . 'T' . implode( ':', array_slice( $parts, 4, 3 ) ) ) { return self::validation_error(); } $timestamp = $date->getTimestamp(); }
		return array( 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'erp_kol_id' => (int) $body['erp_kol_id'], 'affiliate_id' => (int) $body['affiliate_id'], 'code' => $display_code, 'normalized_code' => self::normalize_coupon_code( $display_code ), 'discount_type' => (string) $body['discount_type'], 'amount' => (string) $body['amount'], 'expiry_timestamp' => $timestamp );
	}

	private static function validation_error() { return new WP_Error( 'VALIDATION_FAILED', 'Request syntax or values are invalid.', array( 'status' => 400, 'retryable' => false ) ); }
	private static function provider_failure( $code, $message ) { return new WP_Error( $code, $message, array( 'status' => 503, 'retryable' => true ) ); }
	private static function json_params( $request ) {
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) { $params = $request->get_json_params(); return is_array( $params ) ? $params : array(); }
		$decoded = json_decode( self::request_body( $request ), true ); return is_array( $decoded ) ? $decoded : array();
	}
	private static function error_status( $error ) { $data = $error->get_error_data(); if ( is_array( $data ) && isset( $data['status'] ) ) { return (int) $data['status']; } return in_array( $error->get_error_code(), array( 'IDEMPOTENCY_CONFLICT', 'AFFILIATE_ID_CONFLICT', 'COUPON_CONFLICT' ), true ) ? 409 : 400; }
	private static function mutation_success( $data, $request, $request_id ) { return array( 'ok' => true, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => $request_id, 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'data' => $data ); }
	private static function mutation_failure( $code, $message, $status, $retryable, $request, $request_id, $endpoint, $idempotency_key, $input = array(), $error = null ) {
		self::audit( $request, $request_id, $endpoint, $idempotency_key, $input, $code, false, $retryable );
		return new WP_REST_Response( array( 'ok' => false, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => $request_id, 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'code' => $code, 'message' => $message, 'retryable' => (bool) $retryable ), (int) $status );
	}
	private static function audit( $request, $request_id, $endpoint, $idempotency_key, $result, $code, $success, $retryable ) {
		$targets = array();
		foreach ( array( 'wp_user_id', 'wordpress_user_id', 'post_id', 'affiliate_id', 'coupon_id', 'payout_id', 'referral_id', 'referral_ids' ) as $key ) { if ( isset( $result[ $key ] ) && is_scalar( $result[ $key ] ) ) { $targets[ $key ] = array( (int) $result[ $key ] ); } elseif ( isset( $result[ $key ] ) && is_array( $result[ $key ] ) ) { $targets[ $key ] = array_map( 'absint', array_slice( $result[ $key ], 0, 20 ) ); } }
		YBY_Connector_Audit::record( array( 'request_id' => $request_id, 'key_id' => self::request_header( $request, 'X-YBY-Key-Id' ), 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'endpoint_action' => $endpoint, 'idempotency_key_hash' => YBY_Connector_Idempotency::key_hash( $idempotency_key ), 'target_provider_ids' => $targets, 'result_code' => $code, 'success' => $success, 'retryable' => $retryable ) );
	}

	public static function dispatch_health( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		return self::health( $request );
	}

	/** Dispatch one of the read-only Connector snapshots after HMAC auth. */
	public static function dispatch_snapshot( $request ) {
		$auth = self::authenticate( $request );
		if ( is_wp_error( $auth ) ) { return self::error_response( $auth, $request ); }
		$route = is_object( $request ) && method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';
		$resource = basename( trim( $route, '/' ) );
		if ( ! in_array( $resource, array( 'affiliates', 'coupons', 'referrals', 'payouts', 'subscribers', 'email-templates', 'woo-email-settings' ), true ) ) {
			return self::error_response( new WP_Error( 'VALIDATION_FAILED', 'Snapshot resource is not supported.', array( 'status' => 400, 'retryable' => false ) ), $request );
		}
		$result = self::snapshot( $resource, $request );
		if ( is_wp_error( $result ) ) { return self::error_response( $result, $request ); }
		return array( 'ok' => true, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => self::request_id(), 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'data' => $result );
	}

	/** Read-only provider snapshot entry point. */
	public static function snapshot( $resource, $request = null ) {
		$query = self::snapshot_query( $request, $resource );
		if ( is_wp_error( $query ) ) { return $query; }
		if ( 'affiliates' === $resource || 'referrals' === $resource || 'payouts' === $resource ) {
			if ( ! self::provider_available( 'affiliatewp' ) || ! function_exists( 'affiliate_wp' ) ) { return self::provider_unavailable(); }
			return self::affiliatewp_snapshot( $resource, $query );
		}
		if ( 'coupons' === $resource ) {
			if ( ! self::provider_available( 'woocommerce' ) || ! function_exists( 'get_posts' ) || ! class_exists( 'WC_Coupon' ) ) { return self::provider_unavailable(); }
			return self::coupon_snapshot( $query );
		}
		if ( 'subscribers' === $resource ) {
			return 'andy_core_newsletter' === $query['source']
				? YBY_Native_Subscriber_Snapshot::snapshot( $query )
				: YBY_Subscriber_Snapshot::snapshot( $query );
		}
		if ( 'email-templates' === $resource ) { return self::email_template_snapshot( $query ); }
		if ( 'woo-email-settings' === $resource ) {
			if ( ! self::provider_available( 'woocommerce' ) ) return self::provider_unavailable();
			require_once __DIR__ . '/class-yby-woo-email-settings-snapshot.php';
			$items = YBY_Woo_Email_Settings_Snapshot::read();
			if ( is_wp_error( $items ) ) return $items;
			$page = array_slice( $items, $query['offset'], $query['limit'] + 1 );
			return self::snapshot_result( $page, $query, count( $page ) > $query['limit'] );
		}
		return new WP_Error( 'VALIDATION_FAILED', 'Snapshot resource is not supported.', array( 'status' => 400, 'retryable' => false ) );
	}

	private static function email_template_snapshot( $query ) {
		$registry = new YBY_Email_Template_Registry();
		$store = new YBY_Email_Template_Store();
		$items = array();
		foreach ( $registry->discover() as $identity ) {
			if ( ! is_array( $identity ) || ! YBY_Email_Template_Store::is_native_provider( $identity['provider'] ?? '' ) ) { continue; }
			$snapshot = $store->get_published_snapshot( $identity );
			if ( empty( $snapshot ) ) { continue; }
			$item = YBY_Email_ERP_Contract::project_native_published( $identity, $snapshot );
			if ( empty( $item ) ) { continue; }
			if ( ! empty( $query['updated_after'] ) && self::email_published_timestamp( $item['published_at'] ) <= self::iso_timestamp( $query['updated_after'] ) ) { continue; }
			$items[] = $item;
		}
		usort( $items, function ( $a, $b ) { return strcmp( (string) $a['template_key'], (string) $b['template_key'] ); } );
		$page = array_slice( $items, $query['offset'], $query['limit'] + 1 );
		$result = self::snapshot_result( $page, $query, count( $page ) > $query['limit'] );
		$result['resource_contract_version'] = YBY_Email_ERP_Contract::VERSION;
		return $result;
	}

	private static function email_published_timestamp( $value ) {
		try {
			$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$date = new DateTime( (string) $value, $timezone );
			return $date->getTimestamp();
		} catch ( Exception $e ) { return 0; }
	}

	private static function provider_unavailable() {
		return new WP_Error( 'PROVIDER_UNAVAILABLE', 'The required provider is unavailable.', array( 'status' => 503, 'retryable' => true ) );
	}

	private static function snapshot_query( $request, $resource ) {
		$get = function ( $key ) use ( $request ) {
			if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) { return $request->get_param( $key ); }
			return isset( $_GET[ $key ] ) ? ( function_exists( 'wp_unslash' ) ? wp_unslash( $_GET[ $key ] ) : $_GET[ $key ] ) : null;
		};
		$source = $get( 'source' );
		if ( null !== $source && '' !== $source ) {
			if ( 'subscribers' !== $resource || ! is_string( $source ) || 'andy_core_newsletter' !== $source ) {
				return new WP_Error( 'VALIDATION_FAILED', 'Subscriber snapshot source is unsupported.', array( 'status' => 400, 'retryable' => false ) );
			}
		} else { $source = null; }
		$limit = $get( 'limit' );
		if ( null === $limit || '' === $limit ) { $limit = 50; }
		if ( ! is_scalar( $limit ) || ! ctype_digit( (string) $limit ) || (int) $limit < 1 || (int) $limit > self::SNAPSHOT_MAX_LIMIT ) {
			return new WP_Error( 'VALIDATION_FAILED', 'limit must be a positive bounded integer.', array( 'status' => 400, 'retryable' => false ) );
		}
		$cursor = $get( 'cursor' );
		$offset = 0; $cursor_key = null;
		if ( null !== $cursor && '' !== $cursor ) {
			if ( ! is_scalar( $cursor ) ) { return new WP_Error( 'VALIDATION_FAILED', 'cursor is invalid.', array( 'status' => 400, 'retryable' => false ) ); }
			$decoded = base64_decode( strtr( (string) $cursor, '-_', '+/' ), true );
			$state = false === $decoded ? null : json_decode( $decoded, true );
			if ( 'subscribers' === $resource && null === $source ) {
				if ( ! is_array( $state ) || 'subscribers' !== ( $state['resource'] ?? '' ) || ! isset( $state['email'] ) || ! is_string( $state['email'] ) || '' === $state['email'] || $state['email'] !== strtolower( trim( $state['email'] ) ) ) { return new WP_Error( 'VALIDATION_FAILED', 'cursor is invalid.', array( 'status' => 400, 'retryable' => false ) ); }
				$cursor_key = $state['email'];
			} elseif ( 'subscribers' === $resource && 'andy_core_newsletter' === $source ) {
				// Native cursor is independently HMAC-verified and bound to source + updated_after by its adapter.
			} elseif ( ! is_array( $state ) || ! isset( $state['resource'], $state['offset'] ) || $state['resource'] !== $resource || ! ctype_digit( (string) $state['offset'] ) ) { return new WP_Error( 'VALIDATION_FAILED', 'cursor is invalid.', array( 'status' => 400, 'retryable' => false ) ); }
			else { $offset = (int) $state['offset']; }
		}
		$updated_after = $get( 'updated_after' );
		if ( null !== $updated_after && '' !== $updated_after ) {
			if ( ! is_scalar( $updated_after ) || false === self::iso_timestamp( (string) $updated_after ) ) { return new WP_Error( 'VALIDATION_FAILED', 'updated_after must be ISO-8601.', array( 'status' => 400, 'retryable' => false ) ); }
			$updated_after = (string) $updated_after;
		} else { $updated_after = null; }
		return array( 'resource' => $resource, 'source' => $source, 'cursor' => 'andy_core_newsletter' === $source ? $cursor : null, 'limit' => (int) $limit, 'offset' => $offset, 'cursor_key' => $cursor_key, 'updated_after' => $updated_after );
	}

	private static function iso_timestamp( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value ) ) { return false; }
		try { $date = new DateTime( $value ); } catch ( Exception $e ) { return false; }
		return $date instanceof DateTime ? $date->getTimestamp() : false;
	}

	public static function timestamp( $value ) { return self::iso_timestamp( $value ); }

	private static function snapshot_cursor( $resource, $offset ) {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( array( 'resource' => $resource, 'offset' => (int) $offset ) ) : json_encode( array( 'resource' => $resource, 'offset' => (int) $offset ) );
		return rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' );
	}

	private static function snapshot_result( $items, $query, $has_more ) {
		return array( 'items' => array_slice( $items, 0, $query['limit'] ), 'next_cursor' => $has_more ? self::snapshot_cursor( $query['resource'], $query['offset'] + $query['limit'] ) : null );
	}

	private static function affiliatewp_snapshot( $resource, $query ) {
		$provider = affiliate_wp();
		if ( ! is_object( $provider ) || ! isset( $provider->affiliates ) ) { return self::provider_unavailable(); }
		$collection = 'affiliates' === $resource ? $provider->affiliates : ( 'referrals' === $resource ? $provider->referrals : ( isset( $provider->affiliates->payouts ) ? $provider->affiliates->payouts : null ) );
		$method = 'affiliates' === $resource ? 'get_affiliates' : ( 'referrals' === $resource ? 'get_referrals' : 'get_payouts' );
		if ( ! is_object( $collection ) || ! method_exists( $collection, $method ) ) { return self::provider_unavailable(); }
		$args = array( 'number' => $query['limit'] + 1, 'offset' => $query['offset'], 'order' => 'ASC', 'orderby' => 'affiliates' === $resource ? 'affiliate_id' : ( 'referrals' === $resource ? 'referral_id' : 'payout_id' ) );
		if ( 'referrals' === $resource ) {
			$args['status'] = function_exists( 'affwp_get_referral_statuses' ) ? array_keys( affwp_get_referral_statuses( true ) ) : array( 'paid', 'unpaid', 'rejected', 'pending', 'draft', 'failed' );
		}
		if ( $query['updated_after'] ) { $after = gmdate( 'Y-m-d H:i:s', self::iso_timestamp( $query['updated_after'] ) + 1 ); if ( 'affiliates' === $resource ) { $args['date_registered'] = array( 'start' => $after ); } else { $args['date'] = array( 'start' => $after ); } }
		$objects = $collection->{$method}( $args );
		if ( ! is_array( $objects ) ) { return self::provider_unavailable(); }
		$items = array();
		foreach ( $objects as $object ) { $items[] = 'affiliates' === $resource ? self::affiliate_item( $object ) : ( 'referrals' === $resource ? self::referral_item( $object ) : self::payout_item( $object ) ); }
		return self::snapshot_result( $items, $query, count( $objects ) > $query['limit'] );
	}

	private static function affiliate_item( $affiliate ) {
		$id = self::affiliate_id_from_object( $affiliate );
		$user_id = isset( $affiliate->user_id ) ? $affiliate->user_id : 0;
		$user = $user_id && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		$link_fields = array();
		if ( $id && $user && function_exists( 'affwp_get_affiliate_referral_url' ) ) {
			$slug = function_exists( 'affwp_get_affiliate_meta' ) ? (string) affwp_get_affiliate_meta( $id, 'custom_slug', true ) : '';
			$addon = '' !== $slug ? self::erp_slug_addon() : false;
			// Never guess a link when the stored custom slug cannot be verified.
			if ( '' === $slug || ( $addon && (int) $addon->get_affiliate_id_from_slug( $slug ) === (int) $id ) ) {
				$url = affwp_get_affiliate_referral_url( array( 'affiliate_id' => $id, 'format' => '' !== $slug ? 'slug' : 'username' ) );
				if ( is_string( $url ) && 'https' === parse_url( $url, PHP_URL_SCHEME ) && parse_url( $url, PHP_URL_HOST ) === parse_url( home_url( '/' ), PHP_URL_HOST ) ) {
					$link_fields = array( 'affiliate_url_slug' => '' !== $slug ? $slug : (string) $user->user_login, 'affiliate_referral_url' => $url );
				}
			}
		}
		return array_merge( $link_fields, array( 'affiliate_id' => $id, 'user_id' => $user_id, 'username' => $user ? (string) $user->user_login : null, 'display_name' => $user ? (string) $user->display_name : (string) ( $affiliate->name ?? '' ), 'email' => $user ? (string) $user->user_email : null, 'status' => (string) ( $affiliate->status ?? '' ), 'rate' => function_exists( 'affwp_get_affiliate_rate' ) ? affwp_get_affiliate_rate( $affiliate ) : null, 'rate_type' => function_exists( 'affwp_get_affiliate_rate_type' ) ? affwp_get_affiliate_rate_type( $affiliate ) : null, 'payment_email' => function_exists( 'affwp_get_affiliate_payment_email' ) ? affwp_get_affiliate_payment_email( $affiliate ) : null, 'registered_at' => self::provider_date( $affiliate->date_registered ?? null ), 'provider_modified_at' => self::provider_date( $affiliate->date_modified ?? null ) ) );
	}

	private static function referral_item( $referral ) {
		return array( 'referral_id' => $referral->ID ?? ( $referral->referral_id ?? null ), 'affiliate_id' => $referral->affiliate_id ?? null, 'context' => (string) ( $referral->context ?? '' ), 'reference' => (string) ( $referral->reference ?? '' ), 'amount' => (string) ( $referral->amount ?? '' ), 'currency' => (string) ( $referral->currency ?? '' ), 'status' => (string) ( $referral->status ?? '' ), 'description' => isset( $referral->description ) ? (string) $referral->description : null, 'referred_at' => self::provider_date( $referral->date ?? null ), 'payout_id' => $referral->payout_id ?? null );
	}

	private static function payout_item( $payout ) {
		$referral_ids = self::payout_referral_ids( $payout );
		$currency = isset( $payout->currency ) ? (string) $payout->currency : ( function_exists( 'affwp_get_currency' ) ? (string) affwp_get_currency() : '' );
		return array( 'payout_id' => $payout->ID ?? ( $payout->payout_id ?? null ), 'affiliate_id' => $payout->affiliate_id ?? null, 'referral_ids' => $referral_ids, 'amount' => (string) ( $payout->amount ?? '' ), 'currency' => $currency, 'payout_method' => (string) ( $payout->payout_method ?? '' ), 'status' => (string) ( $payout->status ?? '' ), 'date' => self::provider_date( $payout->date ?? null ) );
	}

	private static function coupon_snapshot( $query ) {
		$args = array( 'post_type' => 'shop_coupon', 'post_status' => 'any', 'posts_per_page' => $query['limit'] + 1, 'offset' => $query['offset'], 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true );
		if ( $query['updated_after'] ) { $args['date_query'] = array( array( 'column' => 'post_modified_gmt', 'after' => gmdate( 'Y-m-d H:i:s', self::iso_timestamp( $query['updated_after'] ) ), 'inclusive' => false ) ); }
		$ids = get_posts( $args );
		if ( ! is_array( $ids ) ) { return self::provider_unavailable(); }
		$items = array();
		foreach ( $ids as $id ) { $coupon = new WC_Coupon( $id ); $code = (string) $coupon->get_code(); $linked = null; if ( function_exists( 'affwp_get_coupon' ) ) { $affiliate_coupon = affwp_get_coupon( $code ); $linked = $affiliate_coupon && isset( $affiliate_coupon->affiliate_id ) ? (int) $affiliate_coupon->affiliate_id : null; } if ( null === $linked && self::provider_available( 'affiliatewp' ) && function_exists( 'get_post_meta' ) ) { $legacy_link = get_post_meta( (int) $id, 'affwp_discount_affiliate', true ); $linked = is_numeric( $legacy_link ) && (int) $legacy_link > 0 ? (int) $legacy_link : null; } $modified = method_exists( $coupon, 'get_date_modified' ) ? $coupon->get_date_modified() : null; $items[] = array( 'coupon_id' => $coupon->get_id(), 'code' => $code, 'normalized_code' => strtolower( trim( $code ) ), 'discount_type' => (string) $coupon->get_discount_type(), 'amount' => (string) $coupon->get_amount(), 'status' => (string) $coupon->get_status(), 'date_expires' => self::provider_date( $coupon->get_date_expires() ), 'linked_affiliate_id' => $linked, 'provider_modified_at' => self::provider_date( $modified ) ); }
		return self::snapshot_result( $items, $query, count( $ids ) > $query['limit'] );
	}

	private static function provider_date( $value ) {
		if ( $value instanceof DateTimeInterface ) { return $value->format( DateTime::ATOM ); }
		if ( is_string( $value ) && '' !== $value && false !== strtotime( $value ) ) { return gmdate( 'c', strtotime( $value ) ); }
		return null;
	}

	public static function health( $request = null ) {
		$options = self::get_options();
		$providers = self::provider_statuses();
		$connection_key = self::request_header( $request, 'X-YBY-Connection-Key' );
		if ( '' === $connection_key ) { $connection_key = $options['connection_key']; }
		$operational = 'Ready' === self::status( $options ) && self::is_https();
		return array( 'ok' => true, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => self::request_id(), 'connection_key' => $connection_key, 'data' => array( 'site_url' => self::site_url(), 'andy_core_version' => defined( 'YBY_CORE_VERSION' ) ? YBY_CORE_VERSION : '1.5.3', 'connector_contract_version' => self::CONTRACT_VERSION, 'wp_version' => (string) get_bloginfo( 'version' ), 'woocommerce_active' => 'Ready' === $providers['woocommerce']['status'], 'woocommerce_version' => $providers['woocommerce']['version'] ? $providers['woocommerce']['version'] : null, 'affiliatewp_active' => 'Ready' === $providers['affiliatewp']['status'], 'affiliatewp_version' => $providers['affiliatewp']['version'] ? $providers['affiliatewp']['version'] : null, 'server_time' => gmdate( 'c' ), 'writable' => $operational, 'operational' => $operational, 'email_center_ready' => $operational && YBY_Connector_Affiliate_Welcome::center_enabled() && YBY_Connector_Affiliate_Welcome::ready() && filter_var( ini_get( 'zend.exception_ignore_args' ), FILTER_VALIDATE_BOOLEAN ) ) );
	}

	private static function error_response( $error, $request ) {
		$data = method_exists( $error, 'get_error_data' ) ? $error->get_error_data() : array();
		$data = is_array( $data ) ? $data : array();
		$code = method_exists( $error, 'get_error_code' ) ? $error->get_error_code() : ( $error->code ?? 'AUTH_INVALID' );
		$message = method_exists( $error, 'get_error_message' ) ? $error->get_error_message() : 'Request rejected.';
		$payload = array( 'ok' => false, 'contract_version' => self::CONTRACT_VERSION, 'request_id' => self::request_id(), 'connection_key' => self::request_header( $request, 'X-YBY-Connection-Key' ), 'code' => $code, 'message' => $message, 'retryable' => ! empty( $data['retryable'] ) );
		return new WP_REST_Response( $payload, isset( $data['status'] ) ? (int) $data['status'] : 400 );
	}

	private static function request_id() {
		if ( function_exists( 'wp_generate_uuid4' ) ) { return 'req_' . str_replace( '-', '', wp_generate_uuid4() ); }
		try { return 'req_' . bin2hex( random_bytes( 12 ) ); } catch ( Exception $e ) { return 'req_' . uniqid(); }
	}

	private static function request_header( $request, $name ) { return is_object( $request ) && method_exists( $request, 'get_header' ) ? trim( (string) $request->get_header( $name ) ) : ''; }
	private static function request_header_exact( $request, $name ) { return is_object( $request ) && method_exists( $request, 'get_header' ) ? (string) $request->get_header( $name ) : ''; }
	private static function request_method( $request ) { return is_object( $request ) && method_exists( $request, 'get_method' ) ? $request->get_method() : 'GET'; }
	private static function request_path_with_query( $request ) { return isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) && '' !== $_SERVER['REQUEST_URI'] ? $_SERVER['REQUEST_URI'] : ( is_object( $request ) && method_exists( $request, 'get_route' ) ? $request->get_route() : '/wp-json/' . self::REST_NAMESPACE . '/health' ); }
	private static function request_body( $request ) { return is_object( $request ) && method_exists( $request, 'get_body' ) ? $request->get_body() : ''; }

	public static function get_options() {
		$stored = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $stored ) ? $stored : array() );
	}

	public static function sanitize( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'enabled'         => self::sanitize_checkbox( $raw['enabled'] ?? false ),
			'connection_key'  => self::sanitize_identity( $raw['connection_key'] ?? '', 128 ),
			'key_id'          => self::sanitize_identity( $raw['key_id'] ?? '', 64 ),
		);
	}

	public static function save( $raw ) {
		$options = self::sanitize( $raw );
		if ( false === get_option( self::OPTION, false ) ) {
			return add_option( self::OPTION, $options, '', false );
		}
		return update_option( self::OPTION, $options, false );
	}

	public static function site_url() {
		return home_url( '/' );
	}

	public static function status( $options = null ) {
		$options = is_array( $options ) ? self::sanitize( $options ) : self::get_options();
		if ( empty( $options['enabled'] ) ) {
			return 'Connector Disabled';
		}
		if ( ! self::has_identity( $options ) ) {
			return 'Configuration Error';
		}
		if ( ! self::secret_configured() ) {
			return 'Configuration Error';
		}
		return 'Ready';
	}

	public static function has_identity( $options = null ) {
		$options = is_array( $options ) ? $options : self::get_options();
		return '' !== self::sanitize_identity( $options['connection_key'] ?? '', 128 ) && '' !== self::sanitize_identity( $options['key_id'] ?? '', 64 );
	}

	public static function status_label( $status ) {
		$labels = array(
			'Connector Disabled' => '未启用',
			'Configuration Error' => '配置错误',
			'Provider Missing' => '未安装',
			'Ready' => '正常',
		);
		$labels['Not Available'] = '未开放';
		return $labels[ $status ] ?? $status;
	}

	public static function status_class( $status ) {
		$classes = array( 'Connector Disabled' => 'disabled', 'Configuration Error' => 'error', 'Provider Missing' => 'missing', 'Ready' => 'ready', 'Not Available' => 'neutral' );
		return $classes[ $status ] ?? 'neutral';
	}

	public static function provider_statuses() {
		return array(
			'wordpress'    => array( 'name' => 'WordPress', 'status' => 'Ready', 'version' => (string) get_bloginfo( 'version' ) ),
			'woocommerce'  => self::woocommerce_status(),
			'affiliatewp'  => self::affiliatewp_status(),
		);
	}

	public static function endpoint_statuses() {
		$connector_status = self::status();
		$endpoints = array(
			'woo_email_manage' => array( 'label' => 'Woo Email Management', 'method' => 'POST', 'path' => '/woo-email/manage', 'providers' => array( 'woocommerce' ) ),
			'woo_email_settings_snapshot' => array( 'label' => 'Woo Email Settings', 'method' => 'GET', 'path' => '/snapshot/woo-email-settings', 'providers' => array( 'woocommerce' ) ),
			'email_template_snapshot' => array( 'label' => 'Email OS Published Templates', 'method' => 'GET', 'path' => '/snapshot/email-templates', 'providers' => array( 'wordpress' ) ),
			'subscriber_snapshot' => array( 'label' => '订阅用户快照', 'method' => 'GET', 'path' => '/snapshot/subscribers', 'providers' => array( 'wordpress' ) ),
			'health'              => array( 'label' => '运行状态', 'method' => 'GET', 'path' => '/health', 'providers' => array() ),
			'affiliate_snapshot'  => array( 'label' => '分销商快照', 'method' => 'GET', 'path' => '/snapshot/affiliates', 'providers' => array( 'affiliatewp' ) ),
			'coupon_snapshot'     => array( 'label' => '优惠券快照', 'method' => 'GET', 'path' => '/snapshot/coupons', 'providers' => array( 'woocommerce' ) ),
			'referral_snapshot'   => array( 'label' => '推荐记录快照', 'method' => 'GET', 'path' => '/snapshot/referrals', 'providers' => array( 'affiliatewp' ) ),
			'payout_snapshot'     => array( 'label' => '结算快照', 'method' => 'GET', 'path' => '/snapshot/payouts', 'providers' => array( 'affiliatewp' ) ),
			'queued_welcome'      => array( 'label' => 'ERP 欢迎邮件', 'method' => 'POST', 'path' => '/affiliates/welcome/send', 'providers' => array( 'woocommerce', 'affiliatewp' ) ),
			'affiliate_provision' => array( 'label' => '创建分销商', 'method' => 'POST', 'path' => '/affiliates/provision', 'providers' => array( 'affiliatewp' ) ),
			'affiliate_status'    => array( 'label' => '更新分销商状态', 'method' => 'POST', 'path' => '/affiliates/{affiliate_id}/status', 'providers' => array( 'affiliatewp' ) ),
			'coupon_check'        => array( 'label' => '检查优惠券', 'method' => 'POST', 'path' => '/coupons/check', 'providers' => array( 'woocommerce' ) ),
			'coupon_provision'    => array( 'label' => '创建优惠券', 'method' => 'POST', 'path' => '/coupons/provision', 'providers' => array( 'woocommerce', 'affiliatewp' ) ),
			'payout_complete'     => array( 'label' => '完成结算', 'method' => 'POST', 'path' => '/payouts/complete', 'providers' => array( 'affiliatewp' ) ),
			'wordpress_password'  => array( 'label' => '更新 WordPress 密码', 'method' => 'POST', 'path' => '/wordpress/users/{user_id}/password', 'providers' => array( 'wordpress', 'affiliatewp' ) ),
			'blog_preview'          => array( 'label' => 'ERP Blog Preview', 'method' => 'POST', 'path' => '/blog/preview', 'providers' => array( 'wordpress' ) ),
			'blog_publish'          => array( 'label' => 'ERP Blog Publish', 'method' => 'POST', 'path' => '/blog/publish', 'providers' => array( 'wordpress' ) ),
			'blog_status'           => array( 'label' => 'ERP Blog Status', 'method' => 'POST', 'path' => '/blog/status', 'providers' => array( 'wordpress' ) ),
			'content_preview'       => array( 'label' => 'Content Preview', 'method' => 'POST', 'path' => '/content/preview', 'providers' => array( 'wordpress' ) ),
			'content_publish'       => array( 'label' => 'Content Publish', 'method' => 'POST', 'path' => '/content/publish', 'providers' => array( 'wordpress' ) ),
		);
		$implemented = array( '/health', '/snapshot/affiliates', '/snapshot/coupons', '/snapshot/referrals', '/snapshot/payouts', '/snapshot/subscribers', '/snapshot/email-templates', '/snapshot/woo-email-settings', '/woo-email/manage', '/affiliates/welcome/send', '/affiliates/provision', '/affiliates/{affiliate_id}/status', '/coupons/check', '/coupons/provision', '/payouts/complete', '/wordpress/users/{user_id}/password', '/content/preview', '/content/publish', '/blog/preview', '/blog/publish', '/blog/status' );
		foreach ( $endpoints as &$endpoint ) {
			if ( ! in_array( $endpoint['path'], $implemented, true ) ) {
				$endpoint['status'] = 'Not Available'; $endpoint['available'] = false; unset( $endpoint['providers'] ); continue;
			}
			$provider_missing = false;
			foreach ( $endpoint['providers'] as $provider ) { if ( ! self::provider_available( $provider ) ) { $provider_missing = true; break; } }
			if ( $provider_missing ) { $endpoint['status'] = 'Provider Missing'; $endpoint['available'] = false; }
			elseif ( '/affiliates/welcome/send' === $endpoint['path'] && 'Ready' === $connector_status && ( ! YBY_Connector_Affiliate_Welcome::center_enabled() || ! YBY_Connector_Affiliate_Welcome::ready() ) ) { $endpoint['status'] = 'Not Available'; $endpoint['available'] = false; }
			elseif ( 'Ready' === $connector_status && 0 === strpos( $endpoint['path'], '/blog/' ) && ! YBY_Blog_ERP_Contract::enabled() ) { $endpoint['status'] = 'Not Available'; $endpoint['available'] = false; }
			elseif ( 'Ready' === $connector_status && self::is_https() ) { $endpoint['status'] = 'Ready'; $endpoint['available'] = true; }
			elseif ( 'Connector Disabled' === $connector_status ) { $endpoint['status'] = 'Connector Disabled'; $endpoint['available'] = false; }
			else { $endpoint['status'] = 'Configuration Error'; $endpoint['available'] = false; }
			unset( $endpoint['providers'] );
		}
		unset( $endpoint );
		return $endpoints;
	}

	public static function provider_available( $provider ) {
		$statuses = self::provider_statuses();
		return isset( $statuses[ $provider ] ) && 'Ready' === $statuses[ $provider ]['status'];
	}

	private static function woocommerce_status() {
		$available = class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
		return array( 'name' => 'WooCommerce', 'status' => $available ? 'Ready' : 'Provider Missing', 'version' => $available && defined( 'WC_VERSION' ) ? (string) WC_VERSION : '' );
	}

	private static function affiliatewp_status() {
		$available = defined( 'AFFILIATEWP_VERSION' ) || class_exists( 'AffiliateWP' ) || function_exists( 'affiliate_wp' );
		return array( 'name' => 'AffiliateWP', 'status' => $available ? 'Ready' : 'Provider Missing', 'version' => defined( 'AFFILIATEWP_VERSION' ) ? (string) AFFILIATEWP_VERSION : '' );
	}

	private static function sanitize_checkbox( $value ) {
		return in_array( $value, array( true, 1, '1', 'on' ), true );
	}

	private static function sanitize_identity( $value, $max_length ) {
		if ( is_array( $value ) || ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( '' === $value || strlen( $value ) > (int) $max_length ) {
			return '';
		}
		return preg_match( '/^[A-Za-z0-9](?:[A-Za-z0-9._-]*[A-Za-z0-9])?$/', $value ) ? $value : '';
	}
}
