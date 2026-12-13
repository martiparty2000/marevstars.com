<?php
/**
 * WooCommerce wrapper template for Shop, Product, Cart, and Account pages.
 */
get_header();
?>
<main class="site-main">
    <div class="wrap">
        <div class="entry-card">
            <?php woocommerce_content(); ?>
        </div>
    </div>
</main>
<?php get_footer(); ?>
