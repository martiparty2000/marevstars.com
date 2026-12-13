<?php
/**
 * Marev Stars FC Theme Setup, WooCommerce integration, Players & Fixtures CPTs.
 */

if (!defined('ABSPATH')) {
    exit;
}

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
        'https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap',
        [],
        null
    );
    wp_enqueue_style('marevstars-style', get_stylesheet_uri(), ['marevstars-fonts'], (string) filemtime(get_stylesheet_directory() . '/style.css'));
});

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
            $img = get_the_post_thumbnail_url($id, 'medium_large') ?: get_template_directory_uri() . '/assets/logo.png';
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
        echo '<p>Добавете играчи от Админ панела → <strong>Играчи → Добави играч</strong>.</p>';
    }
    return ob_get_clean();
});

/* Shortcode: U15 Fixtures [marevstars_fixtures] */
add_shortcode('marevstars_fixtures', function () {
    $q = new WP_Query([
        'post_type'      => 'club_fixture',
        'posts_per_page' => 30,
        'post_status'    => 'publish',
        'orderby'        => 'meta_value_num',
        'meta_key'       => '_ms_round',
        'order'          => 'ASC',
    ]);
    ob_start();
    if ($q->have_posts()) {
        echo '<div class="card-grid-2">';
        while ($q->have_posts()) {
            $q->the_post();
            $id    = get_the_ID();
            $round = get_post_meta($id, '_ms_round', true);
            $date  = get_post_meta($id, '_ms_date', true);
            $venue = get_post_meta($id, '_ms_venue', true);
            $score = get_post_meta($id, '_ms_score', true);
            ?>
            <article class="fixture-card">
                <span class="eyebrow">Кръг <?php echo esc_html($round); ?></span>
                <div class="fixture-teams"><?php the_title(); ?><?php if ($score) : ?> · <span style="color:var(--gold);"><?php echo esc_html($score); ?></span><?php endif; ?></div>
                <div class="fixture-meta"><?php echo esc_html($date); ?><?php if ($venue) : ?> · <?php echo esc_html($venue); ?><?php endif; ?></div>
            </article>
            <?php
        }
        echo '</div>';
        wp_reset_postdata();
    } else {
        echo '<p>Няма добавени мачове в момента.</p>';
    }
    return ob_get_clean();
});
