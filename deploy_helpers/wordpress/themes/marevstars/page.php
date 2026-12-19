<?php
/**
 * Standard / Club Showcase / WooCommerce Shortcode Page Template.
 */
get_header();
$en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<main class="site-main">
    <div class="wrap">
        <?php while (have_posts()) : the_post();
            $raw = get_the_content();
            $is_account_guest = (strpos($raw, '[woocommerce_my_account]') !== false && !is_user_logged_in());
            $is_full_club_page = (
                $is_account_guest ||
                strpos($raw, '[marevstars_admin_portal]') !== false ||
                strpos($raw, '[marevstars_schedule]') !== false ||
                strpos($raw, '[marevstars_coaches]') !== false ||
                strpos($raw, '[marevstars_contact]') !== false ||
                strpos($raw, '[marevstars_free_trial]') !== false
            );
            $slug = get_post_field('post_name', get_the_ID());
            $is_legal_page = in_array($slug, ['obshti-usloviya', 'terms', 'poveritelnost', 'privacy', 'biskvitki', 'cookies'], true);
            $is_open_layout_page = (
                strpos($raw, '[marevstars_players]') !== false ||
                strpos($raw, '[marevstars_fixtures]') !== false ||
                strpos($raw, '[woocommerce_my_account]') !== false ||
                strpos($raw, '[woocommerce_cart]') !== false ||
                strpos($raw, '[woocommerce_checkout]') !== false
            );
        ?>
            <?php if ($is_full_club_page) : ?>
                <?php the_content(); ?>
            <?php elseif ($is_legal_page) : ?>
                <header class="page-heading legal-heading">
                    <p class="eyebrow"><?php echo $en ? 'Legal information' : 'Правна информация'; ?></p>
                    <h1><?php the_title(); ?></h1>
                </header>
                <article class="legal-copy">
                    <?php the_content(); ?>
                </article>
            <?php elseif ($is_open_layout_page) : ?>
                <header class="page-heading">
                    <p class="eyebrow"><?php echo $en ? 'Marev Stars FC · Varna' : 'ФК Марев Старс · Варна'; ?></p>
                    <h1><?php the_title(); ?></h1>
                </header>
                <?php the_content(); ?>
            <?php else : ?>
                <article class="entry-card">
                    <h1 class="page-title"><?php the_title(); ?></h1>
                    <div class="page-body">
                        <?php the_content(); ?>
                    </div>
                </article>
            <?php endif; ?>
        <?php endwhile; ?>
    </div>
</main>
<?php get_footer(); ?>
