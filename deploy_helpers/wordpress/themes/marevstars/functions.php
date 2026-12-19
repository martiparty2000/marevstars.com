<?php
/**
 * Marev Stars FC Theme Setup, WooCommerce integration, Players & Fixtures CPTs.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* Set to false after the holidays to revert all club logos back to standard crest */
if (!defined('MS_CHRISTMAS_LOGO')) {
    define('MS_CHRISTMAS_LOGO', true);
}

function marevstars_logo_url(string $variant = 'full'): string {
    $assets = get_template_directory_uri() . '/assets';
    $xmas   = (defined('MS_CHRISTMAS_LOGO') && MS_CHRISTMAS_LOGO);
    if ($variant === 'hero') {
        return $assets . ($xmas ? '/logo-xmas-hero.png' : '/logo-hero.png');
    }
    if ($variant === 'sm') {
        return $assets . ($xmas ? '/logo-xmas-sm.png' : '/logo-sm.png');
    }
    if ($variant === 'tab') {
        return $assets . ($xmas ? '/favicon-xmas-tab.png' : '/favicon-tab.png');
    }
    return $assets . ($xmas ? '/logo-xmas.png' : '/logo.png');
}

require_once get_template_directory() . '/inc/admin-portal.php';
require_once get_template_directory() . '/inc/support-desk.php';

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption']);
    add_theme_support('woocommerce');
    add_theme_support('wc-product-gallery-zoom');
    add_theme_support('wc-product-gallery-lightbox');
    add_theme_support('wc-product-gallery-slider');

    register_nav_menus([
        'primary' => 'Главно меню (Drawer)',
        'footer'  => 'Футър навигация',
    ]);
});

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'marevstars-fonts',
        'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Condensed:wght@700&display=swap&subset=cyrillic,latin',
        [],
        null
    );
    wp_enqueue_style('marevstars-style', get_stylesheet_uri(), [], (string) filemtime(get_stylesheet_directory() . '/style.css'));
});

/* Load Google Fonts non-blocking & add preconnect + hero LCP preload */
add_filter('style_loader_tag', function ($html, $handle, $href) {
    if ($handle === 'marevstars-fonts') {
        $safe = esc_url($href);
        return '<link rel="stylesheet" href="' . $safe . '" media="print" onload="this.media=\'all\'">' . "\n"
            . '<noscript><link rel="stylesheet" href="' . $safe . '"></noscript>' . "\n";
    }
    return $html;
}, 10, 3);

add_action('wp_head', function () {
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
    if (is_front_page()) {
        $assets = get_template_directory_uri() . '/assets';
        echo '<link rel="preload" as="image" href="' . esc_url($assets . '/privateteren.jpg') . '" fetchpriority="high">' . "\n";
        echo '<link rel="preload" as="image" href="' . esc_url(marevstars_logo_url('hero')) . '" fetchpriority="high">' . "\n";
    }
}, 1);

/* Strip legacy WP emojis and unused WooCommerce/jQuery/font assets on public non-shop pages */
function ms_is_minimal_front_page(): bool {
    if (is_admin() || (function_exists('ms_is_support_desk_request') && ms_is_support_desk_request())) {
        return false;
    }
    $is_wc = function_exists('is_woocommerce') && (is_woocommerce() || is_cart() || is_checkout() || is_account_page());
    return !$is_wc && !is_page(['admin-portal', 'admin-panel']);
}

add_action('init', function () {
    if (!is_admin()) {
        remove_action('wp_head', 'print_emoji_detection_script', 7);
        remove_action('wp_print_styles', 'print_emoji_styles');
        add_filter('emoji_svg_url', '__return_false');
    }
});

add_action('wp', function () {
    if (!ms_is_minimal_front_page()) {
        return;
    }
    remove_action('wp_head', 'wp_print_font_faces', 50);
    remove_action('wp_footer', 'wp_print_font_faces', 50);
    add_filter('woocommerce_enqueue_styles', '__return_empty_array');
});

add_action('wp_enqueue_scripts', function () {
    if (!ms_is_minimal_front_page()) {
        return;
    }
    foreach ([
        'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline',
        'wc-blocks-style', 'wc-blocks-packages-style', 'brands-styles',
    ] as $st) {
        wp_dequeue_style($st);
        wp_deregister_style($st);
    }
    foreach ([
        'wc-order-attribution', 'sourcebuster-js', 'wc-cart-fragments', 'woocommerce',
        'jquery-blockui', 'js-cookie', 'jquery-migrate',
    ] as $sc) {
        wp_dequeue_script($sc);
        wp_deregister_script($sc);
    }
    if (!is_user_logged_in()) {
        wp_dequeue_script('jquery');
        wp_dequeue_script('jquery-core');
        wp_dequeue_style('wp-block-library');
    }
}, 99);

/* Custom Post Type: Players (Играчи) with # / Position / Age Group */
add_action('init', function () {
    register_post_type('player', [
        'labels' => [
            'name'          => 'Играчи',
            'singular_name' => 'Играч',
            'add_new'       => 'Добави играч',
            'add_new_item'  => 'Добави нов играч',
            'edit_item'     => 'Редактирай играч',
            'menu_name'     => 'Играчи',
        ],
        'public'        => true,
        'has_archive'   => true,
        'menu_icon'     => 'dashicons-groups',
        'supports'      => ['title', 'editor', 'thumbnail'],
        'show_in_rest'  => true,
        'rewrite'       => ['slug' => 'club-players'],
    ]);

    register_post_type('club_fixture', [
        'labels' => [
            'name'          => 'Мачове U15',
            'singular_name' => 'Мач',
            'add_new'       => 'Добави мач',
            'add_new_item'  => 'Добави нов мач',
            'menu_name'     => 'Мачове U15',
        ],
        'public'        => true,
        'menu_icon'     => 'dashicons-awards',
        'supports'      => ['title'],
        'show_in_rest'  => true,
    ]);
});

add_action('add_meta_boxes', function () {
    add_meta_box('ms_player_meta', 'Данни на играча', function ($post) {
        wp_nonce_field('ms_save_player', 'ms_player_nonce');
        $num = get_post_meta($post->ID, '_ms_number', true);
        $pos = get_post_meta($post->ID, '_ms_position', true) ?: 'Полузащитник';
        $grp = get_post_meta($post->ID, '_ms_group', true) ?: '7-12';
        ?>
        <p><label>Номер (#): <input type="number" name="ms_number" value="<?php echo esc_attr($num); ?>" min="0" max="99" style="width:90px;"></label></p>
        <p><label>Позиция:
            <select name="ms_position">
                <?php foreach (['Вратар', 'Защитник', 'Полузащитник', 'Нападател'] as $p) : ?>
                    <option value="<?php echo esc_attr($p); ?>" <?php selected($pos, $p); ?>><?php echo esc_html($p); ?></option>
                <?php endforeach; ?>
            </select>
        </label></p>
        <p><label>Възрастова група:
            <select name="ms_group">
                <option value="7-12" <?php selected($grp, '7-12'); ?>>7-12 г.</option>
                <option value="13-16" <?php selected($grp, '13-16'); ?>>13-16 г.</option>
            </select>
        </label></p>
        <?php
    }, 'player', 'side');

    add_meta_box('ms_fixture_meta', 'Детайли на мача', function ($post) {
        wp_nonce_field('ms_save_fixture', 'ms_fixture_nonce');
        $round = get_post_meta($post->ID, '_ms_round', true);
        $date  = get_post_meta($post->ID, '_ms_date', true);
        $venue = get_post_meta($post->ID, '_ms_venue', true);
        $score = get_post_meta($post->ID, '_ms_score', true);
        ?>
        <p><label>Кръг: <input type="number" name="ms_round" value="<?php echo esc_attr($round); ?>" style="width:90px;"></label></p>
        <p><label>Дата и час (напр. 15.11.2026 · 10:30): <input type="text" name="ms_date" value="<?php echo esc_attr($date); ?>" class="widefat"></label></p>
        <p><label>Терен / Домакин-Гост: <input type="text" name="ms_venue" value="<?php echo esc_attr($venue); ?>" class="widefat"></label></p>
        <p><label>Резултат (по избор): <input type="text" name="ms_score" value="<?php echo esc_attr($score); ?>" class="widefat"></label></p>
        <?php
    }, 'club_fixture', 'normal');
});

add_action('save_post', function ($post_id) {
    if (isset($_POST['ms_player_nonce']) && wp_verify_nonce($_POST['ms_player_nonce'], 'ms_save_player')) {
        update_post_meta($post_id, '_ms_number', sanitize_text_field($_POST['ms_number'] ?? ''));
        update_post_meta($post_id, '_ms_position', sanitize_text_field($_POST['ms_position'] ?? 'Полузащитник'));
        update_post_meta($post_id, '_ms_group', sanitize_text_field($_POST['ms_group'] ?? '7-12'));
    }
    if (isset($_POST['ms_fixture_nonce']) && wp_verify_nonce($_POST['ms_fixture_nonce'], 'ms_save_fixture')) {
        update_post_meta($post_id, '_ms_round', sanitize_text_field($_POST['ms_round'] ?? ''));
        update_post_meta($post_id, '_ms_date', sanitize_text_field($_POST['ms_date'] ?? ''));
        update_post_meta($post_id, '_ms_venue', sanitize_text_field($_POST['ms_venue'] ?? ''));
        update_post_meta($post_id, '_ms_score', sanitize_text_field($_POST['ms_score'] ?? ''));
    }
});

/* Helper: current site language ('bg' or 'en') */
function marevstars_lang() {
    if (function_exists('pll_current_language')) {
        $lang = pll_current_language('slug');
        if ($lang) {
            return $lang;
        }
    }
    return 'bg';
}

add_filter('document_title_parts', function ($parts) {
    if (marevstars_lang() === 'en') {
        $parts['site'] = 'Marev Stars FC - Youth Football Academy Varna';
        if (is_front_page()) {
            $parts['title']   = 'Marev Stars FC - Football Academy for Ages 7-16 in Varna';
            $parts['tagline'] = '';
        }
    }
    return $parts;
}, 20);

/* Shortcode: 3-column Players grid [marevstars_players] */
add_shortcode('marevstars_players', function ($atts) {
    $q = new WP_Query([
        'post_type'      => 'player',
        'posts_per_page' => 60,
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'ASC',
    ]);
    ob_start();
    if ($q->have_posts()) {
        echo '<div class="card-grid-3">';
        while ($q->have_posts()) {
            $q->the_post();
            $id  = get_the_ID();
            $num = get_post_meta($id, '_ms_number', true);
            $pos = get_post_meta($id, '_ms_position', true) ?: 'Играч';
            $grp = get_post_meta($id, '_ms_group', true) ?: '7-12';
            $img = get_the_post_thumbnail_url($id, 'medium_large') ?: marevstars_logo_url('full');
            ?>
            <article class="player-card">
                <div class="player-card-media">
                    <img src="<?php echo esc_url($img); ?>" alt="<?php the_title_attribute(); ?>">
                    <?php if ($num !== '') : ?><span class="player-number-badge">#<?php echo esc_html($num); ?></span><?php endif; ?>
                </div>
                <div class="player-card-body">
                    <div class="player-meta-row">
                        <span><?php echo esc_html($pos); ?></span>
                        <span><?php echo esc_html($grp); ?> г.</span>
                    </div>
                    <h3><?php the_title(); ?></h3>
                    <?php if (get_the_content()) : ?><p><?php echo wp_kses_post(wp_trim_words(get_the_content(), 22)); ?></p><?php endif; ?>
                </div>
            </article>
            <?php
        }
        echo '</div>';
        wp_reset_postdata();
    } else {
        $en_p = (marevstars_lang() === 'en');
        echo '<p>' . ($en_p ? 'The squad roster is currently being updated.' : 'Картотеката на състезателите се обновява скоро.') . '</p>';
    }
    return ob_get_clean();
});

/* Shared helper: render BFU Match Strip cards (U15 2026/27 & U14 2025/26) */
function marevstars_render_fixture_cards($limit = 30, $order = 'ASC', $age_group = 'u15', $played_only = false) {
    $en  = (marevstars_lang() === 'en');
    $ord = (strtoupper($order) === 'DESC') ? 'DESC' : 'ASC';
    $meta_query = [];
    if ($age_group === 'u14') {
        $meta_query[] = [
            'key'   => '_ms_age_group',
            'value' => 'u14',
        ];
    } else {
        $meta_query[] = [
            'relation' => 'OR',
            ['key' => '_ms_age_group', 'value' => 'u15'],
            ['key' => '_ms_age_group', 'compare' => 'NOT EXISTS'],
        ];
    }
    if ($played_only) {
        $meta_query[] = [
            'key'     => '_ms_score',
            'value'   => ':',
            'compare' => 'LIKE',
        ];
    }
    $q = new WP_Query([
        'post_type'      => 'club_fixture',
        'posts_per_page' => (int) $limit,
        'post_status'    => 'publish',
        'orderby'        => 'meta_value_num',
        'meta_key'       => '_ms_round',
        'order'          => $ord,
        'meta_query'     => $meta_query,
    ]);
    ob_start();
    if ($q->have_posts()) {
        echo '<div class="match-strip-grid">';
        while ($q->have_posts()) {
            $q->the_post();
            $id    = get_the_ID();
            $round = get_post_meta($id, '_ms_round', true);
            $date  = get_post_meta($id, '_ms_date', true);
            $venue = get_post_meta($id, '_ms_venue', true);
            $score = trim((string) get_post_meta($id, '_ms_score', true));
            $raw_title = html_entity_decode(get_the_title(), ENT_QUOTES, 'UTF-8');
            if (preg_match('/^(.+?\))\s+(?:-|\x{2013}|\x{2014})\s+(.+)$/u', $raw_title, $m)) {
                $home_team = trim($m[1]);
                $away_team = trim($m[2]);
            } else {
                $parts     = preg_split('/\s+(?:-|\x{2013}|\x{2014})\s+/u', $raw_title, 2);
                $home_team = trim($parts[0] ?? $raw_title);
                $away_team = trim($parts[1] ?? '');
            }
            $date_fmt = $date;
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $date)) {
                $dts = strtotime((string) $date);
                if ($dts) {
                    $date_fmt = date('d.m.Y · H:i', $dts);
                }
            }
            $is_home   = (mb_stripos($home_team, 'Марев') !== false || stripos($home_team, 'Marev') !== false);
            $score_lbl = ($score !== '' && $score !== '- : -') ? $score : ($en ? 'Scheduled' : 'Предстои');
            ?>
            <article class="match-strip-card <?php echo $is_home ? 'is-home' : 'is-away'; ?>">
                <div class="match-card-top">
                    <span class="match-round-badge"><?php echo ($en ? 'Round ' : 'Кръг ') . esc_html($round ?: '-'); ?></span>
                    <span class="match-venue-pill <?php echo $is_home ? 'venue-home' : 'venue-away'; ?>">
                        <?php echo $is_home ? ($en ? 'Home' : 'Домакин') : ($en ? 'Away' : 'Гост'); ?>
                    </span>
                </div>
                <div class="match-card-teams">
                    <div class="match-team <?php echo $is_home ? 'is-club' : ''; ?>"><?php echo esc_html($home_team); ?></div>
                    <div class="match-score-pill"><?php echo esc_html($score_lbl); ?></div>
                    <?php if ($away_team !== '') : ?>
                        <div class="match-team <?php echo (mb_stripos($away_team, 'Марев') !== false || stripos($away_team, 'Marev') !== false) ? 'is-club' : ''; ?>"><?php echo esc_html($away_team); ?></div>
                    <?php endif; ?>
                </div>
                <div class="match-card-foot">
                    <span><?php echo esc_html($date_fmt); ?></span>
                    <span><?php echo esc_html($venue ?: ($is_home ? 'Спортпалас' : ($en ? 'Away' : 'Гостуване'))); ?></span>
                </div>
            </article>
            <?php
        }
        echo '</div>';
        wp_reset_postdata();
    } else {
        echo '<p>' . ($en ? 'No matches scheduled yet.' : 'Няма добавени мачове в момента.') . '</p>';
    }
    return ob_get_clean();
}

/* Shortcode: Club Fixtures with Age Group Tabs [marevstars_fixtures] */
add_shortcode('marevstars_fixtures', function ($atts) {
    $a   = shortcode_atts(['limit' => 30], $atts);
    $en  = (marevstars_lang() === 'en');
    $grp = sanitize_key($_GET['grp'] ?? 'u15');
    if (!in_array($grp, ['u15', 'u14', 'youth'], true)) {
        $grp = 'u15';
    }
    $base_url = get_permalink();
    ob_start();
    ?>
    <div class="ms-fixture-tabs" role="tablist" aria-label="<?php echo $en ? 'Age group fixtures' : 'Мачове по възрастова група'; ?>">
        <a class="ms-subtab <?php echo $grp === 'u15' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('grp', 'u15', $base_url)); ?>">
            <?php echo $en ? 'U15 · Season 2026/27 (Current)' : 'U15 · Сезон 2026/27 (Актуален)'; ?>
        </a>
        <a class="ms-subtab <?php echo $grp === 'u14' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('grp', 'u14', $base_url)); ?>">
            <?php echo $en ? 'U14 · Season 2025/26 (26 rounds)' : 'U14 · Сезон 2025/26 (26 кръга)'; ?>
        </a>
        <a class="ms-subtab <?php echo $grp === 'youth' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('grp', 'youth', $base_url)); ?>">
            <?php echo $en ? 'Ages 7-13 (F5 / F7 / F9)' : 'Под U14 (Футбол 5 / 7 / 9)'; ?>
        </a>
    </div>
    <?php
    if ($grp === 'u15') {
        echo '<p class="ms-fixture-note">' . ($en
            ? 'BFU Zone Varna U15 Group A (Season 2026/27). Fall results (Rounds 1-11, Round 8 vs Aksakovo rescheduled for 07.03.2027) and Spring 2027 schedule (Rounds 12-22).'
            : 'Зонална група Варна U15 Група А (Сезон 2026/27). Официални резултати от есенния дял (8-ми кръг с ФК Аксаково е отложен за 07.03.2027 г.) и пролетната програма (12-22 кръг).') . '</p>';
        echo marevstars_render_fixture_cards(30, 'ASC', 'u15', false);
    } elseif ($grp === 'u14') {
        echo '<p class="ms-fixture-note">' . ($en
            ? 'Verified BFU Zone Varna U14 archive (Season 2025/26): 9th place out of 14 teams, 29 points across 26 rounds.'
            : 'Официален архив от БФС Зонална група Варна U14 (Сезон 2025/26): 9-то място от 14 отбора с 29 точки от 26 кръга.') . '</p>';
        echo marevstars_render_fixture_cards(30, 'ASC', 'u14', false);
    } else {
        $news_yt = add_query_arg('src', 'youtube', home_url($en ? '/en/news/' : '/novini/'));
        ?>
        <div class="club-surface" style="margin-top:12px;">
            <h3><?php echo $en ? 'Ages 7-13 (Football 5, Football 7, Football 9)' : 'Под U14 (Футбол 5, Футбол 7 и Футбол 9 · 7-13 г.)'; ?></h3>
            <p style="margin-top:10px;color:var(--muted);">
                <?php echo $en
                    ? 'In Bulgaria (BFU Zone Varna), youth tournaments for ages 7-13 (F5, F7, F9) are developmental festivals: BFU does not publish official league tables or scores on bfu-tournaments.com, and Marev Stars has no separate U14 team in 2026/27 since our 2012 squad moved up to U15.'
                    : 'По правилника на БФС (ЗС Варна) в първенствата за по-малките възрасти (Футбол 5, Футбол 7 и Футбол 9, 7-13 г.) не се водят официални класирания и резултати в сайта на БФС. През сезон 2026/27 набор 2012 играе в U15, а срещите на по-малките групи (U12 Ф9, набор 2016 и др.) се публикуват като видео и снимки.'; ?>
            </p>
            <div class="actions">
                <a class="button" href="<?php echo esc_url($news_yt); ?>"><?php echo $en ? 'Watch U12 &amp; Youth Match Videos →' : 'Виж видео моментите от U12 и школата →'; ?></a>
                <a class="button button-outline" href="https://bfu-tournaments.com/tournaments/2/387/" target="_blank" rel="noopener noreferrer">BFU ЗС Варна ↗</a>
            </div>
        </div>
        <?php
    }
    return ob_get_clean();
});

/* Shortcode: Training Schedule Page [marevstars_schedule] */
add_shortcode('marevstars_schedule', function () {
    $en     = (marevstars_lang() === 'en');
    $assets = get_template_directory_uri() . '/assets';
    $map_studentska = 'https://www.google.com/maps/search/?api=1&query=%D0%A1%D0%BF%D0%BE%D1%80%D1%82%D0%BD%D0%B0+%D0%BF%D0%BB%D0%BE%D1%89%D0%B0%D0%B4%D0%BA%D0%B0+%D0%A1%D1%82%D1%83%D0%B4%D0%B5%D0%BD%D1%82%D1%81%D0%BA%D0%B0+%D0%92%D0%B0%D1%80%D0%BD%D0%B0';
    $map_magellan   = 'https://www.google.com/maps/search/?api=1&query=%D1%83%D0%BB.+%D0%A4%D0%B5%D1%80%D0%BD%D0%B0%D0%BD%D0%B4%D0%BE+%D0%9C%D0%B0%D0%B3%D0%B5%D0%BB%D0%B0%D0%BD+%D0%92%D0%B0%D1%80%D0%BD%D0%B0';
    ob_start();
    ?>
    <header class="page-heading">
        <p class="eyebrow"><?php echo $en ? 'Weekly schedule · Varna' : 'Седмичен график · Варна'; ?></p>
        <h1><?php echo $en ? 'Training &amp; groups' : 'Тренировки и групи'; ?></h1>
        <p class="lead">
            <?php echo $en
                ? 'Structured group sessions for ages 7-12 and 13-16, goalkeeper preparation and individual 1-on-1 training.'
                : 'Групови тренировки за възрастови групи 7-12 и 13-16 години, вратарска подготовка и индивидуални занимания.'; ?>
        </p>
    </header>

    <section class="schedule-grid">
        <article class="schedule-club-card">
            <div class="schedule-card-head">
                <span class="club-tag"><?php echo $en ? 'CHILDREN’S GROUP' : 'ДЕТСКА ГРУПА'; ?></span>
                <span class="schedule-gk-tag"><?php echo $en ? 'Goalkeepers included' : 'Вкл. вратари'; ?></span>
            </div>
            <h2>7-12 <span><?php echo $en ? 'years' : 'години'; ?></span></h2>
            <p class="schedule-time">18:00 - 19:00</p>
            <div class="day-pills">
                <span><?php echo $en ? 'Monday' : 'Понеделник'; ?></span>
                <span><?php echo $en ? 'Wednesday' : 'Сряда'; ?></span>
                <span><?php echo $en ? 'Thursday' : 'Четвъртък'; ?></span>
            </div>
            <p class="schedule-desc">
                <?php echo $en
                    ? 'Ball control, first touch, coordination, passing, small-sided games and more. Goalkeeper training is part of every session.'
                    : 'Работа с топка, първо докосване, координация, подаване, отборни игри и др. Вратарската работа е включена в заниманията.'; ?>
            </p>
            <div class="schedule-venue-row">
                <div>
                    <strong><?php echo $en ? 'Studentska Sports Ground' : 'СК „Студентска“'; ?></strong>
                    <span><?php echo $en ? 'Zhechka Karamfilova Football Pitch, Varna' : 'Футболно игрище „Жечка Карамфилова“, Варна'; ?></span>
                </div>
                <a class="text-link" href="<?php echo esc_url($map_studentska); ?>" target="_blank" rel="noopener noreferrer"><?php echo $en ? 'Map' : 'Карта'; ?> ↗</a>
            </div>
        </article>

        <article class="schedule-club-card schedule-club-card-blue">
            <div class="schedule-card-head">
                <span class="club-tag"><?php echo $en ? 'YOUTH GROUP' : 'ЮНОШЕСКА ГРУПА'; ?></span>
                <span class="schedule-gk-tag"><?php echo $en ? 'Goalkeepers included' : 'Вкл. вратари'; ?></span>
            </div>
            <h2>13-16 <span><?php echo $en ? 'years' : 'години'; ?></span></h2>
            <p class="schedule-time">20:00 - 21:00</p>
            <div class="day-pills">
                <span><?php echo $en ? 'Monday' : 'Понеделник'; ?></span>
                <span><?php echo $en ? 'Wednesday' : 'Сряда'; ?></span>
                <span><?php echo $en ? 'Friday' : 'Петък'; ?></span>
            </div>
            <p class="schedule-desc">
                <?php echo $en
                    ? 'Higher-tempo sessions focused on tactical discipline, 1v1 duels, positioning, match conditioning and more.'
                    : 'По-интензивни тренировки за тактическа дисциплина, игра 1 на 1, позициониране, игрова издръжливост и др.'; ?>
            </p>
            <div class="schedule-venue-row">
                <div>
                    <strong><?php echo $en ? 'Studentska Sports Ground' : 'СК „Студентска“'; ?></strong>
                    <span><?php echo $en ? 'Zhechka Karamfilova Football Pitch, Varna' : 'Футболно игрище „Жечка Карамфилова“, Варна'; ?></span>
                </div>
                <a class="text-link" href="<?php echo esc_url($map_studentska); ?>" target="_blank" rel="noopener noreferrer"><?php echo $en ? 'Map' : 'Карта'; ?> ↗</a>
            </div>
        </article>
    </section>

    <section class="private-panel">
        <div class="private-panel-media">
            <img src="<?php echo esc_url($assets . '/privateteren.jpg'); ?>" alt="Игрище на ул. Фернандо Магелан" width="1202" height="501" loading="lazy" decoding="async">
        </div>
        <div class="private-panel-body">
            <p class="eyebrow"><?php echo $en ? '1-on-1 · By appointment' : '1 на 1 · По предварителна уговорка'; ?></p>
            <h2><?php echo $en ? 'Individual training' : 'Индивидуални тренировки'; ?></h2>
            <p><?php echo $en
                ? 'Targeted technical and physical work on ul. "Fernando Magellan", Varna. Day and time are arranged individually with the Head Coach.'
                : 'Допълнителна техническа и физическа подготовка на ул. „Фернандо Магелан“, Варна. Денят и часът се уговарят индивидуално с главния треньор.'; ?></p>
            <div class="private-panel-actions">
                <a class="button" href="tel:+359899173417">089 917 3417 ↗</a>
                <a class="text-link" href="<?php echo esc_url($map_magellan); ?>" target="_blank" rel="noopener noreferrer"><?php echo $en ? 'Pitch map' : 'Карта на терена'; ?> ↗</a>
            </div>
        </div>
    </section>

    <section class="schedule-info-section">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $en ? 'Before you start' : 'Преди първата тренировка'; ?></p>
                <h2><?php echo $en ? 'Practical information' : 'Условия и екипировка'; ?></h2>
            </div>
        </div>
        <div class="info-cards-grid">
            <article class="info-card">
                <div class="offer-badge-icon info-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 2l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17l-5.9 3 1.2-6.5L2.5 8.9l6.6-.9L12 2z"/></svg>
                </div>
                <h3><?php echo $en ? 'First session is free' : 'Първата тренировка е безплатна'; ?></h3>
                <p><?php echo $en ? 'Come see the pitch, meet the coaches, and train once with zero obligation before joining.' : 'Елате на терена, запознайте се с треньорите и опитайте без никакъв ангажимент.'; ?></p>
            </article>
            <article class="info-card">
                <div class="offer-badge-icon info-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>
                </div>
                <h3><?php echo $en ? '65 € monthly fee' : 'Точно 65 € месечно'; ?></h3>
                <p><?php echo (defined('MS_CARD_PAYMENTS_LIVE') && MS_CARD_PAYMENTS_LIVE)
                    ? ($en ? 'One clear monthly fee with no hidden extras. Pay online by card (myPOS) or cash on the pitch.' : 'Една ясна месечна цена без скрити доплащания. Плащане с карта (myPOS) или в брой на терена.')
                    : ($en ? 'One clear monthly fee with no hidden extras. Paid in cash on the pitch to the coach.' : 'Една ясна месечна цена без скрити доплащания. Заплаща се в брой на терена при треньора.'); ?></p>
            </article>
            <article class="info-card">
                <div class="offer-badge-icon info-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M20.38 3.46L16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg>
                </div>
                <h3><?php echo $en ? 'What to pack' : 'Какво да сложите в раницата'; ?></h3>
                <p><?php echo $en ? 'Sportswear, football socks, water bottle, and goalkeeper gloves (only if playing in goal).' : 'Спортно облекло, калци, вода и вратарски ръкавици (само ако ще пази). Предишен опит не се иска.'; ?></p>
            </article>
        </div>
    </section>

    <section class="training-faq">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $en ? 'Good to know' : 'Полезна информация'; ?></p>
                <h2><?php echo $en ? 'Frequently asked questions' : 'Често задавани въпроси'; ?></h2>
            </div>
        </div>
        <div class="faq-grid">
            <details>
                <summary><?php echo $en ? 'Do you offer goalkeeper training?' : 'Има ли вратарски тренировки?'; ?></summary>
                <p><?php echo $en ? 'Yes - goalkeeper work is built right into both the 7-12 and 13-16 groups.' : 'Да - вратарската подготовка върви директно в двете групи (7-12 и 13-16 г.), за да усещат вратарите истински удари и игрови ситуации.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'Can a child join mid-season or mid-month?' : 'Може ли дете да се запише по средата на месеца?'; ?></summary>
                <p><?php echo $en ? 'Yes - children can join at any time during the month or season. Call us to pick a group.' : 'Да - детето може да се включи по всяко време на месеца или сезона.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'Is previous football experience required?' : 'Ами ако детето никога не е тренирало футбол?'; ?></summary>
                <p><?php echo $en ? 'No prior experience is required - coaches work step by step with beginners and advanced kids alike.' : 'Не е нужен предишен опит - треньорите работят постепенно както с начинаещи, така и с по-опитни деца.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'Do sessions change during school holidays or bad weather?' : 'Променя ли се графикът през ваканциите или при лошо време?'; ?></summary>
                <p><?php echo $en ? 'If holidays or heavy rain force a schedule adjustment, coaches notify parents in advance.' : 'При празници, ваканция или силен дъжд треньорите уведомяват родителите предварително за промяна в часа.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'What is the monthly fee and how do we pay?' : 'Каква е месечната такса и как се заплаща?'; ?></summary>
                <p><?php echo (defined('MS_CARD_PAYMENTS_LIVE') && MS_CARD_PAYMENTS_LIVE)
                    ? ($en ? 'The first training session is free. After that, the monthly fee is 65 € (paid online by card via myPOS or in cash on the pitch).' : 'Първата тренировка е безплатна. След това месечната такса е 65 € и може да се плати онлайн с карта (myPOS) или в брой на терена.')
                    : ($en ? 'The first training session is free. After that, the monthly fee is 65 €, paid in cash on the pitch directly to the coach.' : 'Първата тренировка е безплатна. След това месечната такса е 65 € и се заплаща в брой на терена при треньора.'); ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'What should my child bring to the first session?' : 'Какво трябва да носи детето на първата тренировка?'; ?></summary>
                <p><?php echo $en ? 'Comfortable sportswear, turf/astro football boots, shin pads, football socks, water bottle (and gloves if playing goalkeeper). No club kit is needed on day one.' : 'Удобен спортен екип, обувки за изкуствена трева (стоножки), кори, калци и бутилка вода (плюс ръкавици за вратари). Не е нужен клубен екип за първия път.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'Do the teams play in official matches and tournaments?' : 'Участват ли децата в официални мачове и турнири?'; ?></summary>
                <p><?php echo $en ? 'Yes - Marev Stars teams compete in official BFU Zone Varna competitions as well as local and regional youth tournaments.' : 'Да - отборите на ФК Марев Старс участват в официалните първенства на БФС (Зона Варна) и в регионални детско-юношески турнири.'; ?></p>
            </details>
            <details>
                <summary><?php echo $en ? 'Where are the pitches and how do we sign up?' : 'Къде точно са терените и как да се запишем?'; ?></summary>
                <p><?php echo $en ? 'Group sessions take place at Studentska Sports Ground (Zhechka Karamfilova Pitch), and 1-on-1 training on ul. Fernando Magellan. Call 089 917 3417 or email support@marevstars.com.' : 'Груповите тренировки са на СК „Студентска“ (игрище „Жечка Карамфилова“), а индивидуалните на ул. „Фернандо Магелан“. Запишете се на 089 917 3417 или на support@marevstars.com.'; ?></p>
            </details>
        </div>
    </section>
    <?php
    return ob_get_clean();
});

/* Shortcode: Coaches Page [marevstars_coaches] */
add_shortcode('marevstars_coaches', function () {
    $en     = (marevstars_lang() === 'en');
    $assets = get_template_directory_uri() . '/assets';
    $coaches = [
        [
            'img'  => 'todor.jpg',
            'name' => $en ? 'Todor Marev' : 'Тодор Марев',
            'role' => $en ? 'Senior Coach' : 'Старши треньор',
            'hi'   => $en ? '530 appearances for Cherno More · Club all-time record' : '530 мача за ПФК „Черно море“ · №1 в историята на клуба',
            'tags' => $en ? ['530 Cherno More apps', '16 Bulgaria senior caps', '3× Varna Player of the Year'] : ['530 мача за „Черно море“', '16 мача за България „А“', '3× Футболист на Варна'],
            'sum'  => $en ? 'Former defender and long-serving Cherno More player, with deep experience in youth development and women’s football.' : 'Бивш защитник и дългогодишен капитан на „Черно море“, с богат опит в клубната школа и женския футбол.',
            'bio'  => $en
                ? 'Todor Boychev Marev is a legendary Bulgarian footballer and defender who holds Cherno More Varna’s top-flight appearance record with 422 matches. Born in 1953, he progressed through every youth level of the club before making his senior debut in 1972. He played 530 official matches for Cherno More in total - a national record for appearances with a single club. He earned 16 senior caps for Bulgaria and 36 for the youth national sides, and won Footballer of Varna in three consecutive seasons (1976, 1977, 1978). After retiring, he coached in Cherno More’s academy and led Grand Hotel Varna’s women’s team to two league titles.'
                : 'Тодор Бойчев Марев е легендарен български футболист и защитник, рекордьор по участия за ПФК „Черно море“ (Варна) в А група с 422 мача. Роден е през 1953 г. и преминава през всички формации на „моряците“, като дебютира за мъжкия отбор през 1972 г. Изиграва общо 530 официални срещи за клуба, което е национален рекорд за мачове с един екип. В националния отбор на България записва 16 участия за „А“ тима и 36 за юношеските и младежки формации. Носител е на наградата „Футболист на Варна“ в три поредни сезона (1976, 1977, 1978). След края на състезателната си кариера се отдава на треньорска дейност в школата на „Черно море“ и успешно води дамския отбор „Грандхотел Варна“ до две шампионски титли.',
        ],
        [
            'img'  => 'marev.jpg',
            'name' => $en ? 'Blagovest Marev' : 'Благовест Марев',
            'role' => $en ? 'Head Coach' : 'Главен треньор',
            'hi'   => $en ? 'Maltese Champion & Bulgaria Futsal International' : 'Шампион на Малта и национал по футзал',
            'tags' => $en ? ['Maltese Champion', 'Bulgaria Futsal Int.', 'Cherno More Academy'] : ['Шампион на Малта', 'Национал по футзал', 'Юноша на „Черно море“'],
            'sum'  => $en ? 'Long-time footballer and futsal international with championship experience in Bulgaria, Croatia, and Malta.' : 'Дългогодишен състезател и национал с опит във футбола и футзала в България, Хърватия и Малта.',
            'bio'  => $en
                ? 'Blagovest Todorov Marev was born on 21 April 1983 in Varna. A Cherno More academy graduate, he later played for Dobrudzha and Kaliakra. From 2007 to 2009 he was part of MFC Varna, one of Bulgaria’s leading futsal sides. In 2009–2010 he played for Bitumina in Croatia before returning to Bulgaria to represent Grand Pro, MFC Varna and Odessos Hidroremont. In 2013 he joined Hibernians in Malta, winning the Maltese championship, and played a key part in the Bulgarian national futsal team’s strongest era.'
                : 'Благовест Тодоров Марев е роден на 21 април 1983 г. в град Варна. Юноша е на ПФК „Черно море“ (Варна), след което преминава през клубовете „Добруджа“ и „Калиакра“. От 2007 до 2009 г. е част от един от водещите български отбори по футзал - МФК „Варна“. През 2009-2010 г. се състезава за хърватския „Битумина“, а след завръщането си в България играе последователно за „Гранд Про“, МФК „Варна“ и „Одесос Хидроремонт“. През 2013 г. преминава в малтийския „Хибърниънс“, с който става шампион на Малта. С него са свързани и едни от най-големите успехи на националния ни отбор по футзал.',
        ],
        [
            'img'  => 'radev.jpg',
            'name' => $en ? 'Yordan Radev' : 'Йордан Радев',
            'role' => $en ? 'Coach' : 'Треньор',
            'hi'   => $en ? 'Bulgarian U19 Champion & Cherno More Captain (2018)' : 'Шампион на България U19 и капитан на „Черно море“ (2018)',
            'tags' => $en ? ['Cherno More U19 Champion', 'Dobrudzha & Spartak Pleven', 'Chernomorets Balchik'] : ['Шампион U19 с „Черно море“', '„Добруджа“ и „Спартак“ (Пл)', '„Черноморец“ (Балчик)'],
            'sum'  => $en ? 'Central defender, Cherno More U19 national champion, with senior experience in Bulgaria’s Second and Third Leagues.' : 'Централен защитник, юноша и шампион на България с „Черно море“ U19, с опит във Втора и Трета лига.',
            'bio'  => $en
                ? 'Yordan Angelov Radev was born on 14 June 2000 in Varna and plays as a central defender. A product of Cherno More Varna’s academy, he captained the club’s U19 side to the Bulgarian national championship title in 2018. At senior level he gained experience on loan at Spartak Pleven and Dobrudzha Dobrich before becoming a key defensive regular for FC Chernomorets Balchik in Bulgaria’s Second and Third Leagues.'
                : 'Йордан Ангелов Радев е роден на 14 юни 2000 г. във Варна и играе като централен защитник. Юноша е на ПФК „Черно море“ (Варна) и като капитан извежда отбора до 19 години до шампионската титла на България през 2018 г. В мъжкия футбол играе под наем за „Спартак“ (Плевен) и „Добруджа“ (Добрич), а след това се утвърждава като основен защитник на ФК „Черноморец“ (Балчик) във Втора и Трета лига.',
        ],
        [
            'img'  => 'yonko.jpg',
            'name' => $en ? 'Yonko Penev' : 'Йонко Пенев',
            'role' => $en ? 'Coach' : 'Треньор',
            'hi'   => $en ? 'PE Teacher (Dobri Chintulov) · Varna BFU Referee' : 'Учител по ФВС · Бивш съдия към БФС – Варна',
            'tags' => $en ? ['Varna BFU Referee', 'PE Teacher (Grades 1-4)', 'Varna Cup Medalist'] : ['Съдия на БФС · Варна', 'Учител по ФВС', 'Призьор „Купа Варна“'],
            'sum'  => $en ? 'PE teacher at Dobri Chintulov School and former BFU referee with rich experience in youth football.' : 'Спортен педагог в ОУ „Добри Чинтулов“ и бивш съдия на БФС с богат опит в детския футбол.',
            'bio'  => $en
                ? 'Yonko Penev is a Physical Education and Sports teacher at Dobri Chintulov Primary School in Varna, working daily with children in primary grades. He leads and prepares the school’s youth football squads for municipal competitions, winning bronze medals and top-three finishes in the Varna Cup school games. Alongside his teaching and youth coaching, he spent years officiating matches in Bulgaria’s North-East Third League, regional divisions, and youth championships as a referee under the Varna Zonal Council of the BFU.'
                : 'Йонко Пенев е учител по физическо възпитание и спорт в начален етап на ОУ „Добри Чинтулов“ – Варна, където ежедневно работи с деца от I до IV клас. Подготвя и ръководи училищните отбори по футбол (II–IV клас) в Ученическите игри, с които печели трети места и бронзови медали на градските турнири за „Купа Варна“. Успоредно с педагогическата дейност има дългогодишен опит като футболен съдия към Зоналния съвет на БФС – Варна с наряди в Североизточната Трета лига, областните групи и детско-юношеските първенства.',
        ],
        [
            'img'  => 'luben.jpg',
            'name' => $en ? 'Lyuben Lyubenov' : 'Любен Любенов',
            'role' => $en ? 'Coach' : 'Треньор',
            'hi'   => $en ? 'Former Chernomorets Balchik Midfielder' : 'Бивш полузащитник на „Черноморец“ (Балчик)',
            'tags' => $en ? ['Chernomorets Balchik', 'Second League 2018-2020', 'Midfielder'] : ['„Черноморец“ (Балчик)', 'Втора лига 2018-2020', 'Полузащитник'],
            'sum'  => $en ? 'Former Chernomorets Balchik Second League midfielder working with Marev Stars FC youth players.' : 'Бивш полузащитник на ФК „Черноморец“ (Балчик) във Втора лига, работещ с децата и юношите в клуба.',
            'bio'  => $en
                ? 'Lyuben Lazarov Lyubenov was born on 4 December 2000 and played as a midfielder. At senior level he joined FC Chernomorets Balchik in early 2019 and was part of the squad in Bulgaria’s Second Professional League during the 2018/2019 and 2019/2020 seasons. After finishing his active playing career, he turned to coaching and joined Marev Stars FC (Varna), working on the development of the club’s children and youth players.'
                : 'Любен Лазаров Любенов е роден на 4 декември 2000 г. и играе като полузащитник. В мъжкия футбол се присъединява към състава на ФК „Черноморец“ (Балчик) в началото на 2019 г. и е част от отбора във Втора професионална лига през сезоните 2018/2019 и 2019/2020. След приключване на активната си състезателна кариера се насочва към треньорската професия и става част от екипа на ФК „Марев Старс“ (Варна), където работи за развитието на децата и юношите в клуба.',
        ],
    ];
    ob_start();
    ?>
    <header class="page-heading">
        <p class="eyebrow"><?php echo $en ? 'Coaching staff · Varna' : 'Треньорски щаб · Варна'; ?></p>
        <h1><?php echo $en ? 'Our coaches' : 'Нашите треньори'; ?></h1>
        <p class="lead">
            <?php echo $en
                ? 'Children work with coaches who have actually played senior football for Cherno More, national teams, and pro leagues.'
                : 'Децата работят с хора, играли истински футбол в „Черно море“, националните отбори и професионалните лиги.'; ?>
        </p>
    </header>

    <section class="coach-grid coach-grid-club">
        <?php foreach ($coaches as $c) : ?>
        <article class="coach-card coach-club-card">
            <img class="coach-image" src="<?php echo esc_url($assets . '/' . $c['img']); ?>" alt="<?php echo esc_attr($c['name']); ?>" loading="lazy">
            <div class="coach-copy">
                <span class="club-tag"><?php echo esc_html($c['role']); ?></span>
                <h2><?php echo esc_html($c['name']); ?></h2>
                <p class="coach-highlight"><?php echo esc_html($c['hi']); ?></p>
                <div class="coach-tags">
                    <?php foreach ($c['tags'] as $t) : ?><span><?php echo esc_html($t); ?></span><?php endforeach; ?>
                </div>
                <p><?php echo esc_html($c['sum']); ?></p>
                <details class="coach-bio">
                    <summary><?php echo $en ? 'Full football biography' : 'Пълна футболна биография'; ?></summary>
                    <p><?php echo esc_html($c['bio']); ?></p>
                </details>
            </div>
        </article>
        <?php endforeach; ?>
    </section>

    <section class="contact-banner-pitch">
        <div>
            <p class="eyebrow eyebrow-pitch"><?php echo $en ? 'Book a trial session' : 'Записване за тренировка'; ?></p>
            <h2><?php echo $en ? 'Talk directly to Head Coach Blagovest Marev' : 'Говорите направо с Благовест Марев'; ?></h2>
            <p><?php echo $en
                ? 'Call to book your child’s free first session, or send an email to <a href="mailto:support@marevstars.com" style="color:var(--gold);font-weight:600;">support@marevstars.com</a>.'
                : 'Обадете се да уговорим безплатната първа тренировка или ни пишете на <a href="mailto:support@marevstars.com" style="color:var(--gold);font-weight:600;">support@marevstars.com</a>.'; ?></p>
        </div>
        <div class="actions" style="margin-top:0;">
            <a class="button" href="tel:+359899173417">089 917 3417</a>
            <a class="button button-outline" href="<?php echo esc_url($en ? home_url('/en/training/') : home_url('/trenirovki/')); ?>"><?php echo $en ? 'Schedule' : 'График'; ?></a>
        </div>
    </section>
    <?php
    return ob_get_clean();
});

/* Shortcode: Contact Page [marevstars_contact] */
add_shortcode('marevstars_contact', function () {
    $en     = (marevstars_lang() === 'en');
    $assets = get_template_directory_uri() . '/assets';
    $map_studentska = 'https://www.google.com/maps/search/?api=1&query=%D0%A1%D0%BF%D0%BE%D1%80%D1%82%D0%BD%D0%B0+%D0%BF%D0%BB%D0%BE%D1%89%D0%B0%D0%B4%D0%BA%D0%B0+%D0%A1%D1%82%D1%83%D0%B4%D0%B5%D0%BD%D1%82%D1%81%D0%BA%D0%B0+%D0%92%D0%B0%D1%80%D0%BD%D0%B0';
    $map_magellan   = 'https://www.google.com/maps/search/?api=1&query=%D1%83%D0%BB.+%D0%A4%D0%B5%D1%80%D0%BD%D0%B0%D0%BD%D0%B4%D0%BE+%D0%9C%D0%B0%D0%B3%D0%B5%D0%BB%D0%B0%D0%BD+%D0%92%D0%B0%D1%80%D0%BD%D0%B0';
    ob_start();
    ?>
    <header class="page-heading">
        <p class="eyebrow"><?php echo $en ? 'Club contact · Varna' : 'Контакти · Варна'; ?></p>
        <h1><?php echo $en ? 'Contact Marev Stars FC' : 'Свържете се с нас'; ?></h1>
        <p class="lead">
            <?php echo $en
                ? 'For trial session booking, group placement or individual training, contact Head Coach Blagovest Marev directly.'
                : 'За записване за пробна тренировка, въпроси за групите или индивидуални занимания, свържете се директно с главния треньор Благовест Марев.'; ?>
        </p>
    </header>

    <section class="contact-club-grid">
        <article class="contact-panel contact-panel-call">
            <div class="contact-coach-head">
                <img src="<?php echo esc_url(marevstars_logo_url('full')); ?>" alt="ФК Марев Старс" width="56" height="56">
                <div>
                    <p class="eyebrow"><?php echo $en ? 'Direct line' : 'Директна връзка'; ?></p>
                    <h2><?php echo $en ? 'Blagovest Marev' : 'Благовест Марев'; ?></h2>
                    <span><?php echo $en ? 'Head Coach · Marev Stars FC' : 'Главен треньор · ФК Марев Старс'; ?></span>
                </div>
            </div>
            <p class="contact-copy">
                <?php echo $en
                    ? 'Call directly to choose the right age group (7-12 or 13-16) and book a free trial session.'
                    : 'Обадете се директно, за да изберем групата (7-12 или 13-16 г.) и да уговорим безплатна първа тренировка.'; ?>
            </p>
            <div class="contact-cta-row">
                <a class="button" href="tel:+359899173417">089 917 3417</a>
                <a class="button button-outline" href="mailto:support@marevstars.com">support@marevstars.com</a>
            </div>
            <dl class="contact-info-list">
                <div>
                    <dt><?php echo $en ? 'First session' : 'Първа тренировка'; ?></dt>
                    <dd><?php echo $en ? 'Free of charge' : 'Безплатна'; ?></dd>
                </div>
                <div>
                    <dt><?php echo $en ? 'Monthly fee' : 'Месечна такса'; ?></dt>
                    <dd>65 €</dd>
                </div>
                <div>
                    <dt><?php echo $en ? 'Age groups' : 'Възрастови групи'; ?></dt>
                    <dd><?php echo $en ? '7-12 &amp; 13-16 yrs' : '7-12 и 13-16 г.'; ?></dd>
                </div>
                <div>
                    <dt><?php echo $en ? 'Legal ID (EIK)' : 'ЕИК / БУЛСТАТ'; ?></dt>
                    <dd>177117526</dd>
                </div>
            </dl>
            <div class="ms-contact-legal">
                <strong><?php echo $en ? 'Official Club Identification' : 'Официални данни на клуба'; ?></strong>
                <p>
                    <?php echo $en
                        ? 'Association "Football Club Marev Stars" · EIK: 177117526 · Registered seat: 4 Baucher St., Entr. B, Fl. 8, Apt. 44, Primorski District, 9000 Varna, Bulgaria'
                        : 'Сдружение „Футболен клуб Марев Старс“ · ЕИК: 177117526 · Седалище: гр. Варна, п.к. 9000, р-н Приморски, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44'; ?>
                </p>
            </div>
            <div class="contact-social-row">
                <a class="social-pill" href="https://www.facebook.com/marevstars/?locale=bg_BG" target="_blank" rel="noopener noreferrer">Facebook ↗</a>
                <a class="social-pill" href="https://www.youtube.com/@marevstars" target="_blank" rel="noopener noreferrer">YouTube ↗</a>
            </div>
        </article>

        <article class="contact-panel contact-panel-pitches">
            <div class="contact-pitch-media">
                <img src="<?php echo esc_url($assets . '/privateteren.jpg'); ?>" alt="Футболно игрище във Варна" width="1202" height="501" loading="lazy" decoding="async">
            </div>
            <div class="contact-pitches-body">
                <p class="eyebrow"><?php echo $en ? 'Training locations' : 'Тренировъчни бази'; ?></p>
                <h2><?php echo $en ? 'Where we train in Varna' : 'Къде тренираме във Варна'; ?></h2>
                <div class="venue-list">
                    <div class="venue-item">
                        <div>
                            <strong><?php echo $en ? 'Studentska Sports Ground - Zhechka Karamfilova Pitch' : 'СК „Студентска“ - игрище „Жечка Карамфилова“'; ?></strong>
                            <p><?php echo $en ? 'Group training: 7-12 yrs (Mon, Wed, Thu · 18:00–19:00) & 13-16 yrs (Mon, Wed, Fri · 20:00–21:00).' : 'Групови тренировки: 7-12 г. (Пон, Сря, Четв · 18:00-19:00) и 13-16 г. (Пон, Сря, Пет · 20:00-21:00).'; ?></p>
                        </div>
                        <a class="text-link" href="<?php echo esc_url($map_studentska); ?>" target="_blank" rel="noopener noreferrer"><?php echo $en ? 'Map' : 'Карта'; ?> ↗</a>
                    </div>
                    <div class="venue-item">
                        <div>
                            <strong><?php echo $en ? 'ul. “Fernando Magellan”, Varna' : 'ул. „Фернандо Магелан“, Варна'; ?></strong>
                            <p><?php echo $en ? 'Individual 1-on-1 training sessions arranged by appointment.' : 'Индивидуални тренировки по предварителна уговорка.'; ?></p>
                        </div>
                        <a class="text-link" href="<?php echo esc_url($map_magellan); ?>" target="_blank" rel="noopener noreferrer"><?php echo $en ? 'Map' : 'Карта'; ?> ↗</a>
                    </div>
                </div>
            </div>
        </article>
    </section>
    <?php
    return ob_get_clean();
});

/* Clean Bulgarian UI labels for WooCommerce shop cards & sorting */
add_filter('woocommerce_product_add_to_cart_text', function ($text, $product) {
    if (marevstars_lang() === 'en') {
        return $product->is_type('variable') ? 'Select size' : 'Pay / Order';
    }
    return $product->is_type('variable') ? 'Избери размер' : 'Поръчай / Плати';
}, 10, 2);

add_filter('woocommerce_product_single_add_to_cart_text', function ($text) {
    return (marevstars_lang() === 'en') ? 'Add to cart' : 'Добави в количката';
});

add_filter('woocommerce_catalog_orderby', function ($options) {
    if (marevstars_lang() === 'en') {
        return $options;
    }
    return [
        'menu_order' => 'Подредба по подразбиране',
        'popularity' => 'Най-поръчвани',
        'date'       => 'Най-нови',
        'price'      => 'Цена: ниска към висока',
        'price-desc' => 'Цена: висока към ниска',
    ];
});

add_filter('gettext', function ($translated, $text, $domain) {
    if ($domain !== 'woocommerce' || marevstars_lang() === 'en') {
        return $translated;
    }
    $map = [
        'Showing all %d results'                    => 'Активен абонамент (%d)',
        'Showing the single result'                 => 'Активен месечен абонамент',
        'Default sorting'                           => 'Подредба по подразбиране',
        'Product'                                   => 'Такса',
        'Price'                                     => 'Цена',
        'Quantity'                                  => 'Брой',
        'Subtotal'                                  => 'Междинна сума',
        'Total'                                     => 'Общо',
        'Cart totals'                               => 'Общо за плащане',
        'Proceed to checkout'                       => 'Продължи към плащане',
        'Coupon code'                               => 'Промо код',
        'Coupon:'                                   => 'Промо код:',
        'Apply coupon'                              => 'Приложи код',
        'Update cart'                               => 'Обнови',
        'Your order'                                => 'Вашата поръчка',
        'Place order'                               => 'Завърши поръчката',
        'I have read and agree to the website %s'   => 'Прочетох и приемам %s',
        'terms and conditions'                      => 'общите условия',
        'Your cart is currently empty.'             => 'Количката е празна в момента.',
        'Return to shop'                            => 'Към профила и таксата',
        'Billing details'                           => 'Данни на родител',
        'Order notes'                               => 'Име на детето, група и месец',
        'Dashboard'                                 => 'Табло и такса',
        'Orders'                                    => 'Моите плащания',
        'Addresses'                                 => 'Данни за контакт',
        'Account details'                           => 'Настройки на профила',
        'Log out'                                   => 'Изход',
        'First name'                                => 'Име',
        'Last name'                                 => 'Фамилия',
        'Display name'                              => 'Показвано име',
        'Email address'                             => 'Имейл адрес',
        'Password change'                           => 'Смяна на парола',
        'Current password (leave blank to leave unchanged)' => 'Текуща парола (оставете празно, ако не я сменяте)',
        'New password (leave blank to leave unchanged)'     => 'Нова парола (оставете празно, ако не я сменяте)',
        'Confirm new password'                      => 'Потвърдете новата парола',
        'Save changes'                              => 'Запази промените',
        'Login'                                     => 'Вход',
        'Register'                                  => 'Регистрация',
        'Username or email address'                 => 'Потребител или имейл',
        'Password'                                  => 'Парола',
        'Remember me'                               => 'Запомни ме',
        'Log in'                                    => 'Вход в профила',
        'Lost your password?'                       => 'Забравена парола?',
        'Billing address'                           => 'Данни на родител',
        'You have not set up this type of address yet.' => 'Все още няма попълнени данни.',
        'The following addresses will be used on the checkout page by default.' => 'Посочените данни се използват автоматично при плащане на месечната такса.',
        'Edit %s'                                   => 'Редактирай',
        'Edit'                                      => 'Редактирай',
        'Add'                                       => 'Добави',
        'Order'                                     => 'Поръчка',
        'Date'                                      => 'Дата',
        'Status'                                    => 'Статус',
        'Actions'                                   => 'Действия',
        'View'                                      => 'Преглед',
        'No order has been made yet.'               => 'Все още няма направени плащания.',
        'Browse products'                           => 'Към таксата за тренировки',
    ];
    return $map[$text] ?? $translated;
}, 10, 3);

/* Clean My Account tabs (remove Downloads, localize tab labels) */
add_filter('woocommerce_account_menu_items', function ($items) {
    unset($items['downloads']);
    $en = (marevstars_lang() === 'en');
    if (isset($items['dashboard']))    $items['dashboard']    = $en ? 'Dashboard & Fee' : 'Табло и такса';
    if (isset($items['orders']))       $items['orders']       = $en ? 'My Payments' : 'Моите плащания';
    if (isset($items['edit-address'])) $items['edit-address'] = $en ? 'Parent Details' : 'Данни на родител';
    if (isset($items['edit-account'])) $items['edit-account'] = $en ? 'Account Settings' : 'Настройки на профила';
    if (isset($items['customer-logout'])) $items['customer-logout'] = $en ? 'Log out' : 'Изход';
    return $items;
}, 99);

/* Keep only Billing info on Addresses tab (hide unused Shipping address card) */
add_filter('woocommerce_my_account_get_addresses', function ($addresses) {
    $en = (marevstars_lang() === 'en');
    return ['billing' => $en ? 'Parent Details' : 'Данни на родител'];
});

/* Allow saving Display Name / Email in Account Details even if First/Last name are blank or Chrome autofilled password_current */
add_filter('woocommerce_save_account_details_required_fields', function ($required) {
    unset($required['account_first_name'], $required['account_last_name']);
    return $required;
});

/* Native Marev Stars Club Email 2FA (replaces plain wp-login.php Two-Factor screen cleanly) */
add_action('plugins_loaded', function () {
    if (class_exists('Two_Factor_Core')) {
        remove_action('wp_login', ['Two_Factor_Core', 'wp_login'], 10);
    }
}, 99);

function ms_user_has_2fa($user_id) {
    if (get_user_meta($user_id, '_ms_2fa_enabled', true) === 'yes') {
        return true;
    }
    $tfa = get_user_meta($user_id, '_two_factor_enabled_providers', true);
    return is_array($tfa) && !empty($tfa);
}

function ms_set_user_2fa($user_id, $enabled) {
    if ($enabled) {
        update_user_meta($user_id, '_ms_2fa_enabled', 'yes');
        update_user_meta($user_id, '_two_factor_enabled_providers', ['Two_Factor_Email']);
        update_user_meta($user_id, '_two_factor_provider', 'Two_Factor_Email');
    } else {
        delete_user_meta($user_id, '_ms_2fa_enabled');
        delete_user_meta($user_id, '_two_factor_enabled_providers');
        delete_user_meta($user_id, '_two_factor_provider');
    }
}

function ms_send_2fa_email($to_email, $code, $is_resend = false) {
    $en      = (marevstars_lang() === 'en');
    $subject = $en ? 'Verification Code - Marev Stars FC' : ($is_resend ? 'Нов код за потвърждение - ФК Марев Старс' : 'Код за вход в профила - ФК Марев Старс');
    $heading = $en ? 'Confirm your sign-in' : 'Потвърдете входа си';
    $intro   = $en ? 'Use the 6-digit security code below to finish signing in to the club portal:' : 'Използвайте 6-цифрения код по-долу, за да завършите входа си в клубния портал:';
    $note    = $en ? 'This code expires in 10 minutes. If you did not attempt to sign in, ignore this email.' : 'Кодът е валиден 10 минути. Ако не сте правили опит за вход, игнорирайте това писмо.';
    $html = '<!DOCTYPE html><html><body style="margin:0;padding:0;background-color:#f3f5f8;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;">'
          . '<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f3f5f8;padding:28px 14px;"><tr><td align="center">'
          . '<table border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:520px;background-color:#ffffff;border:1px solid #dfe6ee;border-top:4px solid #0b2033;border-radius:10px;overflow:hidden;">'
          . '<tr><td style="padding:24px 30px 16px;border-bottom:1px solid #eef2f6;"><div style="font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#144d7e;margin:0 0 6px;">' . ($en ? 'MAREV STARS FC · VARNA' : 'ФК МАРЕВ СТАРС · ВАРНА') . '</div><h1 style="margin:0;font-size:20px;font-weight:700;color:#0f172a;">' . esc_html($heading) . '</h1></td></tr>'
          . '<tr><td style="padding:24px 30px;color:#1e293b;font-size:15px;line-height:1.6;"><p style="margin:0 0 18px;">' . esc_html($intro) . '</p>'
          . '<div style="margin:0 0 18px;padding:16px 20px;text-align:center;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;font-family:Consolas,Monaco,monospace;font-size:30px;font-weight:800;letter-spacing:10px;color:#0b2033;">' . esc_html($code) . '</div>'
          . '<p style="margin:0;font-size:13px;color:#64748b;">' . esc_html($note) . '</p></td></tr>'
          . '<tr><td style="padding:14px 30px;background:#f8fafc;border-top:1px solid #eef2f6;font-size:12px;color:#64748b;">support@marevstars.com · 089 917 3417 · marevstars.com</td></tr>'
          . '</table></td></tr></table></body></html>';
    return wp_mail($to_email, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);
}

add_action('wp_loaded', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !function_exists('wc_get_page_permalink')) {
        return;
    }
    $acct_url = wc_get_page_permalink('myaccount');

    // Step 2A: Verify 6-digit club 2FA code submitted on /moyat-profil/
    if (isset($_POST['ms_2fa_action']) && $_POST['ms_2fa_action'] === 'verify') {
        if (!isset($_POST['ms_2fa_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_2fa_nonce'])), 'ms_2fa_act')) {
            wc_add_notice('Невалиден ключ за сигурност. Опитайте отново.', 'error');
            return;
        }
        $token = sanitize_text_field(wp_unslash($_POST['ms_2fa_token'] ?? ''));
        $code  = preg_replace('/\D+/', '', (string) wp_unslash($_POST['ms_2fa_code'] ?? ''));
        $state = $token ? get_transient('ms_2fa_' . $token) : false;

        if (!is_array($state) || empty($state['user_id']) || empty($state['code_hash'])) {
            wp_safe_redirect(add_query_arg('ms_2fa_err', 'expired', $acct_url));
            exit;
        }
        if ((int) ($state['attempts'] ?? 0) >= 5) {
            delete_transient('ms_2fa_' . $token);
            wp_safe_redirect(add_query_arg('ms_2fa_err', 'expired', $acct_url));
            exit;
        }
        if ($code === '' || !wp_check_password($code, $state['code_hash'])) {
            $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
            set_transient('ms_2fa_' . $token, $state, 600);
            wp_safe_redirect(add_query_arg(['ms_2fa' => $token, 'ms_2fa_err' => 'invalid'], $acct_url));
            exit;
        }

        $uid      = (int) $state['user_id'];
        $remember = !empty($state['remember']);
        $post_2fa = !empty($state['redirect']) ? wp_validate_redirect((string) $state['redirect'], $acct_url) : $acct_url;
        delete_transient('ms_2fa_' . $token);
        wp_set_current_user($uid);
        wp_set_auth_cookie($uid, $remember);
        $user = get_userdata($uid);
        if ($user) {
            do_action('wp_login', $user->user_login, $user);
        }
        wp_safe_redirect($post_2fa);
        exit;
    }

    // Step 2B: Resend fresh 6-digit code
    if (isset($_POST['ms_2fa_action']) && $_POST['ms_2fa_action'] === 'resend') {
        if (!isset($_POST['ms_2fa_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_2fa_nonce'])), 'ms_2fa_act')) {
            return;
        }
        $token = sanitize_text_field(wp_unslash($_POST['ms_2fa_token'] ?? ''));
        $state = $token ? get_transient('ms_2fa_' . $token) : false;
        if (is_array($state) && !empty($state['user_id'])) {
            $u = get_userdata((int) $state['user_id']);
            if ($u) {
                $new_code = (string) wp_rand(100000, 999999);
                $state['code_hash'] = wp_hash_password($new_code);
                $state['attempts']  = 0;
                set_transient('ms_2fa_' . $token, $state, 600);
                ms_send_2fa_email($u->user_email, $new_code, true);
                wp_safe_redirect(add_query_arg(['ms_2fa' => $token, 'ms_2fa_resent' => '1'], $acct_url));
                exit;
            }
        }
        wp_safe_redirect(add_query_arg('ms_2fa_err', 'expired', $acct_url));
        exit;
    }

    // Step 1: Intercept WooCommerce login form before WC_Form_Handler::process_login (runs at priority 20)
    if (!empty($_POST['login']) && !empty($_POST['woocommerce-login-nonce'])) {
        $nonce_val = sanitize_text_field(wp_unslash($_POST['woocommerce-login-nonce']));
        if (!wp_verify_nonce($nonce_val, 'woocommerce-login')) {
            return;
        }
        $creds = [
            'user_login'    => trim((string) wp_unslash($_POST['username'] ?? '')),
            'user_password' => (string) wp_unslash($_POST['password'] ?? ''),
            'remember'      => !empty($_POST['rememberme']),
        ];
        if (is_email($creds['user_login'])) {
            $u_by_email = get_user_by('email', $creds['user_login']);
            if ($u_by_email) {
                $creds['user_login'] = $u_by_email->user_login;
            }
        }
        // Prevent WooCommerce from double-running authenticate (and burning single-use Turnstile token)
        unset($_POST['login']);

        $user = wp_authenticate($creds['user_login'], $creds['user_password']);
        if (is_wp_error($user)) {
            wc_add_notice($user->get_error_message(), 'error');
            return;
        }

        $raw_redir = !empty($_POST['redirect']) ? wp_unslash($_POST['redirect']) : (!empty($_REQUEST['redirect_to']) ? wp_unslash($_REQUEST['redirect_to']) : '');
        $redir     = $raw_redir !== '' ? wp_validate_redirect((string) $raw_redir, $acct_url) : $acct_url;

        if (ms_user_has_2fa($user->ID)) {
            $code  = (string) wp_rand(100000, 999999);
            $token = wp_generate_password(24, false, false);
            set_transient('ms_2fa_' . $token, [
                'user_id'   => (int) $user->ID,
                'code_hash' => wp_hash_password($code),
                'remember'  => !empty($creds['remember']),
                'redirect'  => $redir,
                'attempts'  => 0,
            ], 600);
            ms_send_2fa_email($user->user_email, $code, false);
            wp_safe_redirect(add_query_arg('ms_2fa', $token, $acct_url));
            exit;
        }

        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, !empty($creds['remember']));
        do_action('wp_login', $user->user_login, $user);
        wp_safe_redirect($redir);
        exit;
    }
}, 15);

add_action('wp_loaded', function () {
    if (isset($_POST['action']) && $_POST['action'] === 'save_account_details') {
        $p1 = trim((string) ($_POST['password_1'] ?? ''));
        $p2 = trim((string) ($_POST['password_2'] ?? ''));
        if ($p1 === '' && $p2 === '') {
            unset($_POST['password_current']);
        }
    }
}, 15);

add_action('wp_footer', function () {
    if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('edit-account')) {
        echo '<script>setTimeout(function(){var el=document.getElementById("password_current");if(el){el.value="";el.setAttribute("autocomplete","new-password");}},120);</script>';
    }
});

/* Register Coach role with WooCommerce Order + Players/Fixtures/News access */
add_action('init', function () {
    if (!get_role('ms_coach')) {
        $sm = get_role('shop_manager');
        $caps = $sm ? $sm->capabilities : ['read' => true, 'edit_posts' => true];
        add_role('ms_coach', 'Треньор (ФК Марев Старс)', $caps);
    }
});

/* Admin Orders Table: show Player / Group / Month note directly in WooCommerce -> Orders */
$ms_add_player_col = function ($columns) {
    $new = [];
    foreach ($columns as $k => $v) {
        $new[$k] = $v;
        if ($k === 'order_number') {
            $new['ms_player_note'] = 'Дете / Група / Месец';
        }
    }
    return $new;
};
add_filter('manage_edit-shop_order_columns', $ms_add_player_col, 20);
add_filter('manage_woocommerce_page_wc-orders_columns', $ms_add_player_col, 20);

$ms_render_player_col = function ($col, $order_or_id) {
    if ($col !== 'ms_player_note') {
        return;
    }
    $order = is_object($order_or_id) ? $order_or_id : wc_get_order($order_or_id);
    if (!$order) {
        return;
    }
    $note = trim((string) $order->get_customer_note());
    echo $note !== '' ? esc_html($note) : '<span style="color:#888;">-</span>';
};
add_action('manage_shop_order_posts_custom_column', $ms_render_player_col, 20, 2);
add_action('manage_woocommerce_page_wc-orders_custom_column', $ms_render_player_col, 20, 2);

add_filter('ngettext', function ($translated, $single, $plural, $number, $domain) {
    if ($domain !== 'woocommerce' || marevstars_lang() === 'en') {
        return $translated;
    }
    if ($single === 'Showing the single result') {
        return ($number === 1) ? 'Активен месечен абонамент' : sprintf('Показани са %d услуги', $number);
    }
    return $translated;
}, 10, 5);

/* Hide sort dropdown & result count when only 1 product exists */
add_action('woocommerce_before_shop_loop', function () {
    global $wp_query;
    if ($wp_query && isset($wp_query->found_posts) && (int) $wp_query->found_posts <= 1) {
        remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
        remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
    }
}, 5);

add_filter('woocommerce_return_to_shop_redirect', function () {
    return function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/');
});

/* Current Calendar Month Helpers & Live Payment Feature Switches (false while waiting for live myPOS -> flip both to true when live) */
if (!defined('MS_ENFORCE_MONTHLY_COOLDOWN')) {
    define('MS_ENFORCE_MONTHLY_COOLDOWN', false);
}
if (!defined('MS_CARD_PAYMENTS_LIVE')) {
    define('MS_CARD_PAYMENTS_LIVE', false);
}

/* Hide myPOS card gateway from regular members while still pending live approval (staff/admin can always test Sandbox) */
add_filter('woocommerce_available_payment_gateways', function ($gateways) {
    if (!MS_CARD_PAYMENTS_LIVE && (!function_exists('ms_user_is_staff') || !ms_user_is_staff())) {
        foreach ($gateways as $id => $gw) {
            if (stripos((string) $id, 'mypos') !== false) {
                unset($gateways[$id]);
            }
        }
    }
    return $gateways;
}, 20);

function ms_current_billing_month_info() {
    $now_ts    = (int) current_time('timestamp');
    $m_num     = (int) date('n', $now_ts);
    $yr        = date('Y', $now_ts);
    $cur_ym    = date('Y-m', $now_ts);
    $months_bg = [1 => 'Януари', 2 => 'Февруари', 3 => 'Март', 4 => 'Април', 5 => 'Май', 6 => 'Юни', 7 => 'Юли', 8 => 'Август', 9 => 'Септември', 10 => 'Октомври', 11 => 'Ноември', 12 => 'Декември'];

    $next_ts   = strtotime('+1 month', strtotime(date('Y-m-01', $now_ts)));
    $next_m    = (int) date('n', $next_ts);
    $next_yr   = date('Y', $next_ts);
    $en        = (function_exists('marevstars_lang') && marevstars_lang() === 'en');

    $bg_lbl      = $months_bg[$m_num] . ' ' . $yr;
    $en_lbl      = date('F Y', $now_ts);
    $next_bg_lbl = $months_bg[$next_m] . ' ' . $next_yr;
    $next_en_lbl = date('F Y', $next_ts);

    return [
        'bg'          => $bg_lbl,
        'en'          => $en_lbl,
        'label'       => $en ? $en_lbl : $bg_lbl,
        'ym'          => $cur_ym,
        'next_bg'     => $next_bg_lbl,
        'next_en'     => $next_en_lbl,
        'next_label'  => $en ? $next_en_lbl : $next_bg_lbl,
        'next_date'   => '01.' . date('m.Y', $next_ts),
    ];
}

function ms_get_user_current_month_order($user_id = 0) {
    $info = ms_current_billing_month_info();
    $uid  = $user_id > 0 ? (int) $user_id : get_current_user_id();
    $res  = ['state' => 'due', 'order' => null, 'info' => $info, 'paid_count' => 0];
    if ($uid <= 0 || !function_exists('wc_get_orders')) {
        return $res;
    }

    $orders = wc_get_orders([
        'customer_id' => $uid,
        'limit'       => 25,
        'status'      => ['wc-completed', 'wc-processing', 'wc-on-hold'],
    ]);

    foreach ($orders as $co) {
        $st = $co->get_status();
        if ($st === 'completed') {
            $res['paid_count']++;
        }
        $om = trim((string) $co->get_meta('_ms_billing_month'));
        $is_cur_mo = ($om !== '')
            ? ($om === $info['bg'] || strcasecmp($om, $info['en']) === 0)
            : ($co->get_date_created() && $co->get_date_created()->date('Y-m') === $info['ym']);
        if (!$is_cur_mo) {
            continue;
        }
        if ($st === 'completed') {
            $res['state'] = 'paid';
            $res['order'] = $co;
        } elseif ($st === 'processing' && $res['state'] !== 'paid') {
            $res['state'] = 'processing';
            $res['order'] = $co;
        } elseif ($st === 'on-hold' && !in_array($res['state'], ['paid', 'processing'], true)) {
            $res['state'] = 'on_hold';
            $res['order'] = $co;
        }
    }
    return $res;
}

/* Disable Shop / Single Product / Cart screens completely -> send logged-in users directly to Checkout (with 65 EUR fee loaded), block duplicate monthly checkout */
add_action('template_redirect', function () {
    if (!function_exists('WC') || !function_exists('is_woocommerce') || wp_doing_ajax()) {
        return;
    }
    if (isset($_GET['ms_pay_fee'])) {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
        $mo = MS_ENFORCE_MONTHLY_COOLDOWN ? ms_get_user_current_month_order() : ['state' => 'due', 'info' => ms_current_billing_month_info()];
        if ($mo['state'] !== 'due') {
            $en = (marevstars_lang() === 'en');
            if (function_exists('wc_add_notice')) {
                wc_add_notice(
                    $en
                        ? 'Your fee for ' . $mo['info']['en'] . ' is already paid or in progress. Payment for ' . $mo['info']['next_en'] . ' opens on ' . $mo['info']['next_date'] . '.'
                        : 'Таксата за ' . $mo['info']['bg'] . ' вече е платена или се обработва. Плащането за ' . $mo['info']['next_bg'] . ' се отключва на ' . $mo['info']['next_date'] . ' г.',
                    'notice'
                );
            }
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
        $fee_id = function_exists('wc_get_product_id_by_sku') ? wc_get_product_id_by_sku('MS-FEE-65') : 0;
        if ($fee_id && WC()->cart) {
            WC()->cart->empty_cart();
            WC()->cart->add_to_cart($fee_id, 1);
            wp_safe_redirect(wc_get_checkout_url());
            exit;
        }
    }
    if (is_shop() || is_product() || is_cart()) {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
        $mo = MS_ENFORCE_MONTHLY_COOLDOWN ? ms_get_user_current_month_order() : ['state' => 'due'];
        if ($mo['state'] !== 'due') {
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
        $fee_id = function_exists('wc_get_product_id_by_sku') ? wc_get_product_id_by_sku('MS-FEE-65') : 0;
        if ($fee_id && WC()->cart && WC()->cart->is_empty()) {
            WC()->cart->add_to_cart($fee_id, 1);
        }
        wp_safe_redirect(wc_get_checkout_url());
        exit;
    }
    if (is_checkout()) {
        if (!is_user_logged_in()) {
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }
        if (MS_ENFORCE_MONTHLY_COOLDOWN && !is_wc_endpoint_url('order-received') && !is_wc_endpoint_url('order-pay')) {
            $mo = ms_get_user_current_month_order();
            if ($mo['state'] !== 'due') {
                $en = (marevstars_lang() === 'en');
                if (function_exists('wc_add_notice')) {
                    wc_add_notice(
                        $en
                            ? 'Your fee for ' . $mo['info']['en'] . ' is already paid or in progress. Payment for ' . $mo['info']['next_en'] . ' opens on ' . $mo['info']['next_date'] . '.'
                            : 'Таксата за ' . $mo['info']['bg'] . ' вече е платена или се обработва. Плащането за ' . $mo['info']['next_bg'] . ' се отключва на ' . $mo['info']['next_date'] . ' г.',
                        'notice'
                    );
                }
                wp_safe_redirect(wc_get_page_permalink('myaccount'));
                exit;
            }
        }
    }
});

/* Skip Cart screen after clicking Pay / Order -> straight to Checkout */
add_filter('woocommerce_add_to_cart_redirect', function () {
    return function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/porachka/');
});

/* Clean product thumbnail / icon clutter when no product photo is uploaded */
add_filter('woocommerce_cart_item_thumbnail', function ($thumb, $cart_item) {
    $pid = $cart_item['product_id'] ?? 0;
    return ($pid && has_post_thumbnail($pid)) ? $thumb : '';
}, 10, 2);

/* Simplify Checkout fields for quick fee payment without breaking myPOS validation */
add_filter('woocommerce_checkout_fields', function ($fields) {
    unset($fields['billing']['billing_company'], $fields['billing']['billing_address_2']);
    if (isset($fields['billing']['billing_city']) && empty($fields['billing']['billing_city']['default'])) {
        $fields['billing']['billing_city']['default'] = 'Варна';
    }
    if (isset($fields['billing']['billing_postcode']) && empty($fields['billing']['billing_postcode']['default'])) {
        $fields['billing']['billing_postcode']['default'] = '9000';
    }
    $en = (marevstars_lang() === 'en');
    $fields['billing']['ms_player_name'] = [
        'type'        => 'text',
        'label'       => $en ? 'Player full name' : 'Име и фамилия на детето',
        'placeholder' => $en ? 'e.g. Ivan Ivanov' : 'напр. Иван Иванов',
        'required'    => true,
        'class'       => ['form-row-first'],
        'priority'    => 25,
    ];
    $fields['billing']['ms_age_group'] = [
        'type'     => 'select',
        'label'    => $en ? 'Training group' : 'Възрастова група',
        'required' => true,
        'class'    => ['form-row-last'],
        'options'  => [
            '7-12'  => $en ? '7-12 years (Mon, Wed, Thu)' : '7-12 г. (Пон, Сря, Четв)',
            '13-16' => $en ? '13-16 years (Mon, Wed, Fri)' : '13-16 г. (Пон, Сря, Пет)',
        ],
        'priority' => 26,
    ];
    if (isset($fields['order']['order_comments'])) {
        $fields['order']['order_comments']['label'] = $en ? 'Additional notes' : 'Допълнителна бележка';
        $fields['order']['order_comments']['placeholder'] = $en ? 'Optional note for the coach' : 'По избор бележка към треньора';
    }
    return $fields;
});

/* Current Month Display (Locked strictly to current calendar month; next month opens on the 1st) */
add_action('woocommerce_before_checkout_billing_form', function () {
    $en   = (marevstars_lang() === 'en');
    $info = ms_current_billing_month_info();
    ?>
    <div class="ms-checkout-months" id="ms-month-selector">
        <p class="eyebrow"><?php echo $en ? 'Billing Period' : 'Месец за плащане'; ?></p>
        <input type="hidden" name="ms_billing_month" id="ms_billing_month" value="<?php echo esc_attr($info['label']); ?>">
        <div class="ms-month-tabs">
            <span class="ms-month-tab is-active is-locked-current">
                <?php echo esc_html($info['label']); ?>
            </span>
            <span class="ms-month-tab is-locked-next" title="<?php echo esc_attr($en ? 'Opens on ' . $info['next_date'] : 'Отключва се на ' . $info['next_date'] . ' г.'); ?>">
                &#128274; <?php echo esc_html($info['next_label']); ?> · <?php echo $en ? 'Opens ' . esc_html($info['next_date']) : 'От ' . esc_html($info['next_date']) . ' г.'; ?>
            </span>
        </div>
    </div>
    <?php
});

/* Enforce Current Month only + Prevent Duplicate Payment when MS_ENFORCE_MONTHLY_COOLDOWN is enabled */
add_action('woocommerce_after_checkout_validation', function ($data, $errors) {
    if (!MS_ENFORCE_MONTHLY_COOLDOWN) {
        return;
    }
    $mo = ms_get_user_current_month_order();
    if ($mo['state'] !== 'due') {
        $en = (marevstars_lang() === 'en');
        $errors->add(
            'ms_duplicate_month',
            $en
                ? 'Your fee for ' . $mo['info']['en'] . ' is already paid or in progress. You cannot pay twice for the same month; next month opens on ' . $mo['info']['next_date'] . '.'
                : 'Таксата за ' . $mo['info']['bg'] . ' вече е платена или се обработва. Не може да платите повторно за същия месец; следващият месец се отваря на ' . $mo['info']['next_date'] . ' г.'
        );
    }
}, 10, 2);

/* Save Current Month + Player + Age Group onto WooCommerce Order & Customer Note */
add_action('woocommerce_checkout_create_order', function ($order, $data) {
    $info   = ms_current_billing_month_info();
    $month  = $info['label'];
    $player = sanitize_text_field($_POST['ms_player_name'] ?? '');
    $group  = sanitize_text_field($_POST['ms_age_group'] ?? '');
    $order->update_meta_data('_ms_billing_month', $month);
    if ($player !== '') $order->update_meta_data('_ms_player_name', $player);
    if ($group !== '')  $order->update_meta_data('_ms_age_group', $group);

    $summary_parts = [];
    if ($month !== '')  $summary_parts[] = 'Месец: ' . $month;
    if ($player !== '') $summary_parts[] = 'Дете: ' . $player . ($group ? ' (' . $group . ' г.)' : '');
    $existing_note = trim((string) $order->get_customer_note());
    if (!empty($summary_parts)) {
        $prefix = implode(' · ', $summary_parts);
        $order->set_customer_note($existing_note !== '' ? ($prefix . ' - ' . $existing_note) : $prefix);
    }
}, 10, 2);

/* Show Month + Player summary neatly on Thank You / Order View & Emails */
add_action('woocommerce_order_details_before_order_table', function ($order) {
    $month  = $order->get_meta('_ms_billing_month');
    $player = $order->get_meta('_ms_player_name');
    $group  = $order->get_meta('_ms_age_group');
    if (!$month && !$player) return;
    $en = (marevstars_lang() === 'en');
    echo '<div class="ms-order-meta-box">';
    if ($month)  echo '<div><span>' . ($en ? 'Month' : 'Месец') . '</span><strong>' . esc_html($month) . '</strong></div>';
    if ($player) echo '<div><span>' . ($en ? 'Player' : 'Състезател') . '</span><strong>' . esc_html($player) . '</strong></div>';
    if ($group)  echo '<div><span>' . ($en ? 'Group' : 'Група') . '</span><strong>' . esc_html($group) . ' ' . ($en ? 'yrs' : 'г.') . '</strong></div>';
    echo '</div>';
});

/* Move Promo Code inside "Вашата поръчка" (#order_review) instead of separate top bar */
remove_action('woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10);
add_filter('woocommerce_coupons_enabled', '__return_true', 99);

add_action('woocommerce_review_order_after_order_total', function () {
    $en = (marevstars_lang() === 'en');
    ?>
    <tr class="ms-promo-row">
        <td colspan="2">
            <div class="ms-promo-box">
                <label for="ms_checkout_promo"><?php echo $en ? 'Promo code' : 'Промо код (ако имате)'; ?></label>
                <div class="ms-promo-controls">
                    <input type="text" id="ms_checkout_promo" class="input-text" placeholder="<?php echo esc_attr($en ? 'Enter code' : 'Въведете код'); ?>" autocomplete="off">
                    <button type="button" id="ms_apply_promo_btn" class="button button-outline"><?php echo $en ? 'Apply' : 'Приложи'; ?></button>
                </div>
                <div id="ms_promo_msg" class="ms-promo-msg" aria-live="polite"></div>
            </div>
            <script>
            (function(){
              var btn = document.getElementById('ms_apply_promo_btn');
              var inp = document.getElementById('ms_checkout_promo');
              var msg = document.getElementById('ms_promo_msg');
              if (!btn || !inp || btn.dataset.bound) return;
              btn.dataset.bound = '1';
              btn.addEventListener('click', function(){
                var code = (inp.value || '').trim();
                if (!code) { inp.focus(); return; }
                btn.disabled = true;
                var nonce = (window.wc_checkout_params && wc_checkout_params.apply_coupon_nonce) || '';
                var url = (window.wc_checkout_params && wc_checkout_params.wc_ajax_url)
                  ? wc_checkout_params.wc_ajax_url.toString().replace('%%endpoint%%', 'apply_coupon')
                  : '?wc-ajax=apply_coupon';
                var body = new URLSearchParams({ security: nonce, coupon_code: code });
                fetch(url, { method: 'POST', credentials: 'same-origin', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString() })
                  .then(function(r){ return r.text(); })
                  .then(function(html){
                    if (msg) msg.innerHTML = html;
                    if (window.jQuery) jQuery(document.body).trigger('update_checkout');
                  })
                  .finally(function(){ btn.disabled = false; });
              });
            })();
            </script>
        </td>
    </tr>
    <?php
});

/* Disable WooCommerce "Coming Soon" screen & keep Checkout permanently live */
add_filter('option_woocommerce_coming_soon', function () {
    return 'no';
});
add_filter('woocommerce_coming_soon_exclude', '__return_true');

/* 3-Step Checkout & Confirmation Progress Stepper (/porachka/ & order-received) */
function ms_render_checkout_steps($active_step = 2) {
    $en = (marevstars_lang() === 'en');
    $acct_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/moyat-profil/');
    $steps = [
        1 => ['label' => $en ? 'Monthly Fee' : 'Месечна такса', 'href' => $acct_url],
        2 => ['label' => $en ? 'Details & Payment' : 'Данни и плащане', 'href' => ''],
        3 => ['label' => $en ? 'Confirmation' : 'Потвърждение', 'href' => ''],
    ];
    echo '<nav class="ms-checkout-steps" aria-label="' . esc_attr($en ? 'Checkout steps' : 'Стъпки за плащане') . '">';
    foreach ($steps as $num => $step) {
        $is_done   = ($num < $active_step) || ($active_step === 3 && $num === 3);
        $is_active = ($num === $active_step && $active_step < 3);
        $cls = 'ms-step-item' . ($is_done ? ' is-done' : '') . ($is_active ? ' is-active' : '');
        $tag_open  = ($step['href'] !== '' && $num < $active_step) ? '<a class="' . $cls . '" href="' . esc_url($step['href']) . '">' : '<div class="' . $cls . '">';
        $tag_close = ($step['href'] !== '' && $num < $active_step) ? '</a>' : '</div>';
        echo $tag_open;
        echo '<span class="ms-step-num" aria-hidden="true">';
        if ($is_done) {
            echo '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
        } else {
            echo (int) $num;
        }
        echo '</span>';
        echo '<span class="ms-step-label">' . esc_html($step['label']) . '</span>';
        echo $tag_close;
    }
    echo '</nav>';
}
add_action('woocommerce_before_checkout_form', function () {
    ms_render_checkout_steps(2);
}, 5);
add_action('woocommerce_before_thankyou', function () {
    ms_render_checkout_steps(3);
}, 5);

/* Clean "Осигурено с myPOS" Trust & Card Strip under Place Order + strip raw myPOS gateway icon clutter */
add_filter('woocommerce_gateway_icon', function ($icon, $id) {
    if (stripos((string) $id, 'mypos') !== false) {
        return '';
    }
    return $icon;
}, 999, 2);

/* Shared "Осигурено с myPOS" badge helper (used on Checkout & Footer) */
function ms_render_mypos_badge($compact = false) {
    $en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    ?>
    <div class="<?php echo $compact ? 'ms-mypos-footer' : 'ms-mypos-top'; ?>">
        <span class="ms-mypos-lock" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </span>
        <span class="ms-mypos-label"><?php echo $en ? 'Secured with' : 'Осигурено с'; ?></span>
        <span class="ms-mypos-terminal-badge" aria-label="myPOS">
            <svg class="ms-mypos-terminal-svg" viewBox="0 0 42 46" width="28" height="31" aria-hidden="true">
                <path d="M12 10H8C5.8 10 4 11.8 4 14v24c0 2.2 1.8 4 4 4h24c2.2 0 4-1.8 4-4V16" fill="rgba(0,169,224,0.08)" stroke="#4f6f8a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                <text x="15" y="14" fill="#ffffff" font-family="Inter, Arial, sans-serif" font-size="11.5" font-weight="800" letter-spacing="0.4">POS</text>
                <text x="13" y="34" fill="#2cc2ff" font-family="Inter, Arial, sans-serif" font-size="11.5" font-weight="800" transform="rotate(-90 13 34)">my</text>
            </svg>
            <span class="ms-mypos-word"><b>my</b><span class="ms-mypos-pos">POS</span></span>
        </span>
    </div>
    <?php
}

add_action('woocommerce_review_order_after_submit', function () {
    if (!MS_CARD_PAYMENTS_LIVE && (!function_exists('ms_user_is_staff') || !ms_user_is_staff())) {
        return;
    }
    $en = (marevstars_lang() === 'en');
    ?>
    <div class="ms-mypos-trust">
        <?php ms_render_mypos_badge(false); ?>
        <div class="ms-mypos-cards">
            <span class="card-scheme-badge scheme-visa"><span>VISA</span></span>
            <span class="card-scheme-badge scheme-mc"><span class="mc-dots" aria-hidden="true"><i></i><i></i></span><span>Mastercard</span></span>
            <span class="card-scheme-badge scheme-apple"><span>Apple Pay</span></span>
            <span class="card-scheme-badge scheme-gpay"><span>Google Pay</span></span>
        </div>
        <p class="ms-mypos-sub">
            <?php echo $en ? 'Encrypted 256-bit SSL processing · Card data is never stored on club servers.' : 'Криптирано 256-bit SSL разплащане · Картовите данни не се съхраняват в сайта.'; ?>
        </p>
    </div>
    <?php
});

/* Clean Emails & Order Receipts: No top logo, no dark banner, no broken product icon/SKU, auto-complete paid online orders */
add_filter('wc_product_sku_enabled', '__return_false');
add_filter('woocommerce_email_mobile_messaging', '__return_empty_string');
add_filter('woocommerce_email_header_image_url', '__return_empty_string');
add_filter('woocommerce_feature_email_improvements_enabled', '__return_false');
/* Register custom WooCommerce statuses: В процес на доставка & Очакване да се вземе от клиент */
add_action('init', function () {
    $en = (marevstars_lang() === 'en');
    register_post_status('wc-in-delivery', [
        'label'                     => $en ? 'In delivery' : 'В процес на доставка',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop('В процес на доставка <span class="count">(%s)</span>', 'В процес на доставка <span class="count">(%s)</span>', 'marevstars'),
    ]);
    register_post_status('wc-ready-pickup', [
        'label'                     => $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop('Очаква вземане <span class="count">(%s)</span>', 'Очаква вземане <span class="count">(%s)</span>', 'marevstars'),
    ]);
}, 20);

add_filter('wc_order_statuses', function ($statuses) {
    $en  = (marevstars_lang() === 'en');
    $out = [];
    foreach ($statuses as $k => $v) {
        if (!$en) {
            if ($k === 'wc-processing') $v = 'Обработва се';
            elseif ($k === 'wc-on-hold') $v = 'Задържана';
            elseif ($k === 'wc-completed') $v = 'Приключена';
            elseif ($k === 'wc-cancelled') $v = 'Отказана';
            elseif ($k === 'wc-failed') $v = 'Провалена';
        }
        $out[$k] = $v;
        if ($k === 'wc-on-hold') {
            $out['wc-in-delivery']  = $en ? 'In delivery' : 'В процес на доставка';
            $out['wc-ready-pickup'] = $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент';
        }
    }
    if (!isset($out['wc-in-delivery'])) {
        $out['wc-in-delivery'] = $en ? 'In delivery' : 'В процес на доставка';
    }
    if (!isset($out['wc-ready-pickup'])) {
        $out['wc-ready-pickup'] = $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент';
    }
    return $out;
}, 20);

add_filter('wc_order_is_editable', function ($editable, $order) {
    if ($order && is_object($order) && in_array($order->get_status(), ['in-delivery', 'ready-pickup'], true)) {
        return true;
    }
    return $editable;
}, 10, 2);

add_action('admin_head', function () {
    ?>
    <style>
        .order-status.status-in-delivery { background: #dbeafe; color: #1e40af; }
        .order-status.status-ready-pickup { background: #fef3c7; color: #92400e; }
    </style>
    <?php
});

add_filter('woocommerce_payment_complete_order_status', function ($status, $order_id, $order) {
    return 'processing';
}, 20, 3);

add_filter('woocommerce_shop_order_list_table_prepare_items_query_args', function ($query_args) {
    if (is_admin() && empty($_GET['status']) && empty($_GET['s'])) {
        $query_args['status'] = ['wc-processing', 'wc-on-hold', 'wc-pending', 'wc-in-delivery', 'wc-ready-pickup'];
    }
    return $query_args;
});

/* Order shipping / waybill (Товарителница) helpers & HPOS-compatible Edit Order Meta Box */
function ms_get_order_shipping_info($order) {
    $courier = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_courier')) : '';
    $waybill = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_waybill_number')) : '';
    $note    = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_delivery_note')) : '';
    if (is_admin() && isset($_POST['ms_delivery_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_delivery_nonce'])), 'ms_save_order_delivery')) {
        if (isset($_POST['ms_courier']))        $courier = sanitize_text_field(wp_unslash($_POST['ms_courier']));
        if (isset($_POST['ms_waybill_number'])) $waybill = sanitize_text_field(wp_unslash($_POST['ms_waybill_number']));
        if (isset($_POST['ms_delivery_note']))  $note    = sanitize_text_field(wp_unslash($_POST['ms_delivery_note']));
    }
    return [
        'courier' => $courier,
        'waybill' => $waybill,
        'note'    => $note,
    ];
}

function ms_set_order_admin_notice(string $type, string $msg): void {
    $uid = get_current_user_id();
    if ($uid > 0) {
        set_transient('ms_wc_act_notice_' . $uid, ['type' => $type, 'msg' => $msg], 90);
    }
}

add_action('admin_notices', function () {
    $uid = get_current_user_id();
    if (!$uid) {
        return;
    }
    $n = get_transient('ms_wc_act_notice_' . $uid);
    if (is_array($n) && !empty($n['msg'])) {
        delete_transient('ms_wc_act_notice_' . $uid);
        $cls = ($n['type'] === 'error') ? 'notice-error' : (($n['type'] === 'warning') ? 'notice-warning' : 'notice-success');
        echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html($n['msg']) . '</p></div>';
    }
});

add_action('add_meta_boxes', function () {
    $screens = ['shop_order'];
    if (function_exists('wc_get_page_screen_id')) {
        $screens[] = wc_get_page_screen_id('shop-order');
    }
    foreach (array_unique(array_filter($screens)) as $scr) {
        add_meta_box(
            'ms_order_delivery_box',
            'Доставка и товарителница (ФК Марев Старс)',
            function ($post_or_order) {
                $order = is_a($post_or_order, 'WC_Order') ? $post_or_order : (function_exists('wc_get_order') ? wc_get_order($post_or_order->ID) : null);
                if (!$order) {
                    return;
                }
                $info = ms_get_order_shipping_info($order);
                wp_nonce_field('ms_save_order_delivery', 'ms_delivery_nonce');
                $couriers = [
                    ''                           => '- Изберете куриер / метод -',
                    'Еконт'                      => 'Еконт Експрес',
                    'Спиди'                      => 'Спиди',
                    'На стадиона (СК Студентска)' => 'Вземане от стадиона (СК „Студентска“)',
                    'Друг куриер'                => 'Друг куриер',
                ];
                ?>
                <p style="margin:4px 0 8px;">
                    <label for="ms_courier" style="display:block;font-weight:600;margin-bottom:4px;">Куриер / Начин на получаване</label>
                    <select id="ms_courier" name="ms_courier" style="width:100%;">
                        <?php foreach ($couriers as $ck => $cl) : ?>
                            <option value="<?php echo esc_attr($ck); ?>" <?php selected($info['courier'], $ck); ?>><?php echo esc_html($cl); ?></option>
                        <?php endforeach; ?>
                        <?php if ($info['courier'] !== '' && !isset($couriers[$info['courier']])) : ?>
                            <option value="<?php echo esc_attr($info['courier']); ?>" selected><?php echo esc_html($info['courier']); ?></option>
                        <?php endif; ?>
                    </select>
                </p>
                <p style="margin:0 0 8px;">
                    <label for="ms_waybill_number" style="display:block;font-weight:600;margin-bottom:4px;">Номер на товарителница</label>
                    <input type="text" id="ms_waybill_number" name="ms_waybill_number" value="<?php echo esc_attr($info['waybill']); ?>" placeholder="напр. 1050012345678" style="width:100%;font-family:monospace;">
                </p>
                <p style="margin:0 0 6px;">
                    <label for="ms_delivery_note" style="display:block;font-weight:600;margin-bottom:4px;">Офис / адрес или бележка за взимане</label>
                    <input type="text" id="ms_delivery_note" name="ms_delivery_note" value="<?php echo esc_attr($info['note']); ?>" placeholder="напр. Офис Еконт Чайка / Преди тренировка" style="width:100%;">
                </p>
                <p class="description" style="margin:6px 0 0;">Номерът на товарителницата се запазва с поръчката и се изпраща автоматично при статус „В процес на доставка“.</p>
                <?php
            },
            $scr,
            'side',
            'high'
        );
    }
});

/* Save waybill BEFORE WC_Meta_Box_Order_Data::save (priority 10) so status emails see the updated waybill immediately */
add_action('woocommerce_process_shop_order_meta', function ($order_id) {
    if (!isset($_POST['ms_delivery_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_delivery_nonce'])), 'ms_save_order_delivery')) {
        return;
    }
    $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
    if (!$order) {
        return;
    }
    $courier = isset($_POST['ms_courier']) ? sanitize_text_field(wp_unslash($_POST['ms_courier'])) : '';
    $waybill = isset($_POST['ms_waybill_number']) ? sanitize_text_field(wp_unslash($_POST['ms_waybill_number'])) : '';
    $note    = isset($_POST['ms_delivery_note']) ? sanitize_text_field(wp_unslash($_POST['ms_delivery_note'])) : '';
    $order->update_meta_data('_ms_courier', $courier);
    $order->update_meta_data('_ms_waybill_number', $waybill);
    $order->update_meta_data('_ms_delivery_note', $note);
    $order->save_meta_data();
}, 5);

add_action('woocommerce_admin_order_data_after_shipping_address', function ($order) {
    $info = ms_get_order_shipping_info($order);
    if ($info['waybill'] === '' && $info['courier'] === '' && $info['note'] === '') {
        return;
    }
    echo '<div style="margin-top:8px;padding:8px 10px;background:#f0f6fc;border-left:3px solid #2271b1;">';
    if ($info['courier'] !== '') {
        echo '<div><strong>Куриер:</strong> ' . esc_html($info['courier']) . '</div>';
    }
    if ($info['waybill'] !== '') {
        echo '<div><strong>Товарителница:</strong> <code>' . esc_html($info['waybill']) . '</code></div>';
    }
    if ($info['note'] !== '') {
        echo '<div><strong>Бележка доставка:</strong> ' . esc_html($info['note']) . '</div>';
    }
    echo '</div>';
});

add_action('woocommerce_order_details_after_order_table', function ($order) {
    $info = ms_get_order_shipping_info($order);
    if ($info['waybill'] === '' && $info['courier'] === '' && $info['note'] === '') {
        return;
    }
    $en = (marevstars_lang() === 'en');
    echo '<section class="club-surface" style="margin-top:16px;">';
    echo '<h2 style="margin:0 0 10px;font-size:1.1rem;">' . ($en ? 'Delivery & Tracking' : 'Доставка и товарителница') . '</h2>';
    if ($info['courier'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Courier:' : 'Куриер:') . '</strong> ' . esc_html($info['courier']) . '</p>';
    }
    if ($info['waybill'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Tracking number:' : 'Номер на товарителница:') . '</strong> <code>' . esc_html($info['waybill']) . '</code></p>';
    }
    if ($info['note'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Pickup / note:' : 'Уточнение:') . '</strong> ' . esc_html($info['note']) . '</p>';
    }
    echo '</section>';
});

add_filter('woocommerce_email_additional_content_new_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_processing_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_completed_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_on_hold_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_invoice', '__return_empty_string');

add_filter('woocommerce_email_heading_customer_processing_order', function ($heading, $order) {
    return (marevstars_lang() === 'en') ? 'Order Processing' : 'Поръчката се обработва';
}, 10, 2);

add_filter('woocommerce_email_subject_customer_processing_order', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (marevstars_lang() === 'en') ? ('Marev Stars FC - Order Processing' . $num) : ('ФК Марев Старс - Поръчката се обработва' . $num);
}, 10, 2);

add_filter('woocommerce_email_heading_customer_on_hold_order', function ($heading, $order) {
    return (marevstars_lang() === 'en') ? 'Order On Hold' : 'Поръчката е задържана';
}, 10, 2);

add_filter('woocommerce_email_subject_customer_on_hold_order', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (marevstars_lang() === 'en') ? ('Marev Stars FC - Order On Hold' . $num) : ('ФК Марев Старс - Задържана поръчка' . $num);
}, 10, 2);

add_filter('woocommerce_email_heading_customer_completed_order', function ($heading, $order) {
    return (marevstars_lang() === 'en') ? 'Order Completed' : 'Поръчката е приключена';
}, 10, 2);

add_filter('woocommerce_email_subject_customer_completed_order', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (marevstars_lang() === 'en') ? ('Marev Stars FC - Order Completed' . $num) : ('ФК Марев Старс - Приключена поръчка' . $num);
}, 10, 2);

add_filter('woocommerce_email_heading_customer_invoice', function ($heading, $order) {
    return (marevstars_lang() === 'en') ? 'Order Details' : 'Данни и статус на поръчката';
}, 10, 2);

add_filter('woocommerce_email_subject_customer_invoice', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (marevstars_lang() === 'en') ? ('Marev Stars FC - Order Details' . $num) : ('ФК Марев Старс - Данни за поръчка' . $num);
}, 10, 2);

add_filter('woocommerce_email_heading_new_order', function ($heading, $order) {
    return $order ? ('Нова онлайн поръчка #' . $order->get_order_number()) : $heading;
}, 10, 2);

add_filter('woocommerce_email_order_items_args', function ($args) {
    $args['show_image'] = false;
    $args['show_sku']   = false;
    return $args;
}, 999);

add_filter('woocommerce_order_item_thumbnail', '__return_empty_string', 999);
add_filter('woocommerce_order_item_permalink', function ($link, $item, $order) {
    if (did_action('woocommerce_email_header') > did_action('woocommerce_email_footer')) {
        return '';
    }
    return $link;
}, 999, 3);

/* Unified sleek receipt-card HTML for all order status emails & manual order actions */
function ms_render_receipt_email_card($order, $type, $en = false) {
    if (!$order || !is_object($order)) {
        return '';
    }
    $num    = $order->get_order_number();
    $name   = $order->get_billing_first_name() ?: ($order->get_formatted_billing_full_name() ?: ($en ? 'Member' : 'родител'));
    $month  = $order->get_meta('_ms_billing_month');
    $player = $order->get_meta('_ms_player_name');
    $group  = $order->get_meta('_ms_age_group');
    $total  = wp_strip_all_tags($order->get_formatted_order_total());
    $method = $order->get_payment_method_title();
    $ship   = ms_get_order_shipping_info($order);
    $orders_url = function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/moyat-profil/');

    $items_list = [];
    foreach ($order->get_items() as $item) {
        $items_list[] = $item->get_name() . ' × ' . $item->get_quantity();
    }
    $items_txt = implode(', ', $items_list);

    $cfg = [
        'completed'    => [
            'pill' => $en ? 'Completed' : 'Приключена',
            'p_bg' => '#dcfce7', 'p_fg' => '#15803d',
            'msg'  => $en ? "Your order (#{$num}) has been verified and marked as completed." : "Поръчка №{$num} беше проверена и приключена успешно.",
            'foot' => $en ? 'Everything is recorded in your account. Thank you!' : 'Поръчката е отчетена и записана в профила ви. Благодарим ви!',
        ],
        'processing'   => [
            'pill' => $en ? 'Processing' : 'Обработва се',
            'p_bg' => '#e0f2fe', 'p_fg' => '#0369a1',
            'msg'  => $en ? "Your order (#{$num}) has been received and is now being processed." : "Поръчка №{$num} беше получена и в момента се обработва.",
            'foot' => $en ? 'We will send you an email as soon as the status updates.' : 'Ще получите имейл веднага при следваща промяна в статуса.',
        ],
        'in-delivery'  => [
            'pill' => $en ? 'In delivery' : 'В процес на доставка',
            'p_bg' => '#dbeafe', 'p_fg' => '#1e40af',
            'msg'  => $en ? "Great news! Your order (#{$num}) is now in delivery." : "Страхотни новини! Поръчка №{$num} е предадена за доставка.",
            'foot' => $en ? 'Use the tracking number above to follow your shipment.' : 'Използвайте номера на товарителницата по-горе, за да проследите пратката.',
        ],
        'ready-pickup' => [
            'pill' => $en ? 'Ready for pickup' : 'Очаква получаване',
            'p_bg' => '#fef3c7', 'p_fg' => '#92400e',
            'msg'  => $en ? "Your order (#{$num}) is ready and waiting to be picked up." : "Поръчка №{$num} е готова и очаква да бъде взета.",
            'foot' => $en ? 'If you have questions about pickup time, reply to support@marevstars.com or call 089 917 3417.' : 'При въпроси относно получаването пишете на support@marevstars.com или се обадете на 089 917 3417.',
        ],
        'on-hold'      => [
            'pill' => $en ? 'On hold' : 'Задържана',
            'p_bg' => '#fef3c7', 'p_fg' => '#b45309',
            'msg'  => $en ? "Your order (#{$num}) is currently on hold pending confirmation." : "Поръчка №{$num} е временно задържана и очаква потвърждение.",
            'foot' => $en ? 'We will notify you as soon as there is an update.' : 'Ще ви уведомим веднага щом статусът бъде обновен.',
        ],
        'cancelled'    => [
            'pill' => $en ? 'Cancelled' : 'Отказана',
            'p_bg' => '#fee2e2', 'p_fg' => '#b91c1c',
            'msg'  => $en ? "Your order (#{$num}) has been cancelled. No payment is due." : "Поръчка №{$num} беше отказана. Не се дължи плащане по нея.",
            'foot' => $en ? 'If this was unexpected, reply to support@marevstars.com or call 089 917 3417.' : 'Ако имате въпроси, пишете на support@marevstars.com или се обадете на 089 917 3417.',
        ],
        'refunded'     => [
            'pill' => $en ? 'Refunded' : 'Възстановена сума',
            'p_bg' => '#ede9fe', 'p_fg' => '#5b21b6',
            'msg'  => $en ? "A refund has been issued for your order (#{$num})." : "Сумата по поръчка №{$num} беше възстановена.",
            'foot' => $en ? 'Card refunds usually appear within 5-14 business days depending on your bank.' : 'Възстановяването по карта обикновено се отразява в рамките на 5-14 работни дни според банката.',
        ],
        'failed'       => [
            'pill' => $en ? 'Failed' : 'Провалена',
            'p_bg' => '#fee2e2', 'p_fg' => '#b91c1c',
            'msg'  => $en ? "Payment for order (#{$num}) failed or was declined." : "Плащането по поръчка №{$num} не беше успешно.",
            'foot' => $en ? 'You can try again from your member profile or pay in cash at the pitch.' : 'Можете да опитате отново през профила си или да заплатите в брой на терена.',
        ],
        'pending'      => [
            'pill' => $en ? 'Pending payment' : 'Очаква плащане',
            'p_bg' => '#fef3c7', 'p_fg' => '#b45309',
            'msg'  => $en ? "Your order (#{$num}) is awaiting payment." : "Поръчка №{$num} очаква потвърждение на плащането.",
            'foot' => $en ? 'You can view or complete your order from your profile.' : 'Можете да прегледате поръчката от профила си.',
        ],
    ];
    $c = $cfg[$type] ?? $cfg['processing'];

    $kv_rows = '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Order' : 'Поръчка') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">#' . esc_html($num) . '</td></tr>';
    if ($items_txt !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Items' : 'Артикули') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($items_txt) . '</td></tr>';
    }
    if ($month) {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Month' : 'Месец') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($month) . '</td></tr>';
    }
    if ($player) {
        $p_disp = $player . ($group ? ' (' . $group . ($en ? ' yrs' : ' г.') . ')' : '');
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Player' : 'Състезател') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($p_disp) . '</td></tr>';
    }
    if ($ship['courier'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Courier / Method' : 'Доставка') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($ship['courier']) . '</td></tr>';
    }
    if ($ship['waybill'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Tracking number' : 'Товарителница №') . '</td><td style="padding:10px 0;color:#144d7e;font-size:14px;font-weight:800;font-family:monospace;text-align:right;">' . esc_html($ship['waybill']) . '</td></tr>';
    }
    if ($ship['note'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Note' : 'Уточнение') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:600;text-align:right;">' . esc_html($ship['note']) . '</td></tr>';
    }
    if ($method) {
        $kv_rows .= '<tr><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Payment' : 'Плащане') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:600;text-align:right;">' . esc_html($method) . '</td></tr>';
    }

    $html  = '<p style="margin:0 0 10px;color:#0f172a;font-weight:600;">' . esc_html(($en ? 'Hello ' : 'Здравейте, ') . $name . ',') . '</p>';
    $html .= '<p style="margin:0 0 20px;color:#334155;">' . esc_html($c['msg']) . '</p>';
    $html .= '<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin:0 0 20px;">'
           . '<tr><td style="padding:16px 18px 14px;border-bottom:1px solid #e2e8f0;">'
           . '<table border="0" cellpadding="0" cellspacing="0" width="100%"><tr>'
           . '<td style="font-size:22px;font-weight:800;color:#0f172a;letter-spacing:-.02em;">' . esc_html($total) . '</td>'
           . '<td align="right"><span style="display:inline-block;padding:5px 12px;border-radius:999px;background-color:' . $c['p_bg'] . ';color:' . $c['p_fg'] . ';font-size:12px;font-weight:700;">' . esc_html($c['pill']) . '</span></td>'
           . '</tr></table></td></tr>'
           . '<tr><td style="padding:6px 18px 10px;"><table border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">' . $kv_rows . '</table></td></tr>'
           . '</table>';
    $html .= '<p style="margin:0 0 20px;color:#475569;font-size:14px;">' . esc_html($c['foot']) . '</p>';
    $html .= '<table border="0" cellpadding="0" cellspacing="0"><tr><td>'
           . '<a href="' . esc_url($orders_url) . '" style="display:inline-block;padding:11px 20px;background-color:#0b2033;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;border-radius:7px;">'
           . ($en ? 'View in Member Portal' : 'Виж в профила') . ' →</a>'
           . '</td></tr></table>';
    return $html;
}

/* Send clean customer status / tracking / details emails reliably without per-request duplicates */
function ms_send_customer_status_notice($order_id, $type) {
    static $sent_req = [];
    $req_key = (int) $order_id . ':' . (string) $type;
    if (isset($sent_req[$req_key])) {
        return false;
    }
    if (!function_exists('wc_get_order') || !function_exists('WC')) {
        return false;
    }
    $order = wc_get_order($order_id);
    if (!$order || !is_object($order)) {
        return false;
    }
    $to = $order->get_billing_email();
    if (!$to || !is_email($to)) {
        return false;
    }
    $sent_req[$req_key] = true;

    $en   = (marevstars_lang() === 'en');
    $num  = $order->get_order_number();
    $ship = ms_get_order_shipping_info($order);

    $titles = [
        'in-delivery'  => [
            's' => $en ? "Marev Stars FC - Order In Delivery #{$num}" : "ФК Марев Старс - Поръчката пътува #{$num}",
            'h' => $en ? 'Order In Delivery' : ('Поръчката е в процес на доставка' . ($ship['waybill'] !== '' ? ' · ' . $ship['waybill'] : '')),
        ],
        'ready-pickup' => [
            's' => $en ? "Marev Stars FC - Ready for Pickup #{$num}" : "ФК Марев Старс - Поръчката очаква получаване #{$num}",
            'h' => $en ? 'Order Ready for Pickup' : 'Поръчката очаква да бъде взета',
        ],
        'processing'   => [
            's' => $en ? "Marev Stars FC - Order Processing #{$num}" : "ФК Марев Старс - Поръчката се обработва #{$num}",
            'h' => $en ? 'Order Processing' : 'Поръчката се обработва',
        ],
        'on-hold'      => [
            's' => $en ? "Marev Stars FC - Order On Hold #{$num}" : "ФК Марев Старс - Задържана поръчка #{$num}",
            'h' => $en ? 'Order On Hold' : 'Поръчката е задържана',
        ],
        'completed'    => [
            's' => $en ? "Marev Stars FC - Order Completed #{$num}" : "ФК Марев Старс - Приключена поръчка #{$num}",
            'h' => $en ? 'Order Completed' : 'Поръчката е приключена',
        ],
        'cancelled'    => [
            's' => $en ? "Marev Stars FC - Order Cancelled #{$num}" : "ФК Марев Старс - Отказана поръчка #{$num}",
            'h' => $en ? 'Order Cancelled' : 'Поръчката е отказана',
        ],
        'refunded'     => [
            's' => $en ? "Marev Stars FC - Order Refunded #{$num}" : "ФК Марев Старс - Възстановена сума #{$num}",
            'h' => $en ? 'Order Refunded' : 'Възстановена сума по поръчката',
        ],
        'failed'       => [
            's' => $en ? "Marev Stars FC - Payment Failed #{$num}" : "ФК Марев Старс - Провалено плащане #{$num}",
            'h' => $en ? 'Payment Failed' : 'Плащането не беше успешно',
        ],
    ];
    $t = $titles[$type] ?? [
        's' => $en ? "Marev Stars FC - Order Update #{$num}" : "ФК Марев Старс - Актуализация на поръчка #{$num}",
        'h' => $en ? 'Order Details' : 'Данни за поръчката',
    ];

    $mailer  = WC()->mailer();
    $wrapped = $mailer->wrap_message($t['h'], ms_render_receipt_email_card($order, $type, $en));
    return (bool) $mailer->send($to, $t['s'], $wrapped, "Content-Type: text/html; charset=UTF-8\r\n", []);
}

/* Always email customer when order status changes in WP Admin (or custom statuses anywhere) */
add_action('woocommerce_order_status_changed', function ($order_id, $old_status, $new_status, $order) {
    if ($old_status === $new_status) {
        return;
    }
    if (in_array($new_status, ['in-delivery', 'ready-pickup', 'cancelled', 'failed', 'refunded'], true)) {
        ms_send_customer_status_notice($order_id, $new_status);
        return;
    }
    if (is_admin() && in_array($new_status, ['processing', 'on-hold', 'completed'], true)) {
        ms_send_customer_status_notice($order_id, $new_status);
    }
}, 25, 4);

/* Prevent duplicate built-in WC email when WP Admin status change already calls ms_send_customer_status_notice above; only skip initial cash checkout spam on frontend */
$ms_skip_cash_or_dup_email = function ($enabled, $order) {
    if (!$enabled || !$order || !is_a($order, 'WC_Order')) {
        return $enabled;
    }
    if (is_admin()) {
        return false;
    }
    if ($order->get_payment_method() === 'cod') {
        return false;
    }
    return $enabled;
};
add_filter('woocommerce_email_enabled_customer_processing_order', $ms_skip_cash_or_dup_email, 10, 2);
add_filter('woocommerce_email_enabled_customer_completed_order', $ms_skip_cash_or_dup_email, 10, 2);
add_filter('woocommerce_email_enabled_customer_on_hold_order', function ($enabled, $order) {
    if (is_admin()) {
        return false;
    }
    return $enabled;
}, 10, 2);
add_filter('woocommerce_email_enabled_customer_refunded_order', function ($enabled, $order) {
    if (is_admin()) {
        return false;
    }
    return $enabled;
}, 10, 2);
/* Always allow manual "Customer Invoice / Order Details" and admin notifications */
add_filter('woocommerce_email_enabled_customer_invoice', '__return_true', 99);
add_filter('woocommerce_email_enabled_new_order', function ($enabled, $order) {
    if (!is_admin() && $order && is_a($order, 'WC_Order') && $order->get_payment_method() === 'cod') {
        return false;
    }
    return $enabled;
}, 10, 2);

/* Clean up broken/irrelevant WooCommerce Order Actions & provide clear working club actions */
add_filter('woocommerce_order_actions', function ($actions) {
    unset($actions['regenerate_download_permissions'], $actions['send_order_details']);
    foreach (array_keys($actions) as $k) {
        if (stripos($k, 'nashenski') !== false || stripos($k, 'invoice') !== false || stripos($k, 'pdf') !== false || stripos($k, 'translit') !== false) {
            unset($actions[$k]);
        }
    }
    $actions['ms_send_order_details']    = 'Изпрати данни и статус на поръчката до клиента (имейл)';
    $actions['send_order_details_admin'] = 'Изпрати известие за поръчката до клуба';
    $actions['ms_send_tracking']         = 'Изпрати номер на товарителница до клиента (имейл)';
    $actions['ms_mark_in_delivery']      = 'Смени статус -> В процес на доставка + изпрати имейл';
    $actions['ms_mark_ready_pickup']     = 'Смени статус -> Очаква да се вземе + изпрати имейл';
    $actions['ms_mark_completed_email']  = 'Смени статус -> Приключена + изпрати потвърждение';
    $actions['ms_sync_member_portal']    = 'Обнови статуса в профила на родителя';
    return $actions;
}, 999);

add_action('woocommerce_order_action_send_order_details_admin', function ($order) {
    if ($order && is_object($order)) {
        ms_set_order_admin_notice('success', 'Известието за поръчка #' . $order->get_order_number() . ' беше изпратено до имейла на клуба.');
    }
}, 20);

add_action('woocommerce_order_action_ms_send_order_details', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), $order->get_status());
    if ($ok) {
        $order->add_order_note('Изпратен имейл с данни и статус на поръчката до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Данните за поръчка #' . $order->get_order_number() . ' бяха изпратени до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете дали клиентът има валиден имейл адрес.');
    }
}, 5);

add_action('woocommerce_order_action_ms_send_tracking', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $info = ms_get_order_shipping_info($order);
    if ($info['waybill'] === '') {
        ms_set_order_admin_notice('error', 'Липсва номер на товарителница! Въведете го в полето „Доставка и товарителница“ и опитайте отново.');
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), 'in-delivery');
    if ($ok) {
        $order->add_order_note('Изпратен номер на товарителница (' . $info['waybill'] . ') до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Товарителница №' . $info['waybill'] . ' беше изпратена по имейл до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете имейла на клиента.');
    }
});

add_action('woocommerce_order_action_ms_mark_in_delivery', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $info = ms_get_order_shipping_info($order);
    $note = 'Поръчката е преместена в „В процес на доставка“.' . ($info['waybill'] !== '' ? ' Товарителница: ' . $info['waybill'] : '');
    if ($order->get_status() === 'in-delivery') {
        $ok = ms_send_customer_status_notice($order->get_id(), 'in-delivery');
    } else {
        $order->update_status('in-delivery', $note, true);
        $ok = true;
    }
    ms_set_order_admin_notice(
        !$ok ? 'warning' : ($info['waybill'] === '' ? 'warning' : 'success'),
        $info['waybill'] === ''
            ? 'Статусът е сменен на „В процес на доставка“, но все още няма номер на товарителница - попълнете го в полето „Доставка и товарителница“.'
            : 'Статусът е „В процес на доставка“ (Товарителница: ' . $info['waybill'] . ') и клиентът е уведомен по имейл.'
    );
});

add_action('woocommerce_order_action_ms_mark_ready_pickup', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    if ($order->get_status() === 'ready-pickup') {
        ms_send_customer_status_notice($order->get_id(), 'ready-pickup');
    } else {
        $order->update_status('ready-pickup', 'Поръчката очаква да бъде взета от клиент.', true);
    }
    ms_set_order_admin_notice('success', 'Статусът е „Очакване да се вземе от клиент“ и клиентът беше уведомен по имейл.');
});

add_action('woocommerce_order_action_ms_mark_completed_email', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    if ($order->get_status() === 'completed') {
        ms_send_customer_status_notice($order->get_id(), 'completed');
    } else {
        $order->update_status('completed', 'Поръчката е приключена и клиентът е уведомен.', true);
    }
    ms_set_order_admin_notice('success', 'Поръчката е приключена и финалният имейл беше изпратен.');
});

add_action('woocommerce_order_action_ms_sync_member_portal', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $uid = (int) $order->get_customer_id();
    if ($uid <= 0 && $order->get_billing_email()) {
        $u = get_user_by('email', $order->get_billing_email());
        if ($u) {
            $order->set_customer_id($u->ID);
            $uid = (int) $u->ID;
        }
    }
    $order->save();
    $order->add_order_note('Синхронизирано към профила на клиента (Потребител #' . $uid . ', Статус: ' . $order->get_status() . ').');
    ms_set_order_admin_notice('success', 'Данните на поръчка #' . $order->get_order_number() . ' са обновени и свързани с профила на клиента (#' . $uid . ').');
});


add_filter('woocommerce_email_from_name', function () {
    return 'Marev Stars FC';
});

add_filter('woocommerce_email_from_address', function () {
    return 'support@marevstars.com';
});

add_filter('woocommerce_email_footer_text', function ($text) {
    return 'Marev Stars FC · Varna, Bulgaria · <a href="mailto:support@marevstars.com" style="color:#144d7e;font-weight:700;text-decoration:none;">support@marevstars.com</a> · +359 899 173 417';
});

add_filter('woocommerce_email_styles', function ($css) {
    return $css . '
        body, #wrapper { background-color: #ffffff !important; padding: 16px 0 !important; }
        #template_header_image { display: none !important; }
        #template_container { max-width: 600px !important; border: 1px solid #e2e8f0 !important; border-radius: 6px !important; overflow: hidden !important; background-color: #ffffff !important; box-shadow: none !important; }
        #template_header { background-color: #ffffff !important; border-bottom: 1px solid #e2e8f0 !important; color: #111827 !important; }
        #template_header h1 { color: #111827 !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif !important; font-weight: 700 !important; font-size: 20px !important; line-height: 1.35 !important; padding: 20px 28px 14px !important; margin: 0 !important; text-shadow: none !important; }
        #body_content { background-color: #ffffff !important; }
        #body_content_inner { padding: 20px 28px 18px !important; }
        #body_content_inner, #body_content_inner p, #body_content_inner td, #body_content_inner th, #body_content_inner li { color: #111827 !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif !important; line-height: 1.6 !important; font-size: 14px !important; }
        #body_content_inner h2, #body_content_inner h3 { color: #111827 !important; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif !important; font-size: 16px !important; font-weight: 700 !important; margin: 18px 0 8px !important; }
        #body_content_inner p { margin: 0 0 12px !important; }
        #body_content_inner table.td { border-collapse: collapse !important; width: 100% !important; margin: 12px 0 16px !important; border: 1px solid #e2e8f0 !important; }
        #body_content_inner table.td td, #body_content_inner table.td th { padding: 10px 12px !important; border: 1px solid #e2e8f0 !important; text-align: left !important; background-color: #ffffff !important; }
        #body_content_inner table.td thead th { background-color: #f8fafc !important; font-size: 12px !important; text-transform: uppercase !important; letter-spacing: .04em !important; color: #475569 !important; }
        #body_content_inner .address { padding: 12px 14px !important; border: 1px solid #e2e8f0 !important; border-radius: 6px !important; background-color: #ffffff !important; color: #111827 !important; font-style: normal !important; line-height: 1.6 !important; }
        #body_content_inner .address a { display: block !important; margin-top: 4px !important; }
        #body_content_inner a, .link { color: #144d7e !important; font-weight: 700 !important; text-decoration: none !important; }
        #body_content_inner table.td img, .wc-order-item-thumbnail, td img { display: none !important; width: 0 !important; height: 0 !important; visibility: hidden !important; }
        #template_footer td { color: #64748b !important; font-size: 12px !important; line-height: 1.5 !important; padding: 14px 28px !important; background-color: #ffffff !important; border-top: 1px solid #e2e8f0 !important; }
    ';
});

/* Clean duplicate Varna lines in formatted addresses (My Account & Order Emails) */
add_filter('woocommerce_formatted_address_force_country_display', '__return_false');
$ms_dedupe_varna = function ($args) {
    $city  = mb_strtolower(trim((string) ($args['city'] ?? '')));
    $state = mb_strtolower(trim((string) ($args['state'] ?? '')));
    if (($city === 'варна' || $city === 'varna') && ($state === 'varna' || $state === 'варна' || $state === 'bg-03')) {
        $args['state'] = '';
    }
    return $args;
};
add_filter('woocommerce_my_account_my_address_formatted_address', function ($args, $customer_id, $name) use ($ms_dedupe_varna) {
    return $ms_dedupe_varna($args);
}, 10, 3);
add_filter('woocommerce_order_formatted_billing_address', function ($args, $order) use ($ms_dedupe_varna) {
    return $ms_dedupe_varna($args);
}, 10, 2);

add_filter('wp_mail', function ($args) {
    if (!empty($args['message']) && is_string($args['message'])) {
        // Strip WooCommerce mobile app promo & admin congrats boilerplate
        $args['message'] = preg_replace('/<p[^>]*>[^<]*Process your orders on the go\.[\s\S]*?<\/p>/i', '', $args['message']);
        $args['message'] = preg_replace('/Process your orders on the go\.\s*<a[^>]*>Get the app<\/a>\.?/i', '', $args['message']);
        $args['message'] = preg_replace('/<p[^>]*>\s*Поздравления за продажбата!\s*<\/p>/iu', '', $args['message']);
        $args['message'] = str_replace('Поздравления за продажбата!', '', $args['message']);

        // Strip broken placeholder images / product links in WooCommerce order emails
        $args['message'] = preg_replace('/<img[^>]+woocommerce-placeholder[^>]*>/i', '', $args['message']);
        $args['message'] = preg_replace('/<div[^>]*email-order-item-thumbnail[^>]*>[\s\S]*?<\/div>/i', '', $args['message']);

        // Replace WooCommerce default purple with clean club navy/blue
        $args['message'] = str_ireplace(
            ['#7f54b3', '#96588a', '#720eec', '#852be2', '#6e479c'],
            ['#144d7e', '#144d7e', '#144d7e', '#144d7e', '#144d7e'],
            $args['message']
        );

        // Replace personal Gmail in footer/support boilerplates ONLY (never overwrite real customer $args['to']!)
        $args['message'] = preg_replace(
            '/(contact us at[^<\n]*)(?:<a[^>]*>)?martin\.dimitrov1020@gmail\.com(?:<\/a>)?/i',
            '$1<a href="mailto:support@marevstars.com" style="color:#144d7e;font-weight:700;text-decoration:none;">support@marevstars.com</a>',
            $args['message']
        );

        // Format plain-text WordPress / 2FA / Support emails into clean crisp white-paper HTML (black text on white)
        $raw_headers = $args['headers'] ?? [];
        $headers_arr = is_array($raw_headers) ? $raw_headers : array_filter(array_map('trim', explode("\n", str_replace("\r\n", "\n", (string) $raw_headers))));
        $headers_str = implode("\n", $headers_arr);
        $is_html     = (stripos($headers_str, 'text/html') !== false) || (stripos($args['message'], '<html') !== false) || (stripos($args['message'], '<table') !== false);
        if (!$is_html) {
            $body_html = nl2br(make_clickable(esc_html(trim($args['message']))));
            $args['message'] = '<!DOCTYPE html><html><body style="margin:0;padding:24px 16px;background:#ffffff;color:#111827;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Arial,sans-serif;font-size:15px;line-height:1.6;">'
                . '<div style="max-width:580px;margin:0 auto;background:#ffffff;color:#111827;">'
                . '<div style="padding-bottom:12px;margin-bottom:18px;border-bottom:1px solid #e2e8f0;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#111827;">MAREV STARS FC · ВАРНА</div>'
                . '<div style="color:#111827;">' . $body_html . '</div>'
                . '<div style="margin-top:24px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:12px;color:#475569;">ФК Марев Старс · Варна · support@marevstars.com · +359 899 173 417</div>'
                . '</div></body></html>';
            // Replace any prior Content-Type header instead of adding a duplicate
            $headers_arr = array_values(array_filter($headers_arr, function ($h) {
                return stripos(trim($h), 'Content-Type:') !== 0;
            }));
            $headers_arr[]   = 'Content-Type: text/html; charset=UTF-8';
            $args['headers'] = $headers_arr;
        }
    }
    return $args;
});

/* Visible Cart quantity & clean universal Password Eye Toggle across Login, Account & Admin Portal */
add_filter('woocommerce_cart_item_quantity', function ($html, $cart_item_key, $cart_item) {
    $qty = isset($cart_item['quantity']) ? (int) $cart_item['quantity'] : 1;
    if (stripos($html, 'type="hidden"') !== false || trim(wp_strip_all_tags($html)) === '') {
        return '<span class="ms-cart-qty">' . max(1, $qty) . '</span>';
    }
    return $html;
}, 10, 3);

add_action('wp_footer', function () {
    ?>
    <script>
    (function(){
      function enhancePasswords(){
        document.querySelectorAll('input[type="password"]').forEach(function(inp){
          var container = inp.closest('.password-input, .ms-pw-wrap, p, div') || inp.parentElement;
          if (container) {
            container.querySelectorAll('.show-password-input').forEach(function(oldBtn){ oldBtn.remove(); });
          }
          if (inp.dataset.msPwInit) return;
          inp.dataset.msPwInit = '1';
          var parent = inp.parentElement;
          if (!parent) return;
          var wrap = parent;
          if (!wrap.classList.contains('ms-pw-wrap')) {
            wrap = document.createElement('span');
            wrap.className = 'ms-pw-wrap';
            parent.insertBefore(wrap, inp);
            wrap.appendChild(inp);
          }
          if (wrap.querySelector('.ms-pw-toggle')) return;
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'ms-pw-toggle';
          btn.setAttribute('aria-label', 'Покажи / скрий паролата');
          var eyeOpen = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
          var eyeClosed = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
          btn.innerHTML = eyeOpen;
          btn.addEventListener('click', function(e){
            e.preventDefault();
            var show = (inp.type === 'password');
            inp.type = show ? 'text' : 'password';
            btn.innerHTML = show ? eyeClosed : eyeOpen;
          });
          wrap.appendChild(btn);
        });
      }
      function run(){ enhancePasswords(); setTimeout(enhancePasswords, 200); setTimeout(enhancePasswords, 650); }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
      } else {
        run();
      }
    })();
    </script>
    <?php
});

/* Auto-hide Players (when empty), Shop/Cart (guests), Admin Portal (non-staff) & toggle Account link */
add_filter('wp_nav_menu_objects', function ($items) {
    $counts    = wp_count_posts('player');
    $published = isset($counts->publish) ? (int) $counts->publish : 0;
    $logged_in = is_user_logged_in();
    $is_staff  = function_exists('ms_user_is_staff') && ms_user_is_staff();
    $en        = (marevstars_lang() === 'en');

    return array_values(array_filter(array_map(function ($item) use ($published, $logged_in, $is_staff, $en) {
        $url = isset($item->url) ? (string) $item->url : '';
        if ($published === 0 && (strpos($url, '/igrachi') !== false || strpos($url, '/players') !== false)) {
            return null;
        }
        if (strpos($url, '/magazin') !== false || strpos($url, '/shop') !== false || strpos($url, '/kolichka') !== false || strpos($url, '/cart') !== false || strpos($url, '/produkt') !== false || strpos($url, '/product') !== false) {
            return null;
        }
        if (!$is_staff && (strpos($url, '/admin-portal') !== false || strpos($url, '/admin-panel') !== false)) {
            return null;
        }
        if (strpos($url, '/moyat-profil') !== false || strpos($url, '/my-account') !== false) {
            $item->title = $logged_in ? ($en ? 'Profile & Fee' : 'Профил и такса') : ($en ? 'Member Login' : 'Вход в профил');
        }
        return $item;
    }, $items)));
});

/* Clean public XML Sitemap & noindex gated/internal/empty utility pages */
function ms_hidden_utility_slugs() {
    $slugs = ['magazin', 'shop', 'kolichka', 'cart', 'porachka', 'checkout', 'moyat-profil', 'my-account', 'admin-portal', 'admin-panel', 'support', 'support-desk'];
    $p_cnt = wp_count_posts('player');
    if (empty($p_cnt->publish) || (int) $p_cnt->publish === 0) {
        $slugs[] = 'igrachi';
        $slugs[] = 'players';
    }
    return $slugs;
}
add_filter('wp_sitemaps_post_types', function ($post_types) {
    unset($post_types['product']);
    return $post_types;
});
add_filter('wp_sitemaps_posts_query_args', function ($args, $post_type) {
    if (in_array($post_type, ['page', 'post'], true)) {
        $args['lang'] = 'bg';
    }
    if ($post_type === 'page') {
        $exclude = [];
        foreach (ms_hidden_utility_slugs() as $sl) {
            $p = get_page_by_path($sl, OBJECT, 'page');
            if ($p) {
                $exclude[] = (int) $p->ID;
            }
        }
        if (!empty($exclude)) {
            $args['post__not_in'] = array_merge((array) ($args['post__not_in'] ?? []), $exclude);
        }
    }
    return $args;
}, 10, 2);
add_filter('wp_robots', function ($robots) {
    if (is_page(ms_hidden_utility_slugs()) || (function_exists('is_woocommerce') && (is_cart() || is_checkout() || is_account_page() || is_shop()))) {
        $robots['noindex']  = true;
        $robots['nofollow'] = true;
    } elseif (function_exists('marevstars_lang') && marevstars_lang() === 'en') {
        $robots['noindex'] = true;
        $robots['follow']  = true;
    }
    return $robots;
});

/* Cloudflare Country GeoIP Auto-Language for Human Visitors (Never Redirect Search Bots) */
add_action('template_redirect', function () {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_user_logged_in() || is_preview()) {
        return;
    }
    if (function_exists('ms_is_support_desk_request') && ms_is_support_desk_request()) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!is_front_page() || !function_exists('marevstars_lang') || marevstars_lang() !== 'bg') {
        return;
    }
    if (!empty($_COOKIE['ms_lang_pref'])) {
        return;
    }
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref !== '' && stripos($ref, 'marevstars.com') !== false) {
        return;
    }
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/Googlebot|Google-InspectionTool|AdsBot-Google|bingbot|Slurp|DuckDuckBot|Baiduspider|Yandex|Applebot|facebookexternalhit|Twitterbot|LinkedInBot|WhatsApp|TelegramBot|Discordbot|bot|crawl|spider/i', $ua)) {
        return;
    }
    $country = strtoupper(trim((string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if ($country !== '' && $country !== 'XX' && $country !== 'T1' && $country !== 'BG') {
        setcookie('ms_lang_pref', 'en', [
            'expires'  => time() + 7 * DAY_IN_SECONDS,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        nocache_headers();
        wp_safe_redirect(home_url('/en/'), 302);
        exit;
    }
}, 1);

/* Ensure WordPress /favicon.ico & Site Icon always use the solid dark 192x192 crest */
add_filter('get_site_icon_url', function ($url, $size = 512, $blog_id = 0) {
    return get_template_directory_uri() . '/assets/favicon-dark.png';
}, 99, 3);
add_filter('site_icon_meta_tags', function () {
    return [];
}, 99);

/* SEO Meta Description, OpenGraph Preview & Schema.org SportsClub Structured Data for Google Search */
add_action('wp_head', function () {
    $en     = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    $assets = get_template_directory_uri() . '/assets';
    $title  = wp_get_document_title();
    $desc   = $en
        ? 'Marev Stars FC (Varna) - Youth football academy for ages 7-16 with Blagovest Marev and Todor Marev at Studentska Sports Ground. First training session is free.'
        : 'ФК Марев Старс (Marev Stars FC) Варна - Детско-юношеска футболна школа за деца и юноши (7-16 г.) на СК „Студентска“ с Тодор Марев и Благовест Марев. Първата тренировка е безплатна.';
    $url    = home_url(add_query_arg([], $GLOBALS['wp']->request ?? ''));
    $og_def = $assets . '/og-logo.png';
    $img    = is_singular() && has_post_thumbnail() ? get_the_post_thumbnail_url(null, 'large') : $og_def;

    echo '<link rel="alternate" href="https://marevstars.com/" hreflang="x-default" />' . "\n";
    echo '<meta name="description" content="' . esc_attr($desc) . '">' . "\n";
    echo '<meta property="og:site_name" content="' . esc_attr($en ? 'Marev Stars FC' : 'ФК Марев Старс') . '">' . "\n";
    echo '<meta property="og:type" content="' . (is_single() ? 'article' : 'website') . '">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
    echo '<meta property="og:description" content="' . esc_attr($desc) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url($img) . '">' . "\n";

    if (is_front_page()) {
        $schema = [
            '@context'      => 'https://schema.org',
            '@type'         => 'SportsClub',
            'name'          => 'ФК Марев Старс (Marev Stars FC)',
            'alternateName' => ['Marev Stars', 'Marev Stars FC', 'MarevStars', 'Футболен клуб Марев Старс'],
            'url'           => 'https://marevstars.com/',
            'logo'          => $og_def,
            'image'         => $og_def,
            'sport'         => 'Football',
            'telephone'     => '+359899173417',
            'email'         => 'support@marevstars.com',
            'taxID'         => '177117526',
            'address'       => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => 'СК „Студентска“ (игрище „Жечка Карамфилова“)',
                'addressLocality' => 'Варна',
                'postalCode'      => '9000',
                'addressCountry'  => 'BG',
            ],
            'sameAs'        => [
                'https://www.facebook.com/marevstars/',
                'https://www.youtube.com/@marevstars',
            ],
        ];
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
    }
}, 5);

/* Facebook & Manual Club News Sync Engine (Meta Graph API, RSS Bridge, Webhook & Cron) */
function ms_news_sideload_image($image_url, $post_id, $desc = '') {
    $image_url = esc_url_raw(trim((string) $image_url));
    if ($image_url === '' || !preg_match('#^https?://#i', $image_url)) {
        return 0;
    }
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $tmp = download_url($image_url, 20);
    if (is_wp_error($tmp)) {
        return 0;
    }
    $path = parse_url($image_url, PHP_URL_PATH);
    $name = $path ? basename($path) : 'fb-news.jpg';
    if (!preg_match('/\.(jpe?g|png|webp|gif)$/i', $name)) {
        $name = 'fb-news-' . md5($image_url) . '.jpg';
    }
    $file_array = [
        'name'     => sanitize_file_name($name),
        'tmp_name' => $tmp,
    ];
    $att_id = media_handle_sideload($file_array, (int) $post_id, $desc ?: get_the_title($post_id));
    if (is_wp_error($att_id)) {
        @unlink($tmp);
        return 0;
    }
    set_post_thumbnail($post_id, $att_id);
    return (int) $att_id;
}

function ms_seed_attach_asset_image($asset_filename, $post_id, $desc = '') {
    $src = get_template_directory() . '/assets/' . ltrim((string) $asset_filename, '/');
    if (!file_exists($src)) {
        return 0;
    }
    $existing_thumb = (int) get_post_thumbnail_id($post_id);
    $prev_asset     = (string) get_post_meta($post_id, '_ms_seeded_asset', true);
    if ($existing_thumb > 0 && $prev_asset === $asset_filename && get_post($existing_thumb)) {
        return $existing_thumb;
    }
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $tmp = wp_tempnam($asset_filename);
    if (!$tmp || !@copy($src, $tmp)) {
        return 0;
    }
    $file_array = [
        'name'     => sanitize_file_name($asset_filename),
        'tmp_name' => $tmp,
    ];
    $att_id = media_handle_sideload($file_array, (int) $post_id, $desc ?: get_the_title($post_id));
    if (is_wp_error($att_id)) {
        @unlink($tmp);
        return 0;
    }
    set_post_thumbnail($post_id, $att_id);
    update_post_meta($post_id, '_ms_seeded_asset', $asset_filename);
    return (int) $att_id;
}

function ms_resolve_fb_og_image($fb_url) {
    $fb_url = esc_url_raw(trim((string) $fb_url));
    if ($fb_url === '' || !preg_match('#^https?://#i', $fb_url)) {
        return '';
    }
    $res = wp_remote_get($fb_url, [
        'timeout'    => 12,
        'user-agent' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
        'headers'    => ['Accept-Language' => 'bg-BG,bg;q=0.9,en;q=0.8'],
    ]);
    if (is_wp_error($res)) {
        return '';
    }
    $html = (string) wp_remote_retrieve_body($res);
    if (preg_match('/<meta[^>]+(?:property|name)=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
        || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']og:image["\']/i', $html, $m)) {
        return esc_url_raw(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    }
    return '';
}

function ms_extract_video_frame_banner($video_source, $post_id, $desc = '') {
    $video_source = trim((string) $video_source);
    if ($video_source === '' || !function_exists('exec')) {
        return 0;
    }
    $ffmpeg = trim((string) @exec('command -v ffmpeg 2>/dev/null'));
    if ($ffmpeg === '') {
        return 0;
    }

    $local_tmp_vid = '';
    $input_path    = $video_source;
    if (preg_match('#^https?://#i', $video_source)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $dl = download_url($video_source, 25);
        if (is_wp_error($dl)) {
            return 0;
        }
        $local_tmp_vid = $dl;
        $input_path    = $dl;
    } elseif (!file_exists($input_path)) {
        return 0;
    }

    $out_jpg = wp_tempnam('video-banner.jpg');
    $out_jpg = preg_replace('/\.tmp$/i', '.jpg', $out_jpg);
    foreach (['00:00:02', '00:00:00.5'] as $seek) {
        $cmd = escapeshellarg($ffmpeg) . ' -y -ss ' . escapeshellarg($seek) . ' -i ' . escapeshellarg($input_path)
            . ' -frames:v 1 -q:v 2 ' . escapeshellarg($out_jpg) . ' 2>/dev/null';
        @exec($cmd, $dummy, $rc);
        if ($rc === 0 && file_exists($out_jpg) && filesize($out_jpg) > 4096) {
            break;
        }
    }
    if ($local_tmp_vid !== '' && file_exists($local_tmp_vid)) {
        @unlink($local_tmp_vid);
    }
    if (!file_exists($out_jpg) || filesize($out_jpg) <= 2048) {
        @unlink($out_jpg);
        return 0;
    }

    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $att_id = media_handle_sideload([
        'name'     => 'video-frame-' . (int) $post_id . '.jpg',
        'tmp_name' => $out_jpg,
    ], (int) $post_id, $desc ?: get_the_title($post_id));
    if (is_wp_error($att_id)) {
        @unlink($out_jpg);
        return 0;
    }
    set_post_thumbnail($post_id, $att_id);
    return (int) $att_id;
}

function ms_upsert_facebook_news_post(array $args) {
    $fb_id     = sanitize_text_field((string) ($args['fb_id'] ?? ''));
    $fb_url    = esc_url_raw(trim((string) ($args['fb_url'] ?? '')));
    $yt_id     = sanitize_text_field((string) ($args['yt_id'] ?? ''));
    $yt_url    = esc_url_raw(trim((string) ($args['yt_url'] ?? '')));
    $raw_msg   = trim(wp_strip_all_tags((string) ($args['message'] ?? '')));
    $raw_ttl   = trim(sanitize_text_field((string) ($args['title'] ?? '')));
    $img_url   = trim((string) ($args['image_url'] ?? ''));
    $video_url = trim((string) ($args['video_url'] ?? ''));
    $asset     = sanitize_file_name((string) ($args['asset_image'] ?? ''));
    $cat       = sanitize_text_field((string) ($args['category'] ?? ($yt_id !== '' ? 'YouTube' : 'Клуб')));
    $is_video  = !empty($args['is_video']) || $video_url !== '' || $yt_id !== '';
    $ts        = !empty($args['created_time']) ? strtotime((string) $args['created_time']) : time();
    if (!$ts || $ts < 946684800) {
        $ts = time();
    }
    $post_date = wp_date('Y-m-d H:i:s', $ts);

    if ($fb_id === '' && $yt_id === '' && $fb_url !== '') {
        $fb_id = md5($fb_url);
    }
    if ($fb_id === '' && $yt_id === '' && $raw_ttl === '' && $raw_msg === '') {
        return new WP_Error('ms_fb_empty', 'Missing post identifier or content.');
    }

    if ($raw_ttl !== '') {
        $title = $raw_ttl;
    } elseif ($raw_msg !== '') {
        $lines = preg_split('/\r\n|\r|\n/', $raw_msg);
        $first = trim((string) ($lines[0] ?? ''));
        $title = wp_trim_words($first !== '' ? $first : $raw_msg, 12, '...');
    } else {
        $title = ($is_video ? 'Видео от тренировка · ' : 'Снимка от клуба · ') . wp_date('d.m.Y', $ts);
    }

    $body_text = $raw_msg !== '' ? $raw_msg : $title;
    $excerpt   = wp_trim_words($body_text, 24, '...');
    $content   = wpautop(esc_html($body_text));

    $existing_id = 0;
    if ($yt_id !== '') {
        $found = get_posts([
            'post_type'      => 'post',
            'post_status'    => ['publish', 'draft', 'pending'],
            'posts_per_page' => 1,
            'meta_key'       => '_ms_yt_id',
            'meta_value'     => $yt_id,
            'fields'         => 'ids',
        ]);
        if (!empty($found)) {
            $existing_id = (int) $found[0];
        }
    } elseif ($fb_id !== '') {
        $found = get_posts([
            'post_type'      => 'post',
            'post_status'    => ['publish', 'draft', 'pending'],
            'posts_per_page' => 1,
            'meta_key'       => '_ms_fb_id',
            'meta_value'     => $fb_id,
            'fields'         => 'ids',
        ]);
        if (!empty($found)) {
            $existing_id = (int) $found[0];
        }
    }

    if ($existing_id > 0) {
        wp_update_post([
            'ID'           => $existing_id,
            'post_title'   => $title,
            'post_excerpt' => $excerpt,
            'post_content' => $content,
        ]);
        $post_id = $existing_id;
    } else {
        $post_id = wp_insert_post([
            'post_type'     => 'post',
            'post_status'   => 'publish',
            'post_title'    => $title,
            'post_excerpt'  => $excerpt,
            'post_content'  => $content,
            'post_date'     => $post_date,
            'post_date_gmt' => get_gmt_from_date($post_date),
        ]);
    }

    if (!$post_id || is_wp_error($post_id)) {
        return $post_id;
    }

    if ($fb_id !== '') {
        update_post_meta($post_id, '_ms_fb_id', $fb_id);
    }
    if ($fb_url !== '') {
        update_post_meta($post_id, '_ms_fb_url', $fb_url);
    }
    if ($yt_id !== '') {
        update_post_meta($post_id, '_ms_yt_id', $yt_id);
    }
    if ($yt_url !== '') {
        update_post_meta($post_id, '_ms_yt_url', $yt_url);
    }
    update_post_meta($post_id, '_ms_fb_is_video', $is_video ? '1' : '0');
    update_post_meta($post_id, '_ms_news_category', $cat);
    if (function_exists('pll_set_post_language')) {
        pll_set_post_language($post_id, 'bg');
    }

    if ($asset !== '') {
        ms_seed_attach_asset_image($asset, $post_id, $title);
    } elseif (!has_post_thumbnail($post_id)) {
        $attached = 0;
        if ($video_url !== '') {
            $attached = ms_extract_video_frame_banner($video_url, $post_id, $title);
        }
        if (!$attached && $img_url !== '') {
            $attached = ms_news_sideload_image($img_url, $post_id, $title);
        }
        if (!$attached && $fb_url !== '') {
            $og_img = ms_resolve_fb_og_image($fb_url);
            if ($og_img !== '') {
                ms_news_sideload_image($og_img, $post_id, $title);
            }
        }
    }

    return (int) $post_id;
}

function ms_get_fb_rss_url() {
    if (defined('MS_FB_RSS_URL') && MS_FB_RSS_URL) {
        return (string) MS_FB_RSS_URL;
    }
    return trim((string) get_option('ms_fb_rss_url', ''));
}

function ms_sync_facebook_news() {
    $imported = 0;
    $errors   = [];

    // Channel 1: Meta Graph API (if MS_FB_PAGE_ID + MS_FB_PAGE_TOKEN are set in wp-config.php / .env)
    $page_id = defined('MS_FB_PAGE_ID') ? trim((string) MS_FB_PAGE_ID) : '';
    $token   = defined('MS_FB_PAGE_TOKEN') ? trim((string) MS_FB_PAGE_TOKEN) : '';
    if ($page_id !== '' && $token !== '') {
        $api_url = add_query_arg([
            'fields'       => 'id,message,created_time,permalink_url,full_picture,attachments{media_type,type,url,target{id}}',
            'limit'        => 15,
            'access_token' => $token,
        ], 'https://graph.facebook.com/v21.0/' . rawurlencode($page_id) . '/posts');
        $res = wp_remote_get($api_url, ['timeout' => 15]);
        if (is_wp_error($res)) {
            $errors[] = 'Graph API: ' . $res->get_error_message();
        } else {
            $body = json_decode((string) wp_remote_retrieve_body($res), true);
            if (!empty($body['data']) && is_array($body['data'])) {
                foreach ($body['data'] as $item) {
                    $mtype   = strtolower((string) ($item['attachments']['data'][0]['media_type'] ?? $item['attachments']['data'][0]['type'] ?? ''));
                    $is_vid  = (strpos($mtype, 'video') !== false || strpos((string) ($item['permalink_url'] ?? ''), '/reel/') !== false || strpos((string) ($item['permalink_url'] ?? ''), '/videos/') !== false);
                    $vid_src = $is_vid ? (string) ($item['attachments']['data'][0]['url'] ?? '') : '';
                    $pid = ms_upsert_facebook_news_post([
                        'fb_id'        => (string) ($item['id'] ?? ''),
                        'message'      => (string) ($item['message'] ?? ''),
                        'fb_url'       => (string) ($item['permalink_url'] ?? ''),
                        'image_url'    => (string) ($item['full_picture'] ?? ''),
                        'video_url'    => preg_match('/\.(mp4|mov|webm)(\?|$)/i', $vid_src) ? $vid_src : '',
                        'created_time' => (string) ($item['created_time'] ?? ''),
                        'category'     => $is_vid ? 'Видео' : 'Facebook',
                        'is_video'     => $is_vid,
                    ]);
                    if (!is_wp_error($pid) && $pid > 0) {
                        $imported++;
                    }
                }
            } elseif (!empty($body['error']['message'])) {
                $errors[] = 'Graph API: ' . $body['error']['message'];
            }
        }
    }

    // Channel 2: Facebook Page RSS Bridge (e.g. RSS.app / FetchRSS URL saved in Admin Panel or .env)
    $rss_url = ms_get_fb_rss_url();
    if ($rss_url !== '') {
        require_once ABSPATH . WPINC . '/feed.php';
        $feed = fetch_feed($rss_url);
        if (is_wp_error($feed)) {
            $errors[] = 'RSS: ' . $feed->get_error_message();
        } else {
            foreach ($feed->get_items(0, 15) as $item) {
                $link    = (string) $item->get_permalink();
                $guid    = (string) ($item->get_id() ?: $link);
                $raw_htm = (string) $item->get_content();
                $text    = trim(html_entity_decode(wp_strip_all_tags($raw_htm), ENT_QUOTES, 'UTF-8'));
                $title   = trim(html_entity_decode((string) $item->get_title(), ENT_QUOTES, 'UTF-8'));
                $img     = '';
                if (($enc = $item->get_enclosure()) && $enc->get_link() && preg_match('#\.(jpe?g|png|webp|gif)|fbcdn#i', (string) $enc->get_link())) {
                    $img = (string) $enc->get_link();
                } elseif (preg_match('#<img[^>]+src=["\']([^"\']+)["\']#i', $raw_htm, $m)) {
                    $img = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
                }
                $is_vid = (strpos($link, '/reel/') !== false || strpos($link, '/videos/') !== false);
                $pid = ms_upsert_facebook_news_post([
                    'fb_id'        => 'rss_' . md5($guid),
                    'title'        => $title,
                    'message'      => $text ?: $title,
                    'fb_url'       => $link,
                    'image_url'    => $img,
                    'created_time' => $item->get_date('c') ?: '',
                    'category'     => $is_vid ? 'Видео' : 'Facebook',
                    'is_video'     => $is_vid,
                ]);
                if (!is_wp_error($pid) && $pid > 0) {
                    $imported++;
                }
            }
        }
    }

    // Channel 3: Official YouTube Channel RSS (UCqjYbryhWHaOHefVGypd3YA) - zero auth needed
    $yt_channel = defined('MS_YT_CHANNEL_ID') && MS_YT_CHANNEL_ID ? trim((string) MS_YT_CHANNEL_ID) : 'UCqjYbryhWHaOHefVGypd3YA';
    if ($yt_channel !== '' && function_exists('simplexml_load_string')) {
        $yt_res = wp_remote_get('https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode($yt_channel), ['timeout' => 12]);
        if (is_wp_error($yt_res)) {
            $errors[] = 'YouTube RSS: ' . $yt_res->get_error_message();
        } else {
            $xml = @simplexml_load_string((string) wp_remote_retrieve_body($yt_res));
            if ($xml && !empty($xml->entry)) {
                $cutoff = strtotime('-2 years');
                foreach ($xml->entry as $entry) {
                    $yt_ns  = $entry->children('http://www.youtube.com/xml/schemas/2015');
                    $vid_id = sanitize_text_field((string) ($yt_ns->videoId ?? ''));
                    if ($vid_id === '') {
                        continue;
                    }
                    $pub_iso = (string) ($entry->published ?? '');
                    $pub_ts  = $pub_iso ? strtotime($pub_iso) : time();
                    if ($pub_ts && $pub_ts < $cutoff) {
                        continue;
                    }
                    $v_title = trim((string) ($entry->title ?? 'Видео от ФК Марев Старс'));
                    $media   = $entry->children('http://search.yahoo.com/mrss/');
                    $v_desc  = trim((string) ($media->group->description ?? ''));
                    $pid = ms_upsert_facebook_news_post([
                        'yt_id'        => $vid_id,
                        'yt_url'       => 'https://www.youtube.com/watch?v=' . $vid_id,
                        'title'        => $v_title,
                        'message'      => $v_desc ?: $v_title,
                        'image_url'    => 'https://i.ytimg.com/vi/' . $vid_id . '/hqdefault.jpg',
                        'created_time' => $pub_iso,
                        'category'     => 'YouTube',
                        'is_video'     => true,
                    ]);
                    if (!is_wp_error($pid) && $pid > 0) {
                        $imported++;
                    }
                }
            }
        }
    }

    update_option('ms_fb_last_sync', [
        'time'     => current_time('mysql'),
        'imported' => $imported,
        'errors'   => $errors,
    ], false);

    return ['imported' => $imported, 'errors' => $errors];
}

add_filter('cron_schedules', function ($schedules) {
    $schedules['ms_half_hourly'] = [
        'interval' => 1800,
        'display'  => 'Every 30 Minutes (Marev Stars FB & YouTube Sync)',
    ];
    return $schedules;
});
add_action('pre_get_posts', function ($q) {
    if (!is_admin() && $q->is_main_query() && ($q->is_home() || is_category() || is_tag())) {
        $q->set('lang', '');
        $q->set('posts_per_page', 12);
        $src = isset($_GET['src']) ? sanitize_key($_GET['src']) : '';
        if ($src === 'facebook') {
            $q->set('meta_query', [['key' => '_ms_fb_url', 'compare' => 'EXISTS']]);
        } elseif ($src === 'youtube') {
            $q->set('meta_query', [['key' => '_ms_yt_id', 'compare' => 'EXISTS']]);
        }
    }
});
add_action('init', function () {
    if (!wp_next_scheduled('ms_sync_facebook_news_event')) {
        wp_schedule_event(time() + 120, 'ms_half_hourly', 'ms_sync_facebook_news_event');
    }
});
add_action('ms_sync_facebook_news_event', 'ms_sync_facebook_news');

add_action('rest_api_init', function () {
    register_rest_route('marevstars/v1', '/fb-news', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true',
        'callback'            => function (WP_REST_Request $req) {
            $secret   = defined('SUPPORT_WEBHOOK_SECRET') ? (string) SUPPORT_WEBHOOK_SECRET : '';
            $provided = (string) ($req->get_header('x-marev-secret') ?: $req->get_param('secret'));
            if ($secret === '' || !hash_equals($secret, $provided)) {
                return new WP_REST_Response(['ok' => false, 'error' => 'Unauthorized'], 401);
            }
            $p = $req->get_json_params();
            if (!is_array($p) || empty($p)) {
                $p = $req->get_params();
            }
            $fb_url  = (string) ($p['fb_url'] ?? $p['permalink_url'] ?? $p['link'] ?? '');
            $vid_url = (string) ($p['video_url'] ?? $p['source'] ?? '');
            $is_vid  = !empty($p['is_video']) || $vid_url !== '' || strpos($fb_url, '/reel/') !== false || strpos($fb_url, '/videos/') !== false;
            $pid = ms_upsert_facebook_news_post([
                'fb_id'        => (string) ($p['fb_id'] ?? $p['id'] ?? ''),
                'title'        => (string) ($p['title'] ?? ''),
                'message'      => (string) ($p['message'] ?? $p['text'] ?? $p['caption'] ?? ''),
                'fb_url'       => $fb_url,
                'image_url'    => (string) ($p['image_url'] ?? $p['full_picture'] ?? $p['photo'] ?? ''),
                'video_url'    => $vid_url,
                'created_time' => (string) ($p['created_time'] ?? ''),
                'category'     => (string) ($p['category'] ?? ($is_vid ? 'Видео' : 'Facebook')),
                'is_video'     => $is_vid,
            ]);
            if (is_wp_error($pid)) {
                return new WP_REST_Response(['ok' => false, 'error' => $pid->get_error_message()], 400);
            }
            return new WP_REST_Response(['ok' => true, 'post_id' => (int) $pid, 'url' => get_permalink($pid)], 200);
        },
    ]);
});
