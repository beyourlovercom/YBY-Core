<?php
/**
 * Docs OS settings.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$s = $data['settings'];
$tabs = array(
	'basic' => array( 'admin-generic', '基础设置' ),
	'directory' => array( 'category', '目录设置' ),
	'r2' => array( 'cloud', 'R2 设置' ),
	'seo' => array( 'chart-area', 'SEO & 结构化数据' ),
	'display' => array( 'visibility', '显示设置' ),
	'advanced' => array( 'admin-tools', '高级' ),
	'history' => array( 'chart-area', '历史分析 / 数据迁移' ),
);
?>
<div class="wrap yby-docs-dashboard yby-settings-page">
	<div class="yby-docs-head">
		<div class="yby-docs-title-row"><h1>设置</h1><small>配置 Docs OS 的各项功能和显示效果</small></div>
		<div class="yby-docs-head-actions">
			<a class="button yby-outline-button" target="_blank" rel="noopener" href="<?php echo esc_url( home_url( '/docs/' ) ); ?>">↗ 查看站点</a>
		</div>
	</div>
	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible yby-editor-notice"><p>Docs OS 设置已保存。</p></div>
	<?php endif; ?>

	<nav class="yby-settings-tabs">
		<?php foreach ( $tabs as $key => $tab ) : ?>
			<a class="<?php echo $data['tab'] === $key ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => YBY_Docs_OS_Admin::SETTINGS_PAGE_SLUG, 'tab' => $key ), admin_url( 'admin.php' ) ) ); ?>">
				<span class="dashicons dashicons-<?php echo esc_attr( $tab[0] ); ?>"></span><?php echo esc_html( $tab[1] ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<form method="post" class="yby-settings-form">
		<?php wp_nonce_field( 'yby_docs_settings_save', 'yby_docs_settings_nonce' ); ?>
		<input type="hidden" name="yby_docs_settings_submit" value="1">
		<input type="hidden" name="settings_tab" value="<?php echo esc_attr( $data['tab'] ); ?>">
		<?php if ( 'basic' === $data['tab'] ) : ?>
			<div class="yby-settings-layout">
				<section class="yby-panel yby-settings-card">
					<header><h2>站点信息</h2></header>
					<div class="yby-settings-fields">
						<label>Docs 首页标题
							<input type="text" name="site_title" value="<?php echo esc_attr( $s['site_title'] ); ?>">
						</label>
						<label>Docs 首页描述
							<textarea name="site_description" rows="3"><?php echo esc_textarea( $s['site_description'] ); ?></textarea>
						</label>
						<label>Docs Base URL
							<input type="text" value="/<?php echo esc_attr( $s['base_path'] ); ?>" readonly>
							<small>v1.6.0 固定为 /docs；避免与现有 BetterDocs permalink 冲突。</small>
						</label>
						<input type="hidden" name="module_control_present" value="1">
						<label class="yby-toggle-row"><span><strong>启用 Docs OS</strong><small>关闭后隐藏 Docs Runtime / 菜单 / Assets；文档数据不会删除。</small></span><input type="checkbox" name="module_enabled" value="1" <?php checked( $data['module_enabled'] ); ?>><i></i></label>
					</div>
				</section>
				<section class="yby-panel yby-settings-card">
					<header><h2>首页展示选项</h2></header>
					<div class="yby-settings-fields">
						<label>首页布局
							<select name="home_layout"><option value="cards" <?php selected( $s['home_layout'], 'cards' ); ?>>卡片网格</option><option value="list" <?php selected( $s['home_layout'], 'list' ); ?>>列表</option></select>
						</label>
						<label>首页显示分类数
							<select name="category_limit"><?php foreach ( array( 4, 6, 8, 12, 16, 24 ) as $n ) : ?><option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $s['category_limit'], $n ); ?>><?php echo esc_html( (string) $n ); ?></option><?php endforeach; ?></select>
						</label>
						<label>每个分类显示文档数
							<select name="docs_per_category"><?php foreach ( array( 3, 4, 6, 8, 12, 24 ) as $n ) : ?><option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( (int) $s['docs_per_category'], $n ); ?>><?php echo esc_html( (string) $n ); ?></option><?php endforeach; ?></select>
						</label>
						<label>排序方式
							<select name="sort"><option value="doc_count_desc" <?php selected( $s['sort'], 'doc_count_desc' ); ?>>按文档数量（从高到低）</option><option value="manual" <?php selected( $s['sort'], 'manual' ); ?>>按分类目录排序</option><option value="name" <?php selected( $s['sort'], 'name' ); ?>>按名称</option></select>
						</label>
						<?php foreach ( array( 'show_search' => '显示搜索框', 'show_categories' => '显示热门分类', 'show_recent' => '显示最新文档' ) as $key => $label ) : ?>
							<label class="yby-toggle-row compact"><span><strong><?php echo esc_html( $label ); ?></strong></span><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $s[ $key ] ) ); ?>><i></i></label>
						<?php endforeach; ?>
					</div>
				</section>
				<section class="yby-panel yby-settings-preview">
					<header><h2>预览效果</h2></header>
					<div class="yby-mini-docs-preview">
						<div class="yby-mini-cover"><div class="yby-mini-search">⌕ 搜索帮助文档...</div></div>
						<div class="yby-mini-grid">
							<?php
							$preview_terms = get_terms( array( 'taxonomy' => 'doc_category', 'hide_empty' => true, 'number' => 4, 'orderby' => 'count', 'order' => 'DESC' ) );
							if ( is_wp_error( $preview_terms ) ) { $preview_terms = array(); }
							foreach ( $preview_terms as $term ) :
							?>
								<div><span class="dashicons dashicons-category"></span><strong><?php echo esc_html( $term->name ); ?></strong><small><?php echo esc_html( (string) $term->count ); ?> 篇文档</small></div>
							<?php endforeach; ?>
						</div>
					</div>
					<a class="yby-preview-link" target="_blank" rel="noopener" href="<?php echo esc_url( home_url( '/docs/' ) ); ?>">查看完整预览 →</a>
				</section>
			</div>
		<?php elseif ( 'directory' === $data['tab'] ) : ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>目录设置</h2><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . YBY_Docs_OS_Admin::DIRECTORY_PAGE_SLUG ) ); ?>">打开分类目录 →</a></header>
				<div class="yby-settings-fields two-col">
					<label>首页显示分类数<input type="number" min="1" max="24" name="category_limit" value="<?php echo esc_attr( (string) $s['category_limit'] ); ?>"></label>
					<label>每个分类显示文档数<input type="number" min="1" max="24" name="docs_per_category" value="<?php echo esc_attr( (string) $s['docs_per_category'] ); ?>"></label>
					<label>分类排序
						<select name="sort"><option value="manual" <?php selected( $s['sort'], 'manual' ); ?>>目录手动排序</option><option value="doc_count_desc" <?php selected( $s['sort'], 'doc_count_desc' ); ?>>文档数量</option><option value="name" <?php selected( $s['sort'], 'name' ); ?>>名称</option></select>
					</label>
					<div class="yby-contract-note"><strong>默认页面生成</strong><p>/docs/ 与分类目录页由 Docs Runtime 自动生成，不创建额外 WordPress Page。</p></div>
				</div>
			</section>
		<?php elseif ( 'r2' === $data['tab'] ) : ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>R2 设置</h2><span class="yby-connected <?php echo ! empty( $data['r2']['domain'] ) ? '' : 'is-off'; ?>"><i></i><?php echo ! empty( $data['r2']['domain'] ) ? 'Connected' : 'Not configured'; ?></span></header>
				<div class="yby-settings-fields">
					<label>Provider<input type="text" value="Cloudflare R2" readonly></label>
					<label>公开资源域名<input type="text" value="<?php echo esc_attr( $data['r2']['domain'] ?? '' ); ?>" readonly></label>
					<div class="yby-contract-note"><strong>R2 Contract</strong><p>Docs OS 读取 Advanced Media Offloader 的现有 R2 配置，不保存第二份账号、Bucket 或密钥。文章 HTML 中的 R2 绝对 URL 原样保留。</p></div>
				</div>
			</section>

		<?php elseif ( 'seo' === $data['tab'] ) : ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>SEO & 结构化数据</h2></header>
				<div class="yby-settings-fields">
					<label class="yby-toggle-row"><span><strong>启用 Docs Schema</strong><small>文档页输出 TechArticle；Docs 首页输出 WebPage。Rank Math 文章字段继续保留。</small></span><input type="checkbox" name="schema_enabled" value="1" <?php checked( ! empty( $s['schema_enabled'] ) ); ?>><i></i></label>
					<div class="yby-contract-note"><strong>SEO Source</strong><p>标题、描述和关键词继续使用现有 Rank Math post meta；Docs OS 不复制一套 SEO 数据。</p></div>
				</div>
			</section>
		<?php elseif ( 'display' === $data['tab'] ) : ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>显示设置</h2></header>
				<div class="yby-settings-fields">
					<label class="yby-toggle-row"><span><strong>显示 Table of Contents</strong><small>文档页自动从正文标题生成目录。</small></span><input type="checkbox" name="show_toc" value="1" <?php checked( ! empty( $s['show_toc'] ) ); ?>><i></i></label>
					<label class="yby-toggle-row"><span><strong>显示 Related Docs</strong><small>优先使用 Docs OS 关联文档，兼容 BetterDocs legacy meta。</small></span><input type="checkbox" name="show_related" value="1" <?php checked( ! empty( $s['show_related'] ) ); ?>><i></i></label>
					<label>首页布局
						<select name="home_layout"><option value="cards" <?php selected( $s['home_layout'], 'cards' ); ?>>卡片网格</option><option value="list" <?php selected( $s['home_layout'], 'list' ); ?>>列表</option></select>
					</label>
				</div>
			</section>

		<?php elseif ( 'history' === $data['tab'] ) : ?>
			<?php $inventory = $data['native_inventory']; $history = $data['native_history']; $migration = $inventory['state'] ?? array(); ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>Docs 专属数据迁移</h2></header>
				<div class="yby-settings-fields">
					<p>以下为实时只读预检。仅迁移现有文章关联、分类排序及历史统计到 Andy Docs 原生数据，保留所有文章、URL、媒体、SEO 和旧数据。不删除旧插件、旧表或记录，不开启任何新的采集。</p>
					<?php if ( empty( $inventory['supported'] ) ) : ?><p>当前采用自定义 Docs 数据契约，需单独审计，不自动迁移。</p><?php else : ?>
					<?php $related = $inventory['related']; $order = $inventory['order']; $analytics = $inventory['analytics']; ?>
					<table class="widefat striped"><thead><tr><th>数据</th><th>源 / 原生</th><th>待补齐 / 冲突</th><th>读取状态</th></tr></thead><tbody>
						<tr><td>关联文档</td><td><?php echo esc_html( $related['legacy_nonempty'] . ' / ' . $related['native_existing'] ); ?></td><td><?php echo esc_html( $related['copyable'] . ' / ' . $related['conflicts'] ); ?></td><td><?php echo ! empty( $migration['related_verified'] ) ? '原生已验证' : '兼容读取'; ?></td></tr>
						<tr><td>分类排序</td><td><?php echo esc_html( $order['legacy_numeric'] . ' / ' . $order['native_existing'] ); ?></td><td><?php echo esc_html( $order['copyable'] . ' / ' . $order['conflicts'] ); ?></td><td><?php echo ! empty( $migration['order_verified'] ) ? '原生已验证' : '兼容读取'; ?></td></tr>
						<tr><td>历史统计</td><td><?php echo esc_html( ( $analytics['legacy']['row_count'] ?? '—' ) . ' / ' . ( $analytics['native']['row_count'] ?? '—' ) ); ?></td><td><?php echo esc_html( null === $analytics['mismatch'] ? '待校验' : (string) $analytics['mismatch'] ); ?></td><td><?php echo ! empty( $migration['analytics_verified'] ) ? '原生已验证' : '兼容读取'; ?></td></tr>
					</tbody></table>
					<p>原历史访问总计：<?php echo esc_html( $analytics['legacy']['visits'] ?? '—' ); ?>；原生历史访问总计：<?php echo esc_html( $analytics['native']['visits'] ?? '—' ); ?>。非文档历史行：<?php echo esc_html( $analytics['non_docs_rows'] ?? '—' ); ?>（不自动删除）。</p>
					<?php if ( ! empty( $data['production_manage_allowed'] ) ) : ?>
						<label><input type="checkbox" name="docs_native_data_confirm" value="1"> 我确认执行 Docs 专属原生迁移或回退读取；不删除历史源数据。</label>
						<p><button type="submit" name="docs_native_data_action" value="migrate" class="button button-primary">执行原生数据迁移</button> <button type="submit" name="docs_native_data_action" value="fallback" class="button">恢复兼容读取</button></p>
					<?php endif; ?>
					<?php endif; ?>
				</div>
			</section>
			<section class="yby-panel yby-settings-single">
				<header><h2>旧数据清理清单（仅预检）</h2></header>
				<div class="yby-settings-fields">
					<p>只列明确旧表及缓存候选，不提供删除按钮。共享文档、关系、Rank Math、R2、WordPress核心表不在清单；旧历史须另行导出与确认。</p>
					<?php if ( ! empty( $data['production_manage_allowed'] ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=yby-docs-settings&tab=history&docs_cleanup_inventory=1' ) ); ?>" class="button">执行只读清理预检</a>
					<?php endif; ?>
					<?php if ( ! empty( $data['cleanup_inventory'] ) ) : ?>
						<table class="widefat striped"><thead><tr><th>旧表（不含站点前缀）</th><th>存在 / 行数</th><th>字节</th><th>分类</th></tr></thead><tbody><?php foreach ( $data['cleanup_inventory']['tables'] as $item ) : ?><tr><td><?php echo esc_html( $item['name'] ); ?></td><td><?php echo esc_html( $item['exists'] ? ( $item['rows'] ?? '未核实' ) : '不存在' ); ?></td><td><?php echo esc_html( $item['bytes'] ?? '—' ); ?></td><td><?php echo esc_html( $item['classification'] ); ?></td></tr><?php endforeach; ?></tbody></table>
						<p>明确旧缓存候选：<?php echo esc_html( count( $data['cleanup_inventory']['cache_options'] ) ); ?> 个。外部 Redis 缓存未在本表预检；不做清除。</p>
					<?php endif; ?>
				</div>
			</section>
			<section class="yby-panel yby-settings-single">
				<header><h2>最近 90 天历史统计</h2></header>
				<div class="yby-settings-fields">
					<p>数据来源：<?php echo esc_html( ( array( 'native_history' => 'Andy Docs 原生历史表', 'legacy_history' => '旧历史表（只读兼容）', 'unavailable' => '暂无历史来源' ) )[ $history['source'] ?? 'unavailable' ] ); ?>。这是已有历史，不代表当前网站采集。</p>
					<?php if ( ! empty( $history['rows'] ) ) : ?><table class="widefat striped"><thead><tr><th>日期</th><th>展示</th><th>访问</th><th>有帮助</th><th>无帮助</th><th>一般</th></tr></thead><tbody><?php foreach ( array_reverse( $history['rows'] ) as $row ) : ?><tr><?php foreach ( array( 'date', 'impressions', 'visits', 'happy', 'sad', 'normal' ) as $key ) : ?><td><?php echo esc_html( (string) $row[$key] ); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><?php endif; ?>
				</div>
			</section>

		<?php elseif ( 'advanced' === $data['tab'] ) : ?>
			<section class="yby-panel yby-settings-single">
				<header><h2>高级</h2></header>
				<div class="yby-settings-fields">
					<input type="hidden" name="canonical_control_present" value="1">
					<label class="yby-toggle-row"><span><strong>Canonical Frontend</strong><small>Local 可直接切换；正式站须独立明确授权接管（或已存在有效服务器授权），只影响 Docs，不影响 Analytics。</small></span><input type="checkbox" name="canonical_enabled" value="1" <?php checked( $data['canonical_enabled'] ); ?>><i></i></label>
					<?php
					$gate = $data['production_gate'];
					$effective = ! empty( $data['module_enabled'] ) && ! empty( $data['canonical_enabled'] ) && ! empty( $gate['allowed'] );
					$reasons = array(
						'nonproduction' => 'LOCAL / 开发环境，无需正式接管授权。',
						'betterdocs_active' => 'BetterDocs 或 BetterDocs Pro 仍在运行，请先停用两者。',
						'server_authorized' => '服务器已明确授权正式 Docs 接管。',
						'server_denied' => '服务器明确禁止正式接管，后台无法覆盖。',
						'authorization_missing' => '正式接管未授权。仅保存 Canonical 开关不会启动正式前端。',
						'admin_authorized' => '本网站管理员已明确授权正式 Docs 接管。',
					);
					?>
					<div class="yby-contract-note">
						<strong>正式 Docs 接管：<?php echo $effective ? '当前有效' : '未生效'; ?></strong>
						<p><?php echo esc_html( $reasons[ $gate['reason'] ] ?? '状态未知，默认不接管。' ); ?></p>
						<?php if ( ! empty( $gate['production'] ) && ! empty( $data['production_manage_allowed'] ) ) : ?>
							<?php if ( 'authorization_missing' === $gate['reason'] && ! empty( $data['canonical_enabled'] ) ) : ?>
								<label><input type="checkbox" name="docs_production_confirm" value="1"> 我确认 BetterDocs 两插件已停用，正式使用 Andy Docs 前端并保留现有文档、地址及 SEO。</label>
								<p><button type="submit" name="docs_production_action" value="grant" class="button button-primary">启用正式文档接管</button></p>
							<?php elseif ( 'authorization_missing' === $gate['reason'] ) : ?>
								<p>先勾选 Canonical Frontend 并保存，再确认正式接管。</p>
							<?php endif; ?>
							<?php if ( ! empty( $data['canonical_enabled'] ) || 'admin_authorized' === $gate['reason'] ) : ?>
								<p><button type="submit" name="docs_production_action" value="revoke" class="button">停用正式文档接管</button></p>
							<?php endif; ?>
						<?php elseif ( ! empty( $gate['production'] ) ) : ?>
							<p>正式授权仅限具备站点设置和插件管理权限的管理员。</p>
						<?php endif; ?>
					</div>
					<div class="yby-contract-note"><strong>Runtime Contract</strong><p>post_type=docs · taxonomy=doc_category · base_path=/docs · related=Docs OS → BetterDocs legacy fallback。</p></div>
				</div>
			</section>
		<?php endif; ?>
		<div class="yby-settings-actions">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . YBY_Docs_OS_Admin::PAGE_SLUG ) ); ?>">返回概览</a>
			<?php if ( 'history' !== $data['tab'] ) : ?><button type="submit" class="button button-primary">保存设置</button><?php endif; ?>
		</div>
	</form>
	<footer class="yby-docs-footer">
		<div><strong>Andy Core v<?php echo esc_html( YBY_CORE_VERSION ); ?></strong><span>|</span><strong>Docs OS</strong><span>Build a Help Center People Love</span></div>
		<small>© <?php echo esc_html( gmdate( 'Y' ) ); ?> Beyourlover. All rights reserved.</small>
	</footer>
</div>
