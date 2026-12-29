<?php
/**
 * Analytics / GTM Control Layer V1 module foundation.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Analytics_Module {
	const MODULE_ID = 'analytics';
	const VERSION = '1.1.0';

	public static function register_module() {
		return YBY_Module_Registry::register(
			self::MODULE_ID,
			array(
				'name' => 'Analytics / GTM',
				'description' => '统一 Analytics / GTM 控制层与独立 BYL 可选分析同意设置。默认关闭，不改变 GTM4WP。',
				'version' => self::VERSION,
				'schema_version' => '1',
				'default_enabled' => false,
				'status' => 'ready',
				'capability' => 'andy_core_settings_manage',
				'boot' => array( __CLASS__, 'boot' ),
				'settings' => array(
					'page' => YBY_Helpers::admin_page_slug(),
					'tab' => 'analytics',
				),
				'storage' => array(
					'option_key' => 'yby_analytics_settings_v1',
					'schema_version' => '1',
				),
				'assets' => array(
					'frontend' => array(
						'enqueue' => array( __CLASS__, 'enqueue_diagnostics' ),
						'condition' => array( __CLASS__, 'should_enqueue_diagnostics' ),
						'priority' => 30,
						'handles' => array( 'andy-analytics-diagnostics', 'andy-cookieconsent', 'andy-analytics-preferences', 'andy-analytics-direct' ),
					),
				),
				'dependencies' => array( 'core_runtime', 'module_registry' ),
			)
		);
	}

	public static function boot( $module ) {
		unset( $module );
	}


	public static function should_enqueue_diagnostics( $module ) {
		unset( $module );
		return ! is_admin();
	}

	public static function enqueue_diagnostics( $module ) {
		unset( $module );
		$settings = self::get_settings();
		wp_enqueue_script(
			'andy-analytics-diagnostics',
			YBY_CORE_PLUGIN_URL . 'public/js/yby-analytics-diagnostics.js',
			array(),
			YBY_CORE_VERSION,
			true
		);
		wp_localize_script(
			'andy-analytics-diagnostics',
			'AndyAnalyticsDiagnosticsConfig',
			array(
				'debug' => ! empty( $settings['debug'] ),
				'cleanupPolicy' => 'diagnose_only',
			)
		);
		self::enqueue_direct_collector();
	}

	// Optional BYL-only direct collector. GTM settings and consent adapter remain unchanged.
	public static function direct_collector_mode() {
		$mode = get_option( 'yby_analytics_direct_collector_mode', 'off' );
		if ( ! in_array( $mode, array( 'consent', 'live' ), true ) ) { return 'off'; }
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( 'local.beyourlover.com' === $host ) {
			return 'consent' === $mode && defined( 'ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED' ) && true === ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED ? 'consent' : 'off';
		}
		if ( ! in_array( $host, array( 'www.beyourlover.com', 'beyourlover.com' ), true ) ) { return 'off'; }
		if ( 'live' === $mode && ( ! defined( 'ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED' ) || true !== ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED ) ) { return 'off'; }
		return in_array( $mode, array( 'off', 'consent', 'live' ), true ) ? $mode : 'off';
	}
	/** Exact owner-facing choices; the browser cannot arm a server release. */
	public static function direct_collector_policy() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$local = 'local.beyourlover.com' === $host;
		$production = in_array( $host, array( 'www.beyourlover.com', 'beyourlover.com' ), true );
		$module_enabled = YBY_Module_Registry::is_enabled( self::MODULE_ID );
		$local_gate = $local && defined( 'ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED' ) && true === ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED;
		$live_gate = $production && defined( 'ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED' ) && true === ANDY_BYL_ANALYTICS_DIRECT_LIVE_ALLOWED;
		$consent = class_exists( 'YBY_Analytics_Consent_Adapter' )
			? YBY_Analytics_Consent_Adapter::direct_collector_context()
			: array( 'eligible' => false, 'source' => 'unavailable', 'state' => 'unknown' );
		$modes = array( 'off' );
		if ( $production || $local_gate ) { $modes[] = 'consent'; }
		if ( $live_gate && $module_enabled && $consent['eligible'] ) { $modes[] = 'live'; }
		$stored = get_option( 'yby_analytics_direct_collector_mode', 'off' );
		$stored = in_array( $stored, array( 'off', 'consent', 'live' ), true ) ? $stored : 'off';
		$effective = $module_enabled && $consent['eligible'] ? self::direct_collector_mode() : 'off';
		return array(
			'host' => $host, 'local' => $local, 'production' => $production,
			'module_enabled' => $module_enabled, 'local_gate' => $local_gate,
			'live_gate' => $live_gate, 'consent' => $consent, 'allowed_modes' => $modes,
			'stored_mode' => $stored, 'effective_mode' => $effective,
			'endpoint' => 'https://collect-analytics.beyourlover.com/v1/byl/events',
		);
	}

	public static function save_direct_collector_mode( $mode ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_string( $mode ) ) { return false; }
		$policy = self::direct_collector_policy();
		if ( ! in_array( $mode, $policy['allowed_modes'], true ) ) { return false; }
		if ( get_option( 'yby_analytics_direct_collector_mode', 'off' ) === $mode ) { return true; }
		return update_option( 'yby_analytics_direct_collector_mode', $mode, false );
	}

	public static function direct_page_kind() {
		if ( is_admin() || is_user_logged_in() || is_404() || is_search() || is_feed() || is_preview() || ( function_exists( 'is_account_page' ) && is_account_page() ) ) { return ''; }
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			if ( ! function_exists( 'wc_get_order' ) ) { return ''; }
			$id = absint( get_query_var( 'order-received' ) );
			$order = $id ? wc_get_order( $id ) : false;
			$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
			return $order && '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) ? 'order-confirmation' : '';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) { return 'cart'; }
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) { return ''; }
			return 'checkout';
		}
		if ( is_front_page() ) { return 'home'; }
		if ( function_exists( 'is_product' ) && is_product() ) { return 'product'; }
		foreach ( array( 'is_shop', 'is_product_category', 'is_product_tag' ) as $check ) {
			if ( function_exists( $check ) && call_user_func( $check ) ) { return 'catalog'; }
		}
		if ( is_home() || is_singular( 'post' ) || is_category() || is_tag() ) { return 'blog'; }
		return '';
	}
	public static function enqueue_direct_collector() {
		$mode = self::direct_collector_mode();
		if ( 'off' === $mode || ! class_exists( 'YBY_Analytics_Consent_Adapter' ) ) { return; }
		$kind = self::direct_page_kind();
		if ( '' === $kind ) { return; }
		$consent = YBY_Analytics_Consent_Adapter::direct_collector_context();
		$source = $consent['source'];
		$state = $consent['state'];
		// External CMP integration needs verified live-client signals, not cached PHP consent.
		if ( ! $consent['eligible'] ) { return; }
		wp_enqueue_style( 'andy-cookieconsent', YBY_CORE_PLUGIN_URL . 'public/vendor/cookieconsent-3.3.1/cookieconsent.css', array(), '3.3.1' );
		wp_enqueue_style( 'andy-analytics-preferences', YBY_CORE_PLUGIN_URL . 'public/css/andy-analytics-direct.css', array( 'andy-cookieconsent' ), '0.3.1' );
		wp_enqueue_script( 'andy-cookieconsent', YBY_CORE_PLUGIN_URL . 'public/vendor/cookieconsent-3.3.1/cookieconsent.umd.js', array(), '3.3.1', true );
		wp_enqueue_script( 'andy-analytics-direct', YBY_CORE_PLUGIN_URL . 'public/js/andy-analytics-direct.js', array( 'andy-cookieconsent' ), '0.3.1', true );
		wp_localize_script( 'andy-analytics-direct', 'AndyBylAnalyticsPilot', array(
			'mode' => $mode, 'pageKind' => $kind, 'existingConsentSource' => $source, 'existingConsentState' => $state,
			// wp_localize_script serializes scalar top-level values as strings.
			'localUat' => 'local.beyourlover.com' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ? '1' : '0',
			'endpoint' => 'live' === $mode ? 'https://collect-analytics.beyourlover.com/v1/byl/events' : '',
		) );
	}

	public static function defaults() {
		return array(
			'provider' => 'gtm4wp',
			'data_layer_name' => 'dataLayer',
			'site_profile' => 'auto',
			'consent_mode' => 'respect_existing',
			'debug' => false,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$provider = isset( $raw['provider'] ) ? sanitize_key( $raw['provider'] ) : 'gtm4wp';
		if ( 'gtm4wp' !== $provider ) { $provider = 'gtm4wp'; }

		$data_layer_name = isset( $raw['data_layer_name'] ) ? trim( (string) $raw['data_layer_name'] ) : 'dataLayer';
		if ( ! preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]{0,63}$/', $data_layer_name ) ) { $data_layer_name = 'dataLayer'; }

		$site_profile = isset( $raw['site_profile'] ) ? sanitize_key( $raw['site_profile'] ) : 'auto';
		if ( 'auto' !== $site_profile ) { $site_profile = 'auto'; }

		$consent_mode = isset( $raw['consent_mode'] ) ? sanitize_key( $raw['consent_mode'] ) : 'respect_existing';
		if ( 'respect_existing' !== $consent_mode ) { $consent_mode = 'respect_existing'; }

		return array(
			'provider' => $provider,
			'data_layer_name' => $data_layer_name,
			'site_profile' => $site_profile,
			'consent_mode' => $consent_mode,
			'debug' => ! empty( $raw['debug'] ),
		);
	}

	public static function get_settings() {
		return YBY_Module_Settings_Store::get(
			self::MODULE_ID,
			self::defaults(),
			array( __CLASS__, 'sanitize_settings' )
		);
	}

	public static function save_settings( $raw ) {
		return YBY_Module_Settings_Store::save(
			self::MODULE_ID,
			$raw,
			array( __CLASS__, 'sanitize_settings' )
		);
	}
}
