<?php
/**
 * Single post / player / fixture template.
 */
get_header();
?>
<main class="club-band">
    <div class="wrap">
        <?php while (have_posts()) : the_post(); ?>
            <article class="entry-card">
                <span class="eyebrow"><?php echo esc_html(get_the_date()); ?></span>
                <h1 class="page-title"><?php the_title(); ?></h1>
                <?php if (has_post_thumbnail()) : ?>
                    <div style="margin:0 0 20px;">
                        <?php the_post_thumbnail('large', ['style' => 'border-radius:12px;max-height:460px;object-fit:cover;width:100%;']); ?>
                    </div>
                <?php endif; ?>
                <div class="page-body">
                    <?php the_content(); ?>
                </div>
            </article>
        <?php endwhile; ?>
    </div>
</main>
<?php get_footer(); ?>
