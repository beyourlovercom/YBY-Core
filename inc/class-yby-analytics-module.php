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
				'name' => 'CookieConsent / Analytics',
				'description' => 'CookieConsent 同意界面、文案编辑及 Analytics / GTM 控制层。与原 analytics 模块共用唯一开关，默认关闭，不改变 GTM4WP。',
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
	/** Plain text content only. URLs, categories and consent behavior are not editable here. */
	public static function consent_copy_fields() {
		return array(
			'banner_title' => array( 'label' => '横幅 · 标题', 'default' => 'Hello lover, it\'s cookie time!', 'long' => false ),
			'banner_description' => array( 'label' => '横幅 · 正文', 'default' => 'We use cookies to make this website work, to understand how it is used and to show you relevant ads.', 'long' => true ),
			'banner_accept' => array( 'label' => '横幅 · 接受按钮', 'default' => 'Accept all', 'long' => false ),
			'banner_reject' => array( 'label' => '横幅 · 拒绝按钮', 'default' => 'Reject all', 'long' => false ),
			'banner_manage' => array( 'label' => '横幅 · 偏好按钮', 'default' => 'Manage preferences', 'long' => false ),
			'footer_privacy' => array( 'label' => '横幅 · 隐私政策链接文字', 'default' => 'Privacy Policy', 'long' => false ),
			'footer_terms' => array( 'label' => '横幅 · 条款链接文字', 'default' => 'Terms and conditions', 'long' => false ),
			'floating_manage' => array( 'label' => '浮动 · 偏好按钮', 'default' => 'Manage preferences', 'long' => false ),
			'preferences_title' => array( 'label' => '偏好中心 · 标题', 'default' => 'Consent Preferences Center', 'long' => false ),
			'preferences_accept' => array( 'label' => '偏好中心 · 接受按钮', 'default' => 'Accept all', 'long' => false ),
			'preferences_reject' => array( 'label' => '偏好中心 · 拒绝按钮', 'default' => 'Reject all', 'long' => false ),
			'preferences_save' => array( 'label' => '偏好中心 · 保存按钮', 'default' => 'Save preferences', 'long' => false ),
			'preferences_close' => array( 'label' => '偏好中心 · 关闭按钮辅助文字', 'default' => 'Close', 'long' => false ),
			'usage_title' => array( 'label' => 'Cookie Usage · 标题', 'default' => 'Cookie Usage', 'long' => false ),
			'usage_description' => array( 'label' => 'Cookie Usage · 正文（链接前）', 'default' => 'We use cookies to make this website work and to improve your experience. You can choose which categories to allow below and change your choice at any time. For more details, read our', 'long' => true ),
			'usage_privacy' => array( 'label' => 'Cookie Usage · 隐私政策链接文字', 'default' => 'Privacy Policy', 'long' => false ),
			'necessary_title' => array( 'label' => '必要 Cookie · 标题', 'default' => 'Strictly Necessary Cookies', 'long' => false ),
			'necessary_status' => array( 'label' => '必要 Cookie · 状态文字', 'default' => 'Always Enabled', 'long' => false ),
			'necessary_description' => array( 'label' => '必要 Cookie · 说明', 'default' => 'Stores only your consent preference. It is not used as an analytics identity.', 'long' => true ),
			'analytics_title' => array( 'label' => '分析 Cookie · 标题', 'default' => 'Analytics Cookies', 'long' => false ),
			'analytics_description' => array( 'label' => '分析 Cookie · 说明', 'default' => 'General page categories, broad source, country and device. Temporary random 30-minute session only. No purchase IDs or specific product details. This analytics option does not enable advertising tracking.', 'long' => true ),
			'more_title' => array( 'label' => '更多信息 · 标题', 'default' => 'More information', 'long' => false ),
			'more_description' => array( 'label' => '更多信息 · 正文（链接前）', 'default' => 'If you have any questions about our cookie policy or your choices, please', 'long' => true ),
			'more_contact' => array( 'label' => '更多信息 · 联系链接文字', 'default' => 'contact us', 'long' => false ),
		);
	}
	public static function consent_copy() {
		$raw = get_option( 'yby_analytics_cookieconsent_copy_v1', array() );
		$copy = array();
		foreach ( self::consent_copy_fields() as $key => $field ) {
			$value = is_array( $raw ) && isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : $field['default'];
			$clean = $field['long'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			$copy[ $key ] = '' !== trim( $clean ) && strlen( $clean ) <= ( $field['long'] ? 6000 : 640 ) ? $clean : $field['default'];
		}
		return $copy;
	}
	public static function save_consent_copy( $raw ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_array( $raw ) ) { return false; }
		$fields = self::consent_copy_fields();
		if ( count( $raw ) !== count( $fields ) ) { return false; }
		$next = array();
		foreach ( $fields as $key => $field ) {
			if ( ! isset( $raw[ $key ] ) || ! is_string( $raw[ $key ] ) ) { return false; }
			$value = $field['long'] ? sanitize_textarea_field( $raw[ $key ] ) : sanitize_text_field( $raw[ $key ] );
			if ( '' === trim( $value ) || strlen( $value ) > ( $field['long'] ? 6000 : 640 ) ) { return false; }
			$next[ $key ] = $value;
		}
		if ( self::consent_copy() === $next ) { return true; }
		update_option( 'yby_analytics_cookieconsent_copy_v1', $next, false );
		return self::consent_copy() === $next;
	}
	public static function reset_consent_copy() {
		if ( ! current_user_can( 'manage_options' ) ) { return false; }
		delete_option( 'yby_analytics_cookieconsent_copy_v1' );
		return null === get_option( 'yby_analytics_cookieconsent_copy_v1', null );
	}

	/** Optional age self-declaration. Independent from analytics consent; exact BYL hosts only. */
	public static function age_gate_settings() {
		$defaults = array( 'enabled' => false, 'title' => '18+ only · Age & privacy', 'body' => 'You must be 18 or older to enter. Enter to continue with necessary cookies only, or manage your preferences.', 'enter' => "I'm 18 or older · Enter" );
		$raw = get_option( 'yby_analytics_age_gate_v1', array() );
		if ( ! is_array( $raw ) ) { return $defaults; }
		$out = $defaults;
		$out['enabled'] = true === ( $raw['enabled'] ?? false );
		foreach ( array( 'title', 'body', 'enter' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ) {
				$value = 'body' === $key ? sanitize_textarea_field( $raw[ $key ] ) : sanitize_text_field( $raw[ $key ] );
				if ( '' !== trim( $value ) && strlen( $value ) <= ( 'body' === $key ? 6000 : 640 ) ) { $out[ $key ] = $value; }
			}
		}
		return $out;
	}
	public static function age_gate_allowed_host() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return in_array( $host, array( 'www.beyourlover.com', 'beyourlover.com' ), true ) ||
			( 'local.beyourlover.com' === $host && defined( 'ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED' ) && true === ANDY_BYL_ANALYTICS_LOCAL_UAT_ALLOWED );
	}
	public static function save_age_gate( $raw ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_array( $raw ) || count( $raw ) !== 4 || ! in_array( $raw['enabled'] ?? null, array( '0', '1' ), true ) ) { return false; }
		$next = array( 'enabled' => '1' === $raw['enabled'] );
		if ( $next['enabled'] && ! self::age_gate_allowed_host() ) { return false; }
		foreach ( array( 'title', 'body', 'enter' ) as $key ) {
			if ( ! isset( $raw[ $key ] ) || ! is_string( $raw[ $key ] ) ) { return false; }
			$value = 'body' === $key ? sanitize_textarea_field( $raw[ $key ] ) : sanitize_text_field( $raw[ $key ] );
			if ( '' === trim( $value ) || strlen( $value ) > ( 'body' === $key ? 6000 : 640 ) ) { return false; }
			$next[ $key ] = $value;
		}
		if ( self::age_gate_settings() === $next ) { return true; }
		update_option( 'yby_analytics_age_gate_v1', $next, false );
		return self::age_gate_settings() === $next;
	}
	/** Guest-facing prompt, not a proof of identity or age verification. Legal pages remain reachable. */
	public static function age_gate_page_eligible() {
		if ( is_admin() || is_user_logged_in() || is_feed() || is_preview() ) { return false; }
		if ( function_exists( 'is_page' ) && is_page( array( 'privacy-policies', 'terms-and-conditions', 'contact-us' ) ) ) { return false; }
		return true;
	}

	public static function enqueue_direct_collector() {
		$mode = self::direct_collector_mode();
		$age = self::age_gate_settings();
		$age_on = $age['enabled'] && self::age_gate_allowed_host() && self::age_gate_page_eligible();
		if ( 'off' === $mode && ! $age_on ) { return; }
		$kind = self::direct_page_kind();
		$consent = class_exists( 'YBY_Analytics_Consent_Adapter' ) ? YBY_Analytics_Consent_Adapter::direct_collector_context() : array( 'eligible' => false, 'source' => 'unavailable', 'state' => 'unknown' );
		$source = $consent['source'];
		$state = $consent['state'];
		// Existing CMP always wins. Age prompt independently works without starting optional consent UI.
		if ( '' === $kind || ! $consent['eligible'] ) { $mode = 'off'; }
		if ( 'off' === $mode && ! $age_on ) { return; }
		wp_enqueue_style( 'andy-cookieconsent', YBY_CORE_PLUGIN_URL . 'public/vendor/cookieconsent-3.3.1/cookieconsent.css', array(), '3.3.1' );
		wp_enqueue_style( 'andy-analytics-preferences', YBY_CORE_PLUGIN_URL . 'public/css/andy-analytics-direct.css', array( 'andy-cookieconsent' ), '0.4.0' );
		wp_enqueue_script( 'andy-cookieconsent', YBY_CORE_PLUGIN_URL . 'public/vendor/cookieconsent-3.3.1/cookieconsent.umd.js', array(), '3.3.1', true );
		$copy = self::consent_copy();
		$copy_version = substr( hash( 'sha256', wp_json_encode( array( $copy, $age ) ) ), 0, 12 );
		wp_enqueue_script( 'andy-analytics-direct', YBY_CORE_PLUGIN_URL . 'public/js/andy-analytics-direct.js', array( 'andy-cookieconsent' ), '0.4.0-' . $copy_version, true );
		wp_localize_script( 'andy-analytics-direct', 'AndyBylAnalyticsPilot', array(
			'mode' => $mode, 'pageKind' => $kind, 'existingConsentSource' => $source, 'existingConsentState' => $state,
			// wp_localize_script serializes scalar top-level values as strings.
			'localUat' => 'local.beyourlover.com' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ? '1' : '0',
			'endpoint' => 'live' === $mode ? 'https://collect-analytics.beyourlover.com/v1/byl/events' : '',
			'copy' => $copy,
			'ageGate' => $age_on ? '1' : '0',
			'ageCopy' => $age,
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
