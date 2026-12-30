<?php
/** Existing Analytics module settings, not a separate plugin. @package YBY_Core */
defined( 'ABSPATH' ) || exit;
$labels = array( 'off' => '关闭', 'consent' => '仅显示同意界面（不采集）', 'live' => '启用已同意的匿名统计' );
$stored = $policy['stored_mode'];
$effective = $policy['effective_mode'];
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
<form method="post">
<?php wp_nonce_field( 'yby_analytics_module_toggle', 'yby_analytics_module_nonce' ); ?>
<input type="hidden" name="yby_analytics_module_submit" value="1">
<input type="hidden" name="yby_analytics_module_enabled" value="<?php echo $policy['module_enabled'] ? '0' : '1'; ?>">
<h2>模块开关</h2>
<p><?php if ( ! $policy['module_enabled'] ) : ?>模块尚未启用。可直接在此开启 Analytics / GTM，无需返回模块管理。<?php else : ?>模块已开启；可在此关闭。<?php endif; ?> 已保存运行模式不会因此被清除。</p>
<p><button type="submit" class="button <?php echo $policy['module_enabled'] ? 'button-secondary' : 'button-primary'; ?>"><?php echo $policy['module_enabled'] ? '关闭 Analytics 模块' : '开启 Analytics 模块'; ?></button></p>
</form>
<form method="post">
<?php wp_nonce_field( 'yby_analytics_age_save', 'yby_analytics_age_nonce' ); ?>
<input type="hidden" name="yby_analytics_age_submit" value="1">
<h2>18+ 成人入口 · V3</h2>
<p>独立开关；成人确认只代表自我声明，不是身份或年龄证件核验。普通进入只允许必要 Cookie，明确选择分析同意后才可选分析。<strong>未成年 Exit 不允许访问内容。</strong> 仅 BYL 指定站点可开启，默认关闭。</p>
<p>已保存状态：<strong><?php echo $age_gate['enabled'] ? '已开启' : '已关闭'; ?></strong>；当前有效：<strong><?php echo $age_gate['enabled'] && $age_gate_allowed && $policy['module_enabled'] ? '已开启' : '已关闭'; ?></strong></p>
<table class="form-table" role="presentation"><tbody>
<tr><th scope="row"><label for="yby-age-enabled">成人入口开关</label></th><td><select id="yby-age-enabled" name="yby_analytics_age[enabled]"><option value="0" <?php selected( ! $age_gate['enabled'] ); ?>>关闭</option><option value="1" <?php selected( $age_gate['enabled'] ); ?> <?php disabled( ! $age_gate_allowed ); ?>>开启（18+）</option></select></td></tr>
<tr><th scope="row"><label for="yby-age-title">年龄入口标题</label></th><td><input id="yby-age-title" name="yby_analytics_age[title]" class="regular-text" type="text" required maxlength="160" value="<?php echo esc_attr( $age_gate['title'] ); ?>"></td></tr>
<tr><th scope="row"><label for="yby-age-body">年龄入口说明</label></th><td><textarea id="yby-age-body" name="yby_analytics_age[body]" class="large-text" rows="3" required maxlength="1500"><?php echo esc_textarea( $age_gate['body'] ); ?></textarea></td></tr>
<tr><th scope="row"><label for="yby-age-enter">深色 Enter 按钮文字</label></th><td><input id="yby-age-enter" name="yby_analytics_age[enter]" class="regular-text" type="text" required maxlength="160" value="<?php echo esc_attr( $age_gate['enter'] ); ?>"></td></tr>
</tbody></table>
<p class="submit"><button type="submit" class="button button-primary">保存 18+ 成人入口</button></p>
</form>
<form method="post">
<?php wp_nonce_field( 'yby_analytics_copy_save', 'yby_analytics_copy_nonce' ); ?>
<h2>CookieConsent 前端文案</h2>
<p>每项可独立编辑（纯文本）。法律链接地址、Cookie 类别与同意规则保持原样；正文中的链接由系统追加。此处保存不会改变模块开关或运行模式。</p>
<table class="form-table" role="presentation"><tbody>
<?php foreach ( $consent_copy_fields as $key => $field ) : $input_id = 'yby-cookie-copy-' . $key; ?>
<tr><th scope="row"><label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th><td>
<?php if ( $field['long'] ) : ?>
<textarea class="large-text" rows="3" maxlength="1500" required id="<?php echo esc_attr( $input_id ); ?>" name="yby_analytics_copy[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $consent_copy[ $key ] ); ?></textarea>
<?php else : ?>
<input class="regular-text" type="text" maxlength="160" required id="<?php echo esc_attr( $input_id ); ?>" name="yby_analytics_copy[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $consent_copy[ $key ] ); ?>">
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table>
<p class="submit"><button type="submit" name="yby_analytics_copy_action" value="save" class="button button-primary">保存 CookieConsent 文案</button> <button type="submit" name="yby_analytics_copy_action" value="reset" class="button button-secondary" formnovalidate>恢复默认文案</button></p>
</form>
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
<?php if ( $policy['local'] ) : ?><p><strong>LOCAL 验收：</strong>仅允许显示界面，不允许 Live。先开启模块、选择仅同意界面并保存，再用访客会话检查允许、拒绝、偏好及撤回。登录管理员不视为访客。</p>
<?php if ( class_exists( '\\Hostinger\\Admin\\Menu' ) && current_user_can( 'update_plugins' ) ) : ?>
<p><a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=hostinger-tools' ) ); ?>" target="_blank" rel="noopener noreferrer">打开 Hostinger 原生访客预览设置</a></p>
<p class="description">在 Maintenance / 维护模式找到 Bypass link（跳过维护模式的链接），使用原生复制按钮。将链接粘贴到新的无痕窗口（不要登录 WordPress）。页面打开后不要共享此私有链接；无需关闭维护模式或重置链接。</p>
<?php else : ?><p class="description">若网站处于维护模式，请使用维护插件管理员提供的原生私有预览链接，在无痕窗口打开；此页不会生成或泄露绕过链接。</p><?php endif; ?><?php endif; ?>
<p><a href="<?php echo esc_url( admin_url( 'options-privacy.php' ) ); ?>">WordPress 隐私政策设置</a></p>
<p class="submit"><button type="submit" class="button button-primary">保存分析与隐私设置</button></p>
</form>
</div>