<?php
/**
 * Admin behavior.
 *
 * @package YBY_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 */
class YBY_Admin {

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Security helper.
	 *
	 * @var YBY_Security
	 */
	protected $security;

	/** Embedded in Inquiry OS without rendering duplicate Settings tabs. */
	protected $inquiry_os_embedded = false;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin slug.
	 * @param string $version Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		$this->security    = new YBY_Security();
	}

	public function redirect_legacy_inquiry_dock() {
		if ( ! is_admin() || ! isset( $_GET['page'], $_GET['tab'] ) || YBY_Helpers::admin_page_slug() !== sanitize_key( wp_unslash( $_GET['page'] ) ) || ! $this->security->can_manage_settings() ) { return; }
		$legacy_tab = sanitize_key( wp_unslash( $_GET['tab'] ) );
		$target_tab = array( 'inquiry-dock' => 'floating_inquiry', 'email-templates' => 'email_templates' )[ $legacy_tab ] ?? '';
		if ( '' === $target_tab ) { return; }
		wp_safe_redirect( add_query_arg( array( 'page' => 'yby-core-popups', 'tab' => $target_tab ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Register admin menu.
	 *
	 * @return void
	 */
	public function add_admin_menu() {
		add_submenu_page(
			YBY_Project_Studio::menu_slug(),
			__( '设置', 'yby-core' ),
			__( '设置', 'yby-core' ),
			'andy_core_settings_manage',
			YBY_Helpers::admin_page_slug(),
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$allowed_hooks = array(
			'toplevel_page_' . YBY_Project_Studio::menu_slug(),
			YBY_Project_Studio::menu_slug() . '_page_' . YBY_Helpers::admin_page_slug(),
		);

		// The Settings tab is identified by its page slug; this remains reliable
		// when WordPress supplies a different submenu hook suffix.
		if ( YBY_Helpers::admin_page_slug() !== $page && ! in_array( $hook_suffix, $allowed_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			$this->plugin_name . '-admin',
			YBY_CORE_PLUGIN_URL . 'assets/css/yby-core-admin.css',
			array(),
			$this->version
		);

		wp_enqueue_script(
			$this->plugin_name . '-admin',
			YBY_CORE_PLUGIN_URL . 'assets/js/yby-core-admin.js',
			array( 'jquery' ),
			$this->version,
			true
		);

		wp_enqueue_media();
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( class_exists( 'YBY_Andy_Admin_Shell_V22' ) ) {
			YBY_Andy_Admin_Shell_V22::render( 'yby-core', 'Andy Core · 系统设置',
				function () { $this->render_settings_page_original(); } );
			return;
		}
		$this->render_settings_page_original();
	}

	/** Existing feature flags, nonce checks and option handlers unchanged. */
	private function render_settings_page_original() {
		if ( ! $this->security->can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'yby-core' ) );
		}

		$tab         = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tab         = in_array( $tab, array_keys( self::settings_tabs( true ) ), true ) ? $tab : 'general';
		if ( 'modules' === $tab ) {
			$this->render_modules_page();
			return;
		}
		if ( 'analytics' === $tab ) {
			$this->render_analytics_settings();
			return;
		}
		if ( 'addons' === $tab ) {
			$this->render_addons_page();
			return;
		}
		if ( 'inquiry' === $tab ) {
			$this->render_inquiry_settings();
			return;
		}
		if ( 'inquiry-notification' === $tab ) {
			$this->render_inquiry_notification_settings();
			return;
		}
		if ( 'wp-api' === $tab ) {
			( new YBY_Connector_Admin() )->render_page();
			return;
		}
		if ( 'article-toc' === $tab ) {
			$this->render_article_toc_settings();
			return;
		}
		if ( 'updates' === $tab ) {
			( new YBY_Updater( YBY_CORE_PLUGIN_FILE, YBY_CORE_VERSION ) )->render_tab();
			return;
		}
		if ( 'system-status' === $tab ) {
			$this->render_system_status();
			return;
		}
		$notice      = '';
		$notice_type = 'success';

		if ( isset( $_POST['yby_core_submit'] ) ) {
			check_admin_referer( 'yby_core_save_settings', 'yby_core_nonce' );

			$raw_options = wp_unslash( $_POST['yby_core_options'] ?? array() );
			$raw_options = is_array( $raw_options ) ? $raw_options : array();
			$current_options = YBY_Config::get_options();
			foreach ( array( 'whatsapp_number', 'whatsapp_message_template', 'lead_notification_subject_template', 'inquiry_email_title', 'email_company_name', 'email_company_website' ) as $preserve_key ) {
				$raw_options[ $preserve_key ] = $current_options[ $preserve_key ];
			}
			$options = YBY_Config::sanitize( $raw_options );
			update_option( YBY_Helpers::option_key(), $options );
			$notice = __( 'Settings saved.', 'yby-core' );

		}

		$options = YBY_Config::get_options();

		include YBY_CORE_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	public static function settings_tabs( $include_legacy_inquiry = false ) {
		$tabs = array( 'general' => '常规', 'modules' => '模块', 'addons' => '扩展' );
		// Hide these business tabs in Settings navigation; preserve old GET/POST routes.
		if ( $include_legacy_inquiry && YBY_Module_Registry::is_enabled( 'inquiry_os' ) ) {
			$tabs['inquiry'] = '询盘';
			$tabs['inquiry-notification'] = '询盘通知';
		}
		if ( YBY_Module_Registry::is_enabled( 'connector' ) ) { $tabs['wp-api'] = '接口'; }
		if ( ! empty( YBY_Module_Registry::module( 'analytics' ) ) ) { $tabs['analytics'] = '分析与隐私'; }
		if ( ! empty( YBY_Module_Registry::module( 'article_toc' ) ) ) { $tabs['article-toc'] = '文章目录'; }
		$tabs['system-status'] = '状态';
		$tabs['updates'] = '更新';
		return $tabs;
	}

	protected function render_modules_page() {
		$tab = 'modules';
		$notice = '';
		if ( isset( $_POST['yby_core_modules_submit'] ) ) {
			check_admin_referer( 'yby_core_modules_save', 'yby_core_modules_nonce' );
			YBY_Module_Registry::save( wp_unslash( $_POST['yby_core_modules'] ?? array() ) );
			$notice = __( 'Module settings saved. Runtime gates are active for this site.', 'yby-core' );
		}
		$foundation = YBY_Module_Registry::foundation();
		$modules = YBY_Module_Registry::modules();
		$enabled = YBY_Module_Registry::enabled_modules();
		include YBY_CORE_PLUGIN_DIR . 'admin/views/modules-page.php';
	}

	protected function render_analytics_settings() {
		if ( ! $this->security->can_manage_settings() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'yby-core' ) );
		}
		$tab = 'analytics';
		$notice = '';
		$notice_type = 'success';
		if ( isset( $_POST['yby_analytics_module_submit'] ) ) {
			check_admin_referer( 'yby_analytics_module_toggle', 'yby_analytics_module_nonce' );
			$requested = isset( $_POST['yby_analytics_module_enabled'] ) && is_string( $_POST['yby_analytics_module_enabled'] ) ? wp_unslash( $_POST['yby_analytics_module_enabled'] ) : null;
			$policy = YBY_Analytics_Module::direct_collector_policy();
			$id = YBY_Analytics_Module::MODULE_ID;
			$valid = in_array( $requested, array( '0', '1' ), true );
			$enable = '1' === $requested;
			// A module switch cannot arm a previously stored Live mode; use the existing explicit Live gate.
			if ( $valid && ( ! $enable || ( 'live' !== $policy['stored_mode'] && YBY_Module_Registry::dependencies_met( $id ) ) ) ) {
				$before = YBY_Module_Registry::enabled_modules();
				$next = array_values( array_diff( $before, array( $id ) ) );
				if ( $enable ) { $next[] = $id; }
				if ( $next !== $before ) { YBY_Module_Registry::save( $next ); }
				$actual = YBY_Module_Registry::is_enabled( $id );
				$others = array_values( array_diff( YBY_Module_Registry::enabled_modules(), array( $id ) ) );
				$expected_others = array_values( array_diff( $before, array( $id ) ) );
				if ( $actual === $enable && $others === $expected_others ) {
					$notice = $enable ? 'Analytics 模块已开启；已保存运行模式保持不变。' : 'Analytics 模块已关闭；已保存运行模式保留。';
				} else {
					$notice = '模块开关保存未成功，请刷新核实实际状态。';
					$notice_type = 'error';
				}
			} else {
				$notice = '模块切换无效、依赖不可用或存在已保存的 Live 模式。原有设置保持不变。';
				$notice_type = 'error';
			}
		} elseif ( isset( $_POST['yby_analytics_age_submit'] ) ) {
			check_admin_referer( 'yby_analytics_age_save', 'yby_analytics_age_nonce' );
			$raw = isset( $_POST['yby_analytics_age'] ) && is_array( $_POST['yby_analytics_age'] ) ? wp_unslash( $_POST['yby_analytics_age'] ) : null;
			$ok = YBY_Analytics_Module::save_age_gate( $raw );
			$notice = $ok ? '18+ 成人入口已保存；Cookie 同意模式保持不变。' : '18+ 设置无效或当前站点未获许可，原设置保持不变。';
			$notice_type = $ok ? 'success' : 'error';
		} elseif ( isset( $_POST['yby_analytics_copy_action'] ) ) {
			check_admin_referer( 'yby_analytics_copy_save', 'yby_analytics_copy_nonce' );
			$action = is_string( $_POST['yby_analytics_copy_action'] ) ? wp_unslash( $_POST['yby_analytics_copy_action'] ) : null;
			$raw = isset( $_POST['yby_analytics_copy'] ) && is_array( $_POST['yby_analytics_copy'] ) ? wp_unslash( $_POST['yby_analytics_copy'] ) : null;
			$ok = 'reset' === $action ? YBY_Analytics_Module::reset_consent_copy() : ( 'save' === $action && YBY_Analytics_Module::save_consent_copy( $raw ) );
			$notice = $ok ? ( 'reset' === $action ? 'CookieConsent 文案已恢复默认。' : 'CookieConsent 文案已保存。' ) : '文案未保存：请填写所有项目，使用纯文本并检查长度。原有设置保持不变。';
			$notice_type = $ok ? 'success' : 'error';
		} elseif ( isset( $_POST['yby_analytics_direct_submit'] ) ) {
			check_admin_referer( 'yby_analytics_direct_save', 'yby_analytics_direct_nonce' );
			$raw = isset( $_POST['yby_analytics_direct_mode'] ) && is_string( $_POST['yby_analytics_direct_mode'] )
				? wp_unslash( $_POST['yby_analytics_direct_mode'] ) : null;
			if ( YBY_Analytics_Module::save_direct_collector_mode( $raw ) ) {
				$notice = '分析与隐私设置已保存；不会改变 GTM4WP 或其他模块。';
			} else {
				$notice = '此模式未获授权或无效，原有设置保持不变。';
				$notice_type = 'error';
			}
		}
		$policy = YBY_Analytics_Module::direct_collector_policy();
		$analytics_settings = YBY_Analytics_Module::get_settings();
		$consent_copy = YBY_Analytics_Module::consent_copy();
		$consent_copy_fields = YBY_Analytics_Module::consent_copy_fields();
		$age_gate = YBY_Analytics_Module::age_gate_settings();
		$age_gate_allowed = YBY_Analytics_Module::age_gate_allowed_host();
		include YBY_CORE_PLUGIN_DIR . 'admin/views/analytics-settings.php';
	}

	protected function render_addons_page() {
		$tab = 'addons';
		$addons = YBY_Addon_Registry::catalog();
		include YBY_CORE_PLUGIN_DIR . 'admin/views/addons-page.php';
	}

	protected function render_article_toc_settings() {
		$tab = 'article-toc';
		$notice = '';
		if ( isset( $_POST['yby_article_toc_settings_submit'] ) ) {
			check_admin_referer( 'yby_article_toc_settings_save', 'yby_article_toc_settings_nonce' );
			$raw = wp_unslash( $_POST['yby_article_toc_settings'] ?? array() );
			$raw = is_array( $raw ) ? $raw : array();
			YBY_Article_TOC_Module::save_settings( $raw );
			$notice = __( 'Article TOC settings saved.', 'yby-core' );
		}
		$options = YBY_Article_TOC_Module::get_settings();
		$module_enabled = YBY_Module_Registry::is_enabled( YBY_Article_TOC_Module::MODULE_ID );
		include YBY_CORE_PLUGIN_DIR . 'admin/views/article-toc-settings.php';
	}

	/** Reuse the original Settings handlers and nonce-protected POST saves in Inquiry OS. */
	public function render_inquiry_os_settings( $tab ) {
		if ( ! YBY_Module_Registry::is_enabled( 'inquiry_os' ) || ! $this->security->can_manage_settings() ||
			! in_array( $tab, array( 'inquiry', 'inquiry-notification' ), true ) ) {
			wp_die( esc_html__( 'Permission denied.', 'yby-core' ) );
		}
		$this->inquiry_os_embedded = true;
		try {
			if ( 'inquiry' === $tab ) { $this->render_inquiry_settings(); }
			else { $this->render_inquiry_notification_settings(); }
		} finally {
			$this->inquiry_os_embedded = false;
		}
	}

	protected function render_inquiry_settings() {
		$tab = 'inquiry';
		$notice = '';
		if ( isset( $_POST['yby_inquiry_settings_submit'] ) ) {
			check_admin_referer( 'yby_inquiry_settings_save', 'yby_inquiry_settings_nonce' );
			$raw = wp_unslash( $_POST['yby_inquiry_settings'] ?? array() );
			$raw = is_array( $raw ) ? $raw : array();
			$options = array(
				'default_status' => in_array( $raw['default_status'] ?? '', YBY_Lead_Management::STATUSES, true ) ? $raw['default_status'] : 'new',
				'default_priority' => in_array( $raw['default_priority'] ?? '', YBY_Lead_Management::PRIORITIES, true ) ? $raw['default_priority'] : 'normal',
				'default_owner_user_id' => absint( $raw['default_owner_user_id'] ?? 0 ),
				'salespeople' => YBY_Security::active_owner_ids( $raw['salespeople'] ?? array() ),
				'leads_per_page' => in_array( absint( $raw['leads_per_page'] ?? 30 ), array( 30, 50, 100 ), true ) ? absint( $raw['leads_per_page'] ) : 30,
				'editors_can_manage' => ! empty( $raw['editors_can_manage'] ),
				'assignment_enabled' => ! empty( $raw['assignment_enabled'] ),
				'archive_behavior' => in_array( $raw['archive_behavior'] ?? 'soft', array( 'soft' ), true ) ? $raw['archive_behavior'] : 'soft',
			);
			if ( ! YBY_Security::is_assignable_owner( $options['default_owner_user_id'], $options['salespeople'] ) ) { $options['default_owner_user_id'] = 0; }
			update_option( 'yby_core_inquiry_salespeople', $options['salespeople'] );
			update_option( 'yby_core_inquiry_settings', $options );
			$notice = __( 'Inquiry settings saved.', 'yby-core' );
		}
		$options = wp_parse_args( get_option( 'yby_core_inquiry_settings', array() ), array( 'default_status' => 'new', 'default_priority' => 'normal', 'default_owner_user_id' => 0, 'leads_per_page' => 30, 'editors_can_manage' => false, 'assignment_enabled' => true, 'archive_behavior' => 'soft', 'salespeople' => YBY_Security::salesperson_ids() ) );
		$options['salespeople'] = YBY_Security::active_owner_ids( $options['salespeople'] );
		if ( ! YBY_Security::is_assignable_owner( $options['default_owner_user_id'], $options['salespeople'] ) ) { $options['default_owner_user_id'] = 0; }
		include YBY_CORE_PLUGIN_DIR . 'admin/views/inquiry-settings.php';
	}


	protected function render_inquiry_notification_settings() {
		$tab = 'inquiry-notification';
		$notice = '';
		if ( isset( $_POST['yby_inquiry_notification_submit'] ) ) {
			check_admin_referer( 'yby_inquiry_notification_save', 'yby_inquiry_notification_nonce' );
			$raw = wp_unslash( $_POST['yby_core_options'] ?? array() );
			$raw = is_array( $raw ) ? $raw : array();
			$current = YBY_Config::get_options();
			$options = YBY_Config::sanitize( array_merge( $current, $raw ) );
			update_option( YBY_Helpers::option_key(), $options );
			$primary = sanitize_email( wp_unslash( $_POST['yby_lead_notification_primary_recipient_email'] ?? '' ) );
			if ( '' === trim( (string) $primary ) ) {
				update_option( YBY_Helpers::lead_notification_primary_recipient_option_key(), '' );
			} elseif ( is_email( $primary ) ) {
				update_option( YBY_Helpers::lead_notification_primary_recipient_option_key(), $primary );
			}
			update_option( YBY_Helpers::lead_notification_cc_recipient_option_key(), YBY_Config::sanitize_email_list_value( wp_unslash( $_POST['yby_lead_notification_cc_recipient_emails'] ?? '' ) ) );
			update_option( YBY_Helpers::lead_notification_bcc_recipient_option_key(), YBY_Config::sanitize_email_list_value( wp_unslash( $_POST['yby_lead_notification_bcc_recipient_emails'] ?? '' ) ) );
			update_option( YBY_Helpers::lead_notification_reply_to_policy_option_key(), YBY_Config::sanitize_reply_to_policy( wp_unslash( $_POST['yby_lead_notification_reply_to_policy'] ?? 'auto' ) ) );
			$notice = '询盘通知设置已保存。';
		}
		$options = YBY_Config::get_options();
		include YBY_CORE_PLUGIN_DIR . 'admin/views/inquiry-notification-settings.php';
	}

	protected function render_system_status() {
		$tab = 'system-status';
		$refresh = isset( $_GET['refresh'] ) && '1' === $_GET['refresh'];
		$cache_key = 'yby_core_system_status';
		$status = $refresh ? false : get_transient( $cache_key );
		if ( false === $status ) {
			$management_tables_ok = YBY_Database::management_tables_exist();
			$connector_tables_ok = YBY_Database::connector_tables_exist();
			$email_tables_ok = YBY_Database::email_tables_exist();
			$status = array(
				'plugin_version' => YBY_CORE_VERSION,
				'addon_registry' => count( YBY_Addon_Registry::catalog() ) . ' installed',
				'database_version' => get_option( YBY_Database::VERSION_OPTION, 'unknown' ),
				'lead_table' => YBY_Database::leads_table_exists(),
				'management_table' => $management_tables_ok,
				'activities_table' => $management_tables_ok,
				'email_template_tables' => $email_tables_ok,
				'index_status' => $management_tables_ok && $connector_tables_ok && $email_tables_ok ? 'verified' : 'attention',
				'migration_status' => $management_tables_ok && $connector_tables_ok && $email_tables_ok && YBY_RUNTIME_DATABASE_VERSION === get_option( YBY_Database::VERSION_OPTION, '' ) ? 'ready' : 'attention',
				'recent_lead_metadata' => $this->recent_lead_metadata(),
				'management_consistency' => $management_tables_ok ? 'lazy management enabled' : 'attention',
				'preset_registry' => 'registered by inquiry preset manager',
				'thank_you_route' => YBY_Config::get_thank_you_url() ? 'configured' : 'attention',
				'mail_integration' => YBY_Config::get_lead_notification_primary_recipient_email() ? 'configured' : 'attention',
				'wordpress_php_database' => $this->environment_summary(),
				'status' => 'read-only',
			);
			set_transient( $cache_key, $status, 45 );
		}
		include YBY_CORE_PLUGIN_DIR . 'admin/views/system-status.php';
	}

	protected function recent_lead_metadata() {
		global $wpdb;
		if ( ! YBY_Database::leads_table_exists() ) { return 'unavailable'; }
		$row = $wpdb->get_row( 'SELECT created_at,source_preset,page_profile FROM ' . YBY_Database::leads_table_name() . ' ORDER BY created_at DESC LIMIT 1', ARRAY_A );
		return $row ? array( 'created_at' => $row['created_at'], 'source_preset' => $row['source_preset'], 'page_profile' => $row['page_profile'] ) : 'none';
	}

	protected function environment_summary() {
		global $wpdb;
		return array( 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'database' => method_exists( $wpdb, 'db_version' ) ? $wpdb->db_version() : 'unknown' );
	}
}
