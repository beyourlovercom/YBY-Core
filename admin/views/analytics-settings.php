<?php
/** Existing Analytics module settings, not a separate plugin. @package YBY_Core */
defined( 'ABSPATH' ) || exit;
$labels = array( 'off' => '关闭', 'consent' => '仅显示同意界面（不采集）', 'live' => '启用已同意的匿名统计' );
$stored = $policy['stored_mode'];
$effective = $policy['effective_mode'];
$module_url = add_query_arg( array( 'page' => YBY_Helpers::admin_page_slug(), 'tab' => 'modules' ), admin_url( 'admin.php' ) );
?>
<div class="wrap yby-analytics-settings">
<?php if ( ! class_exists( 'YBY_Andy_Admin_Shell_V22' ) || ! YBY_Andy_Admin_Shell_V22::suppress_legacy_tabs( 'yby-core' ) ) : ?>
<h1>Andy Core · 分析与隐私</h1>
<h2 class="nav-tab-wrapper"><?php foreach ( YBY_Admin::settings_tabs() as $key => $label ) : ?>
<a class="nav-tab <?php echo 'analytics' === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => YBY_Helpers::admin_page_slug(), 'tab' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
<?php endforeach; ?></h2>
<?php endif; ?>
<div class="yby-modules-hero"><div><span class="yby-modules-kicker">Andy Core · Analytics / GTM</span><h2>分析与隐私</h2><p>选择是否显示 CookieConsent 同意界面，以及是否允许已同意的匿名统计。现有 GTM4WP 与 WooCommerce 行为保持不变。</p></div><span class="yby-status-badge <?php echo $policy['module_enabled'] ? 'yby-status-ready' : 'yby-status-disabled'; ?>"><?php echo esc_html( $policy['module_enabled'] ? '模块已开启' : '模块已关闭' ); ?></span></div>
<?php if ( $notice ) : ?><div class="notice notice-<?php echo esc_attr( $notice_type ); ?> is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>
<?php if ( ! $policy['module_enabled'] ) : ?><div class="notice notice-info"><p>Analytics 模块尚未启用。保存此设置不会自动启用模块；请在 <a href="<?php echo esc_url( $module_url ); ?>">模块管理</a> 开启 Analytics / GTM，并保存模块设置。</p></div><?php endif; ?>
<table class="widefat striped"><tbody>
<tr><th scope="row">当前网站</th><td><?php echo esc_html( $policy['host'] ); ?></td></tr>
<tr><th scope="row">已保存模式</th><td><?php echo esc_html( $labels[ $stored ] ); ?></td></tr>
<tr><th scope="row">实际有效模式</th><td><?php echo esc_html( $labels[ $effective ] ); ?></td></tr>
<tr><th scope="row">现有同意来源与状态</th><td><code><?php echo esc_html( $policy['consent']['source'] ); ?></code> / <code><?php echo esc_html( $policy['consent']['state'] ); ?></code><?php if ( ! $policy['consent']['eligible'] ) : ?>（现有 CMP 或明确状态优先，不启动第二套同意界面）<?php endif; ?></td></tr>
<tr><th scope="row">GTM 控制层</th><td><?php echo esc_html( $analytics_settings['provider'] . ' / ' . $analytics_settings['data_layer_name'] ); ?>（仅显示，保持现有配置）</td></tr>
<tr><th scope="row">007 采集权限</th><td><?php echo esc_html( $policy['live_gate'] ? '服务器已授权；接收器仍需独立通过发布与健康检查' : '未获正式采集授权，Live 已锁定' ); ?><br><span class="description">此页不会发起网络健康探测，也不会把未验证的接收器当成在线。</span></td></tr>
<tr><th scope="row">固定接收地址</th><td><code><?php echo esc_html( $policy['endpoint'] ); ?></code><br><span class="description">仅 Live 经服务器授权后使用；不允许自定义地址。LOCAL 永不发送到正式接收器。</span></td></tr>
</tbody></table>
<form method="post">
<?php wp_nonce_field( 'yby_analytics_direct_save', 'yby_analytics_direct_nonce' ); ?>
<input type="hidden" name="yby_analytics_direct_submit" value="1">
<h2>运行模式</h2>
<fieldset aria-describedby="andy-analytics-mode-help">
<legend class="screen-reader-text">分析运行模式</legend>
<?php foreach ( $labels as $key => $label ) : $allowed = in_array( $key, $policy['allowed_modes'], true ); ?>
<p><label><input type="radio" name="yby_analytics_direct_mode" value="<?php echo esc_attr( $key ); ?>" <?php checked( $stored, $key ); ?> <?php disabled( ! $allowed ); ?>> <strong><?php echo esc_html( $label ); ?></strong></label>
<?php if ( ! $allowed ) : ?><span class="description"> — <?php echo esc_html( 'live' === $key ? '正式采集未获当前服务器授权、模块未开启或现有 CMP 优先。' : '当前网站不在 BYL 范围或 LOCAL 尚未开放界面测试。' ); ?></span><?php endif; ?></p>
<?php endforeach; ?>
</fieldset>
<p id="andy-analytics-mode-help" class="description">默认关闭。仅同意界面模式不发送任何统计请求；访客明确允许后才可在已授权 Live 模式下发送通用页面分类、国家、设备、来源和短期随机会话。拒绝与撤回均停止后续采集。GPC/DNT 优先。不会记录个人信息、订单号、具体商品详情、完整 URL 或 IP。</p>
<?php if ( $policy['local'] ) : ?><p><strong>LOCAL 验收：</strong>仅允许显示界面，不允许 Live。请使用现有网站私有预览入口，从未登录的访客会话检查允许、拒绝、偏好及撤回。</p><?php endif; ?>
<p><a href="<?php echo esc_url( admin_url( 'options-privacy.php' ) ); ?>">WordPress 隐私政策设置</a></p>
<p class="submit"><button type="submit" class="button button-primary">保存分析与隐私设置</button></p>
</form>
</div>