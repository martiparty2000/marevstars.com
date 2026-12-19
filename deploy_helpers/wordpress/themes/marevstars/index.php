<?php
/**
 * Club news, Facebook updates & YouTube videos archive template.
 */
get_header();
$is_en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$src   = isset($_GET['src']) ? sanitize_key($_GET['src']) : '';
$news_base = home_url($is_en ? '/en/news/' : '/novini/');
?>
<main class="site-main">
    <div class="wrap">
        <header class="page-heading page-heading-flex">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'From the club · Varna' : 'От клуба · Варна'; ?></p>
                <h1><?php echo $is_en ? 'Club News &amp; Videos' : 'Новини и видеа'; ?></h1>
                <p class="lead">
                    <?php echo $is_en
                        ? 'Academy matches, photos from Facebook and match highlights from our YouTube channel.'
                        : 'Снимки от терена, мачове на школата и видео моменти от Facebook и YouTube канала на клуба.'; ?>
                </p>
            </div>
            <div class="ms-social-cta-row">
                <a class="ms-fb-page-cta" href="https://www.facebook.com/marevstars/" target="_blank" rel="noopener noreferrer">
                    <span>Facebook ↗</span>
                </a>
                <a class="ms-fb-page-cta ms-yt-page-cta" href="https://www.youtube.com/@marevstars" target="_blank" rel="noopener noreferrer">
                    <span>YouTube ↗</span>
                </a>
            </div>
        </header>
        <div class="ms-fixture-tabs" role="navigation" aria-label="<?php echo $is_en ? 'Filter news' : 'Филтър по източник'; ?>">
            <a class="ms-subtab <?php echo $src === '' ? 'is-active' : ''; ?>" href="<?php echo esc_url($news_base); ?>"><?php echo $is_en ? 'All' : 'Всички'; ?></a>
            <a class="ms-subtab <?php echo $src === 'facebook' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('src', 'facebook', $news_base)); ?>">Facebook</a>
            <a class="ms-subtab <?php echo $src === 'youtube' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('src', 'youtube', $news_base)); ?>">YouTube <?php echo $is_en ? 'Videos' : 'видеа'; ?></a>
            <a class="ms-subtab <?php echo $src === 'club' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('src', 'club', $news_base)); ?>"><?php echo $is_en ? 'Academy Notes' : 'От треньорите'; ?></a>
        </div>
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
