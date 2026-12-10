<?php
/** Cart V2 ownership handoff release candidate. No Commerce transaction runtime. */
defined('ABSPATH') || exit;

final class Andy_Commerce_Local_Cart_Provider {
    const OPTION = 'andy_commerce_local_cart_v2_enabled';
    const WWW_OPTION = 'andy_commerce_cart_v2_www_enabled';
    const ACTION = 'andy_commerce_local_cart_v2_toggle';
    const GUARD = 'BYL_CART_V2_COMMERCE_HANDOFF_V1';
    private static $loaded = false;

    public static function is_local(): bool {
        return function_exists('home_url') && function_exists('wp_get_environment_type')
            && function_exists('get_stylesheet')
            && 'local.beyourlover.com' === wp_parse_url(home_url('/'), PHP_URL_HOST)
            && 'staging' === wp_get_environment_type()
            && 'shoptimizer-child-theme' === get_stylesheet();
    }
    /** Separate WWW release gate. Never changes the existing Commerce runtime mode. */
    public static function activation_option(): ?string {
        if (self::is_local()) return self::OPTION;
        if (function_exists('home_url') && function_exists('wp_get_environment_type')
            && function_exists('get_stylesheet')
            && 'www.beyourlover.com' === wp_parse_url(home_url('/'), PHP_URL_HOST)
            && 'production' === wp_get_environment_type()
            && 'shoptimizer-child-theme' === get_stylesheet()) return self::WWW_OPTION;
        return null;
    }
    private static function module_dir(): string {
        return dirname(__DIR__) . '/modules/local-cart-v2';
    }
    public static function ready(): bool {
        foreach (array('bootstrap.php','cart-page.php','assets/cart-drawer.css','assets/cart-drawer.js') as $file) {
            if (!is_readable(self::module_dir() . '/' . $file)) return false;
        }
        return true;
    }
    public static function guard_installed(): bool {
        return defined(self::GUARD) && true === constant(self::GUARD);
    }
    // Called by the paired child-theme loader AFTER it declares the guard.
    // Missing option, missing files, unapproved host, or non-OBSERVE all preserve legacy.
    public static function selected(): bool {
        $option = self::activation_option();
        return $option !== null
            && Andy_Commerce_Observation_Mode::is_observing()
            && self::guard_installed()
            && self::ready()
            && 'yes' === get_option($option, 'no');
    }
    public static function register(): void {
        if (self::activation_option() === null || !Andy_Commerce_Observation_Mode::is_observing()) return;
        add_action('after_setup_theme', array(__CLASS__, 'load'), 0);
        // Existing Local admin controls remain Local-only. WWW rollout is an explicit release action.
        if (self::is_local() && is_admin()) {
            add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle_toggle'));
        }
    }
    public static function load(): void {
        if (!self::selected() || self::$loaded) return;
        // Theme functions have loaded by this point. Never register two providers.
        if (function_exists('byl_cart_v2_activation_option')) return;
        require_once self::module_dir() . '/bootstrap.php';
        self::$loaded = true;
    }
    public static function loaded(): bool { return self::$loaded; }

    public static function valid_transition($target, $expected, $current, bool $ready): bool {
        return in_array($target, array('yes','no'), true)
            && in_array($expected, array('yes','no'), true)
            && $expected === $current && $target !== $current
            && ('no' === $target || $ready);
    }
    public static function handle_toggle(): void {
        if (!self::is_local() || !Andy_Commerce_Observation_Mode::is_observing()
            || !current_user_can('manage_options')) {
            wp_die('Local Cart provider action is not permitted.', '', array('response'=>403));
        }
        check_admin_referer(self::ACTION);
        $target = isset($_POST['target']) && is_string($_POST['target']) ? wp_unslash($_POST['target']) : '';
        $expected = isset($_POST['expected']) && is_string($_POST['expected']) ? wp_unslash($_POST['expected']) : '';
        $current = 'yes' === get_option(self::OPTION, 'no') ? 'yes' : 'no';
        if (!self::valid_transition($target, $expected, $current, self::guard_installed() && self::ready())) {
            wp_die('Invalid or stale Cart provider request; check the paired loader and reload.', '', array('response'=>409));
        }
        if (!update_option(self::OPTION, $target, false) || get_option(self::OPTION, 'no') !== $target) {
            wp_die('Cart provider setting was not confirmed.', '', array('response'=>500));
        }
        wp_safe_redirect(admin_url('admin.php?page=andy-commerce-observation&cart_provider_updated=1'));
        exit;
    }
    public static function render_panel(): void {
        if (!self::is_local() || !Andy_Commerce_Observation_Mode::is_observing() || !current_user_can('manage_options')) return;
        $current = 'yes' === get_option(self::OPTION, 'no') ? 'yes' : 'no';
        $ready = self::guard_installed() && self::ready();
        $target = 'yes' === $current ? 'no' : 'yes';
        echo '<section class="notice notice-info" style="padding:14px 18px;max-width:780px;margin:18px 0">';
        echo '<h2>Cart V2 · Local 独立接管</h2>';
        echo '<p>' . esc_html(self::loaded() ? '当前由 Andy Commerce 提供 Cart V2。' : '当前未由 Andy Commerce 提供 Cart V2。') . '</p>';
        echo '<p>关闭接管时恢复现有子主题提供者；WooCommerce 仍是金额、优惠、税运和订单的权威。不启用完整 Commerce 交易运行时。</p>';
        if (!$ready) echo '<p><strong>配套加载器或文件未就绪，不允许开启。</strong></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        echo '<input type="hidden" name="target" value="' . esc_attr($target) . '">';
        echo '<input type="hidden" name="expected" value="' . esc_attr($current) . '">';
        wp_nonce_field(self::ACTION);
        echo '<button type="submit" class="button button-secondary"' . ('yes' === $target && !$ready ? ' disabled' : '') . '>'
            . esc_html('yes' === $target ? '开启 Local Cart 接管' : '关闭接管 / 恢复子主题') . '</button>';
        echo '</form></section>';
    }
}
