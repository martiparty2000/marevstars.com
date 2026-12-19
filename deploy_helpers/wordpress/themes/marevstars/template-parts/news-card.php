<?php
/**
 * Shared club news card (Facebook, YouTube & manual academy news).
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
$yt_id    = trim((string) get_post_meta($pid, '_ms_yt_id', true));
$yt_url   = trim((string) get_post_meta($pid, '_ms_yt_url', true));
$is_video = (get_post_meta($pid, '_ms_fb_is_video', true) === '1' || $yt_id !== '');
$cat      = trim((string) get_post_meta($pid, '_ms_news_category', true));
$fallback = trim((string) get_post_meta($pid, '_ms_news_fallback_img', true));

$thumb_url = get_the_post_thumbnail_url($pid, 'medium_large');
if (!$thumb_url && $yt_id !== '') {
    $thumb_url = 'https://i.ytimg.com/vi/' . rawurlencode($yt_id) . '/hqdefault.jpg';
}
if (!$thumb_url) {
    $thumb_url = $fallback ? ($assets . '/' . ltrim($fallback, '/')) : ($assets . '/privateteren.jpg');
}

// Show summary text only if it adds context beyond the title
$show_excerpt = '';
if ($raw_body !== '') {
    $norm_title = mb_strtolower(preg_replace('/\s+/u', ' ', $title));
    $norm_body  = mb_strtolower(preg_replace('/\s+/u', ' ', $raw_body));
    if ($norm_body !== $norm_title && mb_strpos($norm_title, $norm_body) === false && mb_strpos($norm_body, $norm_title) === false) {
        $trimmed = wp_trim_words($raw_body, 20, '...');
        if (mb_strtolower(preg_replace('/\s+/u', ' ', $trimmed)) !== $norm_title) {
            $show_excerpt = $trimmed;
        }
    }
}
?>
<article class="news-card ms-social-card">
    <a class="ms-news-media" href="<?php the_permalink(); ?>">
        <img src="<?php echo esc_url($thumb_url); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
        <?php if ($is_video) : ?>
            <span class="ms-video-badge">▶ <?php echo $yt_id !== '' ? ($is_en ? 'Watch video' : 'Видео · YouTube') : ($is_en ? 'Video' : 'Видео'); ?></span>
        <?php endif; ?>
    </a>

    <div class="ms-news-head">
        <div class="ms-news-author">
            <img class="ms-news-avatar" src="<?php echo esc_url(marevstars_logo_url('sm')); ?>" alt="ФК Марев Старс" width="32" height="32" loading="lazy" decoding="async">
            <div class="ms-news-author-meta">
                <strong><?php echo $is_en ? 'Marev Stars FC' : 'ФК Марев Старс'; ?></strong>
                <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
            </div>
        </div>
        <?php if ($yt_url !== '') : ?>
            <span class="ms-yt-source-badge">YouTube</span>
        <?php elseif ($fb_url !== '') : ?>
            <span class="ms-fb-source-badge">Facebook</span>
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

    <div class="ms-news-foot">
        <a class="text-link" href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr(($is_video ? ($is_en ? 'Watch / Details: ' : 'Отвори: ') : ($is_en ? 'Read more: ' : 'Прочети: ')) . $title); ?>"><?php echo $is_video ? ($is_en ? 'Watch / Details' : 'Отвори') : ($is_en ? 'Read more' : 'Прочети'); ?> →</a>
        <?php if ($yt_url !== '') : ?>
            <a class="ms-fb-link-btn" href="<?php echo esc_url($yt_url); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr(($is_en ? 'Watch on YouTube: ' : 'Гледай в YouTube: ') . $title); ?>">
                YouTube ↗
            </a>
        <?php elseif ($fb_url !== '') : ?>
            <a class="ms-fb-link-btn" href="<?php echo esc_url($fb_url); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr(($is_en ? 'View Facebook post: ' : 'Виж във Facebook: ') . $title); ?>">
                <?php echo $is_en ? 'Facebook post' : 'Виж във Facebook'; ?> ↗
            </a>
        <?php endif; ?>
    </div>
</article>
