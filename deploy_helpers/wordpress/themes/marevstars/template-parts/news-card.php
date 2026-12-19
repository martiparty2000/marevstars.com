<?php
/**
 * Shared club news card (Facebook-inspired social layout, consistent across Home, /novini/ and Archives).
 */
if (!defined('ABSPATH')) {
    exit;
}

$is_en    = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$assets   = get_template_directory_uri() . '/assets';
$pid      = get_the_ID();
$title    = trim((string) get_the_title($pid));
$raw_body = trim(wp_strip_all_tags((string) get_post_field('post_content', $pid)));
$fb_url   = trim((string) get_post_meta($pid, '_ms_fb_url', true));
$is_video = (get_post_meta($pid, '_ms_fb_is_video', true) === '1');
$cat      = trim((string) get_post_meta($pid, '_ms_news_category', true));
$fallback = trim((string) get_post_meta($pid, '_ms_news_fallback_img', true));

$thumb_url = get_the_post_thumbnail_url($pid, 'medium_large');
if (!$thumb_url) {
    $thumb_url = $fallback ? ($assets . '/' . ltrim($fallback, '/')) : ($assets . '/privateteren.png');
}

// Show summary text only if it contains meaningful additional text beyond the title
$show_excerpt = '';
if ($raw_body !== '') {
    $norm_title = mb_strtolower(preg_replace('/\s+/u', ' ', $title));
    $norm_body  = mb_strtolower(preg_replace('/\s+/u', ' ', $raw_body));
    if ($norm_body !== $norm_title && mb_strpos($norm_title, $norm_body) === false) {
        $trimmed = wp_trim_words($raw_body, 22, '...');
        if (mb_strtolower(preg_replace('/\s+/u', ' ', $trimmed)) !== $norm_title) {
            $show_excerpt = $trimmed;
        }
    }
}
?>
<article class="news-card ms-social-card">
    <div class="ms-news-head">
        <div class="ms-news-author">
            <img class="ms-news-avatar" src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс" width="38" height="38" loading="lazy">
            <div class="ms-news-author-meta">
                <strong><?php echo $is_en ? 'Marev Stars FC' : 'ФК Марев Старс'; ?></strong>
                <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
            </div>
        </div>
        <?php if ($fb_url !== '') : ?>
            <a class="ms-fb-source-badge" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr($is_en ? 'Original Facebook post' : 'Оригинална публикация във Facebook'); ?>">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.99 3.66 9.13 8.44 9.88v-6.99H7.9V12h2.54V9.8c0-2.51 1.49-3.89 3.78-3.89 1.09 0 2.24.19 2.24.19v2.46h-1.26c-1.24 0-1.63.77-1.63 1.56V12h2.77l-.44 2.89h-2.33v6.99C18.34 21.13 22 16.99 22 12z"/></svg>
                <span>Facebook</span>
            </a>
        <?php elseif ($cat !== '') : ?>
            <span class="club-tag"><?php echo esc_html($cat); ?></span>
        <?php endif; ?>
    </div>

    <div class="ms-news-copy">
        <h3><a href="<?php the_permalink(); ?>"><?php echo esc_html($title); ?></a></h3>
        <?php if ($show_excerpt !== '') : ?>
            <p><?php echo esc_html($show_excerpt); ?></p>
        <?php endif; ?>
    </div>

    <a class="ms-news-media" href="<?php echo esc_url($is_video && $fb_url ? $fb_url : get_permalink()); ?>" <?php echo ($is_video && $fb_url) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>>
        <img src="<?php echo esc_url($thumb_url); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
        <?php if ($is_video) : ?>
            <span class="ms-video-badge">▶ <?php echo $is_en ? 'Video · Reel' : 'Видео · Reel'; ?></span>
        <?php endif; ?>
    </a>

    <div class="ms-news-foot">
        <a class="text-link" href="<?php the_permalink(); ?>"><?php echo $is_en ? 'Read more' : 'Прочети'; ?> →</a>
        <?php if ($fb_url !== '') : ?>
            <a class="ms-fb-link-btn" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer">
                <?php echo $is_en ? 'View on Facebook' : 'Виж във Facebook'; ?> ↗
            </a>
        <?php endif; ?>
    </div>
</article>
