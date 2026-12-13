<?php
/**
 * Standard static / WooCommerce shortcode page template.
 */
get_header();
?>
<main class="club-band">
    <div class="wrap">
        <?php while (have_posts()) : the_post(); ?>
            <article class="entry-card">
                <h1 class="page-title"><?php the_title(); ?></h1>
                <div class="page-body">
                    <?php the_content(); ?>
                </div>
            </article>
        <?php endwhile; ?>
    </div>
</main>
<?php get_footer(); ?>
