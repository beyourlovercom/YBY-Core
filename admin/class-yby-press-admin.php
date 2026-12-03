<?php
/**
 * Minimal, site-local Press page navigation. No content or frontend ownership.
 *
 * @package YBY_Core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class YBY_Press_Admin {
	const OPTION = 'yby_core_press_root_page_id';
	const SLUG = 'edit.php?post_type=page&yby_press=1';

	/** Register the optional native Pages submenu. */
	public static function add_admin_menu() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) ) { return; }
		add_pages_page( 'Press', 'Press', 'edit_pages', self::SLUG );
	}

	/** Return only existing, non-deleted pages the current user may edit. */
	public static function editable_pages() {
		return array_values( array_filter(
			get_pages( array(
				'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'hierarchical' => false,
				'sort_column' => 'menu_order,post_title',
			) ),
			static function ( $page ) { return 'trash' !== $page->post_status && current_user_can( 'edit_post', $page->ID ); }
		) );
	}

	/** Whether the current user may create native Pages. */
	public static function can_create() {
		$type = get_post_type_object( 'page' );
		return $type && current_user_can( $type->cap->edit_posts ) && current_user_can( $type->cap->create_posts );
	}

	/** Native page editor URL; a child request is explicitly nonce-scoped. */
	public static function new_page_url( $parent = 0 ) {
		$url = admin_url( 'post-new.php?post_type=page' );
		if ( ! $parent ) { return $url; }
		return add_query_arg( array(
			'yby_press_parent' => (int) $parent,
			'yby_press_nonce' => wp_create_nonce( 'yby_press_child_' . (int) $parent ),
		), $url );
	}

	/** Check the entire native ancestor chain, with cycle and permission guards. */
	public static function in_tree( $parent, $root, $pages ) {
		$seen = array();
		while ( $parent && isset( $pages[ $parent ] ) && ! isset( $seen[ $parent ] ) ) {
			if ( $parent === $root ) { return true; }
			$seen[ $parent ] = true;
			$parent = (int) $pages[ $parent ]->post_parent;
		}
		return false;
	}

	/** Only the native new-page screen may default the parent of its new auto-draft. */
	public static function prepare_child_editor() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! self::can_create() || 'page' !== ( $_GET['post_type'] ?? '' ) ) { return; }
		$raw = $_GET['yby_press_parent'] ?? null;
		$nonce = $_GET['yby_press_nonce'] ?? null;
		if ( ! is_string( $raw ) || ! ctype_digit( $raw ) || ! is_string( $nonce ) ) { return; }
		$parent = (int) $raw;
		if ( ! $parent || ! wp_verify_nonce( $nonce, 'yby_press_child_' . $parent ) ) { return; }
		$pages = array();
		foreach ( self::editable_pages() as $page ) { $pages[ (int) $page->ID ] = $page; }
		$root = (int) get_option( self::OPTION, 0 );
		if ( ! self::in_tree( $parent, $root, $pages ) ) { return; }
		add_filter( 'wp_insert_post_data', static function ( $data, $postarr, $unsanitized, $update ) use ( $parent ) {
			if ( ! $update && empty( $postarr['ID'] ) && 'page' === ( $data['post_type'] ?? '' ) && 'auto-draft' === ( $data['post_status'] ?? '' ) ) {
				$data['post_parent'] = $parent;
			}
			return $data;
		}, 10, 4 );
	}


	/** True only for an explicitly selected native Pages view. */
	public static function requested() {
		return 'page' === ( $_GET['post_type'] ?? '' ) && '1' === ( $_GET['yby_press'] ?? '' );
	}

	/** Read the entire native hierarchy; include trash for native recovery actions. */
	public static function scoped_pages() {
		$root = (int) get_option( self::OPTION, 0 );
		if ( ! $root ) { return array(); }
		static $cache = array();
		$key = get_current_blog_id() . ':' . get_current_user_id() . ':' . $root;
		if ( isset( $cache[ $key ] ) ) { return $cache[ $key ]; }
		$all = array();
		foreach ( get_pages( array(
			'post_status' => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash' ),
			'hierarchical' => false,
		) ) as $page ) { $all[ (int) $page->ID ] = $page; }
		$scope = array();
		foreach ( $all as $id => $page ) {
			if ( self::in_tree( $id, $root, $all ) && current_user_can( 'edit_post', $id ) ) { $scope[ $id ] = $page; }
		}
		return $cache[ $key ] = $scope;
	}

	/** Main native edit screen: hook only the requested Press view. */
	public static function load_view() {
		if ( ! self::requested() ) { return; }
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! current_user_can( 'edit_pages' ) ) { wp_die( 'Press is disabled or inaccessible.', '', array( 'response' => 403 ) ); }
		// Core Empty Trash targets every page of that status, not the filtered list.
		if ( isset( $_REQUEST['delete_all'] ) || isset( $_REQUEST['delete_all2'] ) ) { wp_die( 'Select the Press pages to delete instead of emptying the entire Pages trash.', '', array( 'response' => 400 ) ); }
		if ( isset( $_REQUEST['post'] ) || isset( $_REQUEST['ids'] ) ) {
			$ids = $_REQUEST['post'] ?? explode( ',', (string) $_REQUEST['ids'] );
			$scope = self::scoped_pages();
			foreach ( (array) $ids as $id ) {
				if ( ! is_scalar( $id ) || ! isset( $scope[ (int) $id ] ) ) { wp_die( 'Selection is outside this Press view.', '', array( 'response' => 403 ) ); }
			}
		}
		if ( isset( $_POST['yby_press_save'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Permission denied.', '', array( 'response' => 403 ) ); }
			check_admin_referer( 'yby_press_root_save' );
			$raw = $_POST['yby_press_root'] ?? null;
			$allowed = array();
			foreach ( self::editable_pages() as $page ) { $allowed[ (int) $page->ID ] = true; }
			if ( ! is_string( $raw ) || ! ctype_digit( $raw ) || ( '0' !== $raw && ! isset( $allowed[ (int) $raw ] ) ) ) { wp_die( 'Select an existing editable page.' ); }
			update_option( self::OPTION, (int) $raw, false );
			wp_safe_redirect( admin_url( self::SLUG ) );
			exit;
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_action( 'wp', array( __CLASS__, 'normalize_tree_root' ) );
		add_filter( 'views_edit-page', array( __CLASS__, 'views' ) );
		add_filter( 'wp_count_posts', array( __CLASS__, 'count_posts' ), 10, 3 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_field' ), 10, 2 );
		add_filter( 'submenu_file', array( __CLASS__, 'highlight_menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'root_controls' ) );
		add_action( 'admin_footer', array( __CLASS__, 'native_screen_links' ) );
		self::register_columns();
	}

	/** Keep existing bookmarks working; no alternate table is rendered. */
	public static function legacy_redirect() {
		global $pagenow;
		if ( 'edit.php' !== $pagenow || 'page' !== ( $_GET['post_type'] ?? '' ) || 'yby-press' !== ( $_GET['page'] ?? '' ) ) { return; }
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! current_user_can( 'edit_pages' ) ) { wp_die( 'Press is disabled or inaccessible.', '', array( 'response' => 403 ) ); }
		wp_safe_redirect( admin_url( self::SLUG ) );
		exit;
	}

	/** Restrict only the main native list query; never change global site queries. */
	public static function filter_query( $query ) {
		if ( ! $query->is_main_query() || 'page' !== $query->get( 'post_type' ) ) { return; }
		$ids = array_keys( self::scoped_pages() );
		$existing = $query->get( 'post__in' );
		if ( $existing ) { $ids = array_values( array_intersect( $ids, array_map( 'intval', (array) $existing ) ) ); }
		$query->set( 'post__in', $ids ?: array( 0 ) );
	}

	/** Present an explicitly associated nested root as the top of this view only. */
	public static function normalize_tree_root() {
		global $wp_query;
		if ( ! $wp_query || 'page' !== $wp_query->get( 'post_type' ) || 'menu_order title' !== $wp_query->get( 'orderby' ) ) { return; }
		$root = (int) get_option( self::OPTION, 0 );
		foreach ( $wp_query->posts as $index => $page ) {
			if ( is_object( $page ) && (int) $page->ID === $root && (int) $page->post_parent !== 0 ) {
				$copy = clone $page;
				$copy->post_parent = 0;
				$wp_query->posts[ $index ] = $copy;
				break;
			}
		}
	}

	/** Scoped native status counts (including pagination fallback). */
	public static function count_posts( $counts, $type, $perm = '' ) {
		if ( 'page' !== $type ) { return $counts; }
		$counts = (object) array_fill_keys( array_keys( (array) $counts ), 0 );
		foreach ( self::scoped_pages() as $page ) {
			$status = $page->post_status;
			$counts->$status = ( $counts->$status ?? 0 ) + 1;
		}
		return $counts;
	}

	/** Keep native status links, labels and counts, but scope their destinations. */
	public static function views( $views ) {
		// Core's Mine count is global; hide this redundant view rather than mislabel it.
		unset( $views['mine'] );
		foreach ( $views as $key => $html ) {
			$views[$key] = preg_replace_callback( '/href=(["\x27])([^"\x27]*)\1/', static function ( $m ) {
				$url = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
				return 'href=' . $m[1] . esc_url( add_query_arg( 'yby_press', '1', $url ) ) . $m[1];
			}, $html );
		}
		return $views;
	}

	/** Preserve scope on native GET search/filter/bulk forms. */
	public static function filter_field( $type, $which ) {
		if ( 'page' === $type && 'top' === $which ) { echo '<input type="hidden" name="yby_press" value="1">'; }
	}

	/** Highlight the Press submenu within native Pages. */
	public static function highlight_menu( $file ) { return self::SLUG; }

	/** Root selection only: native editor owns all actual page creation/editing. */
	public static function root_controls() {
		$root = (int) get_option( self::OPTION, 0 );
		$pages = self::editable_pages();
		$by_id = array();
		foreach ( $pages as $page ) { $by_id[ (int) $page->ID ] = $page; }
		echo '<div class="notice notice-info inline"><p><strong>Press</strong> ';
		if ( isset( $by_id[ $root ] ) ) {
			printf( '%s: %s', esc_html__( 'Root page', 'yby-core' ), esc_html( $by_id[ $root ]->post_title ) );
			if ( self::can_create() ) { printf( ' · <a href="%s">Add Child Page</a>', esc_url( self::new_page_url( $root ) ) ); }
		} else {
			echo esc_html__( 'No existing parent page is selected or accessible.', 'yby-core' );
			if ( self::can_create() && current_user_can( 'manage_options' ) ) { printf( ' · <a href="%s">Create Root Page</a>', esc_url( self::new_page_url() ) ); }
		}
		echo '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<details' . ( isset( $by_id[ $root ] ) ? '' : ' open' ) . '><summary style="cursor:pointer">Select or change root page</summary><form method="post" action="' . esc_url( admin_url( self::SLUG ) ) . '"><p>';
			wp_nonce_field( 'yby_press_root_save' );
			echo '<label for="yby-press-root">Existing parent page </label><select id="yby-press-root" name="yby_press_root"><option value="0">Not selected</option>';
			foreach ( $pages as $page ) { printf( '<option value="%d"%s>%s (#%d)</option>', $page->ID, selected( $root, $page->ID, false ), esc_html( $page->post_title ), $page->ID ); }
			echo '</select> ';
			submit_button( __( 'Save', 'yby-core' ), 'secondary', 'yby_press_save', false );
			echo '</p></form></details>';
		}
		echo '</div>';
	}

	/** Native link adaptation only; no replacement table or Quick Edit script. */
	public static function native_screen_links() {
		$root = (int) get_option( self::OPTION, 0 );
		$editable = array();
		foreach ( self::editable_pages() as $page ) { $editable[ (int) $page->ID ] = true; }
		$child_url = isset( $editable[$root] ) && self::can_create() ? self::new_page_url( $root ) : '';
		?>
		<script>
		(function(){
			const heading=document.querySelector('.wrap > h1.wp-heading-inline');
			if(heading) heading.textContent='Press';
			const add=document.querySelector('.wrap > .page-title-action');
			const child=<?php echo wp_json_encode( $child_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
			if(add && child){add.href=child;add.textContent='Add Child Page';}
			const form=document.getElementById('posts-filter');
			if(form && !form.querySelector('[name="yby_press"]')){
				const input=document.createElement('input');input.type='hidden';input.name='yby_press';input.value='1';form.appendChild(input);
			}
			document.querySelectorAll('#posts-filter [name="delete_all"],#posts-filter [name="delete_all2"]').forEach(el=>el.remove());
			document.querySelectorAll('#posts-filter a,.subsubsub a,#message a').forEach(a=>{
				const u=new URL(a.href,location.href);
				if(u.origin===location.origin && u.pathname===location.pathname && u.searchParams.get('post_type')==='page'){
					u.searchParams.set('yby_press','1');a.href=u.href;
				}
			});
		})();
		</script>
		<?php
	}

	/** Native Screen Options columns, including the core inline-save AJAX row. */
	public static function register_columns() {
		add_filter( 'manage_page_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_pages_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
	}

	/** Match native AJAX row rendering to the originating Press screen. */
	public static function ajax_columns() {
		if ( ! YBY_Module_Registry::is_enabled( 'press' ) || ! wp_doing_ajax() || 'inline-save' !== ( $_POST['action'] ?? '' ) || 'page' !== ( $_POST['post_type'] ?? '' ) ) { return; }
		$ref = wp_get_referer();
		$args = array();
		parse_str( (string) wp_parse_url( $ref ?: '', PHP_URL_QUERY ), $args );
		if ( 'page' === ( $args['post_type'] ?? '' ) && '1' === ( $args['yby_press'] ?? '' ) ) { self::register_columns(); }
	}

	public static function columns( $columns ) {
		$columns['yby_press_url'] = 'URL';
		$columns['yby_press_views'] = 'Views';
		$columns['yby_press_status'] = 'Status';
		return $columns;
	}

	/** No tracking: only an existing site provider may supply a real count. */
	public static function page_views( $id ) {
		$value = apply_filters( 'andy_core_press_page_views', null, (int) $id );
		return is_numeric( $value ) && (float) $value >= 0 && floor( (float) $value ) === (float) $value ? number_format_i18n( (float) $value ) : '—';
	}

	public static function column_value( $column, $id ) {
		if ( 'yby_press_url' === $column ) {
			$link = 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
			echo $link ? '<a style="overflow-wrap:anywhere" href="' . esc_url( $link ) . '">' . esc_html( $link ) . '</a>' : '—';
		} elseif ( 'yby_press_views' === $column ) {
			echo esc_html( self::page_views( $id ) );
		} elseif ( 'yby_press_status' === $column ) {
			$status = get_post_status( $id );
			$obj = get_post_status_object( $status );
			echo esc_html( $obj ? $obj->label : $status );
		}
	}

	public static function row_actions( $actions, $page ) {
		if ( 'trash' !== $page->post_status && self::can_create() && current_user_can( 'edit_post', $page->ID ) && isset( self::scoped_pages()[ (int) $page->ID ] ) ) {
			$actions['yby_press_child'] = '<a href="' . esc_url( self::new_page_url( $page->ID ) ) . '">Add Child</a>';
		}
		return $actions;
	}
}
