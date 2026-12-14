<?php
/**
 * Optional Website Structure management module.
 *
 * The Core owns the generic admin experience and provider contract. Site-specific
 * content models, taxonomies, routing and write policies remain in site adapters.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Website_Structure_Module {
	const MODULE_ID = 'website_structure';
	const VERSION = '1.0.0';
	const NONCE_ACTION = 'andy_core_website_structure_v1';
	const MENU_SLUG = 'andy-website-structure-visual';
	const TREE_SLUG = 'andy-website-structure-tree';
	const ORPHANS_SLUG = 'andy-website-structure-orphans';

	/**
	 * Register the default-OFF module in Registry V2.
	 *
	 * @return bool
	 */
	public static function register_module() {
		return YBY_Module_Registry::register(
			self::MODULE_ID,
			array(
				'name' => '网站结构管理',
				'description' => '可视化结构、页面树与孤岛页面管理。使用当前网站的数据适配器，不迁移或复制网站内容。',
				'version' => self::VERSION,
				'schema_version' => '1',
				'default_enabled' => false,
				'status' => 'ready',
				'capability' => 'edit_posts',
				'settings' => array(
					'page' => YBY_Helpers::admin_page_slug(),
					'tab' => 'modules',
				),
				'storage' => array(
					'option_key' => 'andy_core_website_structure_settings_v1',
					'schema_version' => '1',
				),
				'boot' => array( __CLASS__, 'boot' ),
				'admin_menu' => array( __CLASS__, 'register_admin_menu' ),
				'admin_menu_priority' => 24,
				'dependencies' => array( 'core_runtime', 'module_registry' ),
			)
		);
	}

	/**
	 * Register module-only AJAX and HTML delivery endpoints.
	 *
	 * @param array<string,mixed> $module Normalized module metadata.
	 * @return void
	 */
	public static function boot( $module = array() ) {
		unset( $module );
		add_action( 'wp_ajax_andy_core_website_structure_graph', array( __CLASS__, 'ajax_graph' ) );
		add_action( 'wp_ajax_andy_core_website_structure_tree_graph', array( __CLASS__, 'ajax_tree_graph' ) );
		add_action( 'wp_ajax_andy_core_website_structure_create', array( __CLASS__, 'ajax_create' ) );
		add_action( 'wp_ajax_andy_core_website_structure_assign', array( __CLASS__, 'ajax_assign' ) );
		add_action( 'wp_ajax_andy_core_website_structure_link', array( __CLASS__, 'ajax_link' ) );
		add_action( 'wp_ajax_andy_core_website_structure_unlink', array( __CLASS__, 'ajax_unlink' ) );
		add_action( 'wp_ajax_andy_core_website_structure_audit_scan', array( __CLASS__, 'ajax_audit_scan' ) );
		add_action( 'admin_post_andy_core_website_structure_render', array( __CLASS__, 'render_asset' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_routes' ), 1 );
	}

	/**
	 * Register the Chinese three-page administration menu.
	 *
	 * @param array<string,mixed> $module Normalized module metadata.
	 * @return void
	 */
	public static function register_admin_menu( $module = array() ) {
		unset( $module );
		if ( ! self::is_enabled() || ! current_user_can( 'edit_posts' ) ) { return; }

		add_menu_page(
			__( '网站结构', 'yby-core' ),
			__( '网站结构', 'yby-core' ),
			'edit_posts',
			self::MENU_SLUG,
			array( __CLASS__, 'render_visual_page' ),
			'dashicons-networking',
			24
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( '可视化结构', 'yby-core' ),
			__( '可视化结构', 'yby-core' ),
			'edit_posts',
			self::MENU_SLUG,
			array( __CLASS__, 'render_visual_page' )
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( '页面树', 'yby-core' ),
			__( '页面树', 'yby-core' ),
			'edit_posts',
			self::TREE_SLUG,
			array( __CLASS__, 'render_tree_page' )
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( '孤岛页面', 'yby-core' ),
			__( '孤岛页面', 'yby-core' ),
			'edit_posts',
			self::ORPHANS_SLUG,
			array( __CLASS__, 'render_orphans_page' )
		);
	}

	/**
	 * Check the registry gate on every entry point.
	 *
	 * @return bool
	 */
	private static function is_enabled() {
		return class_exists( 'YBY_Module_Registry' ) && YBY_Module_Registry::is_enabled( self::MODULE_ID );
	}

	/** Redirect bookmarks created by the former YBY-only menu. */
	public static function redirect_legacy_routes() {
		if ( ! self::is_enabled() || ! current_user_can( 'edit_posts' ) || empty( $_GET['page'] ) ) { return; }
		$legacy = sanitize_key( wp_unslash( $_GET['page'] ) );
		$map = array(
			'yby-website-structure' => self::MENU_SLUG,
			'yby-website-page-tree' => self::TREE_SLUG,
			'yby-website-orphans' => self::ORPHANS_SLUG,
		);
		if ( isset( $map[ $legacy ] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . $map[ $legacy ] ) );
			exit;
		}
	}

	/** Render the visual structure screen. */
	public static function render_visual_page() { self::render_iframe( 'visual', '可视化结构' ); }

	/** Render the page tree screen. */
	public static function render_tree_page() { self::render_iframe( 'tree', '页面树' ); }

	/** Render the orphan page screen. */
	public static function render_orphans_page() { self::render_iframe( 'orphans', '孤岛页面' ); }

	/**
	 * Render a responsive isolated application frame.
	 *
	 * @param string $screen Screen identifier.
	 * @param string $title Screen title.
	 * @return void
	 */
	private static function render_iframe( $screen, $title ) {
		if ( ! self::is_enabled() || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( '你没有权限访问网站结构管理。', 'yby-core' ), '', array( 'response' => 403 ) );
		}
		$url = add_query_arg(
			array( 'action' => 'andy_core_website_structure_render', 'screen' => $screen ),
			admin_url( 'admin-post.php' )
		);
		echo '<div class="wrap" style="margin:8px 12px 0 0"><iframe title="' . esc_attr( $title ) . '" allowfullscreen src="' . esc_url( $url ) . '" style="display:block;width:100%;height:calc(100vh - 65px);min-height:620px;border:0;background:#f4f7f5"></iframe></div>';
	}

	/**
	 * Deliver the selected HTML asset with live provider data.
	 *
	 * @return void
	 */
	public static function render_asset() {
		if ( ! self::is_enabled() || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( '你没有权限访问网站结构管理。', 'yby-core' ), '', array( 'response' => 403 ) );
		}
		$screen = isset( $_GET['screen'] ) ? sanitize_key( wp_unslash( $_GET['screen'] ) ) : 'visual';
		$asset = 'tree' === $screen ? 'page-tree.html' : 'visual.html';
		if ( ! in_array( $screen, array( 'visual', 'tree', 'orphans' ), true ) ) {
			wp_die( esc_html__( '页面不存在。', 'yby-core' ), '', array( 'response' => 404 ) );
		}
		$file = YBY_CORE_PLUGIN_DIR . 'assets/website-structure/' . $asset;
		if ( ! is_readable( $file ) ) {
			wp_die( esc_html__( '网站结构界面文件缺失。', 'yby-core' ), '', array( 'response' => 503 ) );
		}

		$provider = self::provider();
		$nodes = self::provider_nodes( $provider );
		$audit = self::provider_audit( $provider, $nodes );
		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		$config = array(
			'ajax' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( self::NONCE_ACTION ),
			'audit' => $audit,
			'orphans' => 'orphans' === $screen,
			'canScan' => current_user_can( 'manage_options' ),
			'base' => home_url( '/' ),
			'siteName' => get_bloginfo( 'name' ),
			'provider' => method_exists( $provider, 'get_id' ) ? (string) $provider->get_id() : 'wordpress',
			'screen' => $screen,
			'visual' => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
			'tree' => admin_url( 'admin.php?page=' . self::TREE_SLUG ),
			'orphansUrl' => admin_url( 'admin.php?page=' . self::ORPHANS_SLUG ),
		);
		$html = file_get_contents( $file );
		$html = strtr(
			$html,
			array(
				'__ANDY_CORE_DATA__' => wp_json_encode( $nodes, $flags ),
				'__ANDY_CORE_CONFIG__' => wp_json_encode( $config, $flags ),
			)
		);
		nocache_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted packaged HTML with JSON_HEX_* data.
		exit;
	}

	/**
	 * Resolve the active site adapter or the generic WordPress provider.
	 *
	 * @return object
	 */
	private static function provider() {
		$provider = apply_filters( 'andy_core_website_structure_provider', null );
		if ( is_object( $provider ) && is_callable( array( $provider, 'get_nodes' ) ) ) { return $provider; }
		return new YBY_Website_Structure_WordPress_Provider();
	}

	private static function provider_nodes( $provider ) {
		$nodes = $provider->get_nodes();
		return is_array( $nodes ) ? array_values( $nodes ) : array();
	}

	private static function provider_audit( $provider, $nodes ) {
		if ( is_callable( array( $provider, 'get_audit_payload' ) ) ) {
			$audit = $provider->get_audit_payload( $nodes );
			if ( is_array( $audit ) ) { return $audit; }
		}
		return array(
			'rows' => array(), 'published' => 0, 'scan_time' => null, 'complete' => false,
			'sources' => array(), 'scanPaths' => array(),
			'scanStats' => array( 'canonical' => 0, 'retired' => 0, 'aliases' => 0, 'failed' => 0, 'unscanned' => 0, 'zero' => null, 'unreachable' => null ),
		);
	}

	private static function ajax_guard() {
		if ( ! self::is_enabled() || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => '你没有权限执行此操作。' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}

	private static function payload() {
		$raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '{}';
		$data = json_decode( (string) $raw, true );
		return is_array( $data ) ? $data : array();
	}

	private static function provider_action( $method, $payload = array() ) {
		$provider = self::provider();
		if ( ! is_callable( array( $provider, $method ) ) ) {
			return new WP_Error( 'provider_unsupported', '当前网站适配器尚未提供此操作。' );
		}
		try {
			return call_user_func( array( $provider, $method ), $payload );
		} catch ( Throwable $error ) {
			return new WP_Error( 'provider_error', '网站结构操作失败，请检查适配器日志。' );
		}
	}

	private static function send_result( $result ) {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	/** Return the current live graph and orphan audit data. */
	public static function ajax_graph() {
		self::ajax_guard();
		$provider = self::provider();
		$nodes = self::provider_nodes( $provider );
		wp_send_json_success( array( 'nodes' => $nodes, 'audit' => self::provider_audit( $provider, $nodes ) ) );
	}

	/** Return the current live graph for the table view. */
	public static function ajax_tree_graph() {
		self::ajax_guard();
		wp_send_json_success( array( 'nodes' => self::provider_nodes( self::provider() ) ) );
	}

	/** Create a site-native draft through the selected provider. */
	public static function ajax_create() {
		self::ajax_guard();
		self::send_result( self::provider_action( 'create', self::payload() ) );
	}

	/** Assign a node without changing its public URL. */
	public static function ajax_assign() {
		self::ajax_guard();
		self::send_result( self::provider_action( 'assign', self::payload() ) );
	}

	/** Add a real internal link through the selected provider. */
	public static function ajax_link() {
		self::ajax_guard();
		self::send_result( self::provider_action( 'add_link', self::payload() ) );
	}

	/** Remove a managed internal link through the selected provider. */
	public static function ajax_unlink() {
		self::ajax_guard();
		self::send_result( self::provider_action( 'remove_link', self::payload() ) );
	}

	/** Run one bounded orphan-scan batch through the selected provider. */
	public static function ajax_audit_scan() {
		self::ajax_guard();
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => '全站扫描需要管理员权限。' ), 403 );
		}
		$payload = self::payload();
		$mode = isset( $payload['mode'] ) ? sanitize_key( $payload['mode'] ) : 'continue';
		if ( ! in_array( $mode, array( 'reset', 'continue', 'retry' ), true ) ) {
			wp_send_json_error( array( 'message' => '扫描模式无效。' ), 400 );
		}
		self::send_result( self::provider_action( 'scan', array( 'mode' => $mode ) ) );
	}
}
