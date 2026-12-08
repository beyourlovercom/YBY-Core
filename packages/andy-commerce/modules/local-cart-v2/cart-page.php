<?php
declare(strict_types=1);
defined('ABSPATH') || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class('byl-local-cart-v2-page'); ?>>
<?php wp_body_open(); ?>
<main aria-label="Shopping cart">
  <div data-byl-direct-fallback>
    <h1>Your Cart</h1>
    <p>Loading your shopping cart.</p>
    <p><a href="<?php echo esc_url(add_query_arg('byl_native_cart','1',wc_get_cart_url())); ?>">Use standard cart</a></p>
  </div>
  <?php byl_local_cart_v2_render(); ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
