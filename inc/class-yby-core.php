<?php
/**
 * Core plugin bootstrap.
 *
 * @package YBY_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-loader.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-helpers.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-module-registry.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-addon-registry.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-module-settings-store.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-module-runtime.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-article-toc-module.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-notification-ui-module.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-analytics-module.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-business-os-module.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-website-structure-wordpress-provider.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-website-structure-module.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-security.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-database.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-config.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-site-profile.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-brand-profile.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-case-id.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-page-profile.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-project.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-content.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-project-template.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-project-cpt.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-landing-page-cpt.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-brand-os.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-social-login.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-login-os.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-google-token-verifier.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-google-auth-service.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-google-auth-rest-controller.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-google-one-tap-controller.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-social-login-shortcodes.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-session.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-analytics-event-contract.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-analytics-site-profile.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-analytics-consent-adapter.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-analytics-gtm4wp-adapter.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-tracking.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-webhook.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template-schema.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template-store.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-erp-contract.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-design-settings.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template-registry.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template-renderer.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-health-center.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-legacy-customizer-governance.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-template-runtime.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-subject-renderer.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-email-notification-provider.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-notification-manager.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-notification-outbox.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-email.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-field-manager.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-preset-manager.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-manager.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-popup-field-studio.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-lead-mapper.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-renderer.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-inquiry-shortcodes.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-newsletter-consent.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-newsletter-store.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-mail-transport.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-newsletter-rest-controller.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-subscribe-shortcode.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-global-popup.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-global-inquiry-dock.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-service.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-management.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-lead-rest-controller.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector-idempotency.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector-audit.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector-affiliate-bindings.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector-coupon-bindings.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-connector-payout-bindings.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-github-release-client.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-update-verifier.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-update-backup.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-updater.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-update-control.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-docs-native-data.php';
require_once YBY_CORE_PLUGIN_DIR . 'inc/class-yby-docs-runtime.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-content-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-press-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-andy-os-navigation.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-andy-admin-shell-v22.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-inquiry-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-lead-notification-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-business-os-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-project-studio.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-social-login-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-login-os-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-popup-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-three-os-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-three-os-readonly.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-mail-v2-p6-dev-preview.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-connector-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-email-template-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'admin/class-yby-docs-os-admin.php';
require_once YBY_CORE_PLUGIN_DIR . 'public/class-yby-public.php';

/**
 * Main plugin orchestrator.
 */
class YBY_Core {

	/**
	 * Loader instance.
	 *
	 * @var YBY_Loader
	 */
	protected $loader;

	/**
	 * Initialize plugin.
	 */
	public function __construct() {
		$this->loader = new YBY_Loader();
		YBY_Popup_Field_Studio::boot();

		YBY_Module_Registry::adopt_default_modules_once( 'v170_landing_pages', array( 'landing_pages' ) );
		// Adopt only the inert Login OS shell on existing sites; both runtime features remain OFF.
		YBY_Module_Registry::adopt_default_modules_once( 'login_os_v1_navigation', array( 'login_os' ) );
		YBY_Module_Registry::adopt_default_modules_once( 'v1_three_os_newsletter_menu', array( 'newsletter_os' ) );

		$this->define_system_hooks();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Register system hooks.
	 *
	 * @return void
	 */
	protected function define_system_hooks() {
		$database = new YBY_Database();
		$module_runtime = new YBY_Module_Runtime();

		$this->loader->add_action( 'andy_core_register_modules', 'YBY_Article_TOC_Module', 'register_module', 10, 0 );
		$this->loader->add_action( 'andy_core_register_modules', 'YBY_Notification_UI_Module', 'register_module', 13, 0 );
		$this->loader->add_action( 'andy_core_register_modules', 'YBY_Analytics_Module', 'register_module', 11, 0 );
		$this->loader->add_action( 'andy_core_register_modules', 'YBY_Business_OS_Module', 'register_module', 12, 0 );
		$this->loader->add_action( 'andy_core_register_modules', 'YBY_Website_Structure_Module', 'register_module', 14, 0 );
		$this->loader->add_action( 'plugins_loaded', 'YBY_Activator', 'sync_capabilities', 1, 0 );
		$this->loader->add_action( 'plugins_loaded', $database, 'maybe_upgrade', 5, 0 );
		$this->loader->add_action( 'plugins_loaded', 'YBY_Addon_Registry', 'discover', 15, 0 );
		$this->loader->add_action( 'plugins_loaded', $module_runtime, 'discover_and_boot', 20, 0 );

		// Login OS owns styling and an optional fail-open login alias only.
		// The original wp-login.php remains available as an emergency fallback.
		if ( YBY_Module_Registry::is_enabled( 'login_os' ) ) {
			$this->loader->add_action( 'login_enqueue_scripts', 'YBY_Login_OS', 'enqueue_login_style', 20, 0 );
			$this->loader->add_filter( 'login_body_class', 'YBY_Login_OS', 'login_body_classes', 10, 1 );
			$this->loader->add_filter( 'login_message', 'YBY_Login_OS', 'render_logo', 10, 1 );
			$this->loader->add_action( 'init', 'YBY_Login_OS', 'maybe_block_legacy', 0, 0 );
			$this->loader->add_action( 'login_init', 'YBY_Login_OS', 'private_login_headers', 0, 0 );
			$this->loader->add_action( 'wp_loaded', 'YBY_Login_OS', 'maybe_load_alias', 0, 0 );
			$this->loader->add_filter( 'site_url', 'YBY_Login_OS', 'filter_site_url', 10, 4 );
			$this->loader->add_filter( 'network_site_url', 'YBY_Login_OS', 'filter_network_site_url', 10, 3 );
			$this->loader->add_filter( 'login_url', 'YBY_Login_OS', 'filter_login_url', 10, 3 );
		}


		if ( YBY_Module_Registry::is_enabled( 'email_os' ) ) {
			$this->loader->add_action( 'plugins_loaded', 'YBY_Email_Design_Settings', 'install_defaults', 6, 0 );
			$runtime = new YBY_Email_Template_Runtime();
			$this->loader->add_filter( 'wp_new_user_notification_email', $runtime, 'filter_new_user_notification_email', 10, 3 );
			$this->loader->add_filter( 'retrieve_password_notification_email', $runtime, 'filter_reset_password_notification_email', 10, 4 );
		}
	}

	/**
	 * Load text domain.
	 *
	 * @return void
	 */
	protected function set_locale() {
		$this->loader->add_action( 'plugins_loaded', $this, 'load_textdomain' );
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	protected function define_admin_hooks() {
		$admin           = new YBY_Admin( 'yby-core', YBY_CORE_VERSION );
		$content_admin   = new YBY_Content_Admin();
		$brand_os        = new YBY_Brand_OS( 'yby-core', YBY_CORE_VERSION );
		$project_studio  = new YBY_Project_Studio( 'yby-core', YBY_CORE_VERSION );
		$three_os        = new YBY_Three_OS_Admin();
		$updater         = new YBY_Updater( YBY_CORE_PLUGIN_FILE, YBY_CORE_VERSION );
		$inquiry_enabled = YBY_Module_Registry::is_enabled( 'inquiry_os' );
		$email_enabled   = YBY_Module_Registry::is_enabled( 'email_os' );
		$project_enabled = YBY_Module_Registry::is_enabled( 'project_studio' );
		$social_enabled  = YBY_Module_Registry::is_enabled( 'social_login' );
		$connector_enabled = YBY_Module_Registry::is_enabled( 'connector' );
		$docs_enabled      = YBY_Module_Registry::is_enabled( 'docs_os' );
		$landing_enabled   = YBY_Module_Registry::is_enabled( 'landing_pages' );

		$this->loader->add_action( 'admin_menu', $content_admin, 'add_admin_menu', 15 );
		$this->loader->add_action( 'load-edit.php', 'YBY_Press_Admin', 'load_view', 10, 0 );
		$this->loader->add_action( 'admin_menu', 'YBY_Press_Admin', 'legacy_redirect', 1, 0 );
		if ( YBY_Module_Registry::is_enabled( 'press' ) ) {
			$this->loader->add_action( 'admin_menu', 'YBY_Press_Admin', 'add_admin_menu', 30, 0 );
			$this->loader->add_action( 'admin_init', 'YBY_Press_Admin', 'ajax_columns', 10, 0 );
			$this->loader->add_action( 'load-post-new.php', 'YBY_Press_Admin', 'prepare_child_editor', 10, 0 );
		}
		$this->loader->add_action( 'admin_menu', $project_studio, 'add_admin_menu' );
		$this->loader->add_action( 'admin_menu', $brand_os, 'add_admin_menu' );
		if ( $social_enabled ) {
			$social_login = new YBY_Social_Login_Admin();
			$this->loader->add_action( 'admin_menu', $social_login, 'add_admin_menu' );
			$this->loader->add_action( 'admin_enqueue_scripts', $social_login, 'enqueue_assets' );

		}
		// Backend Login OS can be configured independently of Google Social Login.
		if ( YBY_Module_Registry::is_enabled( 'login_os' ) ) {
			$login_os_admin = new YBY_Login_OS_Admin();
			$this->loader->add_action( 'admin_menu', $login_os_admin, 'add_admin_menu' );
		}
		$this->loader->add_action( 'admin_menu', $admin, 'add_admin_menu' );
		// Revoke only the native Docs grant when legacy ownership or module state changes.
		$this->loader->add_action( 'activated_plugin', 'YBY_Docs_Runtime', 'on_legacy_plugin_activated', 10, 1 );
		$this->loader->add_action( 'update_option_' . YBY_Module_Registry::OPTION_KEY, 'YBY_Docs_Runtime', 'on_module_change', 10, 2 );
		if ( $docs_enabled ) {
			$docs_admin = new YBY_Docs_OS_Admin();
			$this->loader->add_action( 'admin_menu', $docs_admin, 'add_admin_menu', 25 );
			$this->loader->add_action( 'admin_enqueue_scripts', $docs_admin, 'enqueue_assets' );
			$this->loader->add_filter( 'parent_file', $docs_admin, 'filter_parent_file' );
			$this->loader->add_filter( 'submenu_file', $docs_admin, 'filter_submenu_file' );
		}
		if ( $landing_enabled ) {
			$landing_pages = new YBY_Landing_Page_CPT();
			$this->loader->add_action( 'init', $landing_pages, 'register', 9, 0 );
			$this->loader->add_action( 'admin_menu', $landing_pages, 'add_admin_menu', 30 );
			$this->loader->add_action( 'admin_init', $landing_pages, 'maybe_flush_rewrite_rules', 1, 0 );
			$this->loader->add_filter( 'parent_file', $landing_pages, 'filter_parent_file' );
			$this->loader->add_filter( 'submenu_file', $landing_pages, 'filter_submenu_file' );
		}
		if ( $inquiry_enabled || $email_enabled ) {
			$popup_admin = new YBY_Popup_Admin( 'yby-core', YBY_CORE_VERSION );
			$this->loader->add_action( 'admin_menu', $popup_admin, 'add_admin_menu' );
			$this->loader->add_action( 'admin_enqueue_scripts', $popup_admin, 'enqueue_assets' );
		}
		if ( $inquiry_enabled ) {
			$inquiry_admin = new YBY_Inquiry_Admin( 'yby-core', YBY_CORE_VERSION );
			$this->loader->add_action( 'admin_menu', $inquiry_admin, 'add_admin_menu', 20 );
			$this->loader->add_action( 'admin_enqueue_scripts', $inquiry_admin, 'enqueue_assets' );
		}
		$this->loader->add_action( 'admin_menu', $three_os, 'register_menus', 21 );
		$this->loader->add_action( 'admin_menu', $project_studio, 'normalize_root_menu', 999 );
		$this->loader->add_action( 'admin_menu', new YBY_Andy_OS_Navigation(), 'consolidate', 1100 );
		$this->loader->add_action( 'admin_init', new YBY_Andy_OS_Navigation(), 'redirect_entry', 9 );
		// V2.2: prevent late DOM reparent and duplicate old/new navigation.
		$this->loader->add_action( 'admin_enqueue_scripts', new YBY_Andy_Admin_Shell_V22(), 'enqueue_styles' );
		// Native CPT screens retain original WordPress edit.php functionality.
		$this->loader->add_action( 'all_admin_notices', 'YBY_Andy_Admin_Shell_V22',
			'render_native_content_navigation', 20, 0 );
		$this->loader->add_filter( 'parent_file', new YBY_Andy_OS_Navigation(), 'filter_parent_file', 1100 );
		$this->loader->add_filter( 'submenu_file', new YBY_Andy_OS_Navigation(), 'filter_submenu_file', 1100 );
		$this->loader->add_action( 'admin_menu', $three_os, 'hide_old_menu', 1000 );
		$this->loader->add_action( 'admin_menu', $three_os, 'order_os_menus', 1001 );
		$this->loader->add_action( 'admin_enqueue_scripts', $brand_os, 'enqueue_assets' );
		$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
		$this->loader->add_action( 'admin_enqueue_scripts', $three_os, 'enqueue_assets' );
		$this->loader->add_action( 'admin_init', $admin, 'redirect_legacy_inquiry_dock' );
		$this->loader->add_action( 'admin_init', $three_os, 'redirect_legacy_get', 20 );
		$this->loader->add_action( 'admin_init', $three_os, 'redirect_legacy_settings_get', 21 );
		$updater->register_hooks( $this->loader );
		( new YBY_Update_Control( $updater ) )->register_hooks( $this->loader );

		if ( $project_enabled ) {
			$project_cpt = new YBY_Project_CPT();
			$this->loader->add_action( 'init', $project_cpt, 'register' );
			$this->loader->add_action( 'admin_enqueue_scripts', $project_studio, 'enqueue_assets' );
			$this->loader->add_filter( 'parent_file', $project_studio, 'filter_parent_file' );
			$this->loader->add_filter( 'submenu_file', $project_studio, 'filter_submenu_file' );
		}

		if ( $connector_enabled ) {
			$connector_admin = new YBY_Connector_Admin();
			$this->loader->add_action( 'admin_init', $connector_admin, 'handle_secret_action' );
		}
	}

	/**
	 * Register public hooks.
	 *
	 * @return void
	 */
	protected function define_public_hooks() {
		$inquiry_enabled = YBY_Module_Registry::is_enabled( 'inquiry_os' );
		$project_enabled = YBY_Module_Registry::is_enabled( 'project_studio' );
		$social_enabled = YBY_Module_Registry::is_enabled( 'social_login' );
		$connector_enabled = YBY_Module_Registry::is_enabled( 'connector' );
		$docs_enabled = YBY_Module_Registry::is_enabled( 'docs_os' );

		if ( $docs_enabled ) {
			$docs_runtime = new YBY_Docs_Runtime();
			$this->loader->add_action( 'init', $docs_runtime, 'register_content_model', 8, 0 );
			$this->loader->add_action( 'admin_init', $docs_runtime, 'maybe_flush_content_model_rewrite_rules', 2, 0 );
			$this->loader->add_filter( 'query_vars', $docs_runtime, 'register_query_var' );
			$this->loader->add_action( 'wp_enqueue_scripts', $docs_runtime, 'enqueue_assets', 15, 0 );
			$this->loader->add_action( 'template_redirect', $docs_runtime, 'maybe_render_preview', 1, 0 );
			$this->loader->add_action( 'template_redirect', $docs_runtime, 'maybe_render_canonical', 2, 0 );
		}

		// Always register the public controller hook. Extension modules such as
		// Analytics are discovered on plugins_loaded after this constructor runs;
		// YBY_Public performs the final enabled-module gate at enqueue time.
		$public = new YBY_Public( 'yby-core', YBY_CORE_VERSION );
		$this->loader->add_action( 'wp_enqueue_scripts', $public, 'enqueue_assets' );

		$subscribe_shortcode = new YBY_Subscribe_Shortcode();
		$this->loader->add_action( 'init', $subscribe_shortcode, 'register', 10, 0 );
		$newsletter_rest = new YBY_Newsletter_REST_Controller();
		$this->loader->add_action( 'rest_api_init', $newsletter_rest, 'register_routes' );
		$this->loader->add_action( 'send_headers', 'YBY_Newsletter_REST_Controller', 'protect_token_landing', 1, 0 );

		if ( $inquiry_enabled ) {
			$lead_rest_route = new YBY_Lead_REST_Controller();
			$inquiry_manager = new YBY_Inquiry_Manager();
			$inquiry_renderer = new YBY_Inquiry_Renderer();
			$inquiry_shortcodes = new YBY_Inquiry_Shortcodes( $inquiry_manager, $inquiry_renderer );
			$global_popup = new YBY_Global_Popup( $inquiry_manager, $inquiry_renderer );
			$inquiry_dock = new YBY_Global_Inquiry_Dock();
			$this->loader->add_action( 'rest_api_init', $lead_rest_route, 'register_routes' );
			$this->loader->add_action( 'init', $inquiry_shortcodes, 'register', 10, 0 );
			$this->loader->add_filter( 'the_content', $inquiry_shortcodes, 'capture_modal_shortcodes_in_content', 9, 1 );
			$this->loader->add_action( 'wp_footer', $inquiry_shortcodes, 'render_deferred_modals', 100, 0 );
			$this->loader->add_action( 'wp_footer', $global_popup, 'render', 110, 0 );
			$this->loader->add_action( 'wp_footer', $inquiry_dock, 'render', 120, 0 );
		}

		if ( $social_enabled ) {
			$google_auth_route = new YBY_Google_Auth_REST_Controller();
			$google_one_tap = new YBY_Google_One_Tap_Controller();
			$social_shortcodes = new YBY_Social_Login_Shortcodes();
			$this->loader->add_action( 'rest_api_init', $google_auth_route, 'register_routes' );
			$this->loader->add_action( 'rest_api_init', $google_one_tap, 'register_routes' );
			$this->loader->add_action( 'wp_enqueue_scripts', $google_one_tap, 'enqueue_runtime', 20, 0 );
			$this->loader->add_action( 'wp_logout', $google_one_tap, 'suppress_after_logout', 10, 0 );
			$this->loader->add_action( 'init', $social_shortcodes, 'register', 10, 0 );
		}

		if ( $connector_enabled ) {
			$connector_route = new YBY_Connector();
			$this->loader->add_action( 'rest_api_init', $connector_route, 'register_routes' );
		}
	}

	/**
	 * Load plugin translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'yby-core', false, dirname( plugin_basename( YBY_CORE_PLUGIN_FILE ) ) . '/languages/' );
	}

	/**
	 * Run hooks.
	 *
	 * @return void
	 */
	public function run() {
		$this->loader->run();
	}
}
