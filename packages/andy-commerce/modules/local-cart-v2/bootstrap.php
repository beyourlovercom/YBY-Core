<?php
declare(strict_types=1);
if (!defined('ABSPATH')) { exit; }

/**
 * BYL Cart V2 — Andy Commerce release candidate; reused Shoptimizer adapter.
 * Upstream: main eb9f945f4b2b64c2de2e99c9085851512c7db749.
 * Off by default; Local and WWW use independent activation options.
 * Old Dev, unrelated sites, and Checkout remain excluded.
 * Native Woo Store API remains the only cart mutation/totals authority.
 */
/** Select an explicit, site-local activation option; never inherit Local activation on WWW. */
function byl_cart_v2_activation_option(string $host, string $environment): ?string {
    if ($host === 'local.beyourlover.com' && $environment === 'staging') return Andy_Commerce_Local_Cart_Provider::OPTION;
    if ($host === 'www.beyourlover.com' && $environment === 'production') return Andy_Commerce_Local_Cart_Provider::WWW_OPTION;
    return null;
}
function byl_local_cart_v2_runtime_enabled(): bool {
    if (!function_exists('WC') || !WC() || is_admin()) return false;
    $option = byl_cart_v2_activation_option((string) wp_parse_url(home_url('/'), PHP_URL_HOST), wp_get_environment_type());
    if ($option === null || get_stylesheet() !== 'shoptimizer-child-theme'
        || get_option($option, 'no') !== 'yes') return false;
    if (function_exists('is_checkout') && is_checkout()) return false;
    if (isset($_GET['byl_native_cart'])) return false;
    foreach (['add-to-cart','remove_item','undo_item','wc-ajax','rest_route'] as $key) {
        if (isset($_GET[$key])) return false;
    }
    return is_file(__DIR__.'/cart-page.php') &&
           is_file(__DIR__.'/assets/cart-drawer.css') &&
           is_file(__DIR__.'/assets/cart-drawer.js');
}
function byl_local_cart_v2_preview_enabled(): bool {
    return false;
}
function byl_local_cart_v2_is_direct(): bool {
    return !empty($GLOBALS['byl_local_cart_v2_direct']);
}
function byl_cart_v2_is_cart_route(): bool {
    if (!function_exists('wc_get_page_id')) return false;
    $id = (int) wc_get_page_id('cart');
    return $id > 0 && is_page($id);
}
/** Public page configuration contains no per-session data or REST nonces. */
function byl_cart_v2_public_config(string $cart_url): array {
    return ['lazyDrawer'=>true,'cartUrl'=>$cart_url,
        'fragmentUrl'=>add_query_arg('byl_cart_drawer_fragment','1',$cart_url)];
}

/** Project only fields needed by the existing V2 UI. No raw address, customer
 * record, cart token, session cookie, arbitrary extensions or provider data. */
function byl_local_cart_v2_project(array $cart): ?array {
    // Woo's in-process Store API schema emits stdClass totals; JSON clients
    // receive the same fields as an object. Normalize only that known shape.
    if (!isset($cart['items'], $cart['totals']) || !is_array($cart['items'])) return null;
    if ($cart['totals'] instanceof stdClass) $cart['totals'] = get_object_vars($cart['totals']);
    if (!is_array($cart['totals'])) return null;
    foreach (['currency_code','currency_minor_unit','total_items','total_discount','total_shipping','total_price'] as $required) {
        if (!isset($cart['totals'][$required]) || !is_scalar($cart['totals'][$required])) return null;
    }
    $keys = static fn(array $data, array $names): array => array_intersect_key($data, array_flip($names));
    $items = [];
    foreach ($cart['items'] as $item) {
        if (!is_array($item) || !isset($item['key'], $item['name'], $item['quantity'])) return null;
        $row = $keys($item, ['key','id','name','quantity','permalink','quantity_limits','variation','images','prices','totals']);
        // The in-process Store API emits image schema entries as stdClass,
        // whereas the HTTP JSON response exposes ordinary objects to JavaScript.
        $row['images'] = array_values(array_map(static function ($x) use ($keys): array {
            if ($x instanceof stdClass) $x = get_object_vars($x);
            return is_array($x) ? $keys($x, ['src','thumbnail']) : [];
        }, (array)($item['images'] ?? [])));
        $row['prices'] = $keys((array)($item['prices'] ?? []), ['price','regular_price','currency_code','currency_minor_unit']);
        $row['totals'] = $keys((array)($item['totals'] ?? []), ['line_total']);
        $row['variation'] = array_values(array_map(static fn($x) => is_array($x) ? $keys($x,['value']) : [], (array)($item['variation'] ?? [])));
        $row['quantity_limits'] = $keys((array)($item['quantity_limits'] ?? []), ['minimum','maximum','multiple_of','editable']);
        $items[] = $row;
    }
    $a = (array)($cart['shipping_address'] ?? []);
    $str = static fn(string $k): string => is_string($a[$k] ?? null) ? trim($a[$k]) : '';
    $confirmed = (bool)preg_match('/^[A-Z]{2}$/iD', $str('country')) &&
        (strlen($str('postcode')) >= 3 || (strlen($str('city')) >= 2 && strlen($str('address_1')) >= 3));
    $packs = [];
    foreach ((array)($cart['shipping_rates'] ?? []) as $pack) {
        if (!is_array($pack)) continue;
        $rates = [];
        foreach ((array)($pack['shipping_rates'] ?? []) as $rate) if (is_array($rate)) $rates[] = $keys($rate,['rate_id','selected']);
        $packs[] = ['shipping_rates'=>$rates];
    }
    return [
        'items'=>$items,
        'totals'=>$keys($cart['totals'], ['currency_code','currency_minor_unit','total_items','total_discount','total_shipping','total_fees','total_tax','total_price']),
        'coupons'=>array_values(array_map(static fn($x) => is_array($x) ? $keys($x,['code']) : [], (array)($cart['coupons'] ?? []))),
        'shipping_rates'=>$packs,
        'has_calculated_shipping'=>($cart['has_calculated_shipping'] ?? false) === true,
        'byl_initial_destination_confirmed'=>$confirmed,
    ];
}

add_action('wp', static function (): void {
    if (!byl_local_cart_v2_runtime_enabled()) return;
    // Only the actual Cart route is personalized. Ordinary pages now carry
    // a public launcher and no Cart session markup or nonces.
    if (byl_cart_v2_is_cart_route()) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0', true);
    }
    // The existing parent option controls its header cart link and old drawer.
    // Change only this request, not global theme settings.
    add_filter('theme_mod_shoptimizer_layout_woocommerce_enable_sidebar_cart', '__return_false', PHP_INT_MAX);
    remove_action('shoptimizer_before_site', 'shoptimizer_header_cart_drawer', 5);
    remove_action('hfe_header', 'shoptimizer_header_cart_drawer', 5);
}, 5);

add_filter('template_include', static function (string $template): string {
    if (!byl_local_cart_v2_runtime_enabled() || !function_exists('wc_get_page_id')) return $template;
    // The configured Cart page is the sole direct route. Do not rely on a
    // cached Woo block/shortcode conditional to select the page template.
    if (!byl_cart_v2_is_cart_route()) return $template;
    $fragment = isset($_GET['byl_cart_drawer_fragment'])
        && $_GET['byl_cart_drawer_fragment'] === '1'
        && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        && ($_SERVER['HTTP_X_BYL_CART_FRAGMENT'] ?? '') === '1';
    // Local authenticated administrator diagnostics only; no session data in headers.
    $timing_start = microtime(true);
    // Preserve the known existing child-theme bundle rule from woocommerce_before_cart.
    // Do not call the old entire cart shortcode or duplicate its presentation.
    $notices = '';
    if (function_exists('apply_bundle_discount_logic') && has_action('woocommerce_before_cart','apply_bundle_discount_logic')) {
        ob_start();
        try { apply_bundle_discount_logic(); } finally { $notices = (string)ob_get_clean(); }
    }
    // A server-side snapshot is a latency optimization, not a condition for
    // selecting the Cart template. On a failed/invalid snapshot the existing
    // client performs one genuine Store API GET and keeps Checkout disabled
    // until Woo confirms the cart. The explicit native fallback stays available.
    $seed = null;
    $timing_seed_start = microtime(true);
    try {
        $response = rest_do_request(new WP_REST_Request('GET','/wc/store/v1/cart'));
        if (!is_wp_error($response) && $response->get_status() === 200) {
            $raw = $response->get_data();
            $seed = is_array($raw) ? byl_local_cart_v2_project($raw) : null;
        }
    } catch (Throwable $e) {
        // No fabricated seed or amounts; use the normal browser API path.
        $seed = null;
    }
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    nocache_headers();
    header('Cache-Control: private, no-store, max-age=0', true);
    if (wp_parse_url(home_url('/'), PHP_URL_HOST) === 'local.beyourlover.com'
        && wp_get_environment_type() === 'staging' && current_user_can('manage_options') && !headers_sent()) {
        $timing_request = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $timing_start);
        header(sprintf('Server-Timing: byl-wp;dur=%.2F, byl-bundle;dur=%.2F, byl-seed;dur=%.2F',
            max(0, ($timing_start - $timing_request) * 1000),
            max(0, ($timing_seed_start - $timing_start) * 1000),
            max(0, (microtime(true) - $timing_seed_start) * 1000)), false);
    }
    $GLOBALS['byl_local_cart_v2_seed'] = $seed;
    $GLOBALS['byl_local_cart_v2_notices'] = $notices;
    if ($fragment) {
        // Use the ordinary Cart route after WordPress/plugin routing and
        // access checks. No external API or separate session authority.
        // Never allow the personalized fragment into shared HTML caches.
        header('Cache-Control: private, no-store, max-age=0', true);
        header('Vary: Cookie', false);
        header('X-Robots-Tag: noindex, nofollow', true);
        ob_start();
        try { byl_local_cart_v2_render(); } finally { $html = (string) ob_get_clean(); }
        wp_send_json(['html'=>$html,'config'=>byl_cart_v2_private_config(false)]);
    }
    $GLOBALS['byl_local_cart_v2_direct'] = true;
    return __DIR__.'/cart-page.php';
}, 99);

/** Private configuration is generated only for the uncached Cart response. */
function byl_cart_v2_private_config(bool $direct): array {
    return [
        'cartApi' => esc_url_raw(rest_url('wc/store/v1/cart')),
        'nonce' => wp_create_nonce('wc_store_api'),
        'restNonce' => wp_create_nonce('wp_rest'),
        'directPage' => $direct,
        'initialCart' => $GLOBALS['byl_local_cart_v2_seed'] ?? null,
        'nativeCartUrl' => add_query_arg('byl_native_cart','1',wc_get_cart_url()),
        'shopUrl' => wc_get_page_permalink('shop'),
        'cartUrl' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
        'checkoutUrl' => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/'),
        'giftEnabled' => false,
        // Marketing/notification policy cannot be enabled via request parameters or JS.
        // The owner must separately approve an Andy Commerce-backed config contract.
        'marketingEnabled' => false,
        // M4 approved Dev-only canary. Independent of all promotional
        // campaigns and bounded by a server-side expiring v1-fingerprint gate.
        'shippingProgressEnabled' => false,
        // Site-level, low-frequency copy is owned by Andy Commerce Settings.
        // The Cart only consumes sanitized data; never changes Woo totals.
        'cartSubtotalNotice' => class_exists('Andy_Commerce_Cart_Notice_Settings')
            ? Andy_Commerce_Cart_Notice_Settings::get()
            : ['enabled'=>true,
               'text'=>'Please check shipping costs, import duties and local taxes for your country or region. Final charges depend on your delivery address.'],
    ];
}
add_action('wp_enqueue_scripts', static function (): void {
    if (!byl_local_cart_v2_runtime_enabled()) { return; }
    $dir = __DIR__;
    $uri = rtrim(plugin_dir_url(__FILE__), '/');
    wp_enqueue_style('byl-v3-cart-drawer', $uri.'/assets/cart-drawer.css', [], (string) filemtime($dir.'/assets/cart-drawer.css'));
    wp_enqueue_script('byl-v3-cart-drawer', $uri.'/assets/cart-drawer.js', [],
        (string) filemtime($dir.'/assets/cart-drawer.js'), true);
    $config = byl_local_cart_v2_is_direct()
        ? byl_cart_v2_private_config(true)
        : byl_cart_v2_public_config(wc_get_cart_url());
    wp_localize_script('byl-v3-cart-drawer', 'BYLCartDrawerPreview', $config);
    wp_script_add_data('byl-v3-cart-drawer', 'strategy', 'defer');
}, 30);

// The direct template has no classic cart form, shipping calculator, or
// native quantity inputs. Dequeue only their own explicitly queued assets;
// retain registrations so another genuine dependency can still load them.
// Do not remove coupon extension scripts, Woo core, fragments or tracking.
add_action('wp_enqueue_scripts', static function (): void {
    if (!byl_local_cart_v2_runtime_enabled() || !byl_local_cart_v2_is_direct()) return;
    foreach (['wc-cart','wc-country-select','wc-address-i18n','selectWoo','shoptimizer-quantity'] as $handle) {
        wp_dequeue_script($handle);
    }
    wp_dequeue_style('select2');
}, PHP_INT_MAX);

/**
 * D3.4 / D6 recommendation source:
 * 1. last three eligible products in Woo's first-party session-view cookie;
 * 2. fill remaining slots using verified Woo 30-day completed/processing unit sales.
 * Never use Woo's lifetime 'popularity' ranking for a 30-day claim.
 */
function byl_local_cart_v2_recent_ids(string $cookie): array {
    $ids = [];
    foreach (explode('|', $cookie) as $raw) {
        // Strict positive integer IDs; avoid user-supplied SQL/string input.
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $raw)) { continue; }
        $id = (int) $raw;
        if ($id > 0) { $ids = array_values(array_diff($ids, [$id])); $ids[] = $id; }
    }
    return array_slice(array_reverse($ids), 0, 15);
}

function byl_local_cart_v2_eligible_product(int $id): ?WC_Product {
    if ($id <= 0 || !function_exists('wc_get_product')) { return null; }
    $product = wc_get_product($id);
    if (!$product instanceof WC_Product || !in_array($product->get_type(), ['simple', 'variable'], true)
        || $product->get_status() !== 'publish' || !$product->is_purchasable()
        || !$product->is_in_stock() || $product->is_virtual()
        || $product->get_catalog_visibility() === 'hidden') { return null; }
    // The existing BYL gift policy reserves its dynamically resolved product for
    // automatic gift handling. Its manual-add validation is stricter than
    // is_purchasable(). Do not advertise a direct CTA for that reserved product,
    // invoke mutation validation during rendering, or override the gift policy.
    if (function_exists('byl_bf_random_gift_product_id')
        && (int) byl_bf_random_gift_product_id() === $id) { return null; }
    return $product;
}

function byl_local_cart_v2_monthly_best_seller_ids(): array {
    global $wpdb;
    if (!isset($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_col')) { return []; }
    // Woo Analytics order/product lookups are read-only. No cached writes or
    // customer/order PII is fetched; only product IDs + unit counts aggregated.
    $cached = get_transient('byl_local_cart_v2_monthly_product_ids');
    if (is_array($cached)) return array_values(array_filter(array_map('intval',$cached)));
    $lookup = $wpdb->prefix.'wc_order_product_lookup';
    $stats = $wpdb->prefix.'wc_order_stats';
    $cutoff = wp_date('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
    $sql = $wpdb->prepare(
        "SELECT item.product_id
         FROM {$lookup} AS item
         INNER JOIN {$stats} AS orders ON orders.order_id = item.order_id
         WHERE item.date_created >= %s
           AND orders.status IN ('wc-processing','wc-completed')
         GROUP BY item.product_id
         HAVING SUM(item.product_qty) > 0
         ORDER BY SUM(item.product_qty) DESC, item.product_id ASC
         LIMIT 50",
        $cutoff
    );
    $ids = $wpdb->get_col($sql);
    $ids = is_array($ids) ? array_values(array_filter(array_map('intval', $ids))) : [];
    if (!$wpdb->last_error) set_transient('byl_local_cart_v2_monthly_product_ids',$ids,HOUR_IN_SECONDS);
    return $ids;
}

function byl_local_cart_v2_recommendations(int $limit = 3): array {
    $limit = max(1, min($limit, 4));
    $recent = isset($_COOKIE['woocommerce_recently_viewed']) && is_string($_COOKIE['woocommerce_recently_viewed'])
        ? byl_local_cart_v2_recent_ids(wp_unslash($_COOKIE['woocommerce_recently_viewed']))
        : [];
    $result = [];
    $seen = [];
    foreach ($recent as $id) {
        $product = byl_local_cart_v2_eligible_product((int) $id);
        if (!$product) { continue; }
        $result[] = $product;
        $seen[$id] = true;
        if (count($result) >= $limit) { return $result; }
    }
    // A short history is filled by 30-day best sellers, never duplicate IDs.
    foreach (byl_local_cart_v2_monthly_best_seller_ids() as $id) {
        if (isset($seen[$id])) { continue; }
        $product = byl_local_cart_v2_eligible_product((int) $id);
        if (!$product) { continue; }
        $result[] = $product;
        $seen[$id] = true;
        if (count($result) >= $limit) { return $result; }
    }
    // A store may have fewer than three paid 30-day sellers (Dev currently
    // has one). Fill remaining positions with eligible catalog picks, ordered
    // by newest publish date; these are not claimed to have 30-day sales.
    if (function_exists('wc_get_products')) {
        $catalog = wc_get_products([
            'status' => 'publish', 'type' => ['simple', 'variable'],
            'limit' => 48, 'orderby' => 'date', 'order' => 'DESC',
        ]);
        if (is_array($catalog)) {
            foreach ($catalog as $candidate) {
                if (!$candidate instanceof WC_Product) { continue; }
                $id = (int) $candidate->get_id();
                if (isset($seen[$id])) { continue; }
                $product = byl_local_cart_v2_eligible_product($id);
                if (!$product) { continue; }
                $result[] = $product;
                $seen[$id] = true;
                if (count($result) >= $limit) { break; }
            }
        }
    }
    return $result;
}

/** Woo tracks this cookie only when its Recently Viewed widget is active.
 * On Dev product pages we complete the same session-only flow, without a new
 * plugin, database writes, persistent IDs, external services or WWW changes.
 */
add_action('template_redirect', static function (): void {
    if (!byl_local_cart_v2_runtime_enabled()) { return; }
    // Recommendations use session-view cookies. Never share personalized
    // Dev Drawer HTML through a guest full-page cache.
    if (!function_exists('wc_setcookie') || !is_singular('product')) { return; }
    if (is_active_widget(false, false, 'woocommerce_recently_viewed_products', true)) { return; }
    $id = (int) get_queried_object_id();
    if ($id <= 0) { return; }
    $cookie = isset($_COOKIE['woocommerce_recently_viewed']) && is_string($_COOKIE['woocommerce_recently_viewed'])
        ? wp_unslash($_COOKIE['woocommerce_recently_viewed']) : '';
    $newest = byl_local_cart_v2_recent_ids($cookie);
    $list = array_reverse(array_values(array_diff($newest, [$id])));
    $list[] = $id;
    $list = array_slice($list, -15);
    wc_setcookie('woocommerce_recently_viewed', implode('|', $list));
}, 25);

/**
 * Marketing Slots V1 — structural reservation only. Promotion policy/config
 * belongs to Andy Commerce in a separate gated phase. No WP option, coupon,
 * gift line, third-party ad script, remote image or visitor parameter can
 * activate this slot. A blank/inactive slot takes zero vertical space.
 */
function byl_local_cart_v2_marketing_slots_enabled(): bool {
    return false;
}

function byl_local_cart_v2_render(): void {
    if (!byl_local_cart_v2_runtime_enabled()) { return; }
    $recommendations = byl_local_cart_v2_recommendations();
    ?>
    <div id="byl-cart-drawer-v2" class="byl-drawer" data-byl-cart-drawer hidden>
      <button class="byl-drawer__scrim" data-drawer-close type="button" aria-label="Close cart"></button>
      <section class="byl-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="byl-drawer-title" tabindex="-1">
        <aside class="byl-drawer__aside" aria-label="Recommended products">
          <div class="byl-drawer__aside-inner">
            <h2>You might also like</h2>
            <p>Recently viewed and thoughtfully selected picks</p>
            <div class="byl-drawer__recommendations" data-drawer-recommendations>
              <?php foreach ($recommendations as $product): ?>
                <article class="byl-drawer__rec" data-product-id="<?php echo esc_attr((string)$product->get_id()); ?>">
                  <a href="<?php echo esc_url(get_permalink($product->get_id())); ?>" class="byl-drawer__rec-image">
                    <img src="<?php echo esc_url((wp_get_attachment_image_url($product->get_image_id(),'woocommerce_thumbnail') ?: wc_placeholder_img_src())); ?>" alt="" loading="lazy">
                  </a>
                  <div class="byl-drawer__rec-info">
                    <a href="<?php echo esc_url(get_permalink($product->get_id())); ?>"><?php echo esc_html($product->get_name()); ?></a>
                    <span><?php echo wp_kses_post($product->get_price_html()); ?></span>
                  </div>
                  <?php if ($product->is_type('simple')): ?>
                    <button type="button" class="byl-drawer__rec-add" data-drawer-add="<?php echo esc_attr((string)$product->get_id()); ?>">Add to cart</button>
                  <?php else: ?>
                    <a class="byl-drawer__rec-add" href="<?php echo esc_url(get_permalink($product->get_id())); ?>">View options</a>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
            <a class="byl-drawer__rec-browse" href="<?php echo esc_url(home_url('/shop/')); ?>">Explore best sellers →</a>
          </div>
        </aside>
        <div class="byl-drawer__cart">
          <div class="byl-drawer__scroll" data-drawer-scroll>
          <header class="byl-drawer__header">
            <h2 id="byl-drawer-title">Your Cart <span data-drawer-count></span></h2>
            <button class="byl-drawer__close" data-drawer-close type="button" aria-label="Close shopping cart">×</button>
            <nav class="byl-drawer__steps" aria-label="Checkout progress">
              <span class="byl-drawer__step is-active" aria-current="step">
                <span class="byl-drawer__step-icon">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 8h14l1 12H4L5 8Z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/></svg>
                </span>
                <span class="byl-drawer__step-label">Cart</span>
              </span>
              <span class="byl-drawer__step">
                <span class="byl-drawer__step-icon">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h11v11H3z"/><path d="M14 10h4l3 3v4h-7"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="17.5" cy="18" r="1.5"/></svg>
                </span>
                <span class="byl-drawer__step-label">Shipping</span>
              </span>
              <span class="byl-drawer__step">
                <span class="byl-drawer__step-icon">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/></svg>
                </span>
                <span class="byl-drawer__step-label">Payment</span>
              </span>
            </nav>
          </header>
            <?php if (byl_local_cart_v2_is_direct() && !empty($GLOBALS['byl_local_cart_v2_notices'])) echo wp_kses_post($GLOBALS['byl_local_cart_v2_notices']); ?>
            <div class="byl-drawer__feedback" data-drawer-feedback role="status" aria-live="polite"></div>
            <p data-byl-cart-fallback hidden><a href="<?php echo esc_url(add_query_arg('byl_native_cart','1',wc_get_cart_url())); ?>">Use standard cart</a></p>
            <div class="byl-drawer__delivery" data-drawer-delivery hidden></div>
            <?php // M5 shipping progress remains hidden unless a separately approved server policy enables it. ?>
            <div class="byl-drawer__m5-progress" data-drawer-m5-progress role="status" aria-live="polite" hidden></div>
            <section class="byl-drawer__empty" data-drawer-empty hidden>
              <div class="byl-drawer__empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="9" cy="20" r="1.5"/><circle cx="19" cy="20" r="1.5"/><path d="M2 3h2l3 13h13l2-9H5"/></svg></div>
              <h3>Your cart is empty</h3>
              <p>Explore our best sellers and find something for you.</p>
              <a class="byl-drawer__browse" href="<?php echo esc_url(home_url('/shop/')); ?>">SHOP BEST SELLERS</a>
            </section>
            <div class="byl-drawer__items" data-drawer-items></div>
            <section class="byl-drawer__mobile-recs">
              <h3>You might enjoy</h3>
              <div data-drawer-mobile-recs></div>
            </section>
            <?php // Campaign and service reminder slots are inactive by default and produce no rendered ad or claim. ?>
            <section class="byl-drawer__marketing" data-drawer-marketing-slots aria-label="Cart promotions" hidden>
              <div class="byl-drawer__marketing-banner" data-drawer-marketing-banner hidden></div>
              <div class="byl-drawer__marketing-note" data-drawer-marketing-note hidden></div>
            </section>
            <section class="byl-drawer__coupon" data-drawer-coupon-section hidden>
              <form data-drawer-coupon-form>
                <label for="byl-drawer-coupon-code">Promo / coupon code</label>
                <div><input id="byl-drawer-coupon-code" name="coupon_code" autocomplete="off" placeholder="Enter coupon code"><button type="submit">APPLY</button></div>
              </form>
              <div data-drawer-active-coupons></div>
            </section>
            <div class="byl-drawer__totals" data-drawer-totals hidden></div>
            <section class="byl-drawer__legal-payment" data-drawer-legal-payment aria-label="Purchase terms and payment options" hidden>
            <?php
            $byl_terms_url = function_exists('wc_get_page_permalink')
                ? (string) wc_get_page_permalink('terms') : '';
            if (!$byl_terms_url) { $byl_terms_url = home_url('/terms-and-conditions/'); }
            // Use existing WooPayments checkout card logos, not invented brands
            // or new external requests. PayPal is omitted unless verified active.
            $byl_payment_logos = [
                ['visa.svg', 'Visa'], ['mastercard.svg', 'Mastercard'],
                ['amex.svg', 'American Express'], ['discover.svg', 'Discover'],
                ['apple-pay.svg', 'Apple Pay'], ['google-pay.svg', 'Google Pay'],
            ];
            ?>
            <p class="byl-drawer__terms">By clicking Secure Checkout, you agree to the
              <a href="<?php echo esc_url($byl_terms_url); ?>" target="_blank" rel="noopener noreferrer">Terms and Conditions</a> of purchase.
            </p>
            <div class="byl-drawer__payment-methods" role="group" aria-label="Payment options are confirmed at checkout">
              <?php foreach ($byl_payment_logos as [$byl_logo, $byl_alt]): ?>
                <?php if (is_file(WP_PLUGIN_DIR.'/woocommerce-payments/assets/images/cards/'.$byl_logo)): ?>
                <img src="<?php echo esc_url(plugins_url('woocommerce-payments/assets/images/cards/'.$byl_logo)); ?>"
                     alt="<?php echo esc_attr($byl_alt); ?>" loading="lazy" decoding="async">
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
            </section>
          </div>
          <footer class="byl-drawer__footer" data-drawer-footer hidden>
            <div class="byl-drawer__total"><strong>Order total</strong><strong data-drawer-footer-total></strong></div>
            <a href="<?php echo esc_url(function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/checkout/')); ?>" data-drawer-checkout>SECURE CHECKOUT →</a>
          </footer>
        </div>
      </section>
    </div>
    <?php
}
// Direct Cart template renders the Drawer; ordinary pages load it on demand.
// Do not embed personalized recommendation HTML in public page caches.
