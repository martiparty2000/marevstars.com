<?php
/**
 * Default blog index / fallback template.
 */
get_header();
$is_en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<main class="site-main">
    <div class="wrap">
        <header class="page-heading page-heading-flex">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'From the club · Varna' : 'От клуба · Варна'; ?></p>
                <h1><?php echo $is_en ? 'Club News' : 'Клубни новини'; ?></h1>
                <p class="lead">
                    <?php echo $is_en
                        ? 'Latest match updates, tournaments, and academy posts from Facebook and our coaches.'
                        : 'Актуални моменти от тренировките, турнирите и официалната Facebook страница на клуба.'; ?>
                </p>
            </div>
            <a class="ms-fb-page-cta" href="https://www.facebook.com/marevstars/" target="_blank" rel="noopener noreferrer">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.99 3.66 9.13 8.44 9.88v-6.99H7.9V12h2.54V9.8c0-2.51 1.49-3.89 3.78-3.89 1.09 0 2.24.19 2.24.19v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.89h-2.33v6.99C18.34 21.13 22 16.99 22 12z"/></svg>
                <span><?php echo $is_en ? 'Marev Stars on Facebook ↗' : 'ФК Марев Старс във Facebook ↗'; ?></span>
            </a>
        </header>
        <?php if (have_posts()) : ?>
            <div class="news-grid ms-news-archive-grid">
                <?php while (have_posts()) : the_post();
                    get_template_part('template-parts/news-card');
                endwhile; ?>
            </div>
            <div style="margin-top:28px;"><?php the_posts_pagination(); ?></div>
        <?php else : ?>
            <div class="entry-card">
                <p><?php echo $is_en ? 'No news posts yet.' : 'Все още няма новини.'; ?></p>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
