<?php
/**
 * Single post / player / fixture template.
 */
get_header();
$is_en  = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';
?>
<main class="site-main">
    <div class="wrap">
        <?php while (have_posts()) : the_post();
            $pid      = get_the_ID();
            $fb_url   = trim((string) get_post_meta($pid, '_ms_fb_url', true));
            $yt_id    = trim((string) get_post_meta($pid, '_ms_yt_id', true));
            $yt_url   = trim((string) get_post_meta($pid, '_ms_yt_url', true));
            $is_video = (get_post_meta($pid, '_ms_fb_is_video', true) === '1');
            $news_url = home_url($is_en ? '/en/news/' : '/novini/');
        ?>
            <article class="entry-card ms-single-article">
                <div class="ms-single-top-row">
                    <div class="ms-news-author">
                        <img class="ms-news-avatar" src="<?php echo esc_url(marevstars_logo_url('full')); ?>" alt="ФК Марев Старс" width="42" height="42">
                        <div class="ms-news-author-meta">
                            <strong><?php echo $is_en ? 'Marev Stars FC' : 'ФК Марев Старс'; ?></strong>
                            <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
                        </div>
                    </div>
                    <?php if ($yt_url !== '') : ?>
                        <a class="ms-yt-source-badge" href="<?php echo esc_url($yt_url); ?>" target="_blank" rel="noopener noreferrer">
                            <span><?php echo $is_en ? 'Watch on YouTube ↗' : 'Гледай в YouTube ↗'; ?></span>
                        </a>
                    <?php elseif ($fb_url !== '') : ?>
                        <a class="ms-fb-source-badge" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.99 3.66 9.13 8.44 9.88v-6.99H7.9V12h2.54V9.8c0-2.51 1.49-3.89 3.78-3.89 1.09 0 2.24.19 2.24.19v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.89h-2.33v6.99C18.34 21.13 22 16.99 22 12z"/></svg>
                            <span><?php echo $is_en ? 'View on Facebook ↗' : 'Виж във Facebook ↗'; ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <h1 class="page-title ms-single-title"><?php the_title(); ?></h1>
                <?php if ($yt_id !== '') : ?>
                    <div class="ms-yt-embed-wrap">
                        <iframe src="<?php echo esc_url('https://www.youtube-nocookie.com/embed/' . rawurlencode($yt_id) . '?rel=0'); ?>" title="<?php the_title_attribute(); ?>" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe>
                    </div>
                <?php elseif (has_post_thumbnail()) : ?>
                    <div class="ms-single-media">
                        <?php the_post_thumbnail('large'); ?>
                        <?php if ($is_video && $fb_url !== '') : ?>
                            <a class="ms-video-badge ms-video-badge-lg" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer">▶ <?php echo $is_en ? 'Watch video on Facebook ↗' : 'Гледай видеото във Facebook ↗'; ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="page-body">
                    <?php the_content(); ?>
                </div>
                <div class="ms-single-actions">
                    <a class="button button-outline" href="<?php echo esc_url($news_url); ?>">← <?php echo $is_en ? 'All club news' : 'Всички новини'; ?></a>
                    <?php if ($yt_url !== '') : ?>
                        <a class="button" href="<?php echo esc_url($yt_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $is_en ? 'Open in YouTube ↗' : 'Отвори в YouTube ↗'; ?></a>
                    <?php elseif ($fb_url !== '') : ?>
                        <a class="button" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $is_en ? 'Open original Facebook post ↗' : 'Отвори във Facebook ↗'; ?></a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endwhile; ?>
    </div>
</main>
<?php get_footer(); ?>
