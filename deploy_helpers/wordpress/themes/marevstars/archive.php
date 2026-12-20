<?php
/**
 * News & custom post archive template.
 */
get_header();
$is_en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<main class="site-main">
    <div class="wrap">
        <header class="page-heading">
            <p class="eyebrow"><?php echo $is_en ? 'Club Archive · Varna' : 'Архив на клуба · Варна'; ?></p>
            <h1><?php echo esc_html(post_type_archive_title('', false) ?: single_cat_title('', false)); ?></h1>
        </header>
        <?php if (have_posts()) : ?>
            <div class="news-grid ms-news-archive-grid">
                <?php while (have_posts()) : the_post();
                    get_template_part('template-parts/news-card');
                endwhile; ?>
            </div>
            <?php if (function_exists('marevstars_render_news_pagination')) { marevstars_render_news_pagination(); } else { echo '<div style="margin-top:28px;">'; the_posts_pagination(); echo '</div>'; } ?>
        <?php else : ?>
            <div class="entry-card">
                <p><?php echo $is_en ? 'No entries published yet.' : 'Все още няма публикации.'; ?></p>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
