<?php
/** Native Docs OS shadow runtime. @package YBY_Core */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Docs_Runtime {
	const PREVIEW_VAR = 'yby_docs_preview';
	const SURFACES = array( 'home', 'category', 'document', 'faq', 'tutorial' );
	const CANONICAL_OPTION = 'yby_docs_os_canonical_v1';
	protected $canonical_render = false;

	protected function contract() {
		$defaults = array(
			'post_type' => 'docs',
			'taxonomy' => 'doc_category',
			'base_path' => 'docs',
			'category_base' => 'docs-category',
			'tag_base' => 'docs-tag',
			'related_meta_key' => '_betterdocs_related_articles',
		);
		$contract = apply_filters( 'yby_docs_os_contract', $defaults );
		return wp_parse_args( is_array( $contract ) ? $contract : array(), $defaults );
	}

	protected function post_type() { $c = $this->contract(); return sanitize_key( $c['post_type'] ); }
	protected function taxonomy() { $c = $this->contract(); return sanitize_key( $c['taxonomy'] ); }
	protected function related_meta_key() { $c = $this->contract(); return sanitize_key( $c['related_meta_key'] ); }

	const CONTENT_MODEL_VERSION = '2';
	const CONTENT_MODEL_OPTION = 'yby_docs_os_content_model_version';

	protected function native_model_owner() { return ! function_exists( 'betterdocs' ); }

	public function register_content_model() {
		// BetterDocs owns its model until explicitly retired.
		if ( ! $this->native_model_owner() ) { return; }
		$contract = $this->contract();
		$post_type = $this->post_type();
		$taxonomy = $this->taxonomy();

		if ( ! post_type_exists( $post_type ) ) {
			register_post_type(
				$post_type,
				array(
					'labels' => array(
						'name' => __( 'Docs', 'yby-core' ),
						'singular_name' => __( 'Doc', 'yby-core' ),
						'add_new_item' => __( 'Add New Doc', 'yby-core' ),
						'edit_item' => __( 'Edit Doc', 'yby-core' ),
						'view_item' => __( 'View Doc', 'yby-core' ),
						'all_items' => __( 'All Docs', 'yby-core' ),
					),
					'public' => true,
					'publicly_queryable' => true,
					'show_ui' => true,
					'show_in_menu' => false,
					'show_in_rest' => true,
					'has_archive' => trim( $contract['base_path'], '/' ),
					'capability_type' => array( 'doc', 'docs' ),
					'map_meta_cap' => true,
					'rewrite' => array( 'slug' => trim( $contract['base_path'], '/' ), 'with_front' => false ),
					'supports' => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'comments' ),
				)
			);
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy(
				$taxonomy,
				array( $post_type ),
				array(
					'labels' => array( 'name' => __( 'Doc Categories', 'yby-core' ), 'singular_name' => __( 'Doc Category', 'yby-core' ) ),
					'public' => true,
					'show_ui' => true,
					'show_in_rest' => true,
					'hierarchical' => true,
					'rewrite' => array( 'slug' => trim( $contract['category_base'], '/' ), 'with_front' => false, 'hierarchical' => true ),
					'capabilities' => array( 'manage_terms' => 'manage_doc_terms', 'edit_terms' => 'edit_doc_terms', 'delete_terms' => 'delete_doc_terms', 'assign_terms' => 'edit_docs' ),
				)
			);
		}

		if ( ! taxonomy_exists( 'doc_tag' ) ) {
			register_taxonomy(
				'doc_tag',
				array( $post_type ),
				array(
					'labels' => array( 'name' => __( 'Doc Tags', 'yby-core' ), 'singular_name' => __( 'Doc Tag', 'yby-core' ) ),
					'public' => true,
					'show_ui' => true,
					'show_in_rest' => true,
					'hierarchical' => true,
					'rewrite' => array( 'slug' => trim( $contract['tag_base'], '/' ), 'with_front' => false ),
					'capabilities' => array( 'manage_terms' => 'manage_doc_terms', 'edit_terms' => 'edit_doc_terms', 'delete_terms' => 'delete_doc_terms', 'assign_terms' => 'edit_docs' ),
				)
			);
		}

		// BYL has one verified pre-existing Glossary archive. No broad /wiki/ rewrite.
		if ( $this->legacy_byl_site() && ! taxonomy_exists( 'glossaries' ) ) {
			register_taxonomy( 'glossaries', array( $post_type ), array(
				'labels' => array( 'name' => __( 'Glossary', 'yby-core' ) ),
				'public' => true, 'show_ui' => false, 'show_in_rest' => true,
				'hierarchical' => false, 'query_var' => true, 'rewrite' => false,
				'capabilities' => array( 'manage_terms' => 'manage_doc_terms', 'edit_terms' => 'edit_doc_terms', 'delete_terms' => 'delete_doc_terms', 'assign_terms' => 'edit_docs' ),
			) );
		}
		if ( $this->legacy_byl_site() ) {
			$glossary = get_term_by( 'id', 865, 'glossaries' );
			if ( $glossary instanceof WP_Term && 'affiliate' === $glossary->slug ) {
				add_rewrite_rule( '^wiki/affiliate/?$', 'index.php?glossaries=affiliate', 'top' );
				add_filter( 'term_link', array( $this, 'native_glossary_link' ), 20, 3 );
			}
		}
		$base = preg_quote( trim( $contract['base_path'], '/' ), '#' );
		add_rewrite_rule( '^' . $base . '/([^/]+)/([^/]+)/?$', 'index.php?post_type=' . $post_type . '&name=$matches[2]', 'top' );
		add_filter( 'post_type_link', array( $this, 'native_doc_link' ), 20, 3 );
		add_action( 'template_redirect', array( $this, 'validate_native_doc_route' ), 0 );
	}

	protected function legacy_byl_site() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return in_array( $host, array( 'beyourlover.com', 'www.beyourlover.com', 'local.beyourlover.com' ), true );
	}

	public function native_glossary_link( $url, $term, $taxonomy ) {
		if ( $this->native_model_owner() && $this->legacy_byl_site() && 'glossaries' === $taxonomy && $term instanceof WP_Term && 865 === (int) $term->term_id && 'affiliate' === $term->slug ) { return home_url( '/wiki/affiliate/' ); }
		return $url;
	}

	public function native_doc_link( $url, $post, $leavename = false ) {
		if ( ! $this->native_model_owner() || ! $post instanceof WP_Post || $this->post_type() !== $post->post_type || 'publish' !== $post->post_status || $leavename ) { return $url; }
		$terms = wp_get_object_terms( $post->ID, $this->taxonomy() );
		if ( is_wp_error( $terms ) ) { return $url; }
		$category = is_array( $terms ) && ! empty( $terms ) && isset( $terms[0]->slug ) ? $terms[0]->slug : 'uncategorized';
		if ( $this->legacy_byl_site() && 34774 === (int) $post->ID && 'how-to-delete-my-account' === $post->post_name && 'uncategorized' === $category ) { $category = ''; }
		$path = trim( $this->contract()['base_path'], '/' ) . '/' . ( '' !== $category ? $category . '/' : '' ) . $post->post_name . '/';
		return home_url( '/' . $path );
	}

	public function validate_native_doc_route() {
		if ( ! $this->native_model_owner() || ( is_preview() && is_singular( $this->post_type() ) && current_user_can( 'edit_post', get_queried_object_id() ) ) ) { return; }
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
		$base = trim( $this->contract()['base_path'], '/' );
		$prefix = $base . '/';
		if ( 0 !== strpos( $path, $prefix ) || ! preg_match( '#^[^/]+(?:/[^/]+)?$#D', substr( $path, strlen( $prefix ) ) ) ) { return; }
		if ( is_singular( $this->post_type() ) ) {
			$post = get_queried_object();
			$canonical = $this->native_doc_link( get_permalink( $post ), $post );
			$expected = trim( (string) wp_parse_url( $canonical, PHP_URL_PATH ), '/' );
			if ( $post instanceof WP_Post && 'publish' === $post->post_status && $path === $expected ) { return; }
			if ( $post instanceof WP_Post && 'publish' === $post->post_status && $this->legacy_byl_site() &&
				( ( 14582 === (int) $post->ID && 'affiliate-guide' === $post->post_name && $path === $base . '/affiliate-guide' && $expected === $base . '/uncategorized/affiliate-guide' ) ||
				  ( 34774 === (int) $post->ID && 'how-to-delete-my-account' === $post->post_name && $path === $base . '/uncategorized/how-to-delete-my-account' && $expected === $base . '/how-to-delete-my-account' ) ) ) {
				wp_safe_redirect( $canonical, 301, 'Andy Docs' ); exit;
			}
		}
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) { $wp_query->set_404(); }
		status_header( 404 ); nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	public function maybe_flush_content_model_rewrite_rules() {
		if ( ! $this->native_model_owner() || self::CONTENT_MODEL_VERSION === (string) get_option( self::CONTENT_MODEL_OPTION, '' ) ) { return; }
		$this->register_content_model();
		flush_rewrite_rules( false );
		update_option( self::CONTENT_MODEL_OPTION, self::CONTENT_MODEL_VERSION, false );
	}

	protected function settings() {
		$defaults = array(
			'site_title' => 'Help Center', 'site_description' => 'Find answers to common questions about orders, shipping, returns, and more.',
			'home_layout' => 'cards', 'category_limit' => 8, 'docs_per_category' => 6, 'sort' => 'doc_count_desc',
			'show_search' => 1, 'show_categories' => 1, 'show_recent' => 1, 'show_toc' => 1, 'show_related' => 1, 'schema_enabled' => 1,
		);
		$stored = get_option( 'yby_docs_os_settings_v1', array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), $defaults );
	}

	public function register_query_var( $vars ) {
		$vars[] = self::PREVIEW_VAR;
		return $vars;
	}

	public function is_preview_request() {
		return in_array( sanitize_key( get_query_var( self::PREVIEW_VAR ) ), self::SURFACES, true );
	}

	const PRODUCTION_GRANT_OPTION = 'yby_docs_os_production_takeover_v1';

	protected static function is_nonproduction_site() {
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		if ( in_array( $environment, array( 'local', 'development', 'staging' ), true ) ) { return true; }
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		return 0 === strpos( $host, 'dev.' );
	}

	public static function betterdocs_active() {
		if ( function_exists( 'betterdocs' ) ) { return true; }
		$known = array( 'betterdocs/betterdocs.php', 'betterdocs-pro/betterdocs-pro.php' );
		$active = (array) get_option( 'active_plugins', array() );
		$network = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
		foreach ( array_merge( $active, $network ) as $plugin ) {
			if ( in_array( $plugin, $known, true ) ) { return true; }
		}
		return false;
	}

	protected static function production_site_identity() {
		return array( 'site' => untrailingslashit( home_url( '/' ) ), 'blog_id' => (int) get_current_blog_id() );
	}

	public static function can_manage_production_takeover() {
		return current_user_can( 'manage_options' ) && current_user_can( 'activate_plugins' ) && current_user_can( 'andy_core_settings_manage' );
	}

	public static function production_gate_status() {
		if ( self::is_nonproduction_site() ) { return array( 'production' => false, 'allowed' => true, 'reason' => 'nonproduction' ); }
		if ( self::betterdocs_active() ) { return array( 'production' => true, 'allowed' => false, 'reason' => 'betterdocs_active' ); }
		if ( defined( 'YBY_DOCS_OS_CANONICAL_PRODUCTION_ENABLED' ) ) {
			$allowed = true === YBY_DOCS_OS_CANONICAL_PRODUCTION_ENABLED;
			return array( 'production' => true, 'allowed' => $allowed, 'reason' => $allowed ? 'server_authorized' : 'server_denied' );
		}
		$grant = get_option( self::PRODUCTION_GRANT_OPTION, array() );
		$id = self::production_site_identity();
		$valid = is_array( $grant ) && 1 === ( $grant['schema_version'] ?? null ) && true === ( $grant['enabled'] ?? null ) && $id['site'] === ( $grant['site'] ?? null ) && $id['blog_id'] === ( $grant['blog_id'] ?? null ) && (int) ( $grant['actor_id'] ?? 0 ) > 0;
		return array( 'production' => true, 'allowed' => $valid, 'reason' => $valid ? 'admin_authorized' : 'authorization_missing' );
	}

	public static function revoke_production_grant( $disable_canonical = false ) {
		if ( false !== get_option( self::PRODUCTION_GRANT_OPTION, false ) ) { delete_option( self::PRODUCTION_GRANT_OPTION ); }
		if ( $disable_canonical ) { update_option( self::CANONICAL_OPTION, 0, false ); }
	}

	public static function production_takeover_transition( $action, $confirmed, $nonce ) {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! self::can_manage_production_takeover() || ! wp_verify_nonce( $nonce, 'yby_docs_settings_save' ) ) {
			return new WP_Error( 'docs_production_forbidden', __( 'You do not have permission to change the production Docs takeover.', 'yby-core' ) );
		}
		if ( ! YBY_Module_Registry::is_enabled( 'docs_os' ) || self::is_nonproduction_site() ) {
			return new WP_Error( 'docs_production_scope', __( 'This action is only available for an enabled production Docs module.', 'yby-core' ) );
		}
		if ( 'revoke' === $action ) {
			self::revoke_production_grant( true );
			return true;
		}
		if ( 'grant' !== $action || true !== $confirmed || ! (bool) get_option( self::CANONICAL_OPTION, false ) ) {
			return new WP_Error( 'docs_production_confirmation', __( 'Save Canonical Frontend and explicitly confirm production takeover first.', 'yby-core' ) );
		}
		$status = self::production_gate_status();
		if ( in_array( $status['reason'], array( 'betterdocs_active', 'server_denied' ), true ) ) {
			return new WP_Error( 'docs_production_blocked', __( 'Production takeover is blocked by BetterDocs or the server policy.', 'yby-core' ) );
		}
		if ( 'server_authorized' === $status['reason'] ) { return true; }
		$identity = self::production_site_identity();
		$grant = array_merge( array( 'schema_version' => 1, 'enabled' => true, 'actor_id' => (int) get_current_user_id(), 'granted_at' => time() ), $identity );
		update_option( self::PRODUCTION_GRANT_OPTION, $grant, false );
		if ( ! self::production_gate_status()['allowed'] ) {
			self::revoke_production_grant();
			return new WP_Error( 'docs_production_save_failed', __( 'Production takeover could not be saved.', 'yby-core' ) );
		}
		return true;
	}

	public static function on_legacy_plugin_activated( $plugin ) {
		if ( in_array( $plugin, array( 'betterdocs/betterdocs.php', 'betterdocs-pro/betterdocs-pro.php' ), true ) && false !== get_option( self::PRODUCTION_GRANT_OPTION, false ) ) {
			self::revoke_production_grant( true );
		}
	}

	public static function on_module_change( $old_value, $new_value ) {
		if ( ! in_array( 'docs_os', (array) $new_value, true ) && false !== get_option( self::PRODUCTION_GRANT_OPTION, false ) ) {
			self::revoke_production_grant( true );
		}
	}

	public function canonical_enabled() {
		if ( ! (bool) get_option( self::CANONICAL_OPTION, false ) ) { return false; }
		return self::production_gate_status()['allowed'];
	}

	public function is_canonical_request() {
		if ( ! $this->canonical_enabled() ) { return false; }
		if ( is_singular( $this->post_type() ) || is_tax( $this->taxonomy() ) || is_tax( 'doc_tag' ) || ( $this->native_model_owner() && $this->legacy_byl_site() && is_tax( 'glossaries', 'affiliate' ) ) || is_post_type_archive( $this->post_type() ) ) { return true; }
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
		$contract = $this->contract();
		return trim( $contract['base_path'], '/' ) === $path;
	}

	public function maybe_render_preview() {
		$surface = sanitize_key( get_query_var( self::PREVIEW_VAR ) );
		if ( ! in_array( $surface, self::SURFACES, true ) ) { return; }
		$local = function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type();
		if ( ! $local && ! current_user_can( 'andy_core_settings_manage' ) ) { status_header( 404 ); return; }
		$this->render_document( $surface, false, array() );
		exit;
	}

	public function maybe_render_canonical() {
		if ( ! $this->is_canonical_request() ) { return; }
		$context = array();
		if ( is_singular( $this->post_type() ) ) {
			$surface = 'document';
			$context['doc_id'] = get_queried_object_id();
			$context['allow_unpublished'] = is_preview() && current_user_can( 'edit_post', $context['doc_id'] );
		} elseif ( is_tax( $this->taxonomy() ) || is_tax( 'doc_tag' ) || ( $this->native_model_owner() && $this->legacy_byl_site() && is_tax( 'glossaries', 'affiliate' ) ) ) {
			$surface = 'category';
			$term = get_queried_object();
			$context['doc_category'] = $term && isset( $term->slug ) ? $term->slug : '';
			$context['doc_taxonomy'] = $term && isset( $term->taxonomy ) && in_array( $term->taxonomy, array( 'doc_tag', 'glossaries' ), true ) ? $term->taxonomy : $this->taxonomy();
		} else {
			$surface = 'home';
		}
		$this->render_document( $surface, true, $context );
		exit;
	}

	protected function render_document( $surface, $canonical = false, $context = array() ) {
		$this->canonical_render = (bool) $canonical;
		$data = $this->build_surface_data( $surface, $context );
		status_header( 200 );
		nocache_headers();
		if ( ! $canonical ) { header( 'X-Robots-Tag: noindex, nofollow, noarchive', true ); }

		$title_filter = static function () use ( $data ) { return $data['title']; };
		$body_filter  = static function ( $classes ) use ( $surface ) {
			$classes[] = 'yby-docs-preview';
			$classes[] = 'yby-docs-preview-' . sanitize_html_class( $surface );
			return $classes;
		};
		$settings = $this->settings();
		$schema_action = function () use ( $surface, $data ) { $this->render_schema( $surface, $data ); };
		add_filter( 'pre_get_document_title', $title_filter, 99 );
		add_filter( 'body_class', $body_filter, 99 );
		if ( ! $canonical && ! empty( $settings['schema_enabled'] ) ) { add_action( 'wp_head', $schema_action, 2 ); }

		get_header();
		$this->close_theme_archive_wrappers();
		?><main class="yby-docs-page"><div class="yby-docs-shell">
			<?php if ( ! $canonical ) : ?><div class="yby-docs-preview-bar">Docs OS Preview</div><?php endif; ?>
			<?php $this->render_surface( $surface, $data ); ?>
		</div></main><?php
		get_footer();

		if ( ! $canonical && ! empty( $settings['schema_enabled'] ) ) { remove_action( 'wp_head', $schema_action, 2 ); }
		remove_filter( 'body_class', $body_filter, 99 );
		remove_filter( 'pre_get_document_title', $title_filter, 99 );
	}

	protected function close_theme_archive_wrappers() {
		if ( function_exists( 'get_template' ) && 'shoptimizer' === get_template() ) {
			echo '</div></div>';
		}
	}

	public function enqueue_assets() {
		if ( ! $this->is_preview_request() && ! $this->is_canonical_request() ) { return; }
		$css = YBY_CORE_PLUGIN_DIR . 'public/css/yby-docs-os.css';
		$js  = YBY_CORE_PLUGIN_DIR . 'public/js/yby-docs-os.js';
		$css_version = YBY_CORE_VERSION . '.' . ( is_readable( $css ) ? filemtime( $css ) : '0' );
		$js_version  = YBY_CORE_VERSION . '.' . ( is_readable( $js ) ? filemtime( $js ) : '0' );
		wp_enqueue_style( 'yby-docs-os', YBY_CORE_PLUGIN_URL . 'public/css/yby-docs-os.css', array(), $css_version );
		wp_enqueue_script( 'yby-docs-os', YBY_CORE_PLUGIN_URL . 'public/js/yby-docs-os.js', array(), $js_version, true );
	}
	protected function preview_url( $surface, $args = array() ) {
		return add_query_arg( array_merge( array( self::PREVIEW_VAR => $surface ), $args ), home_url( '/' ) );
	}

	protected function docs_home_url() {
		return home_url( '/' . trim( $this->contract()['base_path'], '/' ) . '/' );
	}

	protected function surface_url( $surface, $args = array(), $object = null ) {
		if ( ! $this->canonical_render ) { return $this->preview_url( $surface, $args ); }
		if ( 'document' === $surface && $object instanceof WP_Post ) { return get_permalink( $object ); }
		if ( 'category' === $surface && $object instanceof WP_Term ) {
			$url = get_term_link( $object );
			return is_wp_error( $url ) ? $this->docs_home_url() : $url;
		}
		return $this->docs_home_url();
	}

	protected function build_surface_data( $surface, $context = array() ) {
		$settings = $this->settings();
		$data = array( 'title' => $settings['site_title'], 'description' => $settings['site_description'], 'settings' => $settings, 'categories' => array(), 'docs' => array(), 'post' => null, 'term' => null, 'query' => '' );
		$query = sanitize_text_field( isset( $_GET['q'] ) ? wp_unslash( $_GET['q'] ) : '' );
		$data['query'] = $query;
		if ( 'home' === $surface ) {
			$term_args = array( 'taxonomy' => $this->taxonomy(), 'hide_empty' => false );
			$data['categories'] = get_terms( $term_args );
			if ( is_wp_error( $data['categories'] ) ) { $data['categories'] = array(); }
			// Preserve the actual editorial category ordering where every category has one.
			$orders = array();
			foreach ( $data['categories'] as $term ) {
				$value = get_term_meta( $term->term_id, 'doc_category_order', true );
				if ( is_numeric( $value ) ) { $orders[ $term->term_id ] = (int) $value; }
			}
			$ordered = count( $orders ) === count( $data['categories'] );
			usort( $data['categories'], static function ( $a, $b ) use ( $orders, $ordered, $settings ) {
				if ( $ordered || 'manual' === $settings['sort'] ) {
					$diff = ( $orders[ $a->term_id ] ?? PHP_INT_MAX ) <=> ( $orders[ $b->term_id ] ?? PHP_INT_MAX );
					if ( $diff ) { return $diff; }
				} elseif ( 'name' !== $settings['sort'] ) {
					$diff = (int) $b->count <=> (int) $a->count;
					if ( $diff ) { return $diff; }
				}
				return strcasecmp( $a->name, $b->name );
			} );
			$data['categories'] = array_slice( $data['categories'], 0, max( 1, absint( $settings['category_limit'] ) ) );
			$data['recent'] = ! empty( $settings['show_recent'] ) ? get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 100, 'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ) ) ) : array();
			$scope = isset( $_GET['docs_scope'] ) ? sanitize_title( wp_unslash( $_GET['docs_scope'] ) ) : '';
			$scope_term = $scope ? get_term_by( 'slug', $scope, $this->taxonomy() ) : false;
			$data['search_active'] = '' !== $query || (bool) $scope_term;
			$data['scope_term'] = $scope_term;
			$data['search_label'] = '' !== $query ? $query : ( $scope_term ? $scope_term->name : '' );
			$args = array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' );
			if ( '' !== $query ) { $args['s'] = $query; }
			if ( $scope_term ) { $args['tax_query'] = array( array( 'taxonomy' => $this->taxonomy(), 'field' => 'term_id', 'terms' => $scope_term->term_id ) ); }
			$data['docs'] = $data['search_active'] ? get_posts( $args ) : array();
			return $data;
		}
		if ( 'category' === $surface ) {
			$slug = sanitize_title( isset( $context['doc_category'] ) ? $context['doc_category'] : ( isset( $_GET['doc_category'] ) ? wp_unslash( $_GET['doc_category'] ) : '' ) );
			$taxonomy = isset( $context['doc_taxonomy'] ) && in_array( $context['doc_taxonomy'], array( 'doc_tag', 'glossaries' ), true ) ? $context['doc_taxonomy'] : $this->taxonomy();
			$term = $slug ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			$data['term'] = $term;
			$data['title'] = $term ? $term->name : __( 'Docs Category', 'yby-core' );
			$args = array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' );
			if ( $term ) { $args['tax_query'] = array( array( 'taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => $term->term_id ) ); }
			if ( '' !== $query ) { $args['s'] = $query; }
			$data['docs'] = $term ? get_posts( $args ) : array();
			return $data;
		}
		if ( 'faq' === $surface ) {
			$data['title'] = __( 'Frequently Asked Questions', 'yby-core' );
			$data['docs'] = get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => -1, 's' => 'faq', 'orderby' => 'title', 'order' => 'ASC' ) );
			return $data;
		}
		if ( 'tutorial' === $surface ) {
			$data['title'] = __( 'Tutorials', 'yby-core' );
			$data['docs'] = get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => -1, 's' => 'tutorial', 'orderby' => 'title', 'order' => 'ASC' ) );
			return $data;
		}
		$id = absint( isset( $context['doc_id'] ) ? $context['doc_id'] : ( isset( $_GET['doc_id'] ) ? $_GET['doc_id'] : 0 ) );
		$post = $id ? get_post( $id ) : null;
		$allow_unpublished = ! empty( $context['allow_unpublished'] ) && $post && current_user_can( 'edit_post', $post->ID );
		if ( ! $post || $this->post_type() !== $post->post_type || ( 'publish' !== $post->post_status && ! $allow_unpublished ) ) {
			$fallback = get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => 1 ) );
			$post = $fallback ? $fallback[0] : null;
		}
		$data['post'] = $post;
		$data['title'] = $post ? get_the_title( $post ) : __( 'Document', 'yby-core' );
		$data['related'] = $post ? $this->related_docs( $post ) : array();
		$data['terms'] = $post ? wp_get_post_terms( $post->ID, $this->taxonomy() ) : array();
		return $data;
	}

	protected function related_docs( $post ) {
		$ids = get_post_meta( $post->ID, 'yby_docs_related_ids', true );
		$ids = is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : array();
		if ( $ids ) { return get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'post__in' => $ids, 'orderby' => 'post__in', 'numberposts' => 6 ) ); }
		$raw = get_post_meta( $post->ID, $this->related_meta_key(), true );
		$ids = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $entry ) {
				if ( is_numeric( $entry ) ) { $ids[] = absint( $entry ); continue; }
				$decoded = is_string( $entry ) ? json_decode( $entry, true ) : null;
				if ( ! is_array( $decoded ) || empty( $decoded['selectedDocs'] ) ) { continue; }
				foreach ( $decoded['selectedDocs'] as $selected ) {
					$value = isset( $selected['value'] ) ? $selected['value'] : 0;
					if ( is_numeric( $value ) ) { $ids[] = absint( $value ); }
				}
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( $ids ) { return get_posts( array( 'post_type' => $this->post_type(), 'post_status' => 'publish', 'post__in' => $ids, 'orderby' => 'post__in', 'numberposts' => 6 ) ); }
		$terms = wp_get_post_terms( $post->ID, 'doc_category', array( 'fields' => 'ids' ) );
		if ( ! $terms ) { return array(); }
		return get_posts( array(
			'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => 4,
			'post__not_in' => array( $post->ID ),
			'tax_query' => array( array( 'taxonomy' => $this->taxonomy(), 'field' => 'term_id', 'terms' => $terms ) ),
		) );
	}

	protected function render_search( $query = '' ) {
		$action = $this->canonical_render ? $this->docs_home_url() : home_url( '/' );
		echo '<form class="yby-docs-search-form" method="get" action="' . esc_url( $action ) . '">';
		if ( ! $this->canonical_render ) { echo '<input type="hidden" name="' . esc_attr( self::PREVIEW_VAR ) . '" value="home">'; }
		echo '<input class="yby-docs-search" type="search" name="q" value="' . esc_attr( $query ) . '" placeholder="' . esc_attr__( 'Search documentation', 'yby-core' ) . '" data-yby-docs-search>';
		echo '<button type="submit">' . esc_html__( 'Search', 'yby-core' ) . '</button></form>';
	}

	protected function render_doc_list( $docs ) {
		if ( ! $docs ) { echo '<div class="yby-docs-empty">' . esc_html__( 'No documentation matched this view.', 'yby-core' ) . '</div>'; return; }
		echo '<div class="yby-docs-list">';
		foreach ( $docs as $post ) {
			$url = $this->surface_url( 'document', array( 'doc_id' => $post->ID ), $post );
			echo '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( get_the_title( $post ) ) . '</strong><span>→</span></a>';
		}
		echo '</div>';
	}
	protected function document_navigation( $post, $terms ) {
		$all = get_terms( array( 'taxonomy' => $this->taxonomy(), 'hide_empty' => false, 'orderby' => 'name' ) );
		if ( is_wp_error( $all ) ) { $all = array(); }
		$terms = is_wp_error( $terms ) ? array() : $terms;
		$active = null; $depth = -1;
		foreach ( $terms as $term ) {
			$n = count( get_ancestors( $term->term_id, $this->taxonomy(), 'taxonomy' ) );
			if ( $n > $depth ) { $active = $term; $depth = $n; }
		}
		$ancestors = $active ? array_map( 'intval', get_ancestors( $active->term_id, $this->taxonomy(), 'taxonomy' ) ) : array();
		$siblings = get_posts( array(
			'post_type' => $this->post_type(), 'post_status' => 'publish', 'numberposts' => -1,
			'has_password' => false, 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'DESC' ),
			'tax_query' => $active ? array( array( 'taxonomy' => $this->taxonomy(), 'field' => 'term_id', 'terms' => $active->term_id, 'include_children' => false ) ) : array( array( 'taxonomy' => $this->taxonomy(), 'operator' => 'NOT EXISTS' ) ),
		) );
		return array( 'all' => $all, 'active' => $active, 'ancestors' => $ancestors, 'siblings' => $siblings );
	}

	protected function render_document_search( $navigation ) {
		$action = $this->canonical_render ? $this->docs_home_url() : home_url( '/' );
		echo '<section class="yby-docs-document-search" aria-label="' . esc_attr__( 'Search documentation', 'yby-core' ) . '"><form method="get" action="' . esc_url( $action ) . '">';
		if ( ! $this->canonical_render ) { echo '<input type="hidden" name="' . esc_attr( self::PREVIEW_VAR ) . '" value="home">'; }
		echo '<label class="yby-docs-search-field"><span aria-hidden="true">&#9906;</span><input type="search" name="q" aria-label="' . esc_attr__( 'Search documentation', 'yby-core' ) . '" placeholder="' . esc_attr__( 'Search...', 'yby-core' ) . '"></label><select name="docs_scope" aria-label="' . esc_attr__( 'Document category', 'yby-core' ) . '"><option value="">' . esc_html__( 'All Categories', 'yby-core' ) . '</option>';
		foreach ( $navigation['all'] as $term ) {
			echo '<option value="' . esc_attr( $term->slug ) . '">' . esc_html( str_repeat( '— ', count( get_ancestors( $term->term_id, $this->taxonomy(), 'taxonomy' ) ) ) . $term->name ) . '</option>';
		}
		echo '</select><button type="submit">' . esc_html__( 'Search', 'yby-core' ) . '</button></form></section>';
	}

	protected function render_document_tree( $navigation, $post, $parent = 0 ) {
		foreach ( $navigation['all'] as $term ) {
			if ( (int) $term->parent !== (int) $parent ) { continue; }
			$active = $navigation['active'] && (int) $term->term_id === (int) $navigation['active']->term_id;
			$open = $active || in_array( (int) $term->term_id, $navigation['ancestors'], true );
			$url = $this->surface_url( 'category', array( 'doc_category' => $term->slug ), $term );
			$children = array_filter( $navigation['all'], static function ( $child ) use ( $term ) { return (int) $child->parent === (int) $term->term_id; } );
			echo '<div class="yby-docs-tree-node">';
			echo '<a class="yby-docs-tree-category' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $term->name ) . '</a>';
			if ( $active ) { $this->render_sibling_links( $navigation['siblings'], $post ); }
			if ( $children ) {
				if ( $open ) { echo '<div class="yby-docs-tree-children">'; $this->render_document_tree( $navigation, $post, $term->term_id ); echo '</div>'; }
				else { echo '<details class="yby-docs-tree-children"><summary>' . esc_html__( 'Subcategories', 'yby-core' ) . '</summary>'; $this->render_document_tree( $navigation, $post, $term->term_id ); echo '</details>'; }
			}
			echo '</div>';
		}
	}

	protected function render_sibling_links( $siblings, $post ) {
		echo '<ul class="yby-docs-siblings">';
		foreach ( $siblings as $sibling ) {
			$current = (int) $sibling->ID === (int) $post->ID;
			echo '<li><a' . ( $current ? ' aria-current="page"' : '' ) . ' href="' . esc_url( $this->surface_url( 'document', array( 'doc_id' => $sibling->ID ), $sibling ) ) . '"><span aria-hidden="true">&#9636;</span>' . esc_html( get_the_title( $sibling ) ) . '</a></li>';
		}
		echo '</ul>';
	}

	protected function render_document_footer( $post, $siblings ) {
		$prev = null; $next = null;
		foreach ( $siblings as $index => $sibling ) {
			if ( (int) $sibling->ID !== (int) $post->ID ) { continue; }
			$prev = $siblings[ $index - 1 ] ?? null; $next = $siblings[ $index + 1 ] ?? null; break;
		}
		echo '<footer class="yby-docs-article-footer"><div class="yby-docs-share"><span>' . esc_html__( 'Share This Article:', 'yby-core' ) . '</span><button type="button" data-yby-docs-copy hidden>' . esc_html__( 'Copy link', 'yby-core' ) . '</button><button type="button" data-yby-docs-share hidden>' . esc_html__( 'Share', 'yby-core' ) . '</button></div>';
		if ( $this->legacy_byl_site() ) { echo '<p class="yby-docs-help"><a href="' . esc_url( 'mailto:support@beyourlover.com' ) . '">' . esc_html__( 'Still stuck? How can we help?', 'yby-core' ) . '</a></p>'; }
		echo '<nav class="yby-docs-prev-next" aria-label="' . esc_attr__( 'Adjacent documentation', 'yby-core' ) . '">';
		foreach ( array( 'previous' => $prev, 'next' => $next ) as $direction => $adjacent ) {
			if ( ! $adjacent ) { continue; }
			echo '<a class="yby-docs-' . esc_attr( $direction ) . '" href="' . esc_url( $this->surface_url( 'document', array( 'doc_id' => $adjacent->ID ), $adjacent ) ) . '"><span>' . esc_html( 'previous' === $direction ? '←' : '→' ) . '</span>' . esc_html( get_the_title( $adjacent ) ) . '</a>';
		}
		echo '</nav></footer>';
	}

	protected function render_home_search( $data ) {
		$action = $this->canonical_render ? $this->docs_home_url() : home_url( '/' );
		echo '<form class="yby-docs-home-search" method="get" action="' . esc_url( $action ) . '" role="search">';
		if ( ! $this->canonical_render ) { echo '<input type="hidden" name="' . esc_attr( self::PREVIEW_VAR ) . '" value="home">'; }
		if ( ! empty( $data['scope_term'] ) ) { echo '<input type="hidden" name="docs_scope" value="' . esc_attr( $data['scope_term']->slug ) . '">'; }
		echo '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg><input type="search" name="q" value="' . esc_attr( $data['query'] ) . '" placeholder="' . esc_attr__( 'Search documentation...', 'yby-core' ) . '" aria-label="' . esc_attr__( 'Search documentation', 'yby-core' ) . '"><button type="submit">' . esc_html__( 'Search', 'yby-core' ) . '</button></form>';
	}

	protected function render_home_activity( $posts ) {
		echo '<section class="yby-docs-home-activity" aria-labelledby="yby-docs-recent-heading"><h2 id="yby-docs-recent-heading">' . esc_html__( 'Recent activity', 'yby-core' ) . '</h2><div data-yby-docs-recent>';
		if ( ! $posts ) { echo '<div class="yby-docs-empty">' . esc_html__( 'No documentation matched this view.', 'yby-core' ) . '</div>'; }
		foreach ( $posts as $index => $post ) {
			$terms = wp_get_post_terms( $post->ID, $this->taxonomy() );
			$group = ! is_wp_error( $terms ) && $terms ? $terms[0] : null;
			echo '<article class="yby-docs-home-activity-row"' . ( $index >= 5 ? ' data-yby-docs-extra hidden' : '' ) . '><div class="yby-docs-home-article-info"><p class="yby-docs-home-article-category">';
			if ( $group ) {
				$parent = $group->parent ? get_term( $group->parent, $this->taxonomy() ) : null;
				$label = $parent && ! is_wp_error( $parent ) ? $parent->name . ' / ' . $group->name : $group->name;
				echo '<a href="' . esc_url( $this->surface_url( 'category', array( 'doc_category' => $group->slug ), $group ) ) . '">' . esc_html( $label ) . '</a>';
			} else { echo esc_html__( 'Uncategorized', 'yby-core' ); }
			echo '</p><a class="yby-docs-home-article-title" href="' . esc_url( $this->surface_url( 'document', array( 'doc_id' => $post->ID ), $post ) ) . '">' . esc_html( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) ) . '</a></div><time class="yby-docs-home-date" datetime="' . esc_attr( get_post_modified_time( 'Y-m-d', false, $post ) ) . '">' . esc_html( sprintf( __( 'Article updated %s', 'yby-core' ), get_post_modified_time( 'M j, Y', false, $post ) ) ) . '</time></article>';
		}
		echo '</div>';
		if ( count( $posts ) > 5 ) {
			echo '<button class="yby-docs-home-more" type="button" data-yby-docs-more data-more="' . esc_attr__( 'See more', 'yby-core' ) . '" data-less="' . esc_attr__( 'Show less', 'yby-core' ) . '" aria-expanded="false" hidden>' . esc_html__( 'See more', 'yby-core' ) . '</button><noscript><style>.yby-docs-preview-home [data-yby-docs-extra][hidden]{display:flex!important}</style></noscript>';
		}
		echo '</section>';
	}

	protected function render_surface( $surface, $data ) {
		if ( 'home' === $surface ) {
			$settings = $data['settings'];
			$headline = 'Help Center' === $data['title'] ? __( 'How can we help you?', 'yby-core' ) : $data['title'];
			echo '<section class="yby-docs-hero yby-docs-home-hero"><div class="yby-docs-home-hero-inner"><h1>' . esc_html( $headline ) . '</h1>';
			if ( ! empty( $settings['show_search'] ) ) { $this->render_home_search( $data ); }
			$caption = 'Find answers to common questions about orders, shipping, returns, and more.' === $data['description'] ? __( 'Find answers in our Help Center', 'yby-core' ) : $data['description'];
			echo '<p class="yby-docs-home-caption">' . esc_html( $caption ) . '</p></div></section>';
			echo '<div class="yby-docs-home-wrap">';
			if ( ! empty( $data['search_active'] ) ) {
				echo '<section class="yby-docs-home-results"><h2>' . esc_html__( 'Search results', 'yby-core' ) . '</h2><div class="yby-docs-home-results-meta"><span role="status">' . esc_html( sprintf( _n( '%d matching article', '%d matching articles', count( $data['docs'] ), 'yby-core' ), count( $data['docs'] ) ) ) . '</span><a href="' . esc_url( $this->surface_url( 'home' ) ) . '">' . esc_html__( 'Clear search', 'yby-core' ) . '</a></div>';
				$this->render_doc_list( $data['docs'] ); echo '</section>';
			}
			if ( ! $this->canonical_render ) { echo '<nav class="yby-docs-quick"><a href="' . esc_url( $this->preview_url( 'faq' ) ) . '">FAQ</a><a href="' . esc_url( $this->preview_url( 'tutorial' ) ) . '">Tutorials</a></nav>'; }
			if ( ! empty( $settings['show_categories'] ) ) {
				echo '<section class="yby-docs-grid yby-docs-home-grid" aria-label="' . esc_attr__( 'Browse categories', 'yby-core' ) . '">';
				foreach ( $data['categories'] as $term ) {
					$url = $this->surface_url( 'category', array( 'doc_category' => $term->slug ), $term );
					echo '<a class="yby-docs-card yby-docs-home-card" href="' . esc_url( $url ) . '"><strong>' . esc_html( $term->name ) . '</strong>';
					$parent = $term->parent ? get_term( $term->parent, $this->taxonomy() ) : null;
					if ( $parent && ! is_wp_error( $parent ) ) { echo '<small>' . esc_html( $parent->name ) . '</small>'; }
					echo '</a>';
				}
				echo '</section>';
			}
			if ( ! empty( $settings['show_recent'] ) ) { $this->render_home_activity( $data['recent'] ); }
			echo '</div>'; return;
		}
		if ( in_array( $surface, array( 'category', 'faq', 'tutorial' ), true ) ) {
			echo '<section class="yby-docs-content"><p class="yby-docs-eyebrow">' . esc_html( ucfirst( $surface ) ) . '</p><h1>' . esc_html( $data['title'] ) . '</h1>';
			if ( 'category' === $surface ) { $this->render_search( $data['query'] ); }
			$this->render_doc_list( $data['docs'] ); echo '</section>'; return;
		}
		$post = $data['post'];
		if ( ! $post ) { echo '<section class="yby-docs-content"><h1>' . esc_html__( 'Document unavailable', 'yby-core' ) . '</h1></section>'; return; }
		$settings = $data['settings'];
		$navigation = $this->document_navigation( $post, $data['terms'] );
		if ( ! empty( $settings['show_search'] ) ) { $this->render_document_search( $navigation ); }
		echo '<article class="yby-docs-document yby-docs-document-v2">';
		echo '<aside class="yby-docs-category-nav"><details open data-yby-docs-nav><summary>' . esc_html__( 'Browse documentation', 'yby-core' ) . '</summary><nav aria-label="' . esc_attr__( 'Documentation categories', 'yby-core' ) . '">';
		$this->render_document_tree( $navigation, $post );
		if ( ! $navigation['active'] && $navigation['siblings'] ) { echo '<strong class="yby-docs-tree-category">' . esc_html__( 'Uncategorized', 'yby-core' ) . '</strong>'; $this->render_sibling_links( $navigation['siblings'], $post ); }
		echo '</nav></details></aside><div class="yby-docs-article"><nav class="yby-docs-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'yby-core' ) . '"><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'yby-core' ) . '</a><span>›</span><a href="' . esc_url( $this->surface_url( 'home' ) ) . '">' . esc_html__( 'Documents', 'yby-core' ) . '</a>';
		if ( $navigation['active'] ) {
			$trail = array_reverse( $navigation['ancestors'] ); $trail[] = $navigation['active']->term_id;
			foreach ( $trail as $term_id ) {
				$term = get_term( $term_id, $this->taxonomy() );
				if ( ! $term || is_wp_error( $term ) ) { continue; }
				echo '<span>›</span><a href="' . esc_url( $this->surface_url( 'category', array( 'doc_category' => $term->slug ), $term ) ) . '">' . esc_html( $term->name ) . '</a>';
			}
		}
		echo '<span>›</span><span aria-current="page">' . esc_html( get_the_title( $post ) ) . '</span></nav>';
		$rendered_content = apply_filters( 'the_content', $post->post_content );
		$rendered_content = $this->resolve_asset_urls( $post, $rendered_content );
		$words = str_word_count( wp_strip_all_tags( $rendered_content ) );
		$minutes = max( 1, (int) ceil( $words / 220 ) );
		echo '<h1>' . esc_html( get_the_title( $post ) ) . '</h1><div class="yby-docs-reading"><span>' . esc_html( sprintf( _n( '%d min read', '%d min read', $minutes, 'yby-core' ), $minutes ) ) . '</span><button type="button" data-yby-docs-listen hidden>' . esc_html__( 'Listen', 'yby-core' ) . '</button><button type="button" data-yby-docs-copy hidden>' . esc_html__( 'Copy page', 'yby-core' ) . '</button><button type="button" data-yby-docs-print hidden>' . esc_html__( 'Print', 'yby-core' ) . '</button><span class="yby-docs-action-status" data-yby-docs-status role="status"></span></div>';
		if ( ! empty( $settings['show_toc'] ) ) { echo '<aside class="yby-docs-toc" data-yby-docs-toc><strong>' . esc_html__( 'Table of Contents', 'yby-core' ) . '</strong><ol></ol></aside>'; }
		echo '<div class="yby-docs-entry" data-yby-docs-entry>' . $rendered_content . '</div>';
		if ( ! empty( $settings['show_related'] ) && ! empty( $data['related'] ) ) { echo '<section class="yby-docs-related"><h2>' . esc_html__( 'Related Docs', 'yby-core' ) . '</h2>'; $this->render_doc_list( $data['related'] ); echo '</section>'; }
		$this->render_document_footer( $post, $navigation['siblings'] );
		echo '</div></article>';
	}

	protected function resolve_asset_urls( $post, $html ) {
		if ( ! $post instanceof WP_Post || false === stripos( $html, '<img' ) ) { return $html; }
		$credentials = get_option( 'advmo_credentials', array() );
		$domain = isset( $credentials['cloudflare_r2']['domain'] ) ? esc_url_raw( $credentials['cloudflare_r2']['domain'] ) : '';
		if ( ! $domain ) { return $html; }

		$file_map = array();
		if ( preg_match_all( '/<!--\s*wp:image\s+({.*?})\s*-->(.*?)<!--\s*\/wp:image\s*-->/is', $post->post_content, $blocks, PREG_SET_ORDER ) ) {
			foreach ( $blocks as $block ) {
				$config = json_decode( $block[1], true );
				$attachment_id = is_array( $config ) && isset( $config['id'] ) ? absint( $config['id'] ) : 0;
				if ( ! $attachment_id || ! get_post_meta( $attachment_id, 'advmo_offloaded', true ) ) { continue; }
				$path = trim( (string) get_post_meta( $attachment_id, 'advmo_path', true ), '/' );
				if ( '' === $path ) { continue; }

				$meta = wp_get_attachment_metadata( $attachment_id );
				$files = array();
				$attached_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
				if ( $attached_file ) { $files[] = wp_basename( $attached_file ); }
				if ( is_array( $meta ) ) {
					if ( ! empty( $meta['file'] ) ) { $files[] = wp_basename( $meta['file'] ); }
					if ( ! empty( $meta['original_image'] ) ) { $files[] = wp_basename( $meta['original_image'] ); }
					if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
						foreach ( $meta['sizes'] as $size ) { if ( ! empty( $size['file'] ) ) { $files[] = wp_basename( $size['file'] ); } }
					}
				}
				if ( preg_match_all( '/(?:src|data-src)=["\']([^"\']+)["\']/i', $block[2], $sources ) ) {
					foreach ( $sources[1] as $source ) { $files[] = wp_basename( (string) wp_parse_url( $source, PHP_URL_PATH ) ); }
				}
				foreach ( array_unique( array_filter( $files ) ) as $file ) {
					$file_map[ $file ] = rtrim( $domain, '/' ) . '/' . $path . '/' . rawurlencode( $file );
				}
			}
		}
		if ( ! $file_map ) { return $html; }

		return preg_replace_callback(
			'#https?://[^\s"\'<>]+/([^/\s"\'<>?,]+)(?:\?[^\s"\'<>]*)?#i',
			static function ( $match ) use ( $file_map ) {
				$file = rawurldecode( $match[1] );
				return isset( $file_map[ $file ] ) ? $file_map[ $file ] : $match[0];
			},
			$html
		);
	}

	protected function render_schema( $surface, $data ) {
		$schema = array( '@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $data['title'], 'url' => $this->preview_url( $surface ) );
		if ( 'document' === $surface && ! empty( $data['post'] ) ) {
			$schema['@type'] = 'TechArticle';
			$schema['headline'] = get_the_title( $data['post'] );
			$schema['dateModified'] = get_post_modified_time( DATE_W3C, true, $data['post'] );
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema ) . '</script>';
	}
}
